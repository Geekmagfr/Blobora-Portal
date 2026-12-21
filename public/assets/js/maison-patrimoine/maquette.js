/*
 * Visionneuse de la maquette 3D de l'abri (module Maison & Patrimoine, MAI-14).
 * three.js (embarqué dans /assets/vendor/three/, nommé par la carte d'import de la page) ne se charge qu'au clic sur
 * « Afficher la maquette 3D ». Rendu à la demande : rien ne tourne quand la maquette est immobile.
 */
const racine = document.querySelector('[data-maquette]');
const cadrage = window.MaquetteCadrage;

if (racine && cadrage) {
    const textes = JSON.parse(racine.dataset.textes || '{}');
    const bouton = racine.querySelector('[data-maquette-afficher]');
    const etat = racine.querySelector('[data-maquette-etat]');
    const scene3d = racine.querySelector('[data-maquette-scene]');

    const annoncer = (texte, erreur = false) => {
        etat.textContent = texte;
        etat.classList.toggle('alerte', erreur);
        etat.classList.toggle('alerte--erreur', erreur);
    };

    const webgl = () => {
        try {
            const essai = document.createElement('canvas');
            return Boolean(window.WebGLRenderingContext && (essai.getContext('webgl2') || essai.getContext('webgl')));
        } catch {
            return false;
        }
    };

    const element = (nom, attributs = {}, texte = '') => {
        const e = document.createElement(nom);
        Object.entries(attributs).forEach(([cle, valeur]) => e.setAttribute(cle, valeur));
        if (texte) e.textContent = texte;
        return e;
    };

    const afficher = async () => {
        bouton.disabled = true;
        annoncer(textes.chargement);
        try {
            if (!webgl()) throw new Error('webgl');
            const [THREE, { OrbitControls }, reponse] = await Promise.all([
                import('three'), import('three/addons/OrbitControls.js'), fetch(racine.dataset.donnees, { credentials: 'same-origin' }),
            ]);
            if (!reponse.ok) throw new Error(String(reponse.status));
            construire(THREE, OrbitControls, await reponse.json());
            bouton.hidden = true;
        } catch (erreur) {
            bouton.disabled = false;
            annoncer(textes.erreur, true);
            console.error(erreur);
        }
    };

    const construire = (THREE, OrbitControls, donnees) => {
        const canevas = element('canvas', { role: 'img', tabindex: '0', 'aria-label': textes.canevas, class: 'mp-maquette__canevas' });
        const outils = element('div', { class: 'mp-maquette__outils' });
        scene3d.replaceChildren(canevas, outils);
        scene3d.hidden = false;

        const rendu = new THREE.WebGLRenderer({ canvas: canevas, antialias: true });
        rendu.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
        const scene = new THREE.Scene();
        scene.background = new THREE.Color('#eef3f6');
        scene.add(new THREE.HemisphereLight('#ffffff', '#8a8a7a', 1.6));
        const soleil = new THREE.DirectionalLight('#ffffff', 1.9);
        soleil.position.set(-4000, -6000, 9000);
        scene.add(soleil);
        const camera = new THREE.PerspectiveCamera(40, 1.5, 50, 200000);
        camera.up.set(0, 0, 1);
        const controles = new OrbitControls(camera, canevas);
        controles.enableDamping = false;
        controles.screenSpacePanning = true;

        const matieres = {};
        Object.entries(donnees.matieres).forEach(([nom, m]) => {
            const transparent = m.opacite < 1;
            matieres[nom] = new THREE.MeshLambertMaterial({
                color: m.couleur, transparent, opacity: m.opacite, depthWrite: !transparent, side: transparent ? THREE.DoubleSide : THREE.FrontSide,
                polygonOffset: true, polygonOffsetFactor: 1, polygonOffsetUnits: 1,
            });
        });
        const aretes = new THREE.LineBasicMaterial({ color: '#3b3b3b', transparent: true, opacity: 0.35 });
        const groupes = {};
        donnees.calques.forEach((calque) => {
            const groupe = new THREE.Group();
            calque.maillages.forEach((maillage) => {
                const geometrie = new THREE.BufferGeometry();
                geometrie.setAttribute('position', new THREE.Float32BufferAttribute(maillage.positions, 3));
                geometrie.computeVertexNormals();
                const maille = new THREE.Mesh(geometrie, matieres[maillage.matiere]);
                if (matieres[maillage.matiere].transparent) maille.renderOrder = 1;
                groupe.add(maille);
                if (!matieres[maillage.matiere].transparent) groupe.add(new THREE.LineSegments(new THREE.EdgesGeometry(geometrie, 25), aretes));
            });
            groupes[calque.cle] = groupe;
            scene.add(groupe);
        });

        let attente = false;
        const dessiner = () => {
            if (attente) return;
            attente = true;
            requestAnimationFrame(() => {
                attente = false;
                rendu.render(scene, camera);
            });
        };
        const ajuster = () => {
            const largeur = canevas.clientWidth;
            const hauteur = canevas.clientHeight;
            if (!largeur || !hauteur) return;
            rendu.setSize(largeur, hauteur, false);
            camera.aspect = largeur / hauteur;
            camera.updateProjectionMatrix();
            dessiner();
        };
        const visibles = () => donnees.calques.filter((c) => groupes[c.cle].visible && c.cle !== 'terrain');
        const regarder = (vue) => {
            const boite = cadrage.encombrement(visibles()) || cadrage.encombrement(donnees.calques);
            const { position, cible } = cadrage.cadrer(boite, vue, camera.fov, camera.aspect);
            camera.position.set(...position);
            controles.target.set(...cible);
            controles.update();
            dessiner();
        };
        controles.addEventListener('change', dessiner);
        new ResizeObserver(ajuster).observe(canevas);

        /* Clavier : flèches pour tourner, + et − pour le zoom (la souris et le toucher passent par OrbitControls). */
        canevas.addEventListener('keydown', (evenement) => {
            const pas = Math.PI / 36;
            const decalage = camera.position.clone().sub(controles.target);
            const spherique = new THREE.Spherical().setFromVector3(new THREE.Vector3(decalage.x, decalage.z, -decalage.y));
            const actions = {
                ArrowLeft: () => { spherique.theta -= pas; }, ArrowRight: () => { spherique.theta += pas; },
                ArrowUp: () => { spherique.phi = Math.max(0.05, spherique.phi - pas); }, ArrowDown: () => { spherique.phi = Math.min(Math.PI - 0.05, spherique.phi + pas); },
                '+': () => { spherique.radius *= 0.9; }, '=': () => { spherique.radius *= 0.9; }, '-': () => { spherique.radius /= 0.9; },
            };
            if (!actions[evenement.key]) return;
            evenement.preventDefault();
            actions[evenement.key]();
            const v = new THREE.Vector3().setFromSpherical(spherique);
            camera.position.set(controles.target.x + v.x, controles.target.y - v.z, controles.target.z + v.y);
            controles.update();
        });

        const vues = element('div', { class: 'mp-boutons', role: 'group', 'aria-label': textes.vues });
        cadrage.VUES.forEach((vue) => {
            const b = element('button', { type: 'button', class: 'bouton bouton--secondaire' }, textes.vue[vue]);
            b.addEventListener('click', () => regarder(vue));
            vues.append(b);
        });
        const calques = element('fieldset', { class: 'mp-maquette__calques' });
        calques.append(element('legend', {}, textes.calques));
        donnees.calques.forEach((calque) => {
            const id = `maquette-calque-${calque.cle}`;
            const case_ = element('input', { type: 'checkbox', id });
            case_.checked = true;
            case_.addEventListener('change', () => {
                groupes[calque.cle].visible = case_.checked;
                dessiner();
            });
            const libelle = element('label', { for: id });
            libelle.append(case_, document.createTextNode(` ${calque.nom}`));
            calques.append(libelle);
        });
        outils.append(vues, calques);
        annoncer((textes.resume || '').replace('{pieces}', String(donnees.pieces)).replace('{calques}', String(donnees.calques.length)));
        ajuster();
        regarder('ensemble');
        canevas.focus({ preventScroll: true });
    };

    bouton.hidden = false;
    bouton.addEventListener('click', afficher);
}
