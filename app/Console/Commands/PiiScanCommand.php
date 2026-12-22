<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Yaml\Yaml;
use Throwable;

/**
 * Barrido ESTÁTICO de fugas de PII en las respuestas públicas (J1 del Track J).
 *
 * Lee `openapi/v1.yaml` (NUNCA lo modifica) y, para los schemas públicos/anónimos declarados en
 * config('security.pii_scan.public_schemas') —el seguimiento público, que abre cualquiera con el enlace y
 * sin autenticarse—, verifica que cada propiedad esté en la ALLOWLIST del schema. El enfoque es robusto y
 * pensado para CI (sin falsos positivos ruidosos):
 *
 *   - Propiedad en la allowlist           → OK (decisión explícita de que es segura).
 *   - Propiedad NUEVA (fuera de allowlist) que su nombre parece PII (patrones `pii_patterns`) → ALARMA
 *     (exit != 0, bloquea CI): es una fuga potencial de email/teléfono/nombre/dirección/documento o de la
 *     lat/lng exacta del cliente.
 *   - Propiedad NUEVA que NO parece PII    → aviso informativo (exit 0): recuerda actualizar la allowlist,
 *     pero no rompe el pipeline por un campo inocuo.
 *
 * Determinista y sin red: solo parsea YAML en disco. Si el contrato no existe, no parsea, o falta un schema
 * público declarado, el barrido FALLA (exit != 0): no se puede garantizar la auditoría y CI debe enterarse.
 *
 * Snippet de step de CI (job `lint` de .github/workflows/ci.yml) en el reporte del agente.
 */
final class PiiScanCommand extends Command
{
    protected $signature = 'logistics:security:pii-scan
        {--json : Emite el resultado como una línea JSON en vez de texto legible}';

    protected $description = 'Barre openapi/v1.yaml buscando fugas de PII en los schemas públicos; sale !=0 si encuentra alguna';

    public function handle(): int
    {
        /** @var array{openapi_path?: string, public_schemas?: list<string>, allowlist?: array<string, list<string>>, pii_patterns?: list<string>} $config */
        $config = (array) config('security.pii_scan', []);

        $path = (string) ($config['openapi_path'] ?? '');
        $publicSchemas = array_values(array_filter((array) ($config['public_schemas'] ?? []), 'is_string'));
        /** @var array<string, list<string>> $allowlist */
        $allowlist = (array) ($config['allowlist'] ?? []);
        $piiPatterns = array_values(array_filter((array) ($config['pii_patterns'] ?? []), 'is_string'));

        if ($path === '' || ! is_file($path)) {
            return $this->failPrecondition(sprintf('No se encontró el contrato OpenAPI en "%s".', $path));
        }

        $schemas = $this->loadSchemas($path);
        if ($schemas === null) {
            return $this->failPrecondition(sprintf('No se pudo parsear el contrato OpenAPI "%s".', $path));
        }

        /** @var list<array{schema: string, property: string}> $violations */
        $violations = [];
        /** @var list<array{schema: string, property: string}> $notices */
        $notices = [];
        /** @var list<string> $missing */
        $missing = [];
        $scanned = 0;

        foreach ($publicSchemas as $schemaName) {
            if (! array_key_exists($schemaName, $schemas) || ! is_array($schemas[$schemaName])) {
                $missing[] = $schemaName;

                continue;
            }

            $scanned++;
            $allowed = array_values(array_filter((array) ($allowlist[$schemaName] ?? []), 'is_string'));

            foreach ($this->propertiesOf($schemas[$schemaName]) as $property) {
                if (in_array($property, $allowed, true)) {
                    continue;
                }

                if ($this->looksLikePii($property, $piiPatterns)) {
                    $violations[] = ['schema' => $schemaName, 'property' => $property];
                } else {
                    $notices[] = ['schema' => $schemaName, 'property' => $property];
                }
            }
        }

        return $this->report($scanned, $violations, $notices, $missing);
    }

    /**
     * Parsea el contrato y devuelve `components.schemas` como array; null si no se puede parsear.
     *
     * @return array<string, mixed>|null
     */
    private function loadSchemas(string $path): ?array
    {
        try {
            $parsed = Yaml::parseFile($path);
        } catch (Throwable) {
            return null;
        }

        if (! is_array($parsed)) {
            return null;
        }

        $components = $parsed['components'] ?? null;
        $schemas = is_array($components) ? ($components['schemas'] ?? null) : null;

        if (! is_array($schemas)) {
            return null;
        }

        /** @var array<string, mixed> $schemas */
        return $schemas;
    }

    /**
     * Nombres de las propiedades de un schema, incluidas las que aporta cada rama de `allOf` (composición).
     * No recurre dentro de propiedades anidadas: la auditoría es de la superficie directa del schema público.
     *
     * @param array<string, mixed> $schema
     *
     * @return list<string>
     */
    private function propertiesOf(array $schema): array
    {
        $names = [];

        $properties = $schema['properties'] ?? null;
        if (is_array($properties)) {
            foreach (array_keys($properties) as $name) {
                $names[] = (string) $name;
            }
        }

        $allOf = $schema['allOf'] ?? null;
        if (is_array($allOf)) {
            foreach ($allOf as $branch) {
                if (is_array($branch)) {
                    foreach ($this->propertiesOf($branch) as $name) {
                        $names[] = $name;
                    }
                }
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * ¿El nombre de la propiedad coincide con algún patrón de PII? (regex, sin distinguir mayúsculas).
     *
     * @param list<string> $patterns
     */
    private function looksLikePii(string $property, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (@preg_match('/'.$pattern.'/i', $property) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Imprime el resultado (texto o JSON) y devuelve el código de salida.
     *
     * @param list<array{schema: string, property: string}> $violations
     * @param list<array{schema: string, property: string}> $notices
     * @param list<string>                                  $missing
     */
    private function report(int $scanned, array $violations, array $notices, array $missing): int
    {
        $ok = $violations === [] && $missing === [];

        if ((bool) $this->option('json')) {
            $this->line((string) json_encode([
                'scanned_schemas' => $scanned,
                'violations' => $violations,
                'notices' => $notices,
                'missing_schemas' => $missing,
                'ok' => $ok,
            ], JSON_THROW_ON_ERROR));

            return $ok ? self::SUCCESS : self::FAILURE;
        }

        foreach ($missing as $schemaName) {
            $this->error(sprintf('Schema público "%s" no está en el contrato: no se puede auditar (¿renombrado?).', $schemaName));
        }

        foreach ($violations as $violation) {
            $this->error(sprintf(
                'Posible PII en %s.%s: propiedad fuera de la allowlist con nombre que parece PII.',
                $violation['schema'],
                $violation['property'],
            ));
        }

        foreach ($notices as $notice) {
            $this->warn(sprintf(
                'Propiedad nueva en %s.%s fuera de la allowlist (no parece PII); revisá si corresponde allowlistearla.',
                $notice['schema'],
                $notice['property'],
            ));
        }

        if ($ok) {
            $this->info(sprintf('PII scan OK: %d schema(s) público(s) auditado(s), sin fugas.', $scanned));

            return self::SUCCESS;
        }

        return self::FAILURE;
    }

    /**
     * Error de precondición (no se pudo auditar): lo reporta y devuelve el código de fallo.
     */
    private function failPrecondition(string $message): int
    {
        if ((bool) $this->option('json')) {
            $this->line((string) json_encode(['error' => $message, 'ok' => false], JSON_THROW_ON_ERROR));

            return self::FAILURE;
        }

        $this->error($message);

        return self::FAILURE;
    }
}
