<?php

declare(strict_types=1);

namespace Logistics\Tracking\Application\Query\GetPublicTrackingByReference;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Tracking\Application\Contract\PublicTrackingLocator;
use Logistics\Tracking\Application\Contract\PublicTrackingReader;
use Logistics\Tracking\Application\ReadModel\PublicTrackingSnapshot;
use Logistics\Tracking\Domain\Exception\TrackingException;

/**
 * Devuelve la foto del enlace público para una referencia de pedido. Nunca devuelve null: una referencia
 * que no resuelve a ningún seguimiento (o que resuelve a un token ya inexistente) es una foto `not_found`,
 * igual que un token desconocido (Presentation responde el 404 genérico, sin revelar si la referencia
 * existe).
 *
 * Dos pasos, ambos cacheados para que el polling del iframe no pegue a la base:
 *   1. referencia → token, por el {@see PublicTrackingLocator} (consulta indexada, con su propio caché).
 *   2. token → foto, por el {@see PublicTrackingReader}, que es el mismo lector cacheado de la página por
 *      token. Así la foto se comparte entre la página por token y el iframe por referencia.
 *
 * @implements QueryHandler<GetPublicTrackingByReference, PublicTrackingSnapshot>
 */
final class GetPublicTrackingByReferenceHandler implements QueryHandler
{
    public function __construct(
        private readonly PublicTrackingLocator $locator,
        private readonly PublicTrackingReader $reader,
    ) {}

    public function handle(Query $query): PublicTrackingSnapshot
    {
        if (!$query instanceof GetPublicTrackingByReference) {
            throw TrackingException::because('GetPublicTrackingByReferenceHandler solo maneja GetPublicTrackingByReference');
        }

        $token = $this->locator->tokenForReference($query->reference);
        if ($token === null) {
            return PublicTrackingSnapshot::notFound();
        }

        return $this->reader->read($token);
    }
}
