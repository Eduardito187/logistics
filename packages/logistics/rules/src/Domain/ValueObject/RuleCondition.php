<?php

declare(strict_types=1);

namespace Logistics\Rules\Domain\ValueObject;

use Logistics\Rules\Domain\Exception\RulesException;

/**
 * Condición SIMPLE de una regla: compara un campo del payload del evento (ruta con puntos, p. ej.
 * `location.accuracy_m`) con un valor, usando un operador acotado (umbral/igualdad/presencia).
 *
 * `windowSeconds` es una ventana temporal DECLARATIVA: describe la intención («N veces en M segundos»)
 * pero en esta ola el evaluador NO la aplica (requeriría agregación con estado sobre el histórico). Se
 * persiste para que una ola futura la honre; hoy la evaluación es por-evento (el payload del momento).
 *
 * Es un value object inmutable: toda la lógica de matcheo es PHP puro y 100% testeable sin framework.
 */
final readonly class RuleCondition
{
    private function __construct(
        public ?string $field,
        public RuleOperator $operator,
        public ?string $value,
        public ?int $windowSeconds,
    ) {}

    /**
     * Condición vacía: la regla matchea con solo dispararse su evento, sin mirar el payload.
     */
    public static function always(): self
    {
        return new self(null, RuleOperator::Always, null, null);
    }

    /**
     * Construye una condición validando la coherencia operador ↔ campo ↔ valor.
     */
    public static function of(
        ?string $field,
        RuleOperator $operator,
        ?string $value,
        ?int $windowSeconds = null,
    ): self {
        $field = self::trimToNull($field);
        $value = self::trimToNull($value);

        if ($operator->requiresField() && $field === null) {
            throw RulesException::conditionNeedsField($operator->value);
        }

        if ($operator->requiresValue() && $value === null) {
            throw RulesException::conditionNeedsValue($operator->value);
        }

        if ($windowSeconds !== null && $windowSeconds < 0) {
            throw RulesException::negativeWindow();
        }

        if ($operator === RuleOperator::Always) {
            return new self(null, $operator, null, $windowSeconds);
        }

        return new self($field, $operator, $value, $windowSeconds);
    }

    /**
     * ¿El payload del evento satisface la condición? PHP puro; no mira la ventana temporal (ver nota de clase).
     *
     * @param array<string, mixed> $payload
     */
    public function matches(array $payload): bool
    {
        if ($this->operator === RuleOperator::Always) {
            return true;
        }

        [$found, $raw] = $this->resolve($payload);

        return match ($this->operator) {
            RuleOperator::Exists => $found,
            RuleOperator::NotExists => !$found,
            RuleOperator::Equals => $found && $this->looseEquals($raw),
            RuleOperator::NotEquals => !$found || !$this->looseEquals($raw),
            RuleOperator::GreaterThan => ($cmp = $this->compareNumeric($found, $raw)) !== null && $cmp > 0,
            RuleOperator::GreaterThanOrEqual => ($cmp = $this->compareNumeric($found, $raw)) !== null && $cmp >= 0,
            RuleOperator::LessThan => ($cmp = $this->compareNumeric($found, $raw)) !== null && $cmp < 0,
            // `Always` ya retornó arriba; aquí el operador nunca puede serlo, así que no lleva arm.
            RuleOperator::LessThanOrEqual => ($cmp = $this->compareNumeric($found, $raw)) !== null && $cmp <= 0,
        };
    }

    /**
     * @return array{field: string|null, operator: string, value: string|null, window_seconds: int|null}
     */
    public function toArray(): array
    {
        return [
            'field' => $this->field,
            'operator' => $this->operator->value,
            'value' => $this->value,
            'window_seconds' => $this->windowSeconds,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $operator = RuleOperator::fromLoose(is_string($data['operator'] ?? null) ? $data['operator'] : 'always');
        $field = is_string($data['field'] ?? null) ? $data['field'] : null;
        $value = is_scalar($data['value'] ?? null) ? (string) $data['value'] : null;
        $window = is_numeric($data['window_seconds'] ?? null) ? (int) $data['window_seconds'] : null;

        if ($operator === RuleOperator::Always) {
            return self::always();
        }

        return self::of($field, $operator, $value, $window);
    }

    /**
     * Resuelve la ruta con puntos del campo dentro del payload.
     *
     * @param  array<string, mixed>     $payload
     * @return array{0: bool, 1: mixed}
     */
    private function resolve(array $payload): array
    {
        if ($this->field === null) {
            return [false, null];
        }

        $cursor = $payload;
        foreach (explode('.', $this->field) as $segment) {
            if (!is_array($cursor) || !array_key_exists($segment, $cursor)) {
                return [false, null];
            }
            $cursor = $cursor[$segment];
        }

        return [true, $cursor];
    }

    /**
     * Igualdad tolerante: numérica si ambos lados lo son, si no, texto ignorando la caja.
     */
    private function looseEquals(mixed $raw): bool
    {
        if ($this->value === null) {
            return $raw === null;
        }
        if (is_bool($raw)) {
            return strcasecmp($raw ? 'true' : 'false', $this->value) === 0;
        }
        if (!is_scalar($raw)) {
            return false;
        }

        $rawStr = (string) $raw;
        if (is_numeric($rawStr) && is_numeric($this->value)) {
            return (float) $rawStr === (float) $this->value;
        }

        return strcasecmp($rawStr, $this->value) === 0;
    }

    /**
     * Comparación numérica (spaceship) del valor del payload contra el valor declarado; null si alguno
     * no está presente o no es numérico (en cuyo caso un umbral no puede matchear).
     */
    private function compareNumeric(bool $found, mixed $raw): ?int
    {
        if (!$found || $this->value === null || !is_numeric($this->value) || !is_scalar($raw)) {
            return null;
        }

        $rawStr = (string) $raw;
        if (!is_numeric($rawStr)) {
            return null;
        }

        return (float) $rawStr <=> (float) $this->value;
    }

    private static function trimToNull(?string $value): ?string
    {
        return $value !== null ? (trim($value) ?: null) : null;
    }
}
