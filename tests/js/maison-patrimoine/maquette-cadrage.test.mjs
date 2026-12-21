// MAI-14 — cadrage de la maquette 3D (`node --test tests/js`).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const { VUES, encombrement, cadrer } = require('../../../public/assets/js/maison-patrimoine/maquette-cadrage.js');

const cube = (x0, x1, z1) => ({ matiere: 'bois', positions: [x0, 0, 0, x1, 10, 0, x1, 10, z1] });
const calques = [
    { cle: 'terrain', maillages: [cube(-5000, 5000, 0)] },
    { cle: 'abri', maillages: [cube(-1500, 1500, 3000), cube(-100, 100, 500)] },
];

test('encombrement des seuls calques retenus', () => {
    assert.deepEqual(encombrement(calques), { min: [-5000, 0, 0], max: [5000, 10, 3000] });
    assert.deepEqual(encombrement(calques, (c) => c.cle !== 'terrain'), { min: [-1500, 0, 0], max: [1500, 10, 3000] });
    assert.equal(encombrement(calques, () => false), null);
});

test('chaque vue regarde le centre, à une distance qui montre toute la boîte', () => {
    const boite = { min: [-2000, -1000, 0], max: [2000, 3000, 3000] };
    const rayon = Math.hypot(4000, 4000, 3000) / 2;
    for (const vue of VUES) {
        const { position, cible, distance } = cadrer(boite, vue, 40, 1.5);
        assert.deepEqual(cible, [0, 1000, 1500]);
        assert.ok(Math.abs(Math.hypot(...position.map((p, i) => p - cible[i])) - distance) < 1e-6);
        assert.ok(distance * Math.tan((20 * Math.PI) / 180) > rayon, vue);
    }
    assert.ok(cadrer(boite, 'avant').position[1] < boite.min[1], 'avant : côté porte');
    assert.ok(cadrer(boite, 'arriere').position[1] > boite.max[1]);
    assert.ok(cadrer(boite, 'dessus').position[2] > boite.max[2]);
    assert.ok(cadrer(boite, 'cote').position[0] < boite.min[0]);
});

test('une image haute et étroite recule la caméra', () => {
    const boite = { min: [0, 0, 0], max: [1000, 1000, 1000] };
    assert.ok(cadrer(boite, 'ensemble', 40, 0.5).distance > cadrer(boite, 'ensemble', 40, 2).distance);
});

test('une vue inconnue est refusée', () => {
    assert.throws(() => cadrer({ min: [0, 0, 0], max: [1, 1, 1] }, 'dessous'), RangeError);
});
