<?php

declare(strict_types=1);

use App\Http\Support\ApiPagination;
use Illuminate\Http\Request;

/**
 * Paginación estándar, opcional y aditiva de la API: modo cursor, modo página y sin paginar. Vive en HTTP.
 */
function apReq(array $query): Request
{
    return Request::create('/x', 'GET', $query);
}

it('detecta si la petición pide paginar', function (): void {
    expect(ApiPagination::requested(apReq([])))->toBeFalse()
        ->and(ApiPagination::requested(apReq(['page' => 2])))->toBeTrue()
        ->and(ApiPagination::requested(apReq(['per_page' => 10])))->toBeTrue()
        ->and(ApiPagination::requested(apReq(['cursor' => 'x'])))->toBeTrue();
});

it('acota per_page a [1,200] y usa el default', function (): void {
    expect(ApiPagination::limit(apReq([])))->toBe(50)
        ->and(ApiPagination::limit(apReq(['per_page' => 5])))->toBe(5)
        ->and(ApiPagination::limit(apReq(['per_page' => 9999])))->toBe(200)
        ->and(ApiPagination::limit(apReq(['per_page' => 0])))->toBe(1)
        ->and(ApiPagination::limit(apReq(['per_page' => 'abc'])))->toBe(50);
});

it('calcula el offset por página y por cursor', function (): void {
    expect(ApiPagination::offset(apReq(['page' => 3, 'per_page' => 10])))->toBe(20)
        ->and(ApiPagination::offset(apReq(['page' => 1])))->toBe(0)
        ->and(ApiPagination::offset(apReq(['cursor' => base64_encode('offset:40')])))->toBe(40);
});

it('decodifica cursores inválidos como offset 0', function (): void {
    expect(ApiPagination::offset(apReq(['cursor' => ''])))->toBe(0)
        ->and(ApiPagination::offset(apReq(['cursor' => '!!!no-base64!!!'])))->toBe(0)
        ->and(ApiPagination::offset(apReq(['cursor' => base64_encode('otro:40')])))->toBe(0)
        ->and(ApiPagination::offset(apReq(['cursor' => base64_encode('offset:xx')])))->toBe(0);
});

it('paginate en modo página devuelve data + meta con navegación', function (): void {
    $items = array_map(static fn (int $i): array => ['n' => $i], range(1, 25));

    $out = ApiPagination::paginate($items, apReq(['page' => 2, 'per_page' => 10]));

    expect($out['data'])->toHaveCount(10)
        ->and($out['meta']['page'])->toBe(2)
        ->and($out['meta']['total'])->toBe(25)
        ->and($out['meta']['total_pages'])->toBe(3)
        ->and($out['meta']['next_page'])->toBe(3)
        ->and($out['meta']['prev_page'])->toBe(1);
});

it('paginate en modo cursor devuelve has_more y next_cursor', function (): void {
    $items = array_map(static fn (int $i): array => ['n' => $i], range(1, 25));

    $out = ApiPagination::paginate($items, apReq(['cursor' => base64_encode('offset:0'), 'per_page' => 10]));

    expect($out['data'])->toHaveCount(10)
        ->and($out['meta']['has_more'])->toBeTrue()
        ->and($out['meta']['next_cursor'])->toBeString();

    // Última página: sin next_cursor.
    $last = ApiPagination::paginate($items, apReq(['cursor' => base64_encode('offset:20'), 'per_page' => 10]));
    expect($last['meta']['has_more'])->toBeFalse()
        ->and($last['meta']['next_cursor'])->toBeNull();
});

it('envelope arma data + meta desde una página ya recortada (página y cursor)', function (): void {
    $page = [['n' => 11], ['n' => 12]];

    $byPage = ApiPagination::envelope($page, 25, apReq(['page' => 2, 'per_page' => 2]));
    expect($byPage['meta']['total'])->toBe(25)
        ->and($byPage['meta']['total_pages'])->toBe(13)
        ->and($byPage['data'])->toHaveCount(2);

    $byCursor = ApiPagination::envelope($page, 25, apReq(['cursor' => base64_encode('offset:10'), 'per_page' => 2]));
    expect($byCursor['meta']['has_more'])->toBeTrue()
        ->and($byCursor['meta']['next_cursor'])->toBeString();

    // Total 0 → total_pages 1.
    $empty = ApiPagination::envelope([], 0, apReq(['page' => 1]));
    expect($empty['meta']['total_pages'])->toBe(1);
});
