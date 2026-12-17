<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Http\Middleware\EnsureStoreNodeScope;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

// Acota a un usuario del rol Tienda a operar SOLO sobre su nodo asignado (autorización server-side). El
// resto de los roles pasa sin restricción. Se ejercita invocando handle() con un request armado a mano y
// un "next" que devuelve 200, recorriendo cada rama: no-tienda, tienda sin nodo, nodo coincide/no coincide
// y las dos fuentes del id objetivo (body/route).

/**
 * next que marca que la cadena continuó (200).
 */
function storeScopePassThrough(): callable
{
    return static fn (Request $request): Response => new Response('ok', 200);
}

/**
 * Corre el middleware con el request, el origen y el usuario dados.
 */
function runStoreNodeScope(Request $request, string $source, ?User $user): Response
{
    if ($user !== null) {
        $request->setUserResolver(fn (): User => $user);
    }

    return (new EnsureStoreNodeScope)->handle($request, storeScopePassThrough(), $source);
}

it('deja pasar cuando no hay usuario autenticado', function (): void {
    $response = runStoreNodeScope(Request::create('/x', 'POST'), 'body.node_id', null);

    expect($response->getStatusCode())->toBe(200);
});

it('deja pasar a un rol que no es Tienda sin importar el nodo', function (): void {
    $chofer = User::factory()->create(['node_id' => null]);
    $chofer->assignRole(Role::Chofer);

    $response = runStoreNodeScope(Request::create('/x', 'POST'), 'body.node_id', $chofer);

    expect($response->getStatusCode())->toBe(200);
});

it('rechaza a un usuario Tienda sin nodo asignado (403)', function (): void {
    $tienda = User::factory()->create(['node_id' => null]);
    $tienda->assignRole(Role::Tienda);

    $request = Request::create('/x', 'POST', ['node_id' => 'NODE-1']);
    $response = runStoreNodeScope($request, 'body.node_id', $tienda);

    expect($response->getStatusCode())->toBe(403);
});

it('deja pasar a un usuario Tienda cuando el nodo del body coincide con el suyo', function (): void {
    $tienda = User::factory()->create(['node_id' => 'aaaaaaaa-aaaa-7aaa-8aaa-aaaaaaaaaaaa']);
    $tienda->assignRole(Role::Tienda);

    $request = Request::create('/x', 'POST', ['destination_node_id' => 'aaaaaaaa-aaaa-7aaa-8aaa-aaaaaaaaaaaa']);
    $response = runStoreNodeScope($request, 'body.destination_node_id', $tienda);

    expect($response->getStatusCode())->toBe(200);
});

it('rechaza a un usuario Tienda cuando el nodo del body no es el suyo (403)', function (): void {
    $tienda = User::factory()->create(['node_id' => 'aaaaaaaa-aaaa-7aaa-8aaa-aaaaaaaaaaaa']);
    $tienda->assignRole(Role::Tienda);

    $request = Request::create('/x', 'POST', ['node_id' => 'bbbbbbbb-bbbb-7bbb-8bbb-bbbbbbbbbbbb']);
    $response = runStoreNodeScope($request, 'body.node_id', $tienda);

    expect($response->getStatusCode())->toBe(403);
});

it('rechaza a un usuario Tienda cuando el nodo objetivo falta en el body (403)', function (): void {
    $tienda = User::factory()->create(['node_id' => 'aaaaaaaa-aaaa-7aaa-8aaa-aaaaaaaaaaaa']);
    $tienda->assignRole(Role::Tienda);

    $response = runStoreNodeScope(Request::create('/x', 'POST'), 'body.node_id', $tienda);

    expect($response->getStatusCode())->toBe(403);
});

it('resuelve el nodo objetivo desde un parámetro de la ruta y deja pasar si coincide', function (): void {
    $tienda = User::factory()->create(['node_id' => '77777777-7777-7777-8777-777777777777']);
    $tienda->assignRole(Role::Tienda);

    $request = Request::create('/x/77777777-7777-7777-8777-777777777777', 'POST');
    $route = new Route(['POST'], '/x/{nodeId}', []);
    $route->bind($request);
    $route->setParameter('nodeId', '77777777-7777-7777-8777-777777777777');
    $request->setRouteResolver(fn (): Route => $route);

    $response = runStoreNodeScope($request, 'route.nodeId', $tienda);

    expect($response->getStatusCode())->toBe(200);
});

it('rechaza cuando el origen declarado es desconocido (403)', function (): void {
    $tienda = User::factory()->create(['node_id' => 'aaaaaaaa-aaaa-7aaa-8aaa-aaaaaaaaaaaa']);
    $tienda->assignRole(Role::Tienda);

    // Un origen que no es "body." ni "route." resuelve a null → acceso denegado.
    $response = runStoreNodeScope(Request::create('/x', 'POST'), 'header.node_id', $tienda);

    expect($response->getStatusCode())->toBe(403);
});
