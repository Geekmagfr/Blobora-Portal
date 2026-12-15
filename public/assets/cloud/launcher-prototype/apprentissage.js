// Blobora Portal (CLD-28) — menus et parcours d'apprentissage du Launcher (LCH-25 à LCH-27, Automotive).
// Démonstration : aucun autoradio ni boîtier CAN n'est lu. Les gestes viennent des ouvrants du simulateur
// ou du bouton « Simuler le geste ». Les états sont gardés dans ce navigateur, rien n'est envoyé.
(root => {
  'use strict';

  const CLE = 'blobora.launcher.apprentissage';
  const REPOS_MS = 8000;
  const AIDE_MS = 12000;
  const STABLE_MS = 1500;

  const ELEMENTS = Object.freeze({
    fl: { nom: 'Porte avant gauche', ouvrir: 'Ouvrez la porte avant gauche', fermer: 'Refermez la porte avant gauche', signal: 'vehicle.doors.driver' },
    fr: { nom: 'Porte avant droite', ouvrir: 'Ouvrez la porte avant droite', fermer: 'Refermez la porte avant droite', signal: 'vehicle.doors.passenger' },
    rl: { nom: 'Porte arrière gauche', ouvrir: 'Ouvrez la porte arrière gauche', fermer: 'Refermez la porte arrière gauche', signal: 'vehicle.doors.rearLeft' },
    rr: { nom: 'Porte arrière droite', ouvrir: 'Ouvrez la porte arrière droite', fermer: 'Refermez la porte arrière droite', signal: 'vehicle.doors.rearRight' },
    trunk: { nom: 'Coffre', ouvrir: 'Ouvrez le coffre', fermer: 'Refermez le coffre', signal: 'vehicle.tailgate' },
    hood: { nom: 'Capot', ouvrir: 'Ouvrez le capot', fermer: 'Refermez le capot', signal: 'vehicle.hood' },
    reverse: { nom: 'Marche arrière', ouvrir: 'Passez la marche arrière', fermer: 'Revenez au point mort', signal: 'vehicle.gear.reverse' },
    lights: { nom: 'Feux', ouvrir: 'Allumez les feux de croisement', fermer: 'Éteignez les feux', signal: 'vehicle.lights.lowBeam' }
  });
  const VALEURS = Object.freeze({
    odo: { nom: 'Kilométrage total', unite: 'km', min: 0, max: 1500000 },
    outside: { nom: 'Température extérieure', unite: '°C', min: -50, max: 70 },
    range: { nom: 'Autonomie', unite: 'km', min: 0, max: 2500 },
    fuel: { nom: 'Carburant restant', unite: 'L', min: 0, max: 150 },
    battery: { nom: 'Batterie', unite: 'V', min: 5, max: 30 },
    rpm: { nom: 'Régime moteur', unite: 'tr/min', min: 0, max: 9000 },
    cons: { nom: 'Consommation moyenne', unite: 'L/100 km', min: 0, max: 60 },
    avg: { nom: 'Vitesse moyenne', unite: 'km/h', min: 0, max: 250 }
  });
  const ETATS = Object.freeze({ trouve: 'Trouvé', probable: 'Probable : refaites un relevé avec une autre valeur' });

  const etapesPour = portes => Object.keys(ELEMENTS).filter(cle => portes === 5 || !['rl', 'rr'].includes(cle));

  /** Parcours guidé, sans affichage : repos, puis chaque élément actionné et relâché. */
  const creerParcours = (portes, debut) => {
    const etapes = etapesPour(portes);
    const reconnus = [];
    let phase = 'repos';
    let index = 0;
    let depuis = debut;
    let vu = null;
    const suivre = maintenant => {
      index += 1; depuis = maintenant; vu = null;
      phase = index < etapes.length ? 'ouvrir' : 'fini';
    };
    const finirPhase = (maintenant, detecte) => {
      if (phase === 'ouvrir') { phase = 'fermer'; depuis = maintenant; vu = null; parcours.ouvert = detecte; return; }
      if (phase !== 'fermer') return;
      if (detecte && parcours.ouvert) reconnus.push(etapes[index]);
      suivre(maintenant);
    };
    const parcours = {
      etapes, reconnus, ouvert: false,
      get phase() { return phase; },
      get index() { return index; },
      get cle() { return etapes[index] ?? null; },
      resteRepos: maintenant => Math.max(0, REPOS_MS - (maintenant - depuis)),
      aideUtile: maintenant => ['ouvrir', 'fermer'].includes(phase) && maintenant - depuis >= AIDE_MS,
      /** Un élément a changé d'état. */
      observer: (cle, actif, maintenant) => {
        if (cle !== etapes[index] || !['ouvrir', 'fermer'].includes(phase)) return;
        vu = actif === (phase === 'ouvrir') ? maintenant : null;
      },
      avancer: maintenant => {
        if (phase === 'repos') { if (maintenant - depuis >= REPOS_MS) { phase = 'ouvrir'; depuis = maintenant; } return; }
        if (vu !== null && maintenant - vu >= STABLE_MS) finirPhase(maintenant, true);
      },
      /** « C'est fait » : avance même si rien n'a été vu, sans rien inventer. */
      confirmer: maintenant => { if (['ouvrir', 'fermer'].includes(phase)) finirPhase(maintenant, vu !== null); },
      passer: maintenant => { if (['ouvrir', 'fermer'].includes(phase)) suivre(maintenant); }
    };
    return parcours;
  };

  const lireNombre = texte => {
    const propre = String(texte).trim().replace(/\s/g, '').replace(',', '.');
    return /^-?\d+(\.\d+)?$/.test(propre) ? Number(propre) : null;
  };

  /** Même règle que le Launcher : un second relevé de valeur différente confirme, un kilométrage exact suffit. */
  const releverValeur = (cle, valeur, precedent) => {
    if (cle === 'odo' && valeur >= 1000) return { etat: 'trouve', valeur };
    if (precedent?.etat === 'trouve' || (precedent && precedent.valeur !== valeur)) return { etat: 'trouve', valeur };
    return { etat: 'probable', valeur };
  };

  const lireEtat = texte => {
    const vide = { portes: [], valeurs: {}, application: null };
    try {
      const lu = JSON.parse(texte || 'null');
      if (!lu || typeof lu !== 'object') return vide;
      const valeurs = {};
      Object.entries(lu.valeurs && typeof lu.valeurs === 'object' ? lu.valeurs : {}).forEach(([cle, releve]) => {
        if (Object.hasOwn(VALEURS, cle) && Object.hasOwn(ETATS, releve?.etat) && Number.isFinite(releve.valeur) && releve.valeur >= VALEURS[cle].min && releve.valeur <= VALEURS[cle].max) valeurs[cle] = { etat: releve.etat, valeur: releve.valeur };
      });
      return {
        portes: Array.isArray(lu.portes) ? Object.keys(ELEMENTS).filter(cle => lu.portes.includes(cle)) : [],
        valeurs,
        application: Number.isInteger(lu.application) && lu.application > 0 && lu.application < 20 ? lu.application : null
      };
    } catch { return vide; }
  };

  const api = Object.freeze({ ELEMENTS, VALEURS, REPOS_MS, AIDE_MS, STABLE_MS, etapesPour, creerParcours, lireNombre, releverValeur, lireEtat });
  if (typeof module === 'object' && module.exports) { module.exports = api; return; }

  const volet = document.querySelector('[data-apprentissage]');
  if (!volet || typeof root.BLOBORA_VITRINE === 'string') { root.BloboraApprentissage = Object.freeze({ ouvrants() {}, fermer() {} }); return; }
  const corps = volet.querySelector('[data-apprentissage-corps]');
  const titre = volet.querySelector('h2');
  let etat = lireEtat((() => { try { return localStorage.getItem(CLE); } catch { return null; } })());
  let parcours = null;
  let minuteur = 0;
  let ouvrants = {};

  const enregistrer = () => { try { localStorage.setItem(CLE, JSON.stringify(etat)); } catch { /* Les menus restent utilisables sans stockage local. */ } };
  const creer = (balise, classe, texte) => {
    const element = document.createElement(balise);
    if (classe) element.className = classe;
    if (texte !== undefined) element.textContent = texte;
    return element;
  };
  const bouton = (texte, action, principal = false) => {
    const element = creer('button', principal ? 'choice apprentissage__principal' : 'choice', texte);
    element.type = 'button';
    element.addEventListener('click', action);
    return element;
  };
  const rangee = (...elements) => { const ligne = creer('div', 'apprentissage__actions'); ligne.append(...elements); return ligne; };
  const arreter = () => { window.clearInterval(minuteur); minuteur = 0; parcours = null; };
  const page = (nom, ...elements) => {
    titre.textContent = nom;
    corps.replaceChildren(...elements);
    volet.scrollTop = 0;
    corps.querySelector('button, input')?.focus();
  };
  const retour = () => bouton('‹ Portes et ordinateur de bord', menu);

  const entree = (nom, detail, badge, action) => {
    const ligne = creer('button', 'apprentissage__entree');
    ligne.type = 'button';
    const textes = creer('span', 'apprentissage__textes');
    textes.append(creer('strong', '', nom), creer('small', '', detail));
    ligne.append(textes, creer('span', 'apprentissage__badge', badge));
    ligne.addEventListener('click', action);
    return ligne;
  };

  const menu = () => {
    arreter();
    const trouvees = Object.values(etat.valeurs).filter(releve => releve.etat === 'trouve').length;
    const elements = [];
    if (!etat.portes.length) elements.push(creer('p', 'apprentissage__alerte', 'Portes pas encore reconnues : ouvrez une porte. Si rien ne s’affiche, lancez l’apprentissage.'));
    elements.push(
      entree('Apprendre ma voiture', 'Portes, coffre, capot, marche arrière et feux', etat.portes.length ? `Appris · ${etat.portes.length}` : '3 min', presenterPortes),
      entree('Ordinateur de bord sans application', 'Recopiez le tableau de bord, le Launcher retrouve les valeurs', trouvees ? `Trouvées · ${trouvees}` : '2 min', presenterValeurs),
      entree('Ordinateur de bord de l’application véhicule', 'Montrez une fois où lire, le Launcher relit ensuite seul', etat.application ? `Appris · ${etat.application}` : '2 min', presenterApplication),
      creer('p', 'drawer-intro', 'Sur l’autoradio, le Launcher lit ce que le boîtier CAN et l’autoradio ont déjà décodé. Il n’envoie rien au véhicule.')
    );
    page('Portes et ordinateur de bord', ...elements);
  };

  /* Apprendre ma voiture */

  const presenterPortes = () => {
    arreter();
    const elements = [
      retour(),
      creer('p', 'apprentissage__texte', 'Ouvrez puis refermez chaque porte quand l’écran vous le demande. Le Launcher repère ce qui change dans l’autoradio. Comptez trois minutes.'),
      creer('p', 'drawer-intro', 'Voiture à l’arrêt, frein à main serré, contact mis. Commencez toutes portes fermées et feux éteints.'),
      creer('p', 'apprentissage__texte', 'Combien de portes a votre voiture ?'),
      rangee(bouton('3 portes', () => lancer(3), true), bouton('5 portes', () => lancer(5), true))
    ];
    if (etat.portes.length) elements.push(bouton('Oublier ce qui a été appris', () => { etat.portes = []; enregistrer(); presenterPortes(); }));
    page('Apprendre ma voiture', ...elements);
  };

  const lancer = portes => {
    arreter();
    const courant = creerParcours(portes, performance.now());
    parcours = courant;
    const points = creer('p', 'apprentissage__points');
    const consigne = creer('p', 'apprentissage__consigne');
    consigne.setAttribute('role', 'status');
    const aide = creer('p', 'drawer-intro');
    const simuler = bouton('Simuler le geste', () => courant.observer(courant.cle, courant.phase === 'ouvrir', performance.now()));
    const ecrire = (element, texte) => { if (element.textContent !== texte) element.textContent = texte; };
    const actualiser = () => {
      const maintenant = performance.now();
      courant.avancer(maintenant);
      if (courant.phase === 'fini') { resultat(courant); return; }
      ecrire(points, `Étape ${courant.index + 1} sur ${courant.etapes.length}   ${courant.etapes.map((cle, rang) => (courant.reconnus.includes(cle) ? '✓' : rang < courant.index ? '–' : rang === courant.index ? '●' : '○')).join(' ')}`);
      const repos = courant.phase === 'repos';
      simuler.disabled = repos;
      ecrire(consigne, repos ? 'Ne touchez à rien' : ELEMENTS[courant.cle][courant.phase]);
      ecrire(aide, repos ? `Observation au repos : encore ${Math.ceil(courant.resteRepos(maintenant) / 1000)} s.`
        : courant.aideUtile(maintenant) ? 'Rien n’a été repéré. Si c’est déjà fait, touchez « C’est fait ». Si votre voiture n’a pas cet élément, touchez « Passer ».'
          : 'L’écran avance seul dès que le changement est repéré.');
    };
    page('Apprendre ma voiture', points, consigne, aide,
      rangee(bouton('C’est fait', () => { courant.confirmer(performance.now()); actualiser(); }, true), bouton('Passer', () => { courant.passer(performance.now()); actualiser(); }), bouton('Arrêter', presenterPortes)),
      creer('p', 'apprentissage__demo', 'Démonstration : actionnez les ouvrants du simulateur, ou utilisez ce bouton.'), simuler);
    minuteur = window.setInterval(actualiser, 250);
    actualiser();
  };

  const resultat = courant => {
    arreter();
    const liste = creer('ul', 'apprentissage__liste');
    courant.etapes.forEach(cle => {
      const reconnu = courant.reconnus.includes(cle);
      liste.append(creer('li', reconnu ? 'est-reconnu' : '', `${reconnu ? '✓' : '–'} ${ELEMENTS[cle].nom}${reconnu ? '' : ' : non reconnu'}`));
    });
    const actions = [bouton('Recommencer', presenterPortes)];
    if (courant.reconnus.length) actions.unshift(bouton('Enregistrer', () => {
      etat.portes = Object.keys(ELEMENTS).filter(cle => etat.portes.includes(cle) || courant.reconnus.includes(cle));
      enregistrer();
      menu();
    }, true));
    page(courant.reconnus.length ? `${courant.reconnus.length} élément(s) sur ${courant.etapes.length} reconnu(s)` : 'Rien n’a été reconnu', liste, rangee(...actions));
  };

  /* Ordinateur de bord sans application */

  const presenterValeurs = () => {
    arreter();
    const formulaire = creer('form', 'apprentissage__valeurs');
    formulaire.noValidate = true;
    const champs = {};
    Object.entries(VALEURS).forEach(([cle, valeur]) => {
      const ligne = creer('label', 'apprentissage__valeur');
      const textes = creer('span', 'apprentissage__textes');
      textes.append(creer('strong', '', valeur.nom), creer('small', '', etat.valeurs[cle] ? ETATS[etat.valeurs[cle].etat] : 'Pas encore cherché'));
      const champ = creer('input');
      champ.type = 'text';
      champ.inputMode = 'decimal';
      champ.maxLength = 10;
      champs[cle] = champ;
      ligne.append(textes, champ, creer('span', 'apprentissage__unite', valeur.unite));
      formulaire.append(ligne);
    });
    const message = creer('p', 'apprentissage__texte');
    message.setAttribute('role', 'status');
    const chercher = creer('button', 'choice apprentissage__principal', 'Chercher');
    chercher.type = 'submit';
    formulaire.append(message, rangee(chercher, bouton('Oublier les relevés', () => { etat.valeurs = {}; enregistrer(); presenterValeurs(); })));
    formulaire.addEventListener('submit', event => {
      event.preventDefault();
      const saisies = Object.entries(champs).filter(([, champ]) => champ.value.trim() !== '').map(([cle, champ]) => [cle, lireNombre(champ.value)]);
      const fausses = saisies.filter(([cle, valeur]) => valeur === null || valeur < VALEURS[cle].min || valeur > VALEURS[cle].max);
      if (fausses.length) { message.textContent = `Valeur à corriger : ${fausses.map(([cle]) => VALEURS[cle].nom).join(', ')}.`; return; }
      if (!saisies.length) { message.textContent = 'Saisissez au moins une valeur.'; return; }
      saisies.forEach(([cle, valeur]) => { etat.valeurs[cle] = releverValeur(cle, valeur, etat.valeurs[cle]); });
      enregistrer();
      const trouvees = saisies.filter(([cle]) => etat.valeurs[cle].etat === 'trouve').length;
      presenterValeurs();
      corps.querySelector('.apprentissage__valeurs [role="status"]').textContent = `${trouvees} valeur(s) trouvée(s) sur ${saisies.length}. ${trouvees < saisies.length ? 'Refaites un relevé quand les autres auront changé.' : 'Sur l’autoradio, elles s’affichent sur l’accueil.'}`;
    });
    page('Ordinateur de bord sans application', retour(),
      creer('p', 'apprentissage__texte', 'Recopiez ce qu’affiche le tableau de bord. Le Launcher cherche ces nombres parmi les données de l’autoradio. Laissez vide ce que vous ne voyez pas.'),
      creer('p', 'apprentissage__demo', 'Démonstration : la recherche est simulée, toute valeur plausible est considérée comme lue.'), formulaire);
  };

  /* Ordinateur de bord de l'application véhicule */

  const presenterApplication = () => {
    arreter();
    const elements = [
      retour(),
      creer('p', 'apprentissage__texte', 'Si votre autoradio a une application qui affiche l’ordinateur de bord, montrez une fois au Launcher comment y aller. Il relira ensuite ces valeurs lui-même.'),
      creer('p', 'drawer-intro', 'Sur l’autoradio, Android demande d’abord d’autoriser la lecture de l’écran. Seule l’application choisie est lue ; rien n’est envoyé. Android 7 ou plus récent.'),
      creer('p', 'apprentissage__alerte', 'Vos gestes seront rejoués à chaque lecture : ouvrez seulement des pages, ne touchez aucun bouton qui commande la voiture.'),
      creer('p', 'apprentissage__texte', 'Choisissez l’application'),
      bouton('Infos véhicule   ·   Probable', capturer)
    ];
    if (etat.application) elements.push(bouton('Oublier', () => { etat.application = null; enregistrer(); presenterApplication(); }));
    page('Ordinateur de bord de l’application véhicule', ...elements);
  };

  const exemples = [['Autonomie', '512 km', 'Autonomie'], ['Conso. moy.', '5,6 L/100 km', 'Consommation moyenne'], ['Ext.', '12 °C', 'Température extérieure']];

  const capturer = () => {
    const ecran = creer('div', 'apprentissage__application');
    ecran.append(creer('strong', '', 'Infos véhicule (application fictive)'));
    exemples.forEach(([libelle, valeur]) => { const ligne = creer('p', ''); ligne.append(creer('span', '', libelle), creer('b', '', valeur)); ecran.append(ligne); });
    const message = creer('p', 'apprentissage__texte', 'Allez à la page de l’ordinateur de bord, puis touchez « Capturer ».');
    message.setAttribute('role', 'status');
    let capturee = false;
    page('Capture', ecran, message, rangee(
      bouton('Capturer', () => { capturee = true; message.textContent = `${exemples.length} valeur(s) lue(s). Ouvrez une autre page ou touchez « Terminer ».`; }, true),
      bouton('Terminer', () => { if (capturee) verifier(); else presenterApplication(); })));
  };

  const verifier = () => {
    const choix = exemples.map(([libelle, valeur, sens]) => {
      const ligne = creer('label', 'apprentissage__valeur');
      const textes = creer('span', 'apprentissage__textes');
      textes.append(creer('strong', '', valeur), creer('small', '', libelle));
      const liste = creer('select');
      ['Ignorer', ...Object.values(VALEURS).map(element => element.nom)].forEach(nom => liste.add(new Option(nom, nom, nom === sens, nom === sens)));
      ligne.append(textes, liste);
      return { ligne, liste };
    });
    const alerte = creer('p', 'apprentissage__alerte');
    alerte.setAttribute('role', 'alert');
    alerte.hidden = true;
    page('Vérifiez ce que le Launcher a compris', creer('p', 'drawer-intro', 'Corrigez ou ignorez ce qui est faux.'), ...choix.map(({ ligne }) => ligne), alerte, rangee(
      bouton('Enregistrer', () => {
        const gardes = choix.map(({ liste }) => liste.value).filter(nom => nom !== 'Ignorer');
        const probleme = !gardes.length ? 'Gardez au moins une valeur.' : new Set(gardes).size < gardes.length ? 'Une même signification est choisie deux fois.' : '';
        alerte.textContent = probleme;
        alerte.hidden = !probleme;
        if (probleme) return;
        etat.application = gardes.length;
        enregistrer();
        menu();
      }, true), bouton('Abandonner', presenterApplication)));
  };

  root.BloboraApprentissage = Object.freeze({
    ouvrir: menu,
    /** Fermeture du volet : un parcours en cours est abandonné, rien n'est enregistré. */
    fermer: arreter,
    /** États `vehicle.*` du simulateur. */
    ouvrants: nouveaux => {
      const maintenant = performance.now();
      Object.entries(ELEMENTS).forEach(([cle, { signal }]) => {
        if (typeof nouveaux?.[signal] === 'boolean' && nouveaux[signal] !== ouvrants[signal]) parcours?.observer(cle, nouveaux[signal], maintenant);
      });
      ouvrants = { ...nouveaux };
    }
  });
})(typeof window === 'object' ? window : globalThis);
