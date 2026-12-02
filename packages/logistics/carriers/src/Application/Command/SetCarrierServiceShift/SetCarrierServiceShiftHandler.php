<?php

declare(strict_types=1);

namespace Logistics\Carriers\Application\Command\SetCarrierServiceShift;

use Logistics\Carriers\Application\Contract\CarrierServiceShifts;
use Logistics\Carriers\Domain\Contract\CarrierRepository;
use Logistics\Carriers\Domain\Exception\CarriersException;
use Logistics\Carriers\Domain\ValueObject\CarrierId;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Persiste la asociación transportista ↔ municipio ↔ turno. Valida que el transportista exista. Es
 * configuración de operación (read-model), no un cambio del agregado Carrier: no publica eventos.
 *
 * @implements CommandHandler<SetCarrierServiceShift>
 */
final readonly class SetCarrierServiceShiftHandler implements CommandHandler
{
    public function __construct(
        private CarrierRepository $carriers,
        private CarrierServiceShifts $serviceShifts,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof SetCarrierServiceShift);

        $carrier = $this->carriers->findById(CarrierId::fromString($command->carrierId));
        if ($carrier === null) {
            throw CarriersException::because("No existe el transportista {$command->carrierId}.");
        }

        $municipality = trim($command->municipality);
        $shiftId = trim($command->shiftId);
        if ($municipality === '' || $shiftId === '') {
            throw CarriersException::because('El municipio y el turno son obligatorios.');
        }

        $this->serviceShifts->set($carrier->id()->toString(), $municipality, $shiftId);
    }
}
