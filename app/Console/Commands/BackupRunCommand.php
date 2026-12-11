<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Database\BackupBundle;
use DateTimeImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Backup AUTOMÁTICO orquestado para el scheduler: crea un bundle, lo verifica restaurándolo en una base
 * scratch y poda los bundles viejos según la retención. Una sola línea imparable para routes/console.php.
 *
 *   docker compose exec -T app php artisan backup:run
 *   docker compose exec -T app php artisan backup:run --keep-days=30
 *
 * Un backup que nunca se restauró NO es un backup: por eso `backup:run` SIEMPRE verifica (backup:verify
 * restaura el dump en una base scratch y compara estructura + conteo de filas contra el manifest). Si la
 * creación o la verificación fallan, devuelve código !=0 (la falla del scheduler dispara la alerta) y NO
 * poda nada, para no perder histórico mientras el backup del día está en duda.
 *
 * Reutiliza backup:create / backup:verify (mecanismo oficial, DIRECTO a Postgres, nunca por PgBouncer).
 */
final class BackupRunCommand extends Command
{
    protected $signature = 'backup:run
        {--keep-days=14 : Retención: borra bundles con más de N días de antigüedad (0 = no podar)}
        {--path= : Ruta del bundle; por defecto <BACKUP_PATH>/logistics-<YYYYmmdd-HHMMSS>.tar}';

    protected $description = 'Crea un backup, lo verifica (restore en base scratch) y poda los bundles viejos según la retención.';

    public function handle(): int
    {
        $directory = $this->backupDirectory();
        $bundle = $this->stringOption('path') ?? BackupBundle::defaultPath($directory, new DateTimeImmutable);

        // 1) Crear el bundle en una ruta conocida (para verificarlo exactamente a él, sin adivinar).
        if ($this->call('backup:create', ['--path' => $bundle]) !== self::SUCCESS) {
            $this->error('backup:run ABORTADO: la creación del backup falló.');

            return self::FAILURE;
        }

        // 2) Verificar SIEMPRE: restaura el dump en una base scratch y compara contra el manifest.
        if ($this->call('backup:verify', ['bundle' => $bundle]) !== self::SUCCESS) {
            $this->error('backup:run ABORTADO: la verificación del backup falló. No se poda nada.');

            return self::FAILURE;
        }

        // 3) Solo con el backup del día creado Y verificado se poda el histórico viejo.
        $this->pruneOldBundles($directory, $bundle);

        $this->info('backup:run OK: bundle creado, verificado y retención aplicada.');

        return self::SUCCESS;
    }

    /** Directorio de bundles (config/backup.php → BACKUP_PATH), con respaldo a storage/app/backups. */
    private function backupDirectory(): string
    {
        $configured = config('backup.path');

        return is_string($configured) && $configured !== '' ? $configured : storage_path('app/backups');
    }

    /**
     * Borra los bundles `logistics-*.tar` con más de `keep-days` días, salvo el que se acaba de crear.
     * keep-days=0 desactiva la poda (se conservan todos).
     */
    private function pruneOldBundles(string $directory, string $justCreated): void
    {
        $keepDays = max(0, (int) $this->option('keep-days'));
        if ($keepDays === 0) {
            $this->line('Retención desactivada (--keep-days=0): no se poda ningún bundle.');

            return;
        }

        $matches = File::glob(rtrim($directory, '/\\').'/logistics-*.tar');
        if ($matches === false || $matches === []) {
            return;
        }

        $cutoff = time() - $keepDays * 86400;
        $justCreatedReal = realpath($justCreated);
        $removed = 0;

        foreach ($matches as $path) {
            // Nunca tocar el bundle recién creado (aunque el reloj o un --path raro lo pusieran "viejo").
            if ($justCreatedReal !== false && realpath($path) === $justCreatedReal) {
                continue;
            }

            $mtime = File::lastModified($path);
            if ($mtime < $cutoff) {
                File::delete($path);
                $removed++;
            }
        }

        $this->line(sprintf('Retención: %d bundle(s) con más de %d día(s) eliminado(s).', $removed, $keepDays));
    }

    /** Lee una opción de texto no vacía; null si viene vacía o ausente. */
    private function stringOption(string $name): ?string
    {
        $value = $this->option($name);

        return is_string($value) && trim($value) !== '' ? $value : null;
    }
}
