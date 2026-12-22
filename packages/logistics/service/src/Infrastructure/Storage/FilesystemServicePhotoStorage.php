<?php

declare(strict_types=1);

namespace Logistics\Service\Infrastructure\Storage;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Logistics\Service\Application\Contract\ServicePhotoStorage;
use Logistics\Service\Application\ReadModel\StoredServicePhoto;
use Logistics\Service\Domain\Exception\ServiceException;
use Throwable;

/**
 * Adapter de almacenamiento de fotos de órdenes de servicio sobre un disco de Laravel.
 *
 * Guarda la foto bajo `service-orders/<orden>/` y reintenta ante fallos transitorios (la red del terreno es
 * inestable). Devuelve la referencia durable (disco + path) y la URL pública si el disco la expone. El disco
 * es configurable (`logistics-service.photo_disk`); por defecto `public`, que siempre existe y da URL viewable
 * en cualquier entorno (funciona en un docker nuevo, sin depender del .env).
 *
 * @see ServicePhotoStorage
 */
final readonly class FilesystemServicePhotoStorage implements ServicePhotoStorage
{
    /**
     * @param string $disk        nombre del disco de Laravel donde viven las fotos de servicio
     * @param int    $maxAttempts intentos de subida antes de rendirse (>= 1)
     */
    public function __construct(
        private string $disk,
        private int $maxAttempts,
    ) {}

    public function store(string $serviceOrderId, UploadedFile $file, ?string $idempotencyKey = null): StoredServicePhoto
    {
        $order = trim($serviceOrderId);
        if ($order === '') {
            throw ServiceException::because('la foto de servicio requiere el id de la orden');
        }

        $directory = 'service-orders/'.$order;

        // Subida idempotente (reintento offline de la app): el nombre del archivo se DERIVA de la clave, así
        // la misma clave siempre apunta al mismo path y nunca se duplica la foto. Sin clave, nombre aleatorio.
        $key = $idempotencyKey !== null ? trim($idempotencyKey) : '';
        if ($key !== '') {
            $name = self::deterministicName($order, $key, $file);
            $existingPath = $directory.'/'.$name;
            if ($this->existsOn($existingPath)) {
                return new StoredServicePhoto($this->disk, $existingPath, $this->publicUrl($existingPath));
            }

            $path = $this->storeWithRetry($file, $directory, $name);
        } else {
            $path = $this->storeWithRetry($file, $directory, null);
        }

        if ($path === false || $path === '') {
            throw ServiceException::because('no se pudo guardar la foto de servicio en el almacenamiento');
        }

        return new StoredServicePhoto($this->disk, $path, $this->publicUrl($path));
    }

    /**
     * Sube la foto reintentando ante excepción o resultado falso. Devuelve el path, o false si todos los
     * intentos fallaron por resultado falso; una excepción en el último intento se reempaqueta como
     * ServiceException para no filtrar detalles del driver a la Presentation.
     */
    private function storeWithRetry(UploadedFile $file, string $directory, ?string $name): string | false
    {
        $attempts = max(1, $this->maxAttempts);
        $lastError = null;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                $path = $name !== null
                    ? $file->storeAs($directory, $name, ['disk' => $this->disk])
                    : $file->store($directory, ['disk' => $this->disk]);
                if ($path !== false && $path !== '') {
                    return $path;
                }
            } catch (Throwable $error) {
                $lastError = $error;
            }
        }

        if ($lastError !== null) {
            throw ServiceException::because(
                'no se pudo guardar la foto de servicio tras '.$attempts.' intento(s): '.$lastError->getMessage(),
            );
        }

        return false;
    }

    /**
     * Nombre estable del archivo para una subida con clave de idempotencia: hash de (orden, clave) + extensión
     * según el contenido de la foto. No expone la clave (es un hash) y no colisiona entre órdenes distintas.
     */
    private static function deterministicName(string $serviceOrderId, string $key, UploadedFile $file): string
    {
        $extension = strtolower($file->extension() ?? '');
        if ($extension === '' || preg_match('/^[a-z0-9]{1,8}$/', $extension) !== 1) {
            $extension = 'jpg';
        }

        return substr(hash('sha256', $serviceOrderId.'|'.$key), 0, 40).'.'.$extension;
    }

    /**
     * ¿Ya existe el archivo en el disco? Ante un error del driver responde false (se intentará subir).
     */
    private function existsOn(string $path): bool
    {
        try {
            return Storage::disk($this->disk)->exists($path);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * URL pública del archivo si el disco la expone; null si no (discos privados). Nunca propaga el error:
     * la referencia válida es el path, no la URL.
     */
    private function publicUrl(string $path): ?string
    {
        try {
            return Storage::disk($this->disk)->url($path);
        } catch (Throwable) {
            return null;
        }
    }
}
