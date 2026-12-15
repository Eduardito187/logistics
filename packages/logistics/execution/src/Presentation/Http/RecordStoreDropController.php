<?php

declare(strict_types=1);

namespace Logistics\Execution\Presentation\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Logistics\Execution\Application\Command\RecordStoreDrop\RecordStoreDrop;
use Logistics\Execution\Application\Contract\EvidenceStorage;
use Logistics\Execution\Domain\ValueObject\MissingUnitReason;
use Logistics\Execution\Presentation\Http\Request\ProofOfDeliveryRequest;
use Logistics\Shipments\Application\Query\FindShipment\FindShipment;
use Logistics\Shipments\Application\ReadModel\ShipmentView;

/**
 * POST /app/deliveries/{shipmentId}/store-drop — ENTREGA EN TIENDA del chofer (puerta app).
 *
 * El camión deja en la tienda un pedido que el cliente retira ahí (o un traspaso): el chofer escanea los
 * productos y saca una foto, sin firma ni documento. Este POST cierra SU parada. El pedido NO queda
 * entregado: queda «listo para retirar» (`progress.ready_for_pickup_at`) y, si es un retiro de cliente, se
 * le avisa que ya puede pasar a recogerlo. La entrega al cliente la registra después la tienda, con la
 * prueba de entrega de mostrador.
 *
 * TRASPASO interno (`transfer`): no hay cliente que retire, así que dejarlo en su nodo destino sin faltantes
 * lo deja ENTREGADO (`status = DELIVERED`), sin foto ni firma obligatorias. Con `missing_units` queda en curso.
 *
 * Solo aplica a envíos cuyo destino es un nodo (`store_pickup` o `transfer`) y en ESE nodo: una entrega a
 * domicilio u otra tienda responde 422. Idempotente: repetirlo no duplica el aviso ni el hecho.
 *
 * Faltantes (opcional): `missing_units` lista los productos que el chofer NO pudo dejar, cada uno con su
 * motivo (`not_arrived`, `damaged`, `wrong_store`, `other`). La tienda ya no concilia una recepción, así que
 * el faltante se informa acá. Un producto que no es del pedido, o declarar el pedido entero, responde 422.
 */
final class RecordStoreDropController extends ExecutionController
{
    private const MODES = ['store_pickup', 'transfer'];

    public function __invoke(Request $request, string $shipmentId, EvidenceStorage $storage): JsonResponse
    {
        /** @var array{node_id?: string|null, photo_path?: string|null, has_photo?: bool, occurred_at?: string|null, missing_units?: list<array{unit_id: string, reason: string}>|null} $data */
        $data = $request->validate([
            'node_id' => ['sometimes', 'nullable', 'uuid'],
            'photo_path' => ['sometimes', 'nullable', 'string', 'max:1024'],
            // La foto se sube por una cola aparte (offline-first); la app marca que ya la encoló.
            'has_photo' => ['sometimes', 'boolean'],
            'occurred_at' => ['sometimes', 'nullable', 'date'],
            // La posición es informativa (la app la manda con el resto de los escaneos).
            'lat' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'lng' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            // Productos que NO pudo dejar (faltantes), con su motivo. Opcional: sin la lista, dejó el pedido completo.
            'missing_units' => ['sometimes', 'nullable', 'array', 'max:500'],
            'missing_units.*.unit_id' => ['required', 'string', 'max:128'],
            'missing_units.*.reason' => ['required', 'string', Rule::in(MissingUnitReason::values())],
        ]);

        $shipment = $this->queryBus->ask(new FindShipment($shipmentId));
        if (!$shipment instanceof ShipmentView) {
            return $this->problem('shipment_not_found', 'Shipment not found.', 404);
        }

        $destination = (string) ($shipment->destinationNodeId ?? '');
        if ($destination === '' || !in_array($shipment->deliveryMode, self::MODES, true)) {
            return $this->problem(
                'not_a_store_drop',
                'This shipment is delivered to the customer address, not dropped at a store.',
                422,
            );
        }

        $nodeId = isset($data['node_id']) && $data['node_id'] !== '' ? (string) $data['node_id'] : $destination;
        if ($nodeId !== $destination) {
            return $this->problem(
                'wrong_store',
                'This shipment belongs to another store.',
                422,
            );
        }

        $occurredAt = isset($data['occurred_at']) && $data['occurred_at'] !== ''
            ? (string) $data['occurred_at']
            : now()->toAtomString();
        $photoPath = isset($data['photo_path']) && trim((string) $data['photo_path']) !== ''
            ? trim((string) $data['photo_path'])
            : null;

        // La foto del store-drop es OPCIONAL/informativa, pero si la mandan debe ser real: se verifica igual
        // que el POD de mostrador (nunca se acepta un texto cualquiera como "pendiente"). Con `has_photo:true`
        // la foto sube por la cola offline y todavía puede no existir, así que no se exige su presencia. Si el
        // almacenamiento no responde (exists() === null) no se bloquea el escaneo (offline-first).
        $photoQueued = (bool) ($data['has_photo'] ?? false);
        if ($photoPath !== null && !$photoQueued && $storage->exists($photoPath) === false) {
            return $this->problem('photo_not_uploaded', ProofOfDeliveryRequest::PHOTO_NOT_UPLOADED, 422);
        }

        $missingUnits = [];
        foreach ($data['missing_units'] ?? [] as $missing) {
            $missingUnits[] = ['unit_id' => (string) $missing['unit_id'], 'reason' => (string) $missing['reason']];
        }

        $this->commandBus->dispatch(new RecordStoreDrop($shipmentId, $nodeId, $occurredAt, $photoPath, $missingUnits));

        return $this->deliveryStateResponse($shipmentId);
    }
}
