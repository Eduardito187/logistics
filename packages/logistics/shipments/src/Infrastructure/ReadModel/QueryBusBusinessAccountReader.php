<?php

declare(strict_types=1);

namespace Logistics\Shipments\Infrastructure\ReadModel;

use Commerce\Accounts\Application\Query\GetAccount\GetAccount;
use Commerce\Accounts\Application\ReadModel\AccountView;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shipments\Application\Contract\BusinessAccountReader;
use Logistics\Shipments\Application\ReadModel\BusinessAccountView;
use Throwable;

/**
 * Resuelve la cuenta B2B preguntándole a commerce/accounts por su QueryBus (consulta GetAccount). Es el
 * único punto de shipments que conoce ese contrato; no lee las tablas de cuentas.
 *
 * Validación de forma ANTES de preguntar: si el id no tiene forma de UUID se devuelve null sin consultar
 * (así se evita el 22P02 que lanzaría la comparación contra la columna uuid, y el ValueError de AccountId).
 * Tolerante: cualquier fallo del contexto de cuentas cae a null (el ingreso del pedido nunca se rompe).
 */
final readonly class QueryBusBusinessAccountReader implements BusinessAccountReader
{
    /** UUID canónico (cualquier versión): 8-4-4-4-12 hex. */
    private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public function __construct(
        private QueryBus $queryBus,
    ) {}

    public function find(string $accountId): ?BusinessAccountView
    {
        $accountId = trim($accountId);
        if ($accountId === '' || preg_match(self::UUID_PATTERN, $accountId) !== 1) {
            return null;
        }

        try {
            $view = $this->queryBus->ask(new GetAccount($accountId));
        } catch (Throwable) {
            return null;
        }

        if (!$view instanceof AccountView) {
            return null;
        }

        $terms = $view->businessTerms;

        return new BusinessAccountView(
            $view->id,
            $view->isBusiness,
            $terms !== null ? $terms['segment'] : null,
            $terms !== null ? $terms['payment_term'] : null,
            $terms !== null ? $terms['default_transport_mode'] : null,
        );
    }
}
