<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\SetNodeLayout;

use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Warehouse\Domain\Contract\NodeLayoutRepository;
use Logistics\Warehouse\Domain\ValueObject\NodeLayout;

/**
 * Define la envolvente espacial de un nodo (OLA VI, F11.1): construye el VO NodeLayout (que valida
 * dimensiones y punto de salida) y lo persiste por upsert (un layout por nodo). No emite eventos: es
 * configuración del gemelo 3D, no un hecho de inventario.
 *
 * @implements CommandHandler<SetNodeLayout>
 */
final readonly class SetNodeLayoutHandler implements CommandHandler
{
    public function __construct(
        private NodeLayoutRepository $layouts,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof SetNodeLayout);

        $this->layouts->save(NodeLayout::of(
            $command->nodeId,
            $command->width,
            $command->depth,
            $command->height,
            $command->exitX,
            $command->exitY,
        ));
    }
}
