<?php

declare(strict_types=1);

namespace App\Console\Commands\Make;

/**
 * Genera el par de ESCRITURA de CQRS de un bounded context: Command + CommandHandler, con el layout real
 * del repo (`src/Application/Command/<Name>/`).
 *
 * Idempotente: no pisa un archivo existente. No registra el par mensaje→handler (toca un archivo
 * compartido del contexto): imprime el snippet para pegar en el ServiceProvider.
 */
final class MakeCommandCommand extends AbstractGeneratorCommand
{
    protected $signature = 'logistics:make:command
        {context : Bounded context, p. ej. inventory}
        {name : Nombre de la intención en StudlyCase, p. ej. ReserveStock}';

    protected $description = 'Genera un Command + CommandHandler con el layout DDD/CQRS del repo';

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
        $commandDir = $package['dir'].'/src/Application/Command/'.$name;

        $created = 0;
        $created += (int) $this->writeGenerated($commandDir.'/'.$name.'.php', $this->renderStub('command.stub', $replacements));
        $created += (int) $this->writeGenerated($commandDir.'/'.$name.'Handler.php', $this->renderStub('command.handler.stub', $replacements));

        $this->newLine();
        $this->info("{$created} archivo(s) nuevo(s). Registrá el par en el HandlerRegistry (boot() del ServiceProvider del contexto):");
        $this->line("    {$package['namespace']}\\Application\\Command\\{$name}\\{$name}::class => {$package['namespace']}\\Application\\Command\\{$name}\\{$name}Handler::class,");

        return self::SUCCESS;
    }
}
