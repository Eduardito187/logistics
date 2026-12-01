<?php

declare(strict_types=1);

namespace Logistics\Labels\Presentation\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Logistics\Labels\Application\Command\EmitOrderLabels\EmitOrderLabels;
use Logistics\Labels\Application\Contract\MissingLabelOrdersReader;
use Logistics\Shared\Application\Command\CommandBus;
use Throwable;

/**
 * Barrido REGULARIZADOR de etiquetas (red de seguridad horaria).
 *
 * El reactor `EmitLabelsOnRouteStopAttached` emite las etiquetas en tiempo real cuando el pedido entra a una
 * ruta. Este barrido es la red de seguridad: recupera los pedidos que se escaparon de ese camino —un reactor
 * que falló, pedidos que quedaron autorizados antes de que el reactor existiera, cualquier hueco futuro— para
 * que NINGÚN pedido llegue a la entrega sin etiqueta (el chofer no imprime).
 *
 * Busca pedidos ACTIVOS ya autorizados (en una ruta / con entrega en curso) y SIN etiquetas, y despacha
 * EmitOrderLabels por cada uno. EmitOrderLabels es idempotente/parcial (solo emite lo autorizado y aún
 * pendiente), así que correrlo de más no duplica bultos. Simulación por defecto; `--force` emite.
 */
final class EmitMissingLabelsCommand extends Command
{
    protected $signature = 'logistics:labels:emit-sweep
        {--force : Emite las etiquetas (sin esto es simulación)}
        {--limit=500 : Máximo de pedidos por corrida (0 = sin tope)}';

    protected $description = 'Emite las etiquetas de los pedidos autorizados (en ruta / con entrega) que quedaron sin ninguna';

    public function handle(MissingLabelOrdersReader $reader, CommandBus $bus): int
    {
        if (!Schema::hasTable('labels_emitted') || !Schema::hasTable('shipments')) {
            $this->warn('Faltan las tablas de etiquetas o de envíos (falta migrar). No se hizo nada.');

            return self::SUCCESS;
        }

        $orders = $reader->ordersNeedingLabels(max(0, (int) $this->option('limit')));

        if ($orders === []) {
            $this->info('No hay pedidos autorizados sin etiquetas. Todo al día.');

            return self::SUCCESS;
        }

        if ($this->option('force') !== true) {
            $this->warn(sprintf('Simulación: %d pedido(s) autorizados SIN etiquetas.', count($orders)));
            $this->line('  '.implode(', ', array_slice($orders, 0, 20)).(count($orders) > 20 ? ', …' : ''));
            $this->line('Para emitir: php artisan logistics:labels:emit-sweep --force');

            return self::SUCCESS;
        }

        return $this->emitLabels($orders, $bus);
    }

    /** @param list<string> $orders */
    private function emitLabels(array $orders, CommandBus $bus): int
    {
        $emitted = 0;
        $failed = 0;
        foreach ($orders as $orderNumber) {
            try {
                $bus->dispatch(new EmitOrderLabels($orderNumber));
                $emitted++;
            } catch (Throwable $e) {
                $failed++;
                $this->warn(sprintf('  %s: no se pudo emitir (%s)', $orderNumber, $e->getMessage()));
            }
        }

        $this->info(sprintf('Emisión disparada para %d pedido(s)%s.', $emitted, $failed > 0 ? sprintf(', %d con error', $failed) : ''));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
