<?php

declare(strict_types=1);

namespace Logistics\Rules\Infrastructure\Persistence\Eloquent\Repository;

use Logistics\Rules\Domain\Contract\BusinessRuleRepository;
use Logistics\Rules\Domain\Model\BusinessRule;
use Logistics\Rules\Domain\ValueObject\BusinessRuleId;
use Logistics\Rules\Infrastructure\Persistence\Eloquent\Mapper\BusinessRuleMapper;
use Logistics\Rules\Infrastructure\Persistence\Eloquent\Model\BusinessRuleRecord;

/**
 * Implementación Eloquent del repositorio de reglas. `save` es un upsert por id.
 */
final readonly class EloquentBusinessRuleRepository implements BusinessRuleRepository
{
    public function __construct(
        private BusinessRuleMapper $mapper = new BusinessRuleMapper,
    ) {}

    public function nextIdentity(): BusinessRuleId
    {
        return BusinessRuleId::generate();
    }

    public function save(BusinessRule $rule): void
    {
        $row = $this->mapper->toRow($rule);
        BusinessRuleRecord::query()->updateOrCreate(['id' => $row['id']], $row);
    }

    public function findById(BusinessRuleId $id): ?BusinessRule
    {
        $record = BusinessRuleRecord::query()->find($id->toString());

        return $record instanceof BusinessRuleRecord ? $this->mapper->toDomain($record) : null;
    }

    public function delete(BusinessRuleId $id): void
    {
        BusinessRuleRecord::query()->whereKey($id->toString())->delete();
    }

    public function all(): array
    {
        return array_values(BusinessRuleRecord::query()
            ->orderByDesc('priority')
            ->orderBy('name')
            ->get()
            ->map(fn (BusinessRuleRecord $record): BusinessRule => $this->mapper->toDomain($record))
            ->all());
    }

    public function forTriggerEvent(string $eventName): array
    {
        return array_values(BusinessRuleRecord::query()
            ->where('trigger_event', $eventName)
            ->orderByDesc('priority')
            ->orderBy('name')
            ->get()
            ->map(fn (BusinessRuleRecord $record): BusinessRule => $this->mapper->toDomain($record))
            ->all());
    }
}
