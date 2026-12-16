<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia;

/**
 * Páginas públicas Vue+Inertia de la app de cliente: landing y «Seguí tu pedido» por token (404 genérico
 * para un token inexistente, sin revelar si existe).
 */
beforeEach(function (): void {
    $this->withoutVite();
});

it('la landing /app renderiza el componente Home', function (): void {
    $this->get('/app')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Home', false));
});

it('track con un token inexistente responde 404 con la página NotFound', function (): void {
    $this->get('/app/track/token-que-no-existe')
        ->assertStatus(404)
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Track/NotFound', false));
});
