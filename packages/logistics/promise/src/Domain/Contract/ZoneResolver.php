<?php

declare(strict_types=1);

namespace Logistics\Promise\Domain\Contract;

/**
 * Puerto hacia el contexto de cobertura: resuelve a qué ZONA de cobertura pertenece una coordenada.
 *
 * La zona es el eje ALTERNATIVO al municipio por el que capacity puede gestionar cupos de despacho
 * (F7-zonas). El canal del cliente entrega una dirección/coordenada; promise la traduce a la zona para
 * ofrecer y reservar sobre el calendario de zona cuando esa zona tiene cupos.
 *
 * El dominio define QUÉ necesita (punto → id de zona); CÓMO se resuelve —con la consulta pública
 * `ResolveZoneForPoint` de `logistics/coverage` y PostGIS— lo decide Infrastructure. Así promise no importa
 * ese package: lo conoce solo por este contrato y por primitivos (lat/lng como float, zona como string).
 *
 * Es tolerante por contrato: si el punto no cae en ninguna zona, devuelve null (zona desconocida), sin
 * lanzar.
 */
interface ZoneResolver
{
    public function resolve(float $latitude, float $longitude): ?string;
}
