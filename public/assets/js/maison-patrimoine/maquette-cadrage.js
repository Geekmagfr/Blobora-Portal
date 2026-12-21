/*
 * Cadrage de la maquette 3D (module Maison & Patrimoine, MAI-14) : encombrement des calques affichés et position de la
 * caméra pour chaque point de vue. Repère de la maquette : x en largeur, y en profondeur (porte côté y < 0), z vers le haut,
 * en millimètres. Aucun accès à la page ni à three.js : testé par `node --test tests/js`.
 */
'use strict';
(() => {
    const VUES = ['ensemble', 'avant', 'cote', 'arriere', 'dessus'];
    /* Direction de l'œil depuis le centre de la maquette, pour chaque point de vue. */
    const DIRECTIONS = {
        ensemble: [-0.55, -1, 0.55],
        avant: [0, -1, 0.12],
        cote: [-1, 0, 0.12],
        arriere: [0.35, 1, 0.3],
        dessus: [0, -0.02, 1],
    };

    /** Encombrement des maillages des calques retenus : { min: [x, y, z], max: [x, y, z] }, ou null s'il n'y a rien. */
    const encombrement = (calques, retenu = () => true) => {
        const min = [Infinity, Infinity, Infinity];
        const max = [-Infinity, -Infinity, -Infinity];
        calques.filter(retenu).forEach((calque) => calque.maillages.forEach((maillage) => {
            const p = maillage.positions;
            for (let i = 0; i < p.length; i += 1) {
                const axe = i % 3;
                if (p[i] < min[axe]) min[axe] = p[i];
                if (p[i] > max[axe]) max[axe] = p[i];
            }
        }));
        return min[0] === Infinity ? null : { min, max };
    };

    const normer = (v) => {
        const n = Math.hypot(v[0], v[1], v[2]);
        return v.map((c) => c / n);
    };

    /**
     * Caméra qui montre toute la boîte : { position, cible, distance }, en millimètres.
     * `champ` est l'angle de vue vertical (degrés), `rapport` la largeur sur la hauteur de l'image.
     */
    const cadrer = (boite, vue = 'ensemble', champ = 40, rapport = 1.5) => {
        if (!VUES.includes(vue)) throw new RangeError(vue);
        const cible = [0, 1, 2].map((i) => (boite.min[i] + boite.max[i]) / 2);
        const rayon = Math.hypot(...[0, 1, 2].map((i) => boite.max[i] - boite.min[i])) / 2;
        const demi = (champ * Math.PI) / 360;
        const ouverture = Math.min(Math.tan(demi), Math.tan(demi) * rapport);
        const distance = (rayon / ouverture) * 1.08;
        const d = normer(DIRECTIONS[vue]);
        return { position: cible.map((c, i) => c + d[i] * distance), cible, distance };
    };

    const cadrage = { VUES, encombrement, cadrer };
    if (typeof module !== 'undefined' && module.exports) {
        module.exports = cadrage;
    } else {
        window.MaquetteCadrage = cadrage;
    }
})();
