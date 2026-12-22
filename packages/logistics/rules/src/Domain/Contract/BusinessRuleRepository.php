<?php

declare(strict_types=1);

namespace Logistics\Rules\Domain\Contract;

use Logistics\Rules\Domain\Model\BusinessRule;
use Logistics\Rules\Domain\ValueObject\BusinessRuleId;

/**
 * Puerto de persistencia del agregado BusinessRule. La implementación (Eloquent) vive en Infrastructure.
 */
interface BusinessRuleRepository
{
    public function nextIdentity(): BusinessRuleId;

    public function save(BusinessRule $rule): void;

    public function findById(BusinessRuleId $id): ?BusinessRule;

    public function delete(BusinessRuleId $id): void;

    /**
     * Todas las reglas, ordenadas por prioridad descendente.
     *
     * @return list<BusinessRule>
     */
    public function all(): array;

    /**
     * Reglas cuyo disparador coincide EXACTAMENTE con el nombre del evento, ordenadas por prioridad
     * descendente. Incluye activas e inactivas: el evaluador registra la cobertura de ambas (el
     * `wouldExecute` del registro ya incorpora si la regla está activa).
     *
     * @return list<BusinessRule>
     */
    public function forTriggerEvent(string $eventName): array;
}
