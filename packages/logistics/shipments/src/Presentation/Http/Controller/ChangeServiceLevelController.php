<?php

declare(strict_types=1);

namespace Logistics\Shipments\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shipments\Application\Command\ChangeServiceLevel\ChangeServiceLevel;
use Logistics\Shipments\Domain\Exception\ShipmentsException;
use Logistics\Shipments\Presentation\Http\Support\JsonEnvelope;
use Throwable;

/**
 * Puerta app: cambia el NIVEL DE SERVICIO de un envío (standard | express | same_day) y, opcionalmente,
 * su SLA en minutos.
 *
 * El dominio valida que el envío no esté en ejecución ni cerrado. El alcance por rol lo aplica el
 * middleware `order.scope` de la ruta.
 */
final class ChangeServiceLevelController
{
    use JsonEnvelope;

    public function __construct(
        private readonly CommandBus $commandBus,
    ) {}

    public function __invoke(Request $request, string $shipment): JsonResponse
    {
        $validated = $request->validate([
            'service_level' => ['required', 'string', 'in:standard,express,same_day'],
            'sla_minutes' => ['nullable', 'integer', 'min:0'],
        ]);

        $slaMinutes = isset($validated['sla_minutes']) && $validated['sla_minutes'] !== ''
            ? (int) $validated['sla_minutes']
            : null;

        try {
            $this->commandBus->dispatch(new ChangeServiceLevel(
                shipmentId: $shipment,
                serviceLevel: (string) $validated['service_level'],
                slaMinutes: $slaMinutes,
            ));
        } catch (ShipmentsException $e) {
            // Regla de dominio no cumplida (no existe, en ejecución o cerrado): 409 con el motivo.
            return $this->error($e->getMessage(), 409);
        } catch (Throwable $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->data([
            'shipment_id' => $shipment,
            'service_level' => (string) $validated['service_level'],
            'sla_minutes' => $slaMinutes,
        ]);
    }
}
