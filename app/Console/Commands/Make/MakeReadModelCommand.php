<?php

declare(strict_types=1);

namespace App\Console\Commands\Make;

/**
 * Genera un ReadModel (`src/Application/ReadModel/<Name>View.php`) y, con `--reader`, su lector
 * Eloquent/SQL (`src/Infrastructure/Persistence/Eloquent/ReadStore/<Name>Reader.php`).
 *
 * Idempotente: no pisa un archivo existente.
 */
final class MakeReadModelCommand extends AbstractGeneratorCommand
{
    protected $signature = 'logistics:make:readmodel
        {context : Bounded context, p. ej. inventory}
        {name : Nombre del read model (sin el sufijo View), p. ej. StockOnHand}
        {--reader : Generar además un lector Eloquent/SQL para el read model}
        {--table= : Tabla del lector (default: snake del nombre)}';

    protected $description = 'Genera un ReadModel (y opcionalmente su lector Eloquent/SQL) con el layout del repo';

    public function handle(): int
    {
        $context = (string) $this->argument('context');
        $name = $this->studly((string) $this->argument('name'));

        $package = $this->resolvePackage($context);
        if ($package === null) {
            $this->error("No se encontró el package del contexto '{$context}' (un composer.json con PSR-4 de dos segmentos → 'src/').");

            return self::FAILURE;
        }

        $table = (string) ($this->option('table') ?: $this->snake($name));
        $replacements = ['rootNamespace' => $package['namespace'], 'name' => $name, 'table' => $table];

        $created = 0;
        $created += (int) $this->writeGenerated($package['dir'].'/src/Application/ReadModel/'.$name.'View.php', $this->renderStub('readmodel.stub', $replacements));

        if ($this->option('reader') === true) {
            $readerPath = $package['dir'].'/src/Infrastructure/Persistence/Eloquent/ReadStore/'.$name.'Reader.php';
            $created += (int) $this->writeGenerated($readerPath, $this->renderStub('readmodel.reader.stub', $replacements));
        }

        $this->newLine();
        $this->info("{$created} archivo(s) nuevo(s).");

        return self::SUCCESS;
    }

    /**
     * Pasa un nombre StudlyCase a snake_case (para la tabla por defecto del lector).
     */
    private function snake(string $value): string
    {
        $snake = preg_replace('/(?<!^)[A-Z]/', '_$0', $value);

        return strtolower($snake ?? $value);
    }
}
