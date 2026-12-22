<?php

declare(strict_types=1);

namespace Logistics\Shipments\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shipments\Application\Command\RecordCustomerPickup\RecordCustomerPickup;
use Logistics\Shipments\Application\Query\GetShipmentBalance\GetShipmentBalance;
use Logistics\Shipments\Application\ReadModel\ShipmentBalanceView;
use Logistics\Shipments\Domain\Exception\ShipmentsException;
use Logistics\Shipments\Presentation\Http\Support\JsonEnvelope;
use Throwable;

/**
 * Puerta app (OLA 4.2): CIERRE por «el cliente manda su camión».
 *
 * El personal de carga registra que el CLIENTE cargó la mercadería en su propio vehículo y adjunta la prueba
 * (foto/firma) DEL CLIENTE. Solo aplica a envíos en modo customer_pickup_own_vehicle; cualquier otro modo
 * responde 409. El alcance por rol lo aplica el middleware `order.scope` de la ruta.
 *
 * Body: proof_kind ('photo'|'signature'), proof_reference (url/path de la evidencia), captured_by (quién del
 * cliente retiró/firmó) y occurred_at opcional (ISO 8601; por defecto ahora).
 *
 * Offline-first (igual que el POD asíncrono): si no hay red al registrar, la foto todavía no subió y no hay
 * `proof_reference`; en ese caso la app manda `has_photo: true` (con proof_kind=photo) y el binario llega
 * después por la cola de fotos del envío (POST /app/deliveries/photos). Con red, la app sube la foto primero
 * y manda `proof_reference` con el path real (el camino online cumple el contrato tal cual).
 */
final class RecordCustomerPickupController
{
    use JsonEnvelope;

    public function __construct(
        private readonly CommandBus $commandBus,
        private readonly QueryBus $queryBus,
    ) {}

    public function __invoke(Request $request, string $shipment): JsonResponse
    {
        $validated = $request->validate([
            'proof_kind' => ['required', 'string', 'in:photo,signature'],
            'proof_reference' => ['nullable', 'string', 'max:2048'],
            'has_photo' => ['sometimes', 'boolean'],
            'captured_by' => ['required', 'string', 'max:255'],
            'occurred_at' => ['nullable', 'date'],
        ]);

        $proofKind = (string) $validated['proof_kind'];
        $proofReference = isset($validated['proof_reference']) && is_string($validated['proof_reference'])
            ? trim($validated['proof_reference'])
            : '';
        $hasPhoto = $request->boolean('has_photo');

        // Offline-first (igual que el POD): se acepta sin referencia SOLO si es una foto pendiente
        // (has_photo=true y proof_kind=photo); el binario llega luego por POST /app/deliveries/photos. En
        // cualquier otro caso la referencia es obligatoria.
        if ($proofReference === '' && !($hasPhoto && $proofKind === 'photo')) {
            return $this->error(
                'la prueba del retiro necesita proof_reference (foto/firma subida) o has_photo=true con proof_kind=photo',
                422,
            );
        }

        try {
            $this->commandBus->dispatch(new RecordCustomerPickup(
                $shipment,
                $proofKind,
                $proofReference === '' ? null : $proofReference,
                (string) $validated['captured_by'],
                isset($validated['occurred_at']) ? (string) $validated['occurred_at'] : null,
                $hasPhoto,
            ));
        } catch (ShipmentsException $e) {
            // Regla de dominio no cumplida (no existe, no es el modo, o ya está cerrado): 409 con el motivo.
            return $this->error($e->getMessage(), 409);
        } catch (Throwable $e) {
            return $this->error($e->getMessage(), 422);
        }

        /** @var ShipmentBalanceView|null $balance */
        $balance = $this->queryBus->ask(new GetShipmentBalance($shipment));

        return $this->data([
            'shipment_id' => $shipment,
            'status' => 'DELIVERED',
            'balance' => $balance?->toArray(),
        ]);
    }
}
