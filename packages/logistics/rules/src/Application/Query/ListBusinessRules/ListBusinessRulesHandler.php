<?php

declare(strict_types=1);

namespace Logistics\Rules\Application\Query\ListBusinessRules;

use Logistics\Rules\Application\ReadModel\BusinessRuleView;
use Logistics\Rules\Domain\Contract\BusinessRuleRepository;
use Logistics\Rules\Domain\Model\BusinessRule;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Devuelve las reglas como proyecciones de lectura, aplicando los filtros opcionales en memoria.
 *
 * @implements QueryHandler<ListBusinessRules, list<BusinessRuleView>>
 */
final readonly class ListBusinessRulesHandler implements QueryHandler
{
    public function __construct(
        private BusinessRuleRepository $rules,
    ) {}

    /**
     * @return list<BusinessRuleView>
     */
    public function handle(Query $query): array
    {
        assert($query instanceof ListBusinessRules);

        $rules = $query->triggerEvent !== null
            ? $this->rules->forTriggerEvent($query->triggerEvent)
            : $this->rules->all();

        if ($query->active !== null) {
            $rules = array_values(array_filter(
                $rules,
                static fn (BusinessRule $rule): bool => $rule->isActive() === $query->active,
            ));
        }

        return array_map(static fn (BusinessRule $rule): BusinessRuleView => BusinessRuleView::fromDomain($rule), $rules);
    }
}
