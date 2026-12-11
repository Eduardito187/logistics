<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseProductNames;
use Logistics\Warehouse\Presentation\Http\Support\WarehouseNodeScope;

/**
 * Base de los controllers HTTP del WMS de campo (puerta app, scanner del operario).
 *
 * La capa de Presentation solo habla con Application por los buses CQRS: nunca con Infrastructure ni con el
 * dominio directo. Aquí viven el envelope de error común (RFC 7807, formato único de la plataforma), la
 * resolución del ACTOR desde el token Sanctum (nunca del cuerpo) y la guarda de alcance por ciudad/nodo
 * (W-058), para dejar los endpoints concretos limpios.
 */
abstract class WarehouseAppController
{
    public function __construct(
        protected readonly CommandBus $commandBus,
        protected readonly QueryBus $queryBus,
    ) {}

    /**
     * Respuesta de error con el FORMATO ÚNICO de toda la API (decisión del dueño, ver memoria
     * `api-error-contract-unified`): el motivo viaja SIEMPRE tanto en `detail` como en `error.message`, con
     * un `code` estable, igual que el renderer global RFC 7807. Así el app lee cualquiera de los dos campos
     * y nunca cae al mensaje genérico.
     */
    protected function problem(string $code, string $message, int $status): JsonResponse
    {
        return new JsonResponse([
            'type' => rtrim((string) config('api.problem_type_base_uri', '/problems'), '/').'/'.$code,
            'title' => ucfirst(str_replace('_', ' ', $code)),
            'status' => $status,
            'code' => $code,
            'detail' => $message,
            'error' => ['code' => $code, 'message' => $message],
        ], $status, ['Content-Type' => 'application/problem+json']);
    }

    /**
     * Identidad del usuario que origina el escaneo (operario del scanner).
     *
     * Fuente AUTORITATIVA: el usuario autenticado, que el token Sanctum ya prueba
     * (`getAuthIdentifier()`); nunca se toma del cuerpo (ver memoria `scan-actor-from-sanctum-token`). Es
     * quien queda como `countedBy` del conteo cíclico. Null si, por algún motivo, no hay usuario resuelto.
     */
    protected function actorId(Request $request): ?string
    {
        $userId = $request->user()?->getAuthIdentifier();
        if ($userId === null) {
            return null;
        }

        $userId = trim((string) $userId);

        return $userId !== '' ? $userId : null;
    }

    /**
     * Guarda de alcance por ciudad/nodo (W-058): devuelve un 403 problem+json si el usuario del token no
     * puede operar en ese nodo, o null si puede. No inventa middleware: reusa la regla del alcance de
     * pedidos ({@see WarehouseNodeScope}). Fail-open con los mismos defaults.
     */
    protected function guardNode(Request $request, ?string $nodeId): ?JsonResponse
    {
        return $this->scopeProblem(WarehouseNodeScope::deniesNode($request->user(), $nodeId));
    }

    /**
     * Igual que {@see guardNode()} pero para endpoints con clave natural ubicación+SKU (conteo, picking):
     * el nodo se deriva de la ubicación.
     */
    protected function guardLocation(Request $request, ?string $locationId): ?JsonResponse
    {
        return $this->scopeProblem(WarehouseNodeScope::deniesLocation($request->user(), $locationId));
    }

    /**
     * Etiqueta legible «Nombre (SKU)» de un producto (regla de etiquetado: nunca solo el SKU, nunca
     * "bulto"). Reusa el resolvedor de nombres del propio package.
     */
    protected function productLabel(?string $sku): string
    {
        return WarehouseProductNames::label($sku);
    }

    /** Traduce el código de alcance ({@see WarehouseNodeScope}) a un 403 problem+json, o null si hay acceso. */
    private function scopeProblem(?string $code): ?JsonResponse
    {
        if ($code === null) {
            return null;
        }

        return $this->problem(
            $code,
            'You are not allowed to operate in this warehouse node.',
            403,
        );
    }
}
