<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Support\Cockpit\StockReconciliationBoard;
use BackedEnum;
use Filament\Pages\Page;
use Livewire\Attributes\Computed;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseNodeNames;

/**
 * Reconciliación físico↔lógico de stock (OLA II, F10.2): por nodo, cruza el stock FÍSICO por ubicación del
 * WMS con el stock LÓGICO con dueño/ATP del inventario y resalta las diferencias por SKU. SOLO lectura,
 * alcance de oficina. Los datos los compone `StockReconciliationBoard` por el QueryBus (sin acoplar tablas).
 * Texto visible en inglés; el producto se muestra por SKU (nunca UUID).
 */
final class StockReconciliation extends Page
{
    use OfficeOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-scale';

    protected static ?int $navigationSort = 33;

    protected string $view = 'filament.pages.stock-reconciliation';

    /** Nodo (almacén) seleccionado; null = aún sin elegir. */
    public ?string $nodeId = null;

    // Fuera del menú: su hogar es el hub «Numbers» (NumbersHub), que lo ofrece como tarjeta. No es un
    // ítem suelto del menú (declutter Ola 1); sigue alcanzable desde el hub y por URL directa.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationGroup(): string
    {
        return __('Numbers');
    }

    public static function getNavigationLabel(): string
    {
        return __('Stock reconciliation');
    }

    public function getTitle(): string
    {
        return __('Stock reconciliation');
    }

    public function getHeading(): string
    {
        return __('Stock reconciliation');
    }

    public function getSubheading(): string
    {
        return __('Physical stock located in the WMS versus logical on-hand in inventory, by node.');
    }

    /**
     * Opciones de nodo por nombre (sin UUID visible). Tolerante: vacío si el WMS no responde.
     *
     * @return array<string, string>
     */
    public function nodeOptions(): array
    {
        try {
            return WarehouseNodeNames::map();
        } catch (\Throwable) {
            return [];
        }
    }

    /** Nombre legible del nodo seleccionado (para el encabezado). */
    public function selectedNodeLabel(): ?string
    {
        if ($this->nodeId === null || $this->nodeId === '') {
            return null;
        }

        try {
            return WarehouseNodeNames::label($this->nodeId);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Reconciliación del nodo seleccionado (filas + resumen), compuesta por el read-service.
     *
     * @return array{rows: list<array<string, mixed>>, summary: array<string, int>, has_node: bool}
     */
    #[Computed]
    public function board(): array
    {
        return app(StockReconciliationBoard::class)->overview($this->nodeId);
    }
}
