<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Filament\Resources\PurchaseOrderResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Logistics\Procurement\Application\Command\CreatePurchaseOrder\CreatePurchaseOrder as CreatePurchaseOrderCommand;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Model\PurchaseOrderRecord;
use Logistics\Procurement\Presentation\Filament\Resources\PurchaseOrderResource;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Alta de una orden de compra desde el admin.
 *
 * No persiste con Eloquent: despacha CreatePurchaseOrder al bus CQRS (el dominio genera id y número). El
 * número es correlativo creciente, así que la fila recién creada es la de mayor número del proveedor.
 */
final class CreatePurchaseOrder extends CreateRecord
{
    protected static string $resource = PurchaseOrderResource::class;

    /**
     * @param array<string, mixed> $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $supplierId = (string) $data['supplier_id'];

        $lines = [];
        foreach (is_array($data['lines'] ?? null) ? $data['lines'] : [] as $line) {
            if (!is_array($line)) {
                continue;
            }
            $lines[] = [
                'sku' => (string) ($line['sku'] ?? ''),
                'quantity' => (int) ($line['quantity'] ?? 0),
                'unit_cost_cents' => (int) ($line['unit_cost_cents'] ?? 0),
            ];
        }

        app(CommandBus::class)->dispatch(new CreatePurchaseOrderCommand(
            supplierId: $supplierId,
            currency: (string) $data['currency'],
            incoterm: (string) $data['incoterm'],
            lines: $lines,
        ));

        // El número es monotónico: la orden recién creada del proveedor es la de mayor número.
        return PurchaseOrderRecord::query()
            ->where('supplier_id', $supplierId)
            ->orderByDesc('number')
            ->firstOrFail();
    }
}
