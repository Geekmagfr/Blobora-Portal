/*
 * CLD-24 — Commandes de conduite du simulateur : mode lié ou libre, sélecteur R · N · 1 … n
 * avec rapport engagé en surbrillance, bouton Auto. Partagé par le poste de travail et la page
 * Contrôle d'une session en ligne. Le calcul est délégué à BloboraTransmission (module pur).
 */
(() => {
  'use strict';

  const T = window.BloboraTransmission;
  if (!T) return;

  const lireTextes = root => {
    try { return JSON.parse(root.dataset.driveTexts || '{}'); } catch { return {}; }
  };

  /** Profil du pack courant (powertrain.json validé) ou profil synthétique. */
  const profilDuPack = pack => {
    const brut = pack && typeof pack === 'object' ? pack.powertrain : null;
    if (!brut) return T.DEFAULT_PROFILE;
    const resultat = T.parsePowertrain(brut);
    return resultat.ok ? resultat.profile : T.DEFAULT_PROFILE;
  };

  /**
   * @param {object} options
   * @param {HTMLElement} options.root         conteneur [data-drive-controls]
   * @param {HTMLInputElement} options.speed   curseur de vitesse
   * @param {HTMLInputElement} options.rpm     curseur de régime
   * @param {object} options.profile           profil de transmission
   * @param {(fields: object) => void} options.onState  état à diffuser
   * @param {object} [options.initial]         dernier état connu
   */
  function mount({ root, speed, rpm, profile, onState, initial = {} }) {
    const textes = lireTextes(root);
    const t = (cle, valeur) => (textes[cle] || cle).replace('%s', valeur ?? '');
    const gearsBox = root.querySelector('[data-drive-gears]');
    const autoButton = root.querySelector('[data-drive-auto]');
    const statusLine = root.querySelector('[data-drive-status]');
    const profileLine = root.querySelector('[data-drive-profile]');
    const announcer = root.querySelector('[data-drive-announce]');
    const modeInputs = [...root.querySelectorAll('[data-drive-mode]')];
    const rpmOutput = root.ownerDocument.querySelector(`[for="${rpm?.id}"] output`);

    let courant = profile;
    let mode = 'linked';
    let gear = initial.gear ?? 'N';
    let gearMode = initial.gearMode === 'manual' ? 'manual' : 'auto';
    let driveStatus = initial.driveStatus || 'neutral';
    let dernierAnnonce = null;
    // La voiture recule : en R, ou au point mort juste après R, tant que la vitesse n'est pas nulle.
    let enArriere = gear === 'R' && Number(speed?.value || 0) > 0;
    let alerte = '';

    const libelleRapport = valeur => valeur === 'R' ? t('marche_arriere') : valeur === 'N' ? t('point_mort') : t('rapport_n', String(valeur));

    const appliquerLimites = () => {
      const limites = T.limitsFor(courant);
      if (speed) speed.max = String(limites.speedKph);
      if (rpm) rpm.max = String(limites.rpm);
    };

    const construireBoutons = () => {
      gearsBox.replaceChildren(...T.gearsFor(courant).map(valeur => {
        const bouton = root.ownerDocument.createElement('button');
        bouton.type = 'button';
        bouton.className = 'cloud-drive__gear';
        bouton.setAttribute('role', 'radio');
        bouton.dataset.gear = String(valeur);
        bouton.textContent = String(valeur);
        bouton.setAttribute('aria-label', libelleRapport(valeur));
        bouton.addEventListener('click', () => choisirRapport(valeur));
        return bouton;
      }));
      profileLine.textContent = courant.synthetic ? t('profil_synthetique') : t('profil_pack', courant.label);
    };

    const afficher = () => {
      const boutons = [...gearsBox.querySelectorAll('[data-gear]')];
      boutons.forEach(bouton => {
        const actif = bouton.dataset.gear === String(gear);
        bouton.setAttribute('aria-checked', String(actif));
        bouton.tabIndex = actif ? 0 : -1;
      });
      if (!boutons.some(bouton => bouton.tabIndex === 0) && boutons[0]) boutons[0].tabIndex = 0;
      autoButton.setAttribute('aria-pressed', String(gearMode === 'auto'));
      autoButton.disabled = mode !== 'linked';
      root.dataset.driveMode = mode;
      modeInputs.forEach(input => { input.checked = input.value === mode; });
      if (rpm) {
        rpm.disabled = mode === 'linked';
        rpm.setAttribute('aria-describedby', statusLine.id);
      }
      const etat = mode === 'linked' ? t('etat_' + driveStatus) : t('etat_libre');
      statusLine.textContent = (gearMode === 'auto' && mode === 'linked' ? t('badge_auto') : t('badge_manuel')) + ' · ' + etat + (alerte ? ' — ' + alerte : '');
      statusLine.classList.toggle('cloud-drive__status--alerte', alerte !== '');
      if (announcer && dernierAnnonce !== null && dernierAnnonce !== String(gear)) announcer.textContent = t('annonce_rapport', libelleRapport(gear));
      dernierAnnonce = String(gear);
    };

    const recalculer = (vitesse = Number(speed?.value || 0)) => {
      const etat = T.compute(courant, { speedKph: vitesse, gear, gearMode });
      gear = etat.gear;
      gearMode = etat.gearMode;
      driveStatus = etat.driveStatus;
      enArriere = etat.speedKph > 0 && (gear === 'R' || (gear === 'N' && enArriere));
      if (speed && Number(speed.value) !== etat.speedKph) speed.value = String(etat.speedKph);
      if (rpm) rpm.value = String(etat.rpm ?? 0);
      if (rpmOutput) rpmOutput.textContent = etat.rpm === null ? '—' : String(etat.rpm);
      afficher();
      onState({ speedKph: etat.speedKph, rpm: etat.rpm, gear, gearMode, driveStatus });
    };

    /** Règle 8 : refuse d'engager ou de quitter la marche arrière en roulant (mode lié seulement). */
    const refuser = cible => {
      if (mode !== 'linked') return false;
      const motif = T.shiftRefusal({ from: gear, to: cible, speedKph: Number(speed?.value || 0), reversing: enArriere });
      if (!motif) return false;
      alerte = t('refus_marche_arriere');
      afficher();
      if (announcer) announcer.textContent = alerte;
      const bouton = gearsBox.querySelector(`[data-gear="${gear}"]`);
      if (bouton && gearsBox.contains(root.ownerDocument.activeElement)) bouton.focus();
      return true;
    };

    function choisirRapport(valeur) {
      if (refuser(valeur)) return;
      alerte = '';
      gear = valeur;
      gearMode = 'manual';
      if (mode === 'linked') recalculer();
      else { afficher(); onState({ gear, gearMode }); }
    }

    autoButton.addEventListener('click', () => {
      if (mode !== 'linked' || refuser('auto')) return;
      alerte = '';
      gearMode = 'auto';
      recalculer();
    });

    modeInputs.forEach(input => input.addEventListener('change', () => {
      if (!input.checked) return;
      mode = input.value === 'free' ? 'free' : 'linked';
      if (mode === 'linked') recalculer();
      else afficher();
    }));

    gearsBox.addEventListener('keydown', event => {
      const boutons = [...gearsBox.querySelectorAll('[data-gear]')];
      const index = boutons.indexOf(root.ownerDocument.activeElement);
      if (index < 0) return;
      const pas = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[event.key];
      let cible = null;
      if (pas) cible = boutons[(index + pas + boutons.length) % boutons.length];
      else if (event.key === 'Home') cible = boutons[0];
      else if (event.key === 'End') cible = boutons[boutons.length - 1];
      if (!cible) return;
      event.preventDefault();
      cible.focus();
      const valeur = cible.dataset.gear;
      choisirRapport(valeur === 'R' || valeur === 'N' ? valeur : Number(valeur));
    });

    speed?.addEventListener('input', () => {
      if (mode === 'linked') recalculer();
      else onState({ speedKph: Number(speed.value) });
    });
    rpm?.addEventListener('input', () => {
      if (mode !== 'free') return;
      if (rpmOutput) rpmOutput.textContent = rpm.value;
      onState({ rpm: Number(rpm.value) });
    });

    construireBoutons();
    appliquerLimites();
    afficher();

    return {
      /** Remplace le profil (import d'un pack) et recalcule l'état lié. */
      setProfile(profil) {
        courant = profil;
        if (Number.isInteger(gear) && gear > courant.gears.length) { gear = 'N'; gearMode = 'auto'; }
        construireBoutons();
        appliquerLimites();
        if (mode === 'linked') recalculer();
        else afficher();
      },
      /** Reflète un état reçu d'un autre onglet ou du serveur, sans le rediffuser. */
      reflect(state) {
        if (!state || typeof state !== 'object') return;
        if (state.gear === 'R' || state.gear === 'N' || Number.isInteger(state.gear)) gear = state.gear;
        if (state.gearMode === 'auto' || state.gearMode === 'manual') gearMode = state.gearMode;
        if (T.STATUSES.includes(state.driveStatus)) driveStatus = state.driveStatus;
        if (Number.isFinite(state.speedKph)) enArriere = state.speedKph > 0 && (gear === 'R' || (gear === 'N' && enArriere));
        if (rpmOutput) rpmOutput.textContent = state.rpm === null ? '—' : String(state.rpm ?? rpmOutput.textContent);
        afficher();
      },
      get mode() { return mode; },
      get profile() { return courant; },
    };
  }

  window.BloboraDriveControls = Object.freeze({ mount, profilDuPack });
})();
