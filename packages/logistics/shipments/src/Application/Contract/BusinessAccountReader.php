<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\Contract;

use Logistics\Shipments\Application\ReadModel\BusinessAccountView;

/**
 * Lado de LECTURA de la cuenta B2B que originó un pedido (OLA 4). Contrato de Application; la implementación
 * (Infrastructure) resuelve la cuenta en commerce/accounts por su QueryBus (GetAccount) y la reduce a la
 * proyección mínima que shipments necesita.
 *
 * Tolerante: devuelve null si el id no tiene forma de UUID, la cuenta no existe o el contexto de cuentas no
 * responde. Nunca propaga la excepción al ingreso de un pedido.
 */
interface BusinessAccountReader
{
    public function find(string $accountId): ?BusinessAccountView;
}
