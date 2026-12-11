<?php

declare(strict_types=1);

use Logistics\Warehouse\Application\Query\Scene\SceneBuilder;
use Logistics\Warehouse\Application\Query\Scene\SceneColorizer;
use Logistics\Warehouse\Application\Query\Scene\SceneGltfBuilder;
use Logistics\Warehouse\Application\Query\Scene\SceneTiler;

/**
 * El export glTF 2.0 (DX-002) serializa la escena a un documento autocontenido (geometría embebida). Reusa el
 * fixture de la escena (ver WarehouseSceneBuilderTest).
 */
function gltfOfFixture(): array
{
    $scene = (new SceneBuilder(SceneTiler::withCellSize(10.0), new SceneColorizer('occupancy')))
        ->build('n1', sceneLayout(), new DateTimeImmutable('2026-12-11T00:00:00+00:00'));

    return (new SceneGltfBuilder)->build($scene);
}

it('produce un documento glTF 2.0 válido en su estructura', function (): void {
    $gltf = gltfOfFixture();

    expect($gltf['asset']['version'])->toBe('2.0')
        ->and($gltf['scene'])->toBe(0)
        ->and($gltf['scenes'])->toHaveCount(1)
        ->and($gltf['accessors'])->toHaveCount(2)
        ->and($gltf['bufferViews'])->toHaveCount(2)
        ->and($gltf['buffers'])->toHaveCount(1)
        ->and($gltf['buffers'][0]['uri'])->toStartWith('data:application/octet-stream;base64,');
});

it('usa un nodo por bin más la raíz, y un material por bucket', function (): void {
    $gltf = gltfOfFixture();

    // 2 bins colocados + 1 nodo raíz.
    expect($gltf['nodes'])->toHaveCount(3)
        // buckets distintos en el fixture: 4 (ocupación 50%) y 6 (lleno sin medir) → 2 materiales/meshes.
        ->and($gltf['materials'])->toHaveCount(2)
        ->and($gltf['meshes'])->toHaveCount(2)
        ->and($gltf['nodes'][2]['children'])->toBe([0, 1]);
});

it('mapea posición/tamaño del almacén (z-arriba) a glTF (y-arriba)', function (): void {
    $node = gltfOfFixture()['nodes'][0];

    // (x,y,z)=(1,2,0) → translation (x,z,y)=(1,0,2); (w,d,h)=(1,1,2) → scale (w,h,d)=(1,2,1).
    expect($node['translation'])->toBe([1.0, 0.0, 2.0])
        ->and($node['scale'])->toBe([1.0, 2.0, 1.0])
        ->and($node['name'])->toBe('loc-a');
});

it('embebe la geometría del cubo como buffer base64 decodificable (168 bytes)', function (): void {
    $gltf = gltfOfFixture();
    $uri = $gltf['buffers'][0]['uri'];
    $base64 = substr($uri, strlen('data:application/octet-stream;base64,'));
    $binary = base64_decode($base64, true);

    // 36 índices ushort (72 B, ya múltiplo de 4) + 8 vértices vec3 float32 (96 B) = 168 B.
    expect($binary)->not->toBeFalse()
        ->and(strlen((string) $binary))->toBe(168)
        ->and($gltf['buffers'][0]['byteLength'])->toBe(168);
});

it('reporta stats del export (nodos, materiales, truncado)', function (): void {
    $scene = (new SceneBuilder(SceneTiler::withCellSize(10.0), new SceneColorizer('occupancy')))
        ->build('n1', sceneLayout(), new DateTimeImmutable('2026-12-11T00:00:00+00:00'));

    expect((new SceneGltfBuilder)->stats($scene))->toBe(['nodes' => 2, 'materials' => 2, 'truncated' => false]);
});
