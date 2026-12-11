/**
 * export.js — Export y "copiar datos" de los gráficos de DisTrack (VZ-006).
 *
 * Complementa `dismac-charts` (CERO CDN): recibe un HANDLE de `createChart` (y, para CSV, el spec
 * normalizado) y produce PNG, SVG y CSV, más "copiar datos" al portapapeles. Pensado para dejar un
 * gráfico listo para incrustar en los reportes PDF de la OLA V:
 *   - PNG: dataURL rasterizado (ECharts `getDataURL`); el generador de PDF lo embebe como <img>.
 *   - SVG: string vectorial (nítido a cualquier escala); el generador de PDF lo embebe como vector.
 *   - CSV: los datos crudos (anexo/tabla del reporte, o "copiar datos" para pegar en una planilla).
 *
 * NO reimplementa la librería: reutiliza `handle.toPng()` y `toCsv(spec)` del núcleo, y para el SVG
 * re-renderiza el `option` ya resuelto en una instancia ECharts offscreen con el renderer SVG (la
 * instancia viva usa canvas). Todo texto visible llega por `labels` (lo decide el Blade); este módulo
 * no hornea strings de UI.
 *
 * API:
 *   toPng(handle, opts?) -> dataURL PNG
 *   toSvgString(handle, opts?) -> string SVG
 *   toCsv(spec) -> string            (re-exportado del núcleo)
 *   copyData(spec, opts?) -> Promise<boolean>   // copia CSV/TSV al portapapeles
 *   downloadPng(handle, spec, id?) / downloadSvg(handle, spec, id?) / downloadCsv(spec, id?)
 *   buildToolbar(bar, { handle, spec, id?, labels, formats? }) -> void
 */

import * as echarts from 'echarts';
import { toCsv } from './dismac-charts.js';

export { toCsv };

/** PNG del gráfico (delegado en el handle del núcleo). Útil para incrustar como <img> en el PDF. */
export function toPng(handle, opts) {
    requireHandle(handle);
    return handle.toPng(opts || {});
}

/**
 * SVG del gráfico como string. La instancia viva se pinta en canvas, así que re-renderizamos su
 * `option` ya resuelto en una instancia offscreen con renderer SVG y la liberamos enseguida. Un SVG
 * vectorial se incrusta nítido en el PDF a cualquier escala.
 */
export function toSvgString(handle, opts) {
    requireHandle(handle);
    const o = opts || {};
    const src = handle.getInstance();
    const option = src.getOption();
    const w = o.width || src.getWidth() || 600;
    const h = o.height || src.getHeight() || 360;

    // Contenedor fuera de pantalla: el renderer SVG necesita dimensiones reales para medir.
    const holder = document.createElement('div');
    holder.style.cssText = 'position:absolute;left:-99999px;top:0;width:' + w + 'px;height:' + h + 'px;';
    document.body.appendChild(holder);

    let svg = '';
    try {
        const tmp = echarts.init(holder, null, { renderer: 'svg', width: w, height: h });
        tmp.setOption(option);
        // ECharts ≥5.3 expone renderToSVGString(); si no, se lee el markup pintado.
        svg = typeof tmp.renderToSVGString === 'function' ? tmp.renderToSVGString() : holder.innerHTML;
        tmp.dispose();
    } finally {
        holder.remove();
    }
    return svg;
}

/**
 * Copia los datos del gráfico al portapapeles. `opts.format`: 'csv' (default) o 'tsv' (pegable en
 * una planilla). Devuelve una promesa que resuelve `true` si se copió. Tolerante: si no hay API de
 * portapapeles (contexto no seguro), cae a un `document.execCommand('copy')` oculto.
 */
export function copyData(spec, opts) {
    const o = opts || {};
    const csv = toCsv(spec || {});
    const text = o.format === 'tsv' ? csvToTsv(csv) : csv;

    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
        return navigator.clipboard.writeText(text).then(() => true).catch(() => legacyCopy(text));
    }
    return Promise.resolve(legacyCopy(text));
}

/** Descarga el PNG del gráfico (nombre legible desde el título, nunca un UUID). */
export function downloadPng(handle, spec, id) {
    triggerDownload(toPng(handle, { pixelRatio: 2 }), fileName(spec, id, 'png'));
}

/** Descarga el SVG del gráfico como archivo vectorial. */
export function downloadSvg(handle, spec, id) {
    const blob = new Blob([toSvgString(handle)], { type: 'image/svg+xml;charset=utf-8' });
    downloadBlob(blob, fileName(spec, id, 'svg'));
}

/** Descarga los datos del gráfico como CSV (BOM UTF-8 para que Excel abra bien los acentos). */
export function downloadCsv(spec, id) {
    const blob = new Blob(['﻿' + toCsv(spec || {})], { type: 'text/csv;charset=utf-8' });
    downloadBlob(blob, fileName(spec, id, 'csv'));
}

/**
 * Arma una barra de export dentro de `bar` para un gráfico ya montado. `formats` filtra los botones
 * (por defecto PNG, SVG, CSV y copiar). `labels` trae el texto visible (inglés en las páginas EN).
 */
export function buildToolbar(bar, args) {
    if (!bar) {
        return;
    }
    const a = args || {};
    const labels = a.labels || {};
    const formats = a.formats || ['png', 'svg', 'csv', 'copy'];
    bar.textContent = '';

    if (formats.includes('png')) {
        bar.appendChild(button(labels.png || 'PNG', () => safe(() => downloadPng(a.handle, a.spec, a.id))));
    }
    if (formats.includes('svg')) {
        bar.appendChild(button(labels.svg || 'SVG', () => safe(() => downloadSvg(a.handle, a.spec, a.id))));
    }
    if (formats.includes('csv')) {
        bar.appendChild(button(labels.csv || 'CSV', () => safe(() => downloadCsv(a.spec, a.id))));
    }
    if (formats.includes('copy')) {
        const copyBtn = button(labels.copy || 'Copy data', null);
        copyBtn.addEventListener('click', () => {
            void copyData(a.spec).then((ok) => flashCopied(copyBtn, labels, ok));
        });
        bar.appendChild(copyBtn);
    }
}

/* ───────────────────────────── Utilidades internas ───────────────────────────── */

function requireHandle(handle) {
    if (!handle || typeof handle.getInstance !== 'function' || typeof handle.toPng !== 'function') {
        throw new Error('dismac-charts/export: a chart handle from createChart() is required');
    }
}

/* Convierte un CSV simple a TSV respetando campos citados (comas dentro de comillas no se tocan). */
function csvToTsv(csv) {
    return csv.split('\n').map((line) => {
        const out = [];
        let field = '';
        let quoted = false;
        for (let i = 0; i < line.length; i++) {
            const ch = line[i];
            if (ch === '"') {
                quoted = !quoted;
                field += ch;
            } else if (ch === ',' && !quoted) {
                out.push(field);
                field = '';
            } else {
                field += ch;
            }
        }
        out.push(field);
        return out.join('\t');
    }).join('\n');
}

/* Copia de respaldo para contextos sin Clipboard API (http, iframes viejos). Devuelve si funcionó. */
function legacyCopy(text) {
    try {
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.style.cssText = 'position:absolute;left:-99999px;top:0;';
        document.body.appendChild(ta);
        ta.select();
        const ok = document.execCommand('copy');
        ta.remove();
        return ok;
    } catch (e) {
        return false;
    }
}

/* Botón de barra con la pastilla del cockpit (hereda el tema claro/oscuro del panel). */
function button(text, onClick) {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'ck-pill';
    b.style.cssText = 'border:1px solid var(--ck-line,#333);cursor:pointer;font:inherit';
    b.textContent = text;
    b.setAttribute('aria-label', text);
    b.title = text;
    if (onClick) {
        b.addEventListener('click', onClick);
    }
    return b;
}

/* Feedback efímero del botón "copiar" sin romper su etiqueta base (restaura a los 1.2 s). */
function flashCopied(btn, labels, ok) {
    const base = labels.copy || 'Copy data';
    btn.textContent = ok ? (labels.copied || 'Copied') : (labels.copyFailed || 'Copy failed');
    window.setTimeout(() => { btn.textContent = base; }, 1200);
}

/* Ejecuta una acción de export sin tumbar la página si falla (p. ej. SVG en un motor viejo). */
function safe(fn) {
    try {
        fn();
    } catch (e) {
        if (window.console && window.console.debug) {
            window.console.debug('dismac-charts/export: export action failed', e);
        }
    }
}

function downloadBlob(blob, name) {
    const url = URL.createObjectURL(blob);
    triggerDownload(url, name);
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

function triggerDownload(href, name) {
    const a = document.createElement('a');
    a.href = href;
    a.download = name;
    document.body.appendChild(a);
    a.click();
    a.remove();
}

/* Nombre de archivo legible a partir del título del gráfico (nunca un UUID). */
function fileName(spec, id, ext) {
    const base = (spec && spec.title ? spec.title : (id || 'chart'))
        .toString()
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/(^-|-$)/g, '');
    return 'distrack-' + (base || 'chart') + '.' + ext;
}
