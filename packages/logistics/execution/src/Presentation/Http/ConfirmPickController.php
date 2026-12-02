<?php

declare(strict_types=1);

namespace Logistics\Execution\Presentation\Http;

use Illuminate\Http\JsonResponse;
use Logistics\Execution\Application\Command\ConfirmPick\ConfirmPick;
use Logistics\Execution\Application\Query\GetPickWorklist\GetPickWorklist;
use Logistics\Execution\Application\ReadModel\PickWorklistView;
use Logistics\Execution\Presentation\Http\Request\ConfirmPickRequest;

/**
 * POST /app/picking/{shipmentId}/confirm — confirma por escaneo que se recogió un bulto (por etiqueta de
 * bulto o por código de barras de producto), descuenta el inventario de su ubicación en el WMS y cierra la
 * lista al completar. Devuelve la worklist con el saldo actualizado. Puerta app, rol preparador.
 *
 * La etiqueta escaneada se normaliza en el borde (label_id → `shipment_unit.id`), igual que el resto de
 * escaneos de terreno.
 */
final class ConfirmPickController extends ExecutionController
{
    public function __invoke(ConfirmPickRequest $request, string $shipmentId): JsonResponse
    {
        /** @var array<string, mixed> $data */
        $data = $request->validated();
        $data = $this->resolveScannedUnitIds($data);

        $unitId = isset($data['unit_id']) && is_string($data['unit_id']) && trim($data['unit_id']) !== ''
            ? trim($data['unit_id'])
            : null;
        $barcode = isset($data['barcode']) && is_string($data['barcode']) && trim($data['barcode']) !== ''
            ? trim($data['barcode'])
            : null;
        $occurredAt = isset($data['occurred_at']) && is_string($data['occurred_at']) && trim($data['occurred_at']) !== ''
            ? trim($data['occurred_at'])
            : now()->format(DATE_ATOM);

        $this->commandBus->dispatch(new ConfirmPick(
            shipmentId: $shipmentId,
            unitId: $unitId,
            barcode: $barcode,
            occurredAt: $occurredAt,
        ));

        /** @var PickWorklistView|null $view */
        $view = $this->queryBus->ask(new GetPickWorklist($shipmentId));

        return new JsonResponse(['data' => $view?->toArray()]);
    }
}
