/**
 * dismac-kpi.js — KPI tiles y sparklines a mano en SVG (VZ-002), SIN ECharts.
 *
 * Ligeros y autónomos: no importan el motor de charts ni ninguna librería (CERO CDN). Pensados para
 * filas de KPIs donde montar ECharts por cada tarjeta sería excesivo. Colores desde la paleta de marca
 * (delta ▲/▼ con color accesible: verde de éxito / rojo DisTrack; icono + signo acompañan al color).
 *
 * API:
 *   renderKpiTile(el, { label, value, unit?, delta?, deltaPeriod?, higherIsBetter?, trend? })
 *   renderSparkline(el, points, { mode?, accent?, height?, width? })
 *
 * Todo texto visible va en inglés; el llamador formatea `label`/`unit`. Devuelve el nodo creado.
 */

import { CHROME, BRAND, resolveMode } from './dismac-chart-theme.js';

const SVG_NS = 'http://www.w3.org/2000/svg';

/**
 * Pinta una tarjeta de KPI: etiqueta, valor grande, delta firmado (▲/▼) y un sparkline de tendencia.
 * No crea dependencias ni timers; re-llamar reemplaza el contenido de `el`.
 */
export function renderKpiTile(el, opts) {
    if (!el) {
        throw new Error('dismac-kpi: a container element is required');
    }
    const o = opts || {};
    const mode = resolveMode(o.mode || 'auto');
    const c = CHROME[mode];
    el.textContent = '';

    const tile = document.createElement('div');
    tile.className = 'dismac-kpi-tile';
    tile.style.cssText = [
        'display:flex', 'flex-direction:column', 'gap:.35rem',
        'padding:.9rem 1rem', 'border-radius:.6rem',
        'background:' + c.surface,
        'border:1px solid ' + (mode === 'dark' ? 'rgba(255,255,255,0.10)' : 'rgba(11,11,11,0.10)'),
        'font-family:Barlow, system-ui, -apple-system, "Segoe UI", sans-serif',
    ].join(';');

    // Etiqueta (tinta secundaria, sentence case, sin dos puntos final).
    const label = document.createElement('div');
    label.textContent = o.label || '';
    label.style.cssText = 'font-size:.8rem;color:' + c.textSecondary + ';';
    tile.appendChild(label);

    // Valor grande (figuras proporcionales, nunca tabular en un número suelto).
    const value = document.createElement('div');
    value.textContent = formatValue(o.value) + (o.unit ? ' ' + o.unit : '');
    value.style.cssText = 'font-size:1.7rem;font-weight:600;line-height:1.1;color:' + c.textPrimary + ';';
    tile.appendChild(value);

    // Delta firmado con color por dirección × (si subir es bueno).
    if (o.delta != null && !Number.isNaN(o.delta)) {
        const higherIsBetter = o.higherIsBetter !== false; // default: más es mejor
        const up = o.delta > 0;
        const flat = o.delta === 0;
        const good = flat ? null : (up === higherIsBetter);
        const color = flat ? c.textSecondary : (good ? c.deltaUpGood : statusCritical(mode));
        const arrow = flat ? '→' : (up ? '▲' : '▼');
        const delta = document.createElement('div');
        delta.style.cssText = 'font-size:.82rem;font-weight:600;color:' + color + ';';
        const sign = up ? '+' : '';
        delta.textContent = arrow + ' ' + sign + formatValue(o.delta) + (o.deltaPeriod ? ' ' + o.deltaPeriod : '');
        // Icono + signo acompañan el color → el significado nunca depende del color solo.
        tile.appendChild(delta);
    }

    // Sparkline de tendencia (acento de marca; último punto resaltado).
    if (Array.isArray(o.trend) && o.trend.length > 1) {
        const spark = document.createElement('div');
        spark.style.cssText = 'margin-top:.2rem;';
        renderSparkline(spark, o.trend, { mode, accent: mode === 'dark' ? BRAND.redDark : BRAND.red });
        tile.appendChild(spark);
    }

    el.appendChild(tile);
    return tile;
}

/**
 * Sparkline SVG: una polilínea sin ejes, con el último punto marcado. `points` es number[].
 * Accesible: role="img" + aria-label con primer/último valor y rango.
 */
export function renderSparkline(el, points, opts) {
    if (!el) {
        throw new Error('dismac-kpi: a container element is required');
    }
    const o = opts || {};
    const mode = resolveMode(o.mode || 'auto');
    const c = CHROME[mode];
    const accent = o.accent || (mode === 'dark' ? BRAND.redDark : BRAND.red);
    const w = o.width || 120;
    const h = o.height || 28;
    const pad = 3;
    const data = (points || []).map(Number).filter((n) => !Number.isNaN(n));

    el.textContent = '';
    const svg = document.createElementNS(SVG_NS, 'svg');
    svg.setAttribute('viewBox', '0 0 ' + w + ' ' + h);
    svg.setAttribute('width', String(w));
    svg.setAttribute('height', String(h));
    svg.setAttribute('preserveAspectRatio', 'none');
    svg.setAttribute('role', 'img');
    svg.style.display = 'block';

    if (data.length < 2) {
        el.appendChild(svg);
        return svg;
    }

    const min = Math.min(...data);
    const max = Math.max(...data);
    const span = max - min || 1;
    const stepX = (w - pad * 2) / (data.length - 1);
    const x = (i) => pad + i * stepX;
    const y = (v) => h - pad - ((v - min) / span) * (h - pad * 2);

    const d = data.map((v, i) => (i === 0 ? 'M' : 'L') + x(i).toFixed(1) + ' ' + y(v).toFixed(1)).join(' ');

    // Wash de área tenue bajo la línea (misma lógica que el área de los charts: ~10%).
    const area = document.createElementNS(SVG_NS, 'path');
    area.setAttribute('d', d + ' L' + x(data.length - 1).toFixed(1) + ' ' + (h - pad) + ' L' + x(0).toFixed(1) + ' ' + (h - pad) + ' Z');
    area.setAttribute('fill', accent);
    area.setAttribute('fill-opacity', '0.1');
    svg.appendChild(area);

    const line = document.createElementNS(SVG_NS, 'path');
    line.setAttribute('d', d);
    line.setAttribute('fill', 'none');
    line.setAttribute('stroke', accent);
    line.setAttribute('stroke-width', '2');
    line.setAttribute('stroke-linejoin', 'round');
    line.setAttribute('stroke-linecap', 'round');
    svg.appendChild(line);

    // Punto final con anillo en color de superficie (legible al cruzar la línea).
    const dot = document.createElementNS(SVG_NS, 'circle');
    dot.setAttribute('cx', x(data.length - 1).toFixed(1));
    dot.setAttribute('cy', y(data[data.length - 1]).toFixed(1));
    dot.setAttribute('r', '2.6');
    dot.setAttribute('fill', accent);
    dot.setAttribute('stroke', c.surface);
    dot.setAttribute('stroke-width', '2');
    svg.appendChild(dot);

    svg.setAttribute('aria-label',
        'Trend from ' + formatValue(data[0]) + ' to ' + formatValue(data[data.length - 1]) +
        ' (min ' + formatValue(min) + ', max ' + formatValue(max) + ')');

    el.appendChild(svg);
    return svg;
}

/* El rojo de estado crítico depende del modo (para delta negativo). */
function statusCritical(mode) {
    // Rojo de marca para delta "malo"; en oscuro usamos un paso más claro para contraste.
    return mode === 'dark' ? BRAND.redDark : BRAND.red;
}

/* Compactado 1,284 / 12.9K / 4.2M; mantiene signo. */
function formatValue(v) {
    if (v == null || Number.isNaN(Number(v))) {
        return '—';
    }
    const n = Number(v);
    const abs = Math.abs(n);
    if (abs >= 1e6) {
        return trimZeros((n / 1e6).toFixed(1)) + 'M';
    }
    if (abs >= 1e4) {
        return trimZeros((n / 1e3).toFixed(1)) + 'K';
    }
    // Entero → con separador de miles; decimal → hasta 1 decimal.
    return Number.isInteger(n) ? n.toLocaleString('en-US') : trimZeros(n.toFixed(1));
}

function trimZeros(s) {
    return s.replace(/\.0$/, '');
}
