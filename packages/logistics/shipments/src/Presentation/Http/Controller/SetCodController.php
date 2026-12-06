<?php

declare(strict_types=1);

namespace Logistics\Shipments\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shipments\Application\Command\SetCod\SetCod;
use Logistics\Shipments\Domain\Exception\ShipmentsException;
use Logistics\Shipments\Presentation\Http\Support\JsonEnvelope;
use Throwable;

/**
 * Puerta app: fija o edita el COBRO CONTRA ENTREGA (COD) de un envío.
 *
 * Body: `cod_amount_cents` (entero ≥ 0 en CENTAVOS; null deja de ser contra-entrega) y `cod_currency`
 * (ISO 4217, por defecto 'BOB'). El alcance por rol lo aplica el middleware `order.scope` de la ruta.
 */
final class SetCodController
{
    use JsonEnvelope;

    public function __construct(
        private readonly CommandBus $commandBus,
    ) {}

    public function __invoke(Request $request, string $shipment): JsonResponse
    {
        $validated = $request->validate([
            'cod_amount_cents' => ['present', 'nullable', 'integer', 'min:0'],
            'cod_currency' => ['nullable', 'string', 'size:3'],
        ]);

        $cents = isset($validated['cod_amount_cents']) ? (int) $validated['cod_amount_cents'] : null;
        $currency = isset($validated['cod_currency']) && $validated['cod_currency'] !== ''
            ? (string) $validated['cod_currency']
            : 'BOB';

        try {
            $this->commandBus->dispatch(new SetCod(
                shipmentId: $shipment,
                codAmountCents: $cents,
                codCurrency: $currency,
            ));
        } catch (ShipmentsException $e) {
            // Regla de dominio no cumplida (no existe o ya cerrado): 409 con el motivo.
            return $this->error($e->getMessage(), 409);
        } catch (Throwable $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->data([
            'shipment_id' => $shipment,
            'cod_amount_cents' => $cents,
            'cod_currency' => $currency,
        ]);
    }
}
