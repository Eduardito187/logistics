/**
 * materials.js — E3D-009: pipeline PBR + IBL (iluminación basada en imagen) para el gemelo del almacén.
 *
 * Da materiales físicos realistas para los tres grandes materiales de un almacén — metal de los racks, cartón
 * de las cajas y concreto del piso — y un ENVIRONMENT MAP generado por procedimiento (CERO CDN: NO se descarga
 * ningún HDRI). El environment se arma con PMREMGenerator a partir de RoomEnvironment (un cuarto virtual con
 * luces), lo que da reflejos y realces suaves típicos de IBL sin archivos externos.
 *
 * CERO CDN: importa `three` y el addon `three/addons/environments/RoomEnvironment.js` (resuelto por el
 * importmap SELF-HOST del consumidor; hay que vendorizarlo, ver el reporte del agente).
 *
 * Uso:
 *   import { createEnvironment, createWarehouseMaterials } from './materials.js';
 *   const env = createEnvironment(viewer.renderer);
 *   viewer.scene.environment = env.texture;          // IBL global
 *   const mats = createWarehouseMaterials(viewer.renderer, { environment: env.texture });
 *   // mats.cardboard sirve como material del InstancedBoxes (respeta el color por instancia).
 *   // al cambiar de nodo/escena: env.dispose(); mats.dispose();
 */

import * as THREE from 'three';
import { RoomEnvironment } from 'three/addons/environments/RoomEnvironment.js';

/**
 * Genera un environment map PROCEDURAL (sin HDRI, CERO CDN) con PMREMGenerator + RoomEnvironment. Devuelve la
 * textura pre-filtrada lista para `scene.environment` y un `dispose()` que libera todo lo intermedio.
 *
 * @param {THREE.WebGLRenderer} renderer  renderer con el que pre-filtrar (necesita contexto WebGL)
 * @returns {{texture: THREE.Texture, dispose: function(): void}}
 */
export function createEnvironment(renderer) {
    const pmrem = new THREE.PMREMGenerator(renderer);
    pmrem.compileEquirectangularShader();
    const roomScene = new RoomEnvironment();
    const target = pmrem.fromScene(roomScene, 0.04);
    // El cuarto virtual ya no se necesita: liberamos sus geometrías/materiales.
    roomScene.traverse(function (object) {
        if (object.geometry && typeof object.geometry.dispose === 'function') { object.geometry.dispose(); }
        if (object.material && typeof object.material.dispose === 'function') { object.material.dispose(); }
    });
    pmrem.dispose();

    return {
        texture: target.texture,
        dispose: function () {
            if (target && typeof target.dispose === 'function') { target.dispose(); }
        },
    };
}

/**
 * Crea los tres materiales PBR del almacén. Si se pasa `environment`, se asigna a cada material para IBL (de
 * todas formas conviene fijar también `scene.environment` para cubrir mallas sin material explícito).
 *
 * @param {THREE.WebGLRenderer} renderer  renderer (reservado para futuros mapas procedurales)
 * @param {Object}              opts
 *   - environment  THREE.Texture  environment map (de createEnvironment); opcional
 *   - rackColor    color          color base del metal de racks (por defecto azul acero)
 *   - cardboardColor color        color base del cartón (por defecto kraft); el color por instancia lo
 *                                  multiplica (InstancedMesh.setColorAt), así que conviene dejarlo claro
 *   - concreteColor  color        color del concreto del piso (por defecto gris medio)
 * @returns {{rackMetal: THREE.MeshStandardMaterial, cardboard: THREE.MeshStandardMaterial, concrete: THREE.MeshStandardMaterial, dispose: function(): void}}
 */
export function createWarehouseMaterials(renderer, opts) {
    opts = opts || {};
    const environment = opts.environment || null;

    // Metal de racks: metálico, bastante liso → reflejos marcados del environment.
    const rackMetal = new THREE.MeshStandardMaterial({
        color: opts.rackColor !== undefined ? opts.rackColor : 0x4b6584,
        metalness: 0.9,
        roughness: 0.35,
        envMap: environment,
        envMapIntensity: 1.0,
    });

    // Cartón de cajas: dieléctrico mate. Color base claro para que el color por INSTANCIA (occupancy/rotation/
    // aging del read model) se vea fiel al multiplicarse. Pensado como material del InstancedBoxes.
    const cardboard = new THREE.MeshStandardMaterial({
        color: opts.cardboardColor !== undefined ? opts.cardboardColor : 0xffffff,
        metalness: 0.0,
        roughness: 0.85,
        envMap: environment,
        envMapIntensity: 0.6,
    });

    // Concreto del piso: dieléctrico muy rugoso, casi sin reflejo.
    const concrete = new THREE.MeshStandardMaterial({
        color: opts.concreteColor !== undefined ? opts.concreteColor : 0x8a8f98,
        metalness: 0.0,
        roughness: 0.95,
        envMap: environment,
        envMapIntensity: 0.4,
    });

    return {
        rackMetal: rackMetal,
        cardboard: cardboard,
        concrete: concrete,
        dispose: function () {
            rackMetal.dispose();
            cardboard.dispose();
            concrete.dispose();
        },
    };
}

export default { createEnvironment, createWarehouseMaterials };
