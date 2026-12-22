<?php

declare(strict_types=1);

namespace App\Console\Commands\Make;

/**
 * Genera el trío de LECTURA de CQRS de un bounded context: Query + QueryHandler + ReadModel, con el
 * layout real del repo (`src/Application/Query/<Name>/` y `src/Application/ReadModel/<Name>View.php`).
 *
 * Idempotente: no pisa un archivo existente. No registra el par mensaje→handler (toca un archivo
 * compartido del contexto): imprime el snippet para pegar en el ServiceProvider.
 */
final class MakeQueryCommand extends AbstractGeneratorCommand
{
    protected $signature = 'logistics:make:query
        {context : Bounded context, p. ej. inventory}
        {name : Nombre de la consulta en StudlyCase, p. ej. GetStockOnHand}';

    protected $description = 'Genera una Query + QueryHandler + ReadModel con el layout DDD/CQRS del repo';

    public function handle(): int
    {
        $context = (string) $this->argument('context');
        $name = $this->studly((string) $this->argument('name'));

        $package = $this->resolvePackage($context);
        if ($package === null) {
            $this->error("No se encontró el package del contexto '{$context}' (un composer.json con PSR-4 de dos segmentos → 'src/').");

            return self::FAILURE;
        }

        $replacements = ['rootNamespace' => $package['namespace'], 'name' => $name];
        $queryDir = $package['dir'].'/src/Application/Query/'.$name;

        $created = 0;
        $created += (int) $this->writeGenerated($queryDir.'/'.$name.'.php', $this->renderStub('query.stub', $replacements));
        $created += (int) $this->writeGenerated($queryDir.'/'.$name.'Handler.php', $this->renderStub('query.handler.stub', $replacements));
        $created += (int) $this->writeGenerated($package['dir'].'/src/Application/ReadModel/'.$name.'View.php', $this->renderStub('readmodel.stub', $replacements));

        $this->newLine();
        $this->info("{$created} archivo(s) nuevo(s). Registrá el par en el HandlerRegistry (boot() del ServiceProvider del contexto):");
        $this->line("    {$package['namespace']}\\Application\\Query\\{$name}\\{$name}::class => {$package['namespace']}\\Application\\Query\\{$name}\\{$name}Handler::class,");

        return self::SUCCESS;
    }
}
