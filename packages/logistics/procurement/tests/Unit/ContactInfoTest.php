<?php

declare(strict_types=1);

use Logistics\Procurement\Domain\Exception\ProcurementException;
use Logistics\Procurement\Domain\ValueObject\ContactInfo;

it('crea un contacto válido y normaliza el teléfono vacío a null', function (): void {
    $contact = ContactInfo::of(' Ana ', 'ana@x.co', '  ');

    expect($contact->contactName)->toBe('Ana')
        ->and($contact->email)->toBe('ana@x.co')
        ->and($contact->phone)->toBeNull();
});

it('rechaza nombre vacío o correo inválido', function (callable $build): void {
    expect($build)->toThrow(ProcurementException::class);
})->with([
    'sin nombre' => [fn () => ContactInfo::of('  ', 'a@b.co')],
    'correo inválido' => [fn () => ContactInfo::of('Ana', 'no-es-correo')],
]);

it('expone su forma primitiva', function (): void {
    expect(ContactInfo::of('Ana', 'ana@x.co', '70011001')->toArray())->toBe([
        'contact_name' => 'Ana',
        'email' => 'ana@x.co',
        'phone' => '70011001',
    ]);
});
