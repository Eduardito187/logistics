<?php

declare(strict_types=1);

namespace Logistics\Fleet\Application\Command\DedicateVehicle;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de DEDICAR un vehículo a un cliente corporativo o de LEVANTAR esa dedicación (OLA 1.2, D6).
 *
 * Con `customerId` presente, el vehículo queda dedicado a ese cliente (el planificador no le mezcla otros).
 * Con `customerId` nulo o vacío, se levanta la dedicación y vuelve a ser un camión de uso general.
 *
 * El id del cliente llega como texto (UUID del contexto Commerce/Accounts) para no acoplar Flota a ese
 * contexto; el nombre legible lo resuelve la presentación desde el listado de cuentas.
 */
final readonly class DedicateVehicle implements Command
{
    public function __construct(
        public string $vehicleId,
        public ?string $customerId = null,
        public ?string $customerName = null,
    ) {}
}
