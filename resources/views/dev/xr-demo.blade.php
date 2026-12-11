{{--
    Vista de desarrollo del MÓDULO XR (inmersión AR/VR/WebXR). Página autónoma (fuera de Filament) para
    VALIDAR en un dispositivo real los tres ítems sobre un layout de almacén sintético:
      - XR-001 walk-through VR (immersive-vr + VRButton de three/addons).
      - XR-002 AR en tablet (immersive-ar + ARButton; model-viewer self-host si se da una URL de glTF).
      - XR-003 picking guiado AR (flechas al próximo bin; modo demo con los bins del layout).

    TOLERANTE: cada botón sólo se habilita si el dispositivo soporta su sesión (navigator.xr). Sin soporte,
    el botón queda deshabilitado con el motivo. NO está registrada en rutas: el coordinador agrega la ruta
    de dev (ver el reporte del agente). CERO CDN: three, OrbitControls, VRButton y ARButton se resuelven
    por el importmap SELF-HOST de abajo (apuntando sólo a asset()); los módulos XR se cargan self-host.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>XR warehouse demo</title>
    <style>
        :root { color-scheme: dark; }
        html, body { margin: 0; height: 100%; background: #0b1220; color: #e5e7eb;
            font: 14px/1.5 ui-sans-serif, system-ui, -apple-system, sans-serif; }
        .wrap { max-width: 720px; margin: 0 auto; padding: 1.5rem; }
        h1 { font-size: 1.1rem; }
        p.hint { color: #94a3b8; font-size: .85rem; }
        .row { display: flex; flex-wrap: wrap; gap: .75rem; margin: 1rem 0; }
        button { background: rgba(255,255,255,.08); color: #e5e7eb; border: 1px solid rgba(148,163,184,.3);
            border-radius: .4rem; padding: .5rem .9rem; font-size: .85rem; cursor: pointer; }
        button:hover:not(:disabled) { background: rgba(255,255,255,.16); }
        button:disabled { opacity: .45; cursor: not-allowed; }
        .status { font-size: .8rem; color: #94a3b8; margin-top: .25rem; }
        input[type=text] { width: 100%; background: #0f172a; color: #e5e7eb; border: 1px solid rgba(148,163,184,.3);
            border-radius: .4rem; padding: .45rem .6rem; font-size: .8rem; }
        label { font-size: .8rem; color: #cbd5e1; }
    </style>

    {{-- CERO CDN: importmap SELF-HOST. Debe ir ANTES de cualquier import de módulos. --}}
    <script type="importmap">
    {
        "imports": {
            "three": "{{ asset('vendor/three/three.module.min.js') }}",
            "three/addons/controls/OrbitControls.js": "{{ asset('vendor/three/OrbitControls.js') }}",
            "three/addons/webxr/VRButton.js": "{{ asset('vendor/three/VRButton.js') }}",
            "three/addons/webxr/ARButton.js": "{{ asset('vendor/three/ARButton.js') }}"
        }
    }
    </script>
</head>
<body>
    <div class="wrap">
        <h1>XR warehouse demo</h1>
        <p class="hint">Immersive views mount over the 3D core. Buttons enable only where
            <code>navigator.xr</code> reports support (VR/AR headsets or AR-capable tablets).</p>

        <div class="row">
            <button type="button" id="xr-vr" disabled>Enter VR walk-through</button>
            <button type="button" id="xr-ar" disabled>View in AR (tablet)</button>
            <button type="button" id="xr-pick" disabled>AR guided picking</button>
        </div>
        <div class="status" id="xr-status">Checking WebXR support…</div>

        <div class="row" style="flex-direction:column;align-items:stretch;margin-top:2rem;">
            <label for="xr-gltf">Optional glTF URL for model-viewer AR (self-host quick-look):</label>
            <input type="text" id="xr-gltf" placeholder="e.g. /app/warehouse/scene.gltf (needs a reachable asset)">
        </div>
    </div>

    <script type="module">
        import * as core from '{{ asset('js/three-core/dismac-three-core.js') }}';
        import * as xrSupport from '{{ asset('js/xr/xr-support.js') }}';

        // Layout sintético: envolvente 12 x 8 x 4 m con una grilla de bins de ocupación variada.
        const demoLayout = (() => {
            const bins = [];
            let i = 0;
            for (let x = 1; x <= 10; x += 3) {
                for (let y = 1; y <= 6; y += 2) {
                    const ratio = ((i * 7) % 10) / 10;
                    bins.push({
                        location_id: 'demo-' + i,
                        code: 'A' + String.fromCharCode(65 + (i % 4)) + '-' + (i + 1),
                        pos_x: x, pos_y: y, pos_z: 0,
                        dim_w: 1.2, dim_d: 1.0, dim_h: 1.8,
                        kind: 'rack',
                        max_volume_m3: 2, used_volume_m3: 2 * ratio,
                    });
                    i++;
                }
            }
            return { envelope: { width: 12, depth: 8, height: 4, exit_x: 0, exit_y: 0 }, bins };
        })();

        const statusEl = document.getElementById('xr-status');
        const vrBtn = document.getElementById('xr-vr');
        const arBtn = document.getElementById('xr-ar');
        const pickBtn = document.getElementById('xr-pick');
        const gltfInput = document.getElementById('xr-gltf');
        const mvUrl = '{{ asset('vendor/model-viewer/model-viewer.min.js') }}';

        let active = null;
        const open = async (loader) => {
            if (active) { return; }
            active = await loader();
            if (active && typeof active.dispose === 'function') {
                const orig = active.dispose;
                active.dispose = () => { orig(); active = null; };
            } else { active = null; }
        };

        async function init() {
            if (!xrSupport.hasWebXr()) { statusEl.textContent = 'WebXR is not available in this browser.'; return; }
            if (!xrSupport.isSecureContextOk()) { statusEl.textContent = 'WebXR needs a secure context (https or localhost).'; return; }

            const vrOk = await xrSupport.supportsImmersiveVr();
            const arOk = await xrSupport.supportsImmersiveAr();
            statusEl.textContent = 'Support — VR: ' + (vrOk ? 'yes' : 'no') + ' · AR: ' + (arOk ? 'yes' : 'no');

            if (vrOk) {
                vrBtn.disabled = false;
                vrBtn.addEventListener('click', () => open(async () => {
                    const m = await import('{{ asset('js/xr/vr-walkthrough.js') }}');
                    return m.startVrWalkthrough({ core, layout: demoLayout });
                }));
            }
            if (arOk) {
                arBtn.disabled = false;
                pickBtn.disabled = false;
                arBtn.addEventListener('click', () => open(async () => {
                    const m = await import('{{ asset('js/xr/ar-tablet.js')}}');
                    const gltfUrl = (gltfInput.value || '').trim();
                    return m.startArTablet({ core, layout: demoLayout, gltfUrl: gltfUrl || null, modelViewerUrl: gltfUrl ? mvUrl : null });
                }));
                pickBtn.addEventListener('click', () => open(async () => {
                    const m = await import('{{ asset('js/xr/ar-picking.js') }}');
                    return m.startArPicking({ core, layout: demoLayout });
                }));
            }
        }

        init();
    </script>
</body>
</html>
