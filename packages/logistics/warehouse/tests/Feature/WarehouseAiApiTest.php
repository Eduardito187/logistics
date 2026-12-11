<?php

declare(strict_types=1);

use App\Models\Device;
use App\Models\PersonalAccessToken;
use App\Models\User;

/*
| Superficie HTTP de la inteligencia del WMS por regla (AI-001..004): auto-slotting, anomalías, congestión y
| recorrido narrado. Todas de solo lectura, por nodo (alcance W-058), bajo la puerta app. Se prueba el camino
| feliz (200 + forma del envelope) y la validación (422). Corre contra logistics_test. Con un nodo sin datos
| los servicios devuelven vistas vacías (determinista y tolerante), así el contrato se verifica sin seeding.
*/

// UUID de nodo de prueba (válido): sin layout cargado, cada servicio devuelve su vista vacía.
const WH_AI_API_NODE_ID = '01936000-0000-7000-8000-0000000a1001';

/**
 * Token de un usuario de la app ligado a un dispositivo vigente (la puerta app lo exige). Nombre único para
 * no colisionar con el helper homónimo de {@see WarehouseFieldApiTest}.
 */
function warehouseAiAppBearer(): string
{
    $user = User::factory()->create();
    $device = Device::create([
        'user_id' => $user->getKey(),
        'fingerprint' => 'fp-wh-ai-'.uniqid(),
        'platform' => 'android',
    ]);

    $issued = $user->createToken('scanner');
    /** @var PersonalAccessToken $token */
    $token = $issued->accessToken;
    $token->forceFill(['device_id' => $device->getKey()])->save();

    return $issued->plainTextToken;
}

it('devuelve el plan de auto-slotting de un nodo (AI-001)', function (): void {
    $this->withToken(warehouseAiAppBearer())
        ->getJson('/api/v1/app/warehouse/ai/slotting?node_id='.WH_AI_API_NODE_ID)
        ->assertOk()
        ->assertJsonPath('data.node_id', WH_AI_API_NODE_ID)
        ->assertJsonStructure(['data' => ['node_id', 'count', 'moves']]);
});

it('devuelve las anomalías de un nodo (AI-002)', function (): void {
    $this->withToken(warehouseAiAppBearer())
        ->getJson('/api/v1/app/warehouse/ai/anomalies?node_id='.WH_AI_API_NODE_ID)
        ->assertOk()
        ->assertJsonPath('data.node_id', WH_AI_API_NODE_ID)
        ->assertJsonStructure(['data' => ['node_id', 'count', 'anomalies']]);
});

it('devuelve la simulación de congestión marcada como estimación (AI-003)', function (): void {
    $this->withToken(warehouseAiAppBearer())
        ->getJson('/api/v1/app/warehouse/ai/congestion?node_id='.WH_AI_API_NODE_ID)
        ->assertOk()
        ->assertJsonPath('data.node_id', WH_AI_API_NODE_ID)
        ->assertJsonPath('data.estimate', true)
        ->assertJsonStructure(['data' => ['node_id', 'estimate', 'aisles', 'dock']]);
});

it('devuelve el recorrido narrado de un nodo (AI-004)', function (): void {
    $this->withToken(warehouseAiAppBearer())
        ->getJson('/api/v1/app/warehouse/ai/narration?node_id='.WH_AI_API_NODE_ID)
        ->assertOk()
        ->assertJsonPath('data.node_id', WH_AI_API_NODE_ID)
        ->assertJsonStructure(['data' => ['node_id', 'count', 'stops']]);
});

it('exige node_id en los endpoints de IA (422)', function (): void {
    $token = warehouseAiAppBearer();

    foreach (['slotting', 'anomalies', 'congestion', 'narration'] as $endpoint) {
        $this->withToken($token)
            ->getJson('/api/v1/app/warehouse/ai/'.$endpoint)
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation_failed');
    }
});

it('rechaza un node_id que no es UUID (422)', function (): void {
    $this->withToken(warehouseAiAppBearer())
        ->getJson('/api/v1/app/warehouse/ai/slotting?node_id=not-a-uuid')
        ->assertStatus(422)
        ->assertJsonPath('code', 'validation_failed');
});
