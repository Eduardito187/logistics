<?php

declare(strict_types=1);

namespace Logistics\Service\Application\ReadModel;

/**
 * Referencia a una foto de orden de servicio ya persistida.
 *
 * Forma plana que la subida devuelve a la app: `url` es la referencia que luego viaja en
 * `resolve.photo_urls` (si el disco no expone URL pública, cae al `path`, para que la app siempre reciba
 * una cadena usable); `path` es la referencia durable relativa al disco.
 */
final readonly class StoredServicePhoto
{
    public function __construct(
        public string $disk,
        public string $path,
        public ?string $url,
    ) {}

    /**
     * URL que la app guarda como `photo_url` del servicio: la pública del disco si existe, o el path durable.
     */
    public function reference(): string
    {
        return $this->url ?? $this->path;
    }

    /**
     * @return array{url: string, path: string, disk: string}
     */
    public function toArray(): array
    {
        return [
            'url' => $this->reference(),
            'path' => $this->path,
            'disk' => $this->disk,
        ];
    }
}
