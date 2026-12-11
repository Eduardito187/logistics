<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\ValueObject;

use Logistics\Customs\Domain\Exception\CustomsException;

/**
 * Número de Declaración Única de Importación (DUI/DIM, I-003/I-027), modelado como VALOR de primera clase
 * y no como un string suelto dentro de un documento genérico.
 *
 * FORMATO (Bolivia, SIDUNEA World) — DECISIÓN DE NEGOCIO a confirmar con el dueño: la DUI se identifica por
 *   [año de 4 dígitos] [código de aduana de 2 a 4 dígitos] [letra de régimen/tipo] [correlativo de 1 a 8 dígitos]
 * p. ej. `2026 731 C 12345`. Se acepta con separadores espacio/guion/barra (o sin ellos) y se NORMALIZA a la
 * forma canónica `AAAA-OOO-L-NNNNNNNN`. El validador es estructural (no de negocio): comprueba la forma, no que
 * la aduana exista. Si el dueño usa otro layout, ajustar el patrón aquí (único punto de verdad del formato).
 *
 * Value object inmutable y PURO (sin Laravel).
 */
final readonly class DuiNumber
{
    /** Patrón estructural del número de DUI boliviano. Separadores opcionales entre grupos. */
    private const PATTERN = '/^(?<year>\d{4})[\s\-\/]?(?<office>\d{2,4})[\s\-\/]?(?<kind>[A-Z])[\s\-\/]?(?<sequence>\d{1,8})$/';

    private function __construct(
        public string $value,
        public int $year,
        public string $customsOfficeCode,
        public string $kind,
        public string $sequence,
    ) {}

    public static function of(string $raw): self
    {
        $normalized = strtoupper(trim($raw));
        if ($normalized === '') {
            throw CustomsException::because('El número de DUI no puede estar vacío.');
        }

        if (preg_match(self::PATTERN, $normalized, $m) !== 1) {
            throw CustomsException::because(
                "El número de DUI «{$raw}» no respeta el formato esperado (AAAA OOO L NNNN).",
            );
        }

        $year = (int) $m['year'];
        if ($year < 2000 || $year > 2099) {
            throw CustomsException::because("El año «{$m['year']}» del número de DUI está fuera de rango.");
        }

        $canonical = sprintf('%04d-%s-%s-%s', $year, $m['office'], $m['kind'], $m['sequence']);

        return new self($canonical, $year, $m['office'], $m['kind'], $m['sequence']);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
