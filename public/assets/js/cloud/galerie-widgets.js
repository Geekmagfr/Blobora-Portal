// Blobora Portal (CLD-25) — galerie des widgets en mode démo du poste de travail.
// Une carte par widget ; la vignette lance ou arrête le widget réel rendu par la
// maquette en mode vitrine (`index.html?vitrine=<type>`), animé par les cycles fictifs de
// demo-widgets.js. Une seule carte active à la fois. Rien n'est écrit côté serveur ; seul
// le choix « vignettes en pause » est mémorisé dans ce navigateur.
(() => {
  'use strict';

  const panneau = document.querySelector('[data-widget-gallery]');
  const demo = window.BloboraDemoWidgets;
  if (!panneau || !demo) return;

  const CADENCE_MS = 50; // 20 états par seconde au plus.
  const CLE_PAUSE_VIGNETTES = 'blobora.cloud.galerie.vignettesEnPause';
  const typePaquet = 'blobora.simulator.snapshot.v1';
  const textes = panneau.dataset;
  const statut = panneau.querySelector('[data-gallery-status]');
  const mouvementReduit = window.matchMedia('(prefers-reduced-motion: reduce)');
  const cartes = [...panneau.querySelectorAll('[data-gallery-card]')];
  cartes.forEach(carte => carte.querySelectorAll('.cloud-widget-card__guide').forEach(guide => { guide.open = false; }));
  const avecNom = (modele, nom) => String(modele || '').replaceAll('{nom}', nom);

  let active = null; // { carte, iframe, vignette, minuteur, dernier, ecoule, enPause, graine, visible }
  const annoncer = texte => { if (statut) { statut.textContent = ''; window.setTimeout(() => { statut.textContent = texte; }, 30); } };

  /* ---- Vignettes : pause globale (RGAA, animations de plus de 5 s) ---- */
  const boutonVignettes = panneau.querySelector('[data-gallery-thumbs]');
  const lireMemoire = () => { try { return localStorage.getItem(CLE_PAUSE_VIGNETTES) === '1'; } catch { return false; } };
  let vignettesEnPause = lireMemoire();
  const appliquerVignettes = () => {
    panneau.querySelectorAll('[data-gallery-thumb] img').forEach(image => {
      const voulu = vignettesEnPause ? image.dataset.srcFixe : image.dataset.srcAnime;
      if (voulu && image.getAttribute('src') !== voulu) image.setAttribute('src', voulu);
    });
    panneau.querySelectorAll('[data-gallery-thumb] source').forEach(source => { source.media = vignettesEnPause ? 'all' : '(prefers-reduced-motion: reduce)'; });
    if (boutonVignettes) {
      boutonVignettes.setAttribute('aria-pressed', String(vignettesEnPause));
      boutonVignettes.querySelector('[aria-hidden]').textContent = vignettesEnPause ? '▶' : '❚❚';
      boutonVignettes.querySelector('[data-gallery-thumbs-label]').textContent = vignettesEnPause ? textes.texteLectureVignettes : textes.textePauseVignettes;
    }
  };
  boutonVignettes?.addEventListener('click', () => {
    vignettesEnPause = !vignettesEnPause;
    try { localStorage.setItem(CLE_PAUSE_VIGNETTES, vignettesEnPause ? '1' : '0'); } catch { /* Choix valable jusqu'au rechargement. */ }
    appliquerVignettes();
  });
  appliquerVignettes();

  /* ---- Filtres par catégorie ---- */
  panneau.querySelectorAll('[data-gallery-filter]').forEach(bouton => bouton.addEventListener('click', () => {
    const categorie = bouton.dataset.galleryFilter;
    panneau.querySelectorAll('[data-gallery-filter]').forEach(autre => autre.setAttribute('aria-pressed', String(autre === bouton)));
    cartes.forEach(carte => {
      const visible = categorie === 'all' || carte.dataset.galleryCategory === categorie;
      if (!visible && active?.carte === carte) arreter();
      carte.hidden = !visible;
    });
  }));

  /* ---- Démo ---- */
  const urlVitrine = type => {
    const url = new URL(textes.vitrineSrc, window.location.href);
    url.searchParams.set('vitrine', type);
    return url.href;
  };
  const enCours = () => Boolean(active && active.visible && !active.enPause && !document.hidden);
  // Le temps de démo n'avance que démo visible, non en pause, onglet affiché ; il reprend au même point.
  const avancer = () => {
    const maintenant = performance.now();
    if (enCours()) active.ecoule += Math.min(250, maintenant - active.dernier);
    active.dernier = maintenant;
  };
  const envoyer = () => {
    if (!active?.iframe.contentWindow) return;
    const etat = demo.etat(active.carte.dataset.galleryCard, active.ecoule, { graine: active.graine, reduit: mouvementReduit.matches });
    active.iframe.contentWindow.postMessage({ type: typePaquet, protocolVersion: 1, demo: true, pause: active.enPause, ...etat }, window.location.origin);
  };
  const majBoutonPause = () => {
    const bouton = active?.carte.querySelector('[data-gallery-pause]');
    if (!bouton) return;
    bouton.querySelector('[data-gallery-pause-icon]').textContent = active.enPause ? '▶' : '❚❚';
    bouton.querySelector('[data-gallery-pause-label]').textContent = active.enPause ? textes.texteLecture : textes.textePause;
    bouton.setAttribute('aria-label', active.enPause ? textes.texteLectureAria : textes.textePauseAria);
    bouton.setAttribute('aria-pressed', String(active.enPause));
  };
  const observateur = typeof IntersectionObserver === 'function' ? new IntersectionObserver(entrees => {
    if (!active) return;
    const entree = entrees.find(item => item.target === active.carte);
    if (!entree) return;
    avancer();
    active.visible = entree.isIntersecting;
  }, { threshold: 0.15 }) : null;

  function arreter(annonce = false) {
    if (!active) return;
    const { carte, iframe, minuteur, vignette } = active;
    window.clearInterval(minuteur);
    observateur?.unobserve(carte);
    iframe.remove();
    vignette.hidden = false;
    carte.classList.remove('is-active');
    carte.querySelector('[data-gallery-stage]').setAttribute('aria-pressed', 'false');
    carte.querySelector('[data-gallery-pause]').hidden = true;
    active = null;
    if (annonce) { annoncer(textes.texteTerminee); carte.querySelector('[data-gallery-stage]').focus(); }
  }

  const demarrer = carte => {
    if (active?.carte === carte) return;
    arreter();
    const type = carte.dataset.galleryCard;
    const nom = carte.dataset.nom || type;
    const scene = carte.querySelector('[data-gallery-stage]');
    const vignette = scene.querySelector('[data-gallery-thumb]');
    const iframe = document.createElement('iframe');
    iframe.src = urlVitrine(type);
    iframe.title = avecNom(textes.texteCadre, nom);
    iframe.setAttribute('allow', 'autoplay');
    vignette.hidden = true;
    scene.append(iframe);
    carte.classList.add('is-active');
    scene.setAttribute('aria-pressed', 'true');
    carte.querySelector('[data-gallery-pause]').hidden = false;
    active = { carte, iframe, vignette, minuteur: 0, dernier: performance.now(), ecoule: 0, enPause: false, visible: true, graine: 1 + Math.floor(Math.random() * 1e6) };
    majBoutonPause();
    iframe.addEventListener('load', () => { envoyer(); iframe.focus(); }, { once: true });
    active.minuteur = window.setInterval(() => { if (!active) return; const actif = enCours(); avancer(); if (actif) envoyer(); }, CADENCE_MS);
    observateur?.observe(carte);
    annoncer(avecNom(textes.texteActive, nom));
  };

  cartes.forEach(carte => {
    const scene = carte.querySelector('[data-gallery-stage]');
    scene.addEventListener('click', event => {
      if (event.target.closest('[data-gallery-pause]')) return;
      if (active?.carte === carte) arreter(true);
      else demarrer(carte);
    });
    scene.addEventListener('keydown', event => {
      if (event.target.closest('[data-gallery-pause]') || !['Enter', ' '].includes(event.key)) return;
      event.preventDefault();
      if (active?.carte === carte) arreter(true);
      else demarrer(carte);
    });
    carte.querySelector('[data-gallery-pause]').addEventListener('click', event => {
      event.stopPropagation();
      if (active?.carte !== carte) return;
      avancer();
      active.enPause = !active.enPause;
      majBoutonPause();
      envoyer(); // Transmet la pause au widget : un lecteur qui anime seul (clips Pioneer) se fige aussi.
    });
  });

  // Échap revient à la vignette, que le focus soit sur la page ou dans le widget.
  const surEchap = event => { if (event.key === 'Escape' && active) { event.preventDefault(); arreter(true); } };
  document.addEventListener('keydown', surEchap);
  const relierEchapCadre = () => { try { active?.iframe.contentWindow?.addEventListener('keydown', surEchap); } catch { /* Cadre de même origine attendu. */ } };
  panneau.addEventListener('load', relierEchapCadre, true);

  document.addEventListener('visibilitychange', () => { if (active) active.dernier = performance.now(); });
  mouvementReduit.addEventListener?.('change', () => { if (active) envoyer(); });
})();
