// Blobora Portal (CLD-27) — aperçu de l'écran de démarrage du Launcher au chargement de la maquette.
// Les étapes portent les libellés de l'écran Android (LCH-19), mais leur durée est simulée :
// une page web se charge trop vite pour les voir. Le contenu est réel : logo de marque choisi,
// sinon logo du pack voiture conservé dans ce navigateur, sinon logo Blobora.
// Lecture seule : rien n'est écrit ni envoyé. Absent du mode vitrine (CLD-25).
(root => {
  'use strict';

  const ETAPES = Object.freeze([
    { debutMs: 0, fr: 'Démarrage', en: 'Starting' },
    { debutMs: 700, fr: 'Préparation de l’affichage', en: 'Preparing the display' },
    { debutMs: 1500, fr: 'Chargement de l’accueil', en: 'Loading the home screen' },
    { debutMs: 2500, fr: 'Accueil chargé', en: 'Home screen loaded' }
  ]);
  const DUREE_MS = 3000;
  const LIMITE_MS = 10000;
  const LOGO_MAX = 4 * 1024 * 1024;
  const FICHE_MAX = 1000000;
  const TYPES = { png: 'image/png', webp: 'image/webp', jpg: 'image/jpeg', jpeg: 'image/jpeg', svg: 'image/svg+xml' };
  // Même règle de nom que le Garage (GaragePacks::possedeLogo).
  const NOM_LOGO = /(?:^|\/)(?:logo|manufacturer-logo|brand-logo)\.(png|webp|jpe?g|svg)$/i;

  const etapeA = ecouleMs => ETAPES.reduce((retenue, etape) => (ecouleMs >= etape.debutMs ? etape : retenue), ETAPES[0]);

  /** Retire l'écran quand la durée simulée est passée et la page chargée, au plus tard à 10 s. */
  const estFini = (ecouleMs, pageChargee) => ecouleMs >= LIMITE_MS || (pageChargee && ecouleMs >= DUREE_MS);

  const texteDetail = (source, vehicule, langue) => {
    const textes = langue === 'en'
      ? { choisi: 'Logo: chosen brand logo', pack: 'Logo: car pack', blobora: 'Logo: Blobora', vehicule: 'Vehicle: ' }
      : { choisi: 'Logo : logo de marque choisi', pack: 'Logo : pack voiture', blobora: 'Logo : Blobora', vehicule: 'Véhicule : ' };
    return vehicule ? `${textes[source]} · ${textes.vehicule}${vehicule}` : textes[source];
  };

  const decompresser = async (morceau, tailleMax) => {
    const lecteur = morceau.stream().pipeThrough(new DecompressionStream('deflate-raw')).getReader();
    const parties = [];
    let taille = 0;
    for (;;) {
      const { value, done } = await lecteur.read();
      if (done) return new Blob(parties);
      taille += value.byteLength;
      if (taille > tailleMax) { await lecteur.cancel(); throw new Error('Entrée ZIP trop grande.'); }
      parties.push(value);
    }
  };

  /** Lit seulement le répertoire du ZIP, les fiches JSON et le logo, sans décompresser les vues. */
  const lirePack = async archive => {
    const finDebut = Math.max(0, archive.size - 65557);
    const fin = new DataView(await archive.slice(finDebut).arrayBuffer());
    let p = fin.byteLength - 22;
    while (p >= 0 && fin.getUint32(p, true) !== 0x06054b50) p--;
    if (p < 0) throw new Error('Archive ZIP invalide.');
    const nombre = fin.getUint16(p + 10, true);
    const debut = fin.getUint32(p + 16, true);
    const repertoire = await archive.slice(debut, debut + fin.getUint32(p + 12, true)).arrayBuffer();
    const vue = new DataView(repertoire);
    const entrees = new Map();
    let logo = null;
    for (let i = 0, q = 0; i < nombre && i < 1200 && q + 46 <= vue.byteLength && vue.getUint32(q, true) === 0x02014b50; i++) {
      const longueurNom = vue.getUint16(q + 28, true);
      const nom = new TextDecoder().decode(new Uint8Array(repertoire, q + 46, longueurNom));
      const entree = { methode: vue.getUint16(q + 10, true), compressee: vue.getUint32(q + 20, true), taille: vue.getUint32(q + 24, true), position: vue.getUint32(q + 42, true) };
      entrees.set(nom, entree);
      const trouve = nom.startsWith('__MACOSX/') ? null : nom.match(NOM_LOGO);
      if (trouve && !logo) logo = { entree, type: TYPES[trouve[1].toLowerCase()] };
      q += 46 + longueurNom + vue.getUint16(q + 30, true) + vue.getUint16(q + 32, true);
    }
    const extraire = async (entree, tailleMax) => {
      if (!entree || entree.taille > tailleMax || entree.compressee > tailleMax) return null;
      const entete = new DataView(await archive.slice(entree.position, entree.position + 30).arrayBuffer());
      const donnees = entree.position + 30 + entete.getUint16(26, true) + entete.getUint16(28, true);
      const morceau = archive.slice(donnees, donnees + entree.compressee);
      if (entree.methode === 0) return morceau;
      return entree.methode === 8 ? decompresser(morceau, tailleMax) : null;
    };
    const fiche = async nom => {
      try { return JSON.parse(await (await extraire(entrees.get(nom), FICHE_MAX))?.text() ?? 'null') || {}; } catch { return {}; }
    };
    const [vehicule, pack] = [await fiche('vehicle.json'), await fiche('pack.json')];
    const marqueModele = [vehicule.brand, vehicule.model].filter(valeur => typeof valeur === 'string' && valeur.trim()).join(' ');
    let image = null;
    try { const contenu = logo && await extraire(logo.entree, LOGO_MAX); image = contenu ? new Blob([contenu], { type: logo.type }) : null; } catch { image = null; }
    return { vehicule: marqueModele || (typeof pack.name === 'string' ? pack.name : ''), logo: image };
  };

  /** Pack actif du navigateur. La base n'est pas créée ici : sa création revient à la maquette. */
  const lirePackActif = () => new Promise(resolve => {
    let demande;
    try { demande = indexedDB.open('blobora-cloud-vehicle-packs'); } catch { resolve(null); return; }
    demande.onupgradeneeded = () => demande.transaction.abort();
    demande.onerror = event => { event.preventDefault(); resolve(null); };
    demande.onsuccess = () => {
      const base = demande.result;
      try {
        const lecture = base.transaction('packs', 'readonly').objectStore('packs').get('active');
        lecture.onsuccess = () => { base.close(); resolve(lecture.result instanceof Blob ? lecture.result : null); };
        lecture.onerror = () => { base.close(); resolve(null); };
      } catch { base.close(); resolve(null); }
    };
  });

  const demarrer = ecran => {
    const image = ecran.querySelector('[data-demarrage-logo]');
    const etape = ecran.querySelector('[data-demarrage-etape]');
    const detail = ecran.querySelector('[data-demarrage-detail]');
    const lire = cle => { try { return localStorage.getItem(cle); } catch { return null; } };
    const clair = document.body.classList.contains('theme-light');
    let langue = 'fr';
    try { langue = JSON.parse(lire('blobora.launcher.preferences') || 'null')?.language === 'en' ? 'en' : 'fr'; } catch { /* Préférences illisibles : français. */ }
    const logoChoisi = lire('blobora.launcher.brandLogo');
    let vehicule = '';
    let source = '';
    let adresseLocale = '';
    let pageChargee = document.readyState === 'complete';
    let fini = false;
    let minuteur = 0;
    const debut = performance.now();

    const montrerLogo = (nouvelleSource, adresse) => {
      source = nouvelleSource;
      image.src = adresse;
      detail.textContent = texteDetail(source, vehicule, langue);
    };
    const montrerBlobora = () => montrerLogo('blobora', clair ? '/assets/img/blobora-logo.svg' : '/assets/img/blobora-logo-sombre.svg');
    const terminer = () => {
      if (fini) return;
      fini = true;
      window.clearInterval(minuteur);
      document.removeEventListener('keydown', surTouche, true);
      ecran.classList.add('est-termine');
      window.setTimeout(() => { ecran.remove(); if (adresseLocale) URL.revokeObjectURL(adresseLocale); }, 300);
    };
    const surTouche = event => {
      if (!['Escape', 'Enter', ' '].includes(event.key)) return;
      event.preventDefault();
      event.stopPropagation();
      terminer();
    };
    const actualiser = () => {
      const ecoule = performance.now() - debut;
      const texte = etapeA(ecoule)[langue];
      if (etape.textContent !== texte) etape.textContent = texte;
      if (estFini(ecoule, pageChargee)) terminer();
    };

    // Une image choisie illisible ne laisse pas l'écran vide.
    image.addEventListener('error', () => { if (source !== 'blobora') montrerBlobora(); });
    ecran.addEventListener('click', terminer);
    document.addEventListener('keydown', surTouche, true);
    window.addEventListener('load', () => { pageChargee = true; }, { once: true });
    ecran.classList.toggle('est-clair', clair);
    ecran.hidden = false;
    if (logoChoisi) montrerLogo('choisi', logoChoisi);
    actualiser();
    minuteur = window.setInterval(actualiser, 100);

    lirePackActif().then(archive => (archive ? lirePack(archive) : null)).catch(() => null).then(pack => {
      if (fini) return;
      vehicule = pack?.vehicule || '';
      if (logoChoisi) { detail.textContent = texteDetail(source, vehicule, langue); return; }
      if (!pack?.logo) { montrerBlobora(); return; }
      adresseLocale = URL.createObjectURL(pack.logo);
      montrerLogo('pack', adresseLocale);
    });
  };

  const api = Object.freeze({ ETAPES, DUREE_MS, LIMITE_MS, etapeA, estFini, texteDetail, lirePack });
  if (typeof module === 'object' && module.exports) { module.exports = api; return; }
  const ecran = document.querySelector('[data-ecran-demarrage]');
  if (!ecran) return;
  if (typeof root.BLOBORA_VITRINE === 'string') { ecran.remove(); return; }
  demarrer(ecran);
})(typeof window === 'object' ? window : globalThis);
