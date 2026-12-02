<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Filament\Resources\ProductBarcodeResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Warehouse\Application\Command\RegisterProductBarcode\RegisterProductBarcode;
use Logistics\Warehouse\Domain\Model\ProductBarcode;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseProductBarcodeRecord;
use Logistics\Warehouse\Presentation\Filament\Resources\ProductBarcodeResource;

/**
 * Alta de un mapeo código de barras → SKU desde el admin.
 *
 * No persiste con Eloquent: despacha RegisterProductBarcode al bus CQRS (upsert por el código; si ya
 * existe, reapunta su SKU). Como el comando no devuelve el id, se recupera el record por su clave natural
 * (el código ya normalizado) para que Filament pueda redirigir a su vista.
 */
final class CreateProductBarcode extends CreateRecord
{
    protected static string $resource = ProductBarcodeResource::class;

    /**
     * @param array<string, mixed> $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $barcode = ProductBarcode::normalizeBarcode((string) $data['barcode']);

        $nodeId = isset($data['node_id']) ? trim((string) $data['node_id']) : '';

        app(CommandBus::class)->dispatch(new RegisterProductBarcode(
            barcode: $barcode,
            sku: (string) $data['sku'],
            nodeId: $nodeId !== '' ? $nodeId : null,
        ));

        // Clave natural (código normalizado): identifica el mapeo para la redirección.
        return WarehouseProductBarcodeRecord::query()
            ->where('barcode', $barcode)
            ->firstOrFail();
    }
}
