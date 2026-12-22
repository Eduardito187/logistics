<?php

declare(strict_types=1);

namespace Logistics\Rules\Domain\ValueObject;

/**
 * Acción DECLARADA de una regla: qué HARÍA el motor cuando la regla matchea. Hoy el tipo es un enum
 * acotado y seguro (`RuleActionType`) con parámetros opcionales de texto (p. ej. un mensaje o severidad).
 *
 * RECORDAR: en esta ola la acción SOLO se registra en la auditoría; el motor NUNCA la ejecuta. Este VO
 * es una descripción inmutable de la intención, no un ejecutor.
 */
final readonly class RuleAction
{
    /**
     * @param array<string, string> $params
     */
    private function __construct(
        public RuleActionType $type,
        public array $params,
    ) {}

    /**
     * @param array<string, string> $params
     */
    public static function of(RuleActionType $type, array $params = []): self
    {
        return new self($type, $params);
    }

    /**
     * @return array{type: string, params: array<string, string>}
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'params' => $this->params,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $type = RuleActionType::fromLoose(is_string($data['type'] ?? null) ? $data['type'] : RuleActionType::NotifySupervisor->value);

        $params = [];
        $rawParams = $data['params'] ?? [];
        if (is_array($rawParams)) {
            foreach ($rawParams as $key => $value) {
                if (is_string($key) && is_scalar($value)) {
                    $params[$key] = (string) $value;
                }
            }
        }

        return new self($type, $params);
    }
}
