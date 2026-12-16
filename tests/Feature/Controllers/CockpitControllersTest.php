<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Support\Facades\DB;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Controladores web del cockpit (solo oficina): escaneo de etiqueta, hoja imprimible y centro de
 * notificaciones.
 */
beforeEach(function (): void {
    $this->withoutVite();
});

function officeUser(Role $role = Role::Admin): User
{
    $user = User::factory()->create();
    UserRole::create(['user_id' => $user->id, 'role' => $role]);

    return $user;
}

// --- LabelScanController (GET /cockpit/label/resolve) -------------------------------------------------

it('label/resolve exige oficina y un código', function (): void {
    $this->actingAs(officeUser(Role::Chofer))->getJson('/cockpit/label/resolve?code=X')->assertForbidden();

    $this->actingAs(officeUser())->getJson('/cockpit/label/resolve?code=')->assertStatus(422);
});

it('label/resolve con un código crudo desconocido responde no resuelto', function (): void {
    $this->actingAs(officeUser())
        ->getJson('/cockpit/label/resolve?code=LABEL-NOPE')
        ->assertOk()
        ->assertJson(['resolved' => false, 'label_id' => 'LABEL-NOPE']);
});

it('label/resolve tolera un QR JSON inválido usando el texto crudo', function (): void {
    $this->actingAs(officeUser())
        ->getJson('/cockpit/label/resolve?code='.urlencode('{"no":"es-un-qr-valido"}'))
        ->assertOk()
        ->assertJson(['resolved' => false]);
});

// --- LabelPrintController (GET /cockpit/labels/print) -------------------------------------------------

it('labels/print exige oficina y al menos un id', function (): void {
    $this->actingAs(officeUser(Role::Tripulante))->get('/cockpit/labels/print?ids=L1')->assertForbidden();
    $this->actingAs(officeUser())->get('/cockpit/labels/print?ids=')->assertNotFound();
});

it('labels/print renderiza la hoja para etiquetas emitidas y registra la impresión', function (): void {
    DB::table('labels_emitted')->insert([
        'id' => Uuid::generate()->value,
        'order_id' => 'PRINT-ORD-1',
        'label_id' => 'LBL-PRINT-1',
        'key_id' => 0,
        'zpl' => '^XA^XZ',
        'signed_json' => json_encode(['id' => 'LBL-PRINT-1', 'sku' => 'SKU-1', 'o' => 'PRINT-ORD-1']),
        'created_at' => now(),
    ]);

    $this->actingAs(officeUser())
        ->get('/cockpit/labels/print?ids=LBL-PRINT-1&printer=sticker')
        ->assertOk();

    // Quedó registrada la impresión en la bitácora de la etiqueta.
    expect(DB::table('label_events')->where('label_id', 'LBL-PRINT-1')->where('event', 'printed')->count())
        ->toBeGreaterThan(0);
});

// --- NotificationsController (GET index / POST ack) ---------------------------------------------------

it('notifications index exige oficina y devuelve count + items', function (): void {
    $this->actingAs(officeUser(Role::Chofer))->getJson('/cockpit/notifications')->assertForbidden();

    $this->actingAs(officeUser())
        ->getJson('/cockpit/notifications')
        ->assertOk()
        ->assertJsonStructure(['count', 'items']);
});

it('notifications ack de una alerta inexistente responde 422', function (): void {
    $this->actingAs(officeUser())
        ->postJson('/cockpit/notifications/ack/'.Uuid::generate()->value)
        ->assertStatus(422)
        ->assertJson(['ok' => false]);
});
