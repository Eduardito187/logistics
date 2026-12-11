/**
 * TR-005 — Catálogo de clases de vehículo (self-host, CERO CDN). Script CLÁSICO global: expone
 * `window.DismacTruck3DCatalog` con las medidas interiores de referencia de los tipos estándar de unidad de
 * carga (moto, triciclo, furgón, camión, contenedor 20'/40', tráiler).
 *
 * GOTCHA de unidades: TODAS las medidas van en CENTÍMETROS (igual que el cajón del vehículo real y que el
 * catálogo de productos; el visor 3D divide por 100 para pasar a metros). Esta tabla es el ESPEJO exacto del
 * dominio `Logistics\Planning\Domain\Packing\VehicleClassCatalog`: si cambia una, cambiar la otra.
 *
 * Sirve para: (a) ofrecer medidas de referencia cuando un vehículo real aún no tiene cargado su cajón, y
 * (b) nombrar la clase a la que se parece un vehículo por sus medidas. Las etiquetas van en inglés (las
 * traduce es.json donde se muestran).
 */
(function () {
    'use strict';

    // Clases estándar, de menor a mayor capacidad. length/width/height en CM; payloadKg en kilos.
    var CLASSES = [
        { key: 'motorcycle', label: 'Motorcycle', length_cm: 45, width_cm: 40, height_cm: 40, payload_kg: 30 },
        { key: 'tricycle', label: 'Cargo tricycle', length_cm: 120, width_cm: 90, height_cm: 90, payload_kg: 300 },
        { key: 'van', label: 'Van', length_cm: 300, width_cm: 160, height_cm: 170, payload_kg: 1200 },
        { key: 'truck', label: 'Truck', length_cm: 600, width_cm: 240, height_cm: 240, payload_kg: 8000 },
        { key: 'container_20', label: "20' container", length_cm: 590, width_cm: 235, height_cm: 239, payload_kg: 28000 },
        { key: 'container_40', label: "40' container", length_cm: 1203, width_cm: 235, height_cm: 239, payload_kg: 26000 },
        { key: 'trailer', label: 'Trailer', length_cm: 1360, width_cm: 248, height_cm: 270, payload_kg: 28000 },
    ];

    // Volumen interior en m³ (cm³ ÷ 1.000.000) de una clase.
    function volumeM3(cls) {
        return (cls.length_cm * cls.width_cm * cls.height_cm) / 1000000;
    }

    function all() {
        // Copia defensiva con el volumen ya calculado, para no exponer el arreglo mutable interno.
        return CLASSES.map(function (c) {
            return {
                key: c.key, label: c.label,
                length_cm: c.length_cm, width_cm: c.width_cm, height_cm: c.height_cm,
                payload_kg: c.payload_kg, volume_m3: Math.round(volumeM3(c) * 1000) / 1000,
            };
        });
    }

    function byKey(key) {
        for (var i = 0; i < CLASSES.length; i++) {
            if (CLASSES[i].key === key) { return all()[i]; }
        }
        return null;
    }

    // Clase estándar cuyo volumen interior más se parece a las medidas dadas (cm). null si falta alguna.
    function nearest(lengthCm, widthCm, heightCm) {
        var l = Number(lengthCm), w = Number(widthCm), h = Number(heightCm);
        if (!(l > 0) || !(w > 0) || !(h > 0)) { return null; }
        var target = l * w * h;
        var best = null, bestDelta = null;
        for (var i = 0; i < CLASSES.length; i++) {
            var vol = CLASSES[i].length_cm * CLASSES[i].width_cm * CLASSES[i].height_cm;
            var delta = Math.abs(vol - target);
            if (bestDelta === null || delta < bestDelta) { bestDelta = delta; best = all()[i]; }
        }
        return best;
    }

    window.DismacTruck3DCatalog = { all: all, byKey: byKey, nearest: nearest };
})();
