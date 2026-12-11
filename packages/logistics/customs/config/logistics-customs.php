<?php

declare(strict_types=1);

// Configuración del contexto Customs (depósito transitorio aduanero — régimen de importación, Bolivia).
// Afinable por entorno vía .env. Las TASAS son DECISIONES DE NEGOCIO del dueño: aquí van defaults sensatos
// (Bolivia) y la ESTRUCTURA; la tasa exacta de GA por partida NANDINA y el ICE por producto los confirma
// el dueño. NO se hardcodean tasas por producto en el código: se resuelven desde esta config.
return [
    // Liquidación de tributos de importación (I-001/I-012). Todas las tasas en fracción decimal (0.1494 = 14.94%).
    'taxes' => [
        // IVA importación Bolivia: 14.94% efectivo (tasa nominal 13% sobre base "por dentro" ≈ 14.94% sobre CIF+GA+ICE).
        // DECISIÓN DE NEGOCIO: confirmar la tasa efectiva exacta con el dueño.
        'iva_import_rate' => (float) env('CUSTOMS_IVA_IMPORT_RATE', 0.1494),

        // Gravamen Arancelario (GA) por DEFECTO. El GA real depende de la partida NANDINA de cada ítem.
        // DECISIÓN DE NEGOCIO: el dueño define el GA por NANDINA; aquí solo el default y el override por SKU.
        'ga_default_rate' => (float) env('CUSTOMS_GA_DEFAULT_RATE', 0.0),

        // Impuesto a los Consumos Específicos (ICE) ad-valorem por DEFECTO. El ICE real depende del producto
        // (y puede ser específico por unidad, no modelado aún). DECISIÓN DE NEGOCIO: el dueño define el ICE por producto.
        'ice_default_rate' => (float) env('CUSTOMS_ICE_DEFAULT_RATE', 0.0),

        // Base del IVA importación. 'cif_plus_ga_ice' (Bolivia): base = CIF + GA + ICE. Alternativa: 'cif'.
        'iva_base' => (string) env('CUSTOMS_IVA_BASE', 'cif_plus_ga_ice'),

        // ¿El IVA importación se CAPITALIZA al costo del inventario? En Bolivia suele ser CRÉDITO FISCAL
        // recuperable → por defecto NO (se liquida y se informa a SAP, pero no infla el costo del stock).
        // GA e ICE sí se capitalizan (no recuperables). DECISIÓN DE NEGOCIO: confirmar con el dueño.
        'capitalize_iva_in_cost' => (bool) env('CUSTOMS_CAPITALIZE_IVA', false),

        // Overrides de tasa por SKU (mapa 'SKU' => ['ga' => 0.10, 'ice' => 0.0]). Vacío por defecto: el dueño
        // lo irá poblando (o se moverá a settings/DB por partida NANDINA en una ola posterior). CONFIRMAR con el dueño.
        'rate_overrides_by_sku' => [],
    ],

    // Landed cost / prorrateo (I-002/I-089/I-090): cómo se reparten los gastos de cabecera sobre las líneas.
    'landed_cost' => [
        // Base de prorrateo de flete internacional + seguro + despacho + almacenaje. 'cif' (default) | 'weight'.
        // DECISIÓN DE NEGOCIO: default por valor CIF; confirmar si alguna familia debe prorratear por peso.
        'allocation_basis' => (string) env('CUSTOMS_LANDED_ALLOCATION_BASIS', 'cif'),
    ],

    // Apertura automática de la entrada bonded al recibir una OC de importación (I-081).
    'bonded' => [
        // Plazo por defecto del régimen transitorio, en días, al abrir una entrada desde una OC de importación.
        // DECISIÓN DE NEGOCIO: confirmar el plazo real del régimen con el dueño (depende del tipo de depósito).
        'default_regime_days' => (int) env('CUSTOMS_DEFAULT_REGIME_DAYS', 60),
    ],

    // Plazo (en días) por RÉGIMEN aduanero (I-004). La clave es el valor del enum CustomsRegime. Lo que falte
    // cae al default del enum ({@see CustomsRegime::defaultDeadlineDays()}) y, si tampoco, a `default_regime_days`.
    // DECISIÓN DE NEGOCIO: confirmar con el dueño los plazos reales por régimen (dependen de la autorización).
    'regimes' => [
        'import_for_consumption' => (int) env('CUSTOMS_REGIME_DAYS_CONSUMPTION', 60),
        'temporary_admission' => (int) env('CUSTOMS_REGIME_DAYS_TEMPORARY', 360),
        'bonded_warehouse' => (int) env('CUSTOMS_REGIME_DAYS_BONDED', 60),
        'reexportation' => (int) env('CUSTOMS_REGIME_DAYS_REEXPORT', 90),
        'ritex' => (int) env('CUSTOMS_REGIME_DAYS_RITEX', 360),
    ],
];
