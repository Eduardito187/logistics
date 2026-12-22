<?php

declare(strict_types=1);

namespace Logistics\Rules\Application\Query\GetBusinessRule;

use Logistics\Rules\Application\ReadModel\BusinessRuleView;
use Logistics\Rules\Domain\Contract\BusinessRuleRepository;
use Logistics\Rules\Domain\ValueObject\BusinessRuleId;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Devuelve la regla como proyección de lectura, o null si no existe.
 *
 * @implements QueryHandler<GetBusinessRule, BusinessRuleView|null>
 */
final readonly class GetBusinessRuleHandler implements QueryHandler
{
    public function __construct(
        private BusinessRuleRepository $rules,
    ) {}

    public function handle(Query $query): ?BusinessRuleView
    {
        assert($query instanceof GetBusinessRule);

        $rule = $this->rules->findById(BusinessRuleId::fromString($query->ruleId));

        return $rule !== null ? BusinessRuleView::fromDomain($rule) : null;
    }
}
