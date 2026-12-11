/**
 * dismac-chart-theme.js — Paleta de marca y temas ECharts para `dismac-charts` (VZ-001).
 *
 * CERO CDN: módulo ESM servido estático; no importa nada externo. Define la paleta de DATA-VIZ
 * (validada con la skill `dataviz`, daltonismo-safe en claro y oscuro) y construye el objeto de
 * tema que consume ECharts, además de los tokens de texto/ejes/grilla por modo.
 *
 * Decisión de paleta (ver reporte):
 *  - Las SERIES categóricas usan la paleta validada de la skill `dataviz` (8 tonos), porque pasa
 *    todas las puertas CVD en claro y oscuro (worst adjacent ΔE 11.8 claro / 10.1 oscuro). La marca
 *    DisTrack (rojo #E30613) se reserva como ACENTO de una sola serie (sparkline/KPI/gauge), no
 *    como slot categórico, para no romper las puertas de separación entre series.
 *  - Superficies: claro #ffffff, oscuro = Noche DisTrack #141414 (validada: contraste ≥ 3:1).
 *  - Estados (good/warning/serious/critical) fijos, nunca temáticos; warning ≈ ámbar DisTrack.
 *
 * El modo (claro/oscuro) NO se deduce con un flip automático: cada columna tiene sus propios pasos
 * validados contra su superficie, igual que exige la skill.
 */

/* Paleta categórica validada (8 slots, orden = mecanismo de seguridad CVD, no cosmético). */
export const CATEGORICAL = {
    light: ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'],
    dark: ['#338ced', '#e76624', '#00a888', '#d28e05', '#e24d8b', '#0aac23', '#9887ef', '#eb6263'],
};

/* Acento de marca DisTrack: para UNA sola serie (sparkline, línea única, aguja del gauge). */
export const BRAND = {
    red: '#E30613', // Rojo DisTrack (acento, no slot categórico)
    redDark: '#f04b55', // Paso claro del rojo para superficie oscura (acento sobre Noche)
    amber: '#FFB000', // Ámbar DisTrack (alertas)
};

/* Estados fijos (icono + etiqueta acompañan SIEMPRE; nunca color solo). */
export const STATUS = {
    good: '#0aac23',
    warning: '#fbb315',
    serious: '#f18a59',
    critical: '#dc3c3d',
};

/* Rampa secuencial azul (100→700) para heatmaps/escalas de magnitud. */
export const SEQUENTIAL_BLUE = [
    '#cce3fd', '#b6d5f8', '#9dc8f7', '#84b9f3', '#6aabf1', '#519ced',
    '#338ced', '#257de0', '#2370cd', '#1b64be', '#1757ac', '#0f4a96', '#0e3d7e',
];

/* Tokens de cromo/tinta por modo (ejes, grilla, superficies, texto). */
export const CHROME = {
    light: {
        surface: '#ffffff',
        page: '#f9f9f9',
        textPrimary: '#191919',
        textSecondary: '#666666',
        gridline: '#e7e7e7',
        axis: '#c2c2c2',
        deltaUpGood: '#006c10',
        labelInFill: '#ffffff', // excepto amarillo/warning → near-black
        labelInFillDark: '#0b0b0b',
    },
    dark: {
        surface: '#141414', // Noche DisTrack
        page: '#0b0b0b',
        textPrimary: '#efefef',
        textSecondary: '#9c9c9c',
        gridline: '#303030',
        axis: '#474747',
        deltaUpGood: '#53c556',
        labelInFill: '#ffffff',
        labelInFillDark: '#0b0b0b',
    },
};

/**
 * Resuelve el modo efectivo ('light' | 'dark') desde la preferencia del visor.
 * 'auto' lee el tema del panel DisTrack (`<html data-theme>` o Filament `.fi-theme-dark`) y,
 * en su defecto, la media query del SO. Devuelve siempre 'light' u 'dark'.
 */
export function resolveMode(requested) {
    if (requested === 'light' || requested === 'dark') {
        return requested;
    }
    const root = document.documentElement;
    const attr = root.getAttribute('data-theme');
    if (attr === 'dark' || attr === 'light') {
        return attr;
    }
    // Filament v4 marca el modo oscuro con la clase `fi-theme-dark` en <html>.
    if (root.classList.contains('fi-theme-dark') || document.body.classList.contains('fi-theme-dark')) {
        return 'dark';
    }
    if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
        return 'dark';
    }
    return 'light';
}

/** ¿El visor pidió menos movimiento? Respeta `prefers-reduced-motion`. */
export function prefersReducedMotion() {
    return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
}

/**
 * Construye el tema ECharts para un modo. No registra nada global: se pasa como 2º argumento a
 * `echarts.init(el, theme)`. Cubre color de series, texto, ejes, grilla, tooltip y leyenda.
 */
export function buildTheme(mode) {
    const m = mode === 'dark' ? 'dark' : 'light';
    const c = CHROME[m];
    const palette = CATEGORICAL[m];

    return {
        // Orden fijo de slots categóricos (nunca cicla: una 9ª serie se pliega a "Other").
        color: palette.slice(),
        backgroundColor: 'transparent', // la superficie la pone el contenedor Blade
        textStyle: {
            fontFamily: 'Barlow, system-ui, -apple-system, "Segoe UI", sans-serif',
            color: c.textPrimary,
        },
        title: {
            textStyle: { color: c.textPrimary, fontWeight: 700 },
            subtextStyle: { color: c.textSecondary },
        },
        legend: {
            textStyle: { color: c.textSecondary },
            inactiveColor: c.axis,
            icon: 'roundRect',
        },
        tooltip: {
            backgroundColor: c.surface,
            borderColor: m === 'dark' ? 'rgba(255,255,255,0.10)' : 'rgba(11,11,11,0.10)',
            borderWidth: 1,
            textStyle: { color: c.textPrimary },
            axisPointer: { lineStyle: { color: c.axis }, crossStyle: { color: c.axis } },
        },
        grid: {
            borderColor: c.gridline,
            containLabel: true,
            left: 12, right: 18, top: 42, bottom: 28,
        },
        categoryAxis: axisStyle(c),
        valueAxis: axisStyle(c),
        logAxis: axisStyle(c),
        timeAxis: axisStyle(c),
        // Barras: esquinas 4px al extremo del dato (lo fija cada serie en dismac-charts).
        bar: { itemStyle: { borderRadius: [4, 4, 0, 0] } },
        line: { lineStyle: { width: 2 }, symbolSize: 8 },
        visualMap: {
            textStyle: { color: c.textSecondary },
        },
    };
}

/* Estilo de eje compartido: tinta secundaria, grilla hairline sólida (nunca punteada), recesiva. */
function axisStyle(c) {
    return {
        axisLine: { show: true, lineStyle: { color: c.axis } },
        axisTick: { show: false },
        axisLabel: { color: c.textSecondary },
        splitLine: { show: true, lineStyle: { color: c.gridline, type: 'solid', width: 1 } },
        splitArea: { show: false },
    };
}

/** Rampa de magnitud para heatmaps según el modo (azul claro→oscuro). */
export function sequentialRange() {
    return [SEQUENTIAL_BLUE[0], SEQUENTIAL_BLUE[SEQUENTIAL_BLUE.length - 1]];
}

/** Color de estado por tono, con respaldo neutro. */
export function statusColor(tone) {
    return STATUS[tone] || CHROME.light.axis;
}
