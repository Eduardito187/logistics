<?php

declare(strict_types=1);

namespace Logistics\SapConnector\Application\Command\ImportSapOrders;

use Logistics\SapConnector\Application\Dto\ImportedOrderDto;
use Logistics\SapConnector\Application\Dto\ImportedOrderLineDto;
use Logistics\SapConnector\Domain\Contract\MaterialMappingRepository;
use Logistics\SapConnector\Domain\Contract\SapClient;
use Logistics\SapConnector\Domain\Exception\SapConnectorException;
use Logistics\SapConnector\Domain\ValueObject\SapMaterial;
use Logistics\SapConnector\Domain\ValueObject\SapOrderRef;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Shipments\Application\Command\ReceiveShipment\ReceiveShipment;
use Logistics\Shipments\Application\Command\ReceiveShipment\ShipmentLineInput;

/**
 * Lee pedidos de SAP (vía el puerto SapClient), los traduce al modelo propio (ImportedOrderDto) y CIERRA
 * el circuito: por cada pedido importado despacha ReceiveShipment al contexto de envíos por el CommandBus.
 *
 * Es la capa anti-corrupción (ADR 002): cada material SAP se traduce al sku propio con el mapa de
 * traducción. El dominio del conector NO conoce shipments; esta capa Application traduce y despacha por el
 * bus (nunca llama al dominio de aquel contexto ni hace I/O SAP síncrono: el job corre en la cola `sap`).
 *
 * Idempotencia (modo transicional; D4: la plataforma NO depende de SAP): la clave estable es
 * (source='SAP', externalId = correlativo del pedido SAP). ReceiveShipment es idempotente por ese par, así
 * que reimportar los mismos pedidos no crea envíos nuevos ni reemite eventos al outbox.
 *
 * @implements CommandHandler<ImportSapOrders>
 */
final class ImportSapOrdersHandler implements CommandHandler
{
    /** Fuente con la que los pedidos de SAP entran al contexto de envíos (OrderSource::Sap). */
    private const SHIPMENT_SOURCE = 'SAP';

    /**
     * Campo del pedido SAP que identifica la TIENDA/NODO destino (retiro en tienda / traspaso).
     *
     * SUPUESTO (a confirmar por el dueño): el payload de pedidos de SAP no trae hoy ningún campo de nodo
     * destino (ver fixtures y shape actual: order_ref, customer_name, address_text, address_reference,
     * lines[]). Se elige `destination_center` como el candidato más razonable: en el vocabulario SAP del
     * conector el "centro" (Werk, SapCenter) es la unidad organizativa de planificación/stock, y es lo que
     * identifica la tienda/CD que entrega. Su valor es un CÓDIGO (p. ej. 'C001'), no un UUID, así que se
     * mapea a `destinationNodeCode` del ReceiveShipment, que shipments resuelve por `network_nodes.code`.
     * El mapeo vive SOLO acá: si SAP usa otro nombre de campo, cambiar esta constante y listo.
     */
    private const SAP_DESTINATION_CENTER_FIELD = 'destination_center';

    /** @var list<ImportedOrderDto> */
    private array $importedOrders = [];

    public function __construct(
        private readonly SapClient $sap,
        private readonly MaterialMappingRepository $mappings,
        private readonly CommandBus $commandBus,
    ) {}

    public function handle(Command $command): void
    {
        if (!$command instanceof ImportSapOrders) {
            throw SapConnectorException::because('ImportSapOrdersHandler solo maneja ImportSapOrders');
        }

        $orders = [];
        foreach ($this->sap->fetchOrders() as $rawOrder) {
            $orders[] = $this->translateOrder($rawOrder);
        }

        $this->importedOrders = $orders;

        // Cierre del circuito: cada pedido traducido se ingresa como envío real por el bus. El decorador
        // transaccional del CommandBus abre la transacción y publica los eventos del envío al outbox; acá
        // no hay framework ni dominio de shipments, solo el DTO de entrada de aquel contexto.
        foreach ($orders as $order) {
            $this->commandBus->dispatch($this->toReceiveShipment($order));
        }
    }

    /**
     * Traduce un pedido importado al comando de ingreso de envíos. La clave de idempotencia es
     * (source='SAP', externalId = correlativo SAP); el mismo correlativo es también la referencia LEGIBLE
     * del pedido (order_reference) que verán chofer y cliente, nunca un UUID.
     */
    private function toReceiveShipment(ImportedOrderDto $order): ReceiveShipment
    {
        $lines = array_values(array_map(
            static fn (ImportedOrderLineDto $line): ShipmentLineInput => new ShipmentLineInput(
                sku: $line->sku,
                productName: $line->productName,
                quantity: $line->quantity,
            ),
            $order->lines,
        ));

        return new ReceiveShipment(
            source: self::SHIPMENT_SOURCE,
            externalId: $order->externalId,
            customerName: $order->customerName,
            addressText: $order->addressText,
            addressReference: $order->addressReference,
            lines: $lines,
            orderReference: $order->externalId,
            // Nodo destino informado por SAP (tienda de retiro / traspaso). Null ⇒ domicilio, sin cambios.
            destinationNodeCode: $order->destinationNodeCode,
        );
    }

    /**
     * Pedidos traducidos tras el último handle(). Vacío si SAP no devolvió pedidos.
     *
     * @return list<ImportedOrderDto>
     */
    public function importedOrders(): array
    {
        return $this->importedOrders;
    }

    /**
     * @param array<string, mixed> $rawOrder
     */
    private function translateOrder(array $rawOrder): ImportedOrderDto
    {
        $orderRef = SapOrderRef::of($this->stringField($rawOrder, 'order_ref'));

        $rawLines = $rawOrder['lines'] ?? [];
        if (!is_array($rawLines)) {
            throw SapConnectorException::because("el pedido SAP {$orderRef->value} no trae líneas válidas");
        }

        $lines = [];
        foreach ($rawLines as $rawLine) {
            if (!is_array($rawLine)) {
                throw SapConnectorException::because("una línea del pedido SAP {$orderRef->value} no es válida");
            }
            /** @var array<string, mixed> $rawLine */
            $lines[] = $this->translateLine($rawLine, $orderRef);
        }

        return new ImportedOrderDto(
            $orderRef->value,
            $this->stringField($rawOrder, 'customer_name'),
            $this->stringField($rawOrder, 'address_text'),
            $this->nullableStringField($rawOrder, 'address_reference'),
            $lines,
            // Tolerante: si SAP no trae el campo (o viene vacío) ⇒ null ⇒ domicilio, comportamiento actual.
            $this->nullableStringField($rawOrder, self::SAP_DESTINATION_CENTER_FIELD),
        );
    }

    /**
     * Traduce una línea SAP (material) a línea propia (sku), vía el mapa de traducción.
     *
     * @param array<string, mixed> $rawLine
     */
    private function translateLine(array $rawLine, SapOrderRef $orderRef): ImportedOrderLineDto
    {
        $material = SapMaterial::of($this->stringField($rawLine, 'material'));

        $mapping = $this->mappings->findByMaterial($material);
        if ($mapping === null) {
            throw SapConnectorException::because(
                "no hay mapeo para el material SAP {$material->value} del pedido {$orderRef->value}",
            );
        }

        $description = $this->nullableStringField($rawLine, 'description');

        return new ImportedOrderLineDto(
            $mapping->sku(),
            $description ?? $mapping->sku(),
            $this->intField($rawLine, 'quantity'),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function stringField(array $row, string $key): string
    {
        $value = $row[$key] ?? null;
        if (!is_string($value) || trim($value) === '') {
            throw SapConnectorException::because("campo SAP '{$key}' ausente o inválido");
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function nullableStringField(array $row, string $key): ?string
    {
        $value = $row[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function intField(array $row, string $key): int
    {
        $value = $row[$key] ?? null;
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && $value !== '' && ctype_digit($value)) {
            return (int) $value;
        }

        throw SapConnectorException::because("campo SAP '{$key}' no es un entero válido");
    }
}
