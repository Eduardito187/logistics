<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Logistics\Execution\Application\Query\GetDeliveryEvidence\GetDeliveryEvidence;
use Logistics\Execution\Application\Query\GetDeliveryState\GetDeliveryState;
use Logistics\Execution\Application\ReadModel\DeliveryEvidenceView;
use Logistics\Execution\Application\ReadModel\DeliveryView;
use Logistics\Execution\Presentation\Http\ServeEvidenceFileController;
use Logistics\Execution\Presentation\Support\DeliveryEvidenceGallery;
use Logistics\Execution\Presentation\Support\EvidenceFileUrl;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryBus;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/**
 * Cobertura de la presentación de evidencia de entrega SIN base de datos: la URL firmada visible
 * ({@see EvidenceFileUrl}), el controlador que transmite el archivo local ({@see ServeEvidenceFileController})
 * y la galería que junta evidencia + fotos del POD ({@see DeliveryEvidenceGallery}). Se arranca el stack de
 * Laravel (facades Storage/URL y la ruta firmada del backend) pero no se toca la BD: discos falsos y un
 * QueryBus de prueba. No caza bugs: ejercita el armado de URLs, la tolerancia a discos/paths inválidos y la
 * deduplicación de la galería.
 */
uses(TestCase::class);

// ── EvidenceFileUrl: encode/decode (puros) ──────────────────────────────────

it('codifica y decodifica un path de evidencia de ida y vuelta (base64 url-safe sin relleno)', function (): void {
    $encoded = EvidenceFileUrl::encode('evidence/pod-1.jpg');

    expect($encoded)->not->toContain('+')
        ->and($encoded)->not->toContain('/')
        ->and($encoded)->not->toContain('=')
        ->and(EvidenceFileUrl::decode($encoded))->toBe('evidence/pod-1.jpg');
});

it('rechaza al decodificar un path con salto de directorio o vacío', function (): void {
    expect(EvidenceFileUrl::decode(EvidenceFileUrl::encode('../secret')))->toBeNull()
        ->and(EvidenceFileUrl::decode(''))->toBeNull();
});

// ── EvidenceFileUrl::forDisk / forPath ──────────────────────────────────────

it('devuelve null para un disco que no es de evidencia o un path inválido', function (): void {
    Storage::fake('pod');
    Storage::disk('pod')->put('evidence/pod-1.jpg', 'jpg');

    expect(EvidenceFileUrl::forDisk('secret', 'evidence/pod-1.jpg'))->toBeNull()
        ->and(EvidenceFileUrl::forDisk('pod', ''))->toBeNull()
        ->and(EvidenceFileUrl::forDisk('pod', '../escape.jpg'))->toBeNull()
        // Archivo inexistente en un disco válido → null.
        ->and(EvidenceFileUrl::forDisk('pod', 'evidence/ausente.jpg'))->toBeNull();
});

it('entrega una URL temporal usable para un archivo en un disco de evidencia', function (): void {
    Storage::fake('signature');
    Storage::disk('signature')->put('sig/1.png', 'png');

    $url = EvidenceFileUrl::forDisk('signature', 'sig/1.png');

    // El disco local falso soporta temporaryUrl: la URL apunta al archivo y lleva una firma que vence
    // (ya sea ?expiration= de la URL temporal nativa o ?signature= de la ruta firmada del backend).
    expect($url)->toBeString()
        ->and($url)->toContain('sig/1.png')
        ->and($url)->toMatch('/expiration=|signature=/');
});

it('forPath ubica la foto probando los discos de evidencia y devuelve null si no está en ninguno', function (): void {
    Storage::fake('pod');
    Storage::disk('pod')->put('evidence/pod-9.jpg', 'jpg');

    expect(EvidenceFileUrl::forPath('evidence/pod-9.jpg'))->toBeString()
        ->and(EvidenceFileUrl::forPath('evidence/no-existe.jpg'))->toBeNull();
});

// ── ServeEvidenceFileController ──────────────────────────────────────────────

it('transmite un archivo de evidencia presente en un disco local', function (): void {
    Storage::fake('pod');
    Storage::disk('pod')->put('evidence/pod-1.jpg', 'jpg');

    $response = (new ServeEvidenceFileController)('pod', EvidenceFileUrl::encode('evidence/pod-1.jpg'));

    expect($response->getStatusCode())->toBe(200);
});

it('responde 404 ante un disco no permitido, un path inválido o un archivo ausente', function (): void {
    Storage::fake('pod');

    expect(fn () => (new ServeEvidenceFileController)('secret', EvidenceFileUrl::encode('evidence/x.jpg')))
        ->toThrow(NotFoundHttpException::class);

    expect(fn () => (new ServeEvidenceFileController)('pod', EvidenceFileUrl::encode('../secret')))
        ->toThrow(NotFoundHttpException::class);

    expect(fn () => (new ServeEvidenceFileController)('pod', EvidenceFileUrl::encode('evidence/ausente.jpg')))
        ->toThrow(NotFoundHttpException::class);
});

// ── DeliveryEvidenceGallery ─────────────────────────────────────────────────

/**
 * QueryBus de prueba que responde la evidencia capturada y/o el estado de la entrega según la consulta.
 *
 * @param list<DeliveryEvidenceView> $evidence
 */
function coverageGalleryBus(array $evidence, ?DeliveryView $state, bool $evidenceThrows = false): QueryBus
{
    return new class($evidence, $state, $evidenceThrows) implements QueryBus
    {
        /** @param list<DeliveryEvidenceView> $evidence */
        public function __construct(
            private array $evidence,
            private ?DeliveryView $state,
            private bool $evidenceThrows,
        ) {}

        public function ask(Query $query): mixed
        {
            if ($query instanceof GetDeliveryEvidence) {
                if ($this->evidenceThrows) {
                    throw new RuntimeException('lectura de evidencia caída');
                }

                return $this->evidence;
            }

            if ($query instanceof GetDeliveryState) {
                return $this->state;
            }

            return null;
        }
    };
}

/** Arma una vista de entrega mínima con las fotos del POD dadas. */
function coverageDeliveryViewWithPhotos(string $shipmentId, ?string $photoPath, ?string $photoUrl): DeliveryView
{
    return new DeliveryView(
        id: 'd-1',
        shipmentId: $shipmentId,
        vehicleId: 'v-1',
        status: 'DELIVERED',
        podConfirmation: null,
        podPhotoUrl: $photoUrl,
        podPhotoPath: $photoPath,
        failureReason: null,
        scans: [],
        podPhotoPaths: [],
    );
}

it('junta la evidencia capturada y la foto del POD, cada una con su URL visible', function (): void {
    Storage::fake('signature');
    Storage::disk('signature')->put('sig/1.png', 'png');
    Storage::fake('pod');
    Storage::disk('pod')->put('evidence/pod-1.jpg', 'jpg');

    $shipmentId = 'ship-1';
    $evidence = [new DeliveryEvidenceView(
        id: 'e-1',
        shipmentId: $shipmentId,
        kind: 'signature',
        validationStatus: 'ok',
        validationDetail: null,
        sha256: 'abc',
        storageDisk: 'signature',
        storagePath: 'sig/1.png',
        customer: ['id' => null, 'document_id' => null, 'name' => null, 'phone' => null],
        location: ['lat' => null, 'lng' => null],
        capturedAt: '2026-10-13T09:00:00+00:00',
        validatedAt: null,
    )];
    $state = coverageDeliveryViewWithPhotos($shipmentId, 'evidence/pod-1.jpg', null);

    $items = (new DeliveryEvidenceGallery(coverageGalleryBus($evidence, $state)))->forShipment($shipmentId);

    $kinds = array_column($items, 'kind');
    expect($items)->toHaveCount(2)
        ->and($kinds)->toContain('signature')
        ->and($kinds)->toContain('pod');
});

it('tolera que la lectura de evidencia falle y usa la entrega que se le pasa', function (): void {
    Storage::fake('pod');
    Storage::disk('pod')->put('evidence/pod-2.jpg', 'jpg');

    $delivery = coverageDeliveryViewWithPhotos('ship-2', 'evidence/pod-2.jpg', null);

    // Con la entrega provista no se consulta GetDeliveryState; la evidencia lanza y se degrada a vacía.
    $items = (new DeliveryEvidenceGallery(coverageGalleryBus([], null, evidenceThrows: true)))
        ->forShipment('ship-2', $delivery);

    expect($items)->toHaveCount(1)
        ->and($items[0]['kind'])->toBe('pod');
});

it('usa la foto por URL externa solo cuando no hay ninguna foto propia', function (): void {
    Storage::fake('pod');

    $delivery = coverageDeliveryViewWithPhotos('ship-3', null, 'https://cdn.example/pod.jpg');

    $items = (new DeliveryEvidenceGallery(coverageGalleryBus([], null)))->forShipment('ship-3', $delivery);

    expect($items)->toHaveCount(1)
        ->and($items[0]['kind'])->toBe('pod')
        ->and($items[0]['url'])->toBe('https://cdn.example/pod.jpg');
});

it('devuelve una galería vacía cuando no hay evidencia ni fotos', function (): void {
    Storage::fake('pod');

    $delivery = coverageDeliveryViewWithPhotos('ship-4', null, null);

    expect((new DeliveryEvidenceGallery(coverageGalleryBus([], null)))->forShipment('ship-4', $delivery))
        ->toBe([]);
});
