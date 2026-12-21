/*
 * Page « Calcul mental » (module Vie scolaire, SCO-10) : réglages, une opération à la fois, puis score
 * et animation de Blobby. Tout se passe dans le navigateur : rien n'est envoyé ni enregistré.
 */
'use strict';
(() => {
    const racine = document.querySelector('[data-calcul-mental]');
    const moteur = window.CalculMental;
    if (!racine || !moteur) {
        return;
    }
    const PAUSE_JUSTE = 900;
    const PAUSE_ERREUR = 2000;
    const PAS = 100;
    const textes = JSON.parse(racine.dataset.textes);
    const el = (nom) => racine.querySelector(`[data-cm="${nom}"]`);
    const ecrire = (cle, valeurs = {}) => Object.entries(valeurs).reduce((t, [nom, v]) => t.replaceAll(`{${nom}}`, String(v)), textes[cle]);

    const ecrans = { reglages: el('reglages'), jeu: el('jeu'), fin: el('fin') };
    const reglages = ecrans.reglages;
    const saisie = el('saisie');
    const champ = el('champ');
    const boutonsChoix = Array.from(racine.querySelectorAll('[data-cm-choix]'));
    let partie = null;
    let minuterie = null;
    let suite = null;
    let animation = null;
    let pageCachee = document.hidden;

    const montrer = (nom) => {
        Object.entries(ecrans).forEach(([cle, ecran]) => { ecran.hidden = cle !== nom; });
        const titre = ecrans[nom].querySelector('[data-cm-titre]');
        titre.focus({ preventScroll: true });
        // La liste des opérations laisse la place au jeu : sur téléphone, l'opération reste au-dessus du clavier.
        el('operations').hidden = nom !== 'reglages';
        ecrans[nom].scrollIntoView({ block: 'start' });
    };

    // --- Réglages -------------------------------------------------------------------------------

    const tablesChoisies = () => Array.from(reglages.querySelectorAll('[name="tables"]:checked'), (c) => Number(c.value));
    const valeur = (nom) => reglages.elements[nom].value;

    const adapterReglages = () => {
        const nombre = tablesChoisies().length;
        el('bloc-ordre').hidden = nombre > 1;
        el('bloc-nombre').hidden = nombre < 2;
        el('bloc-secondes').hidden = valeur('chrono') !== 'oui';
        if (nombre > 0) {
            el('erreur-tables').hidden = true;
        }
    };
    reglages.addEventListener('change', adapterReglages);
    el('toutes').addEventListener('click', () => {
        const cases = Array.from(reglages.querySelectorAll('[name="tables"]'));
        const cocher = cases.some((c) => !c.checked);
        cases.forEach((c) => { c.checked = cocher; });
        adapterReglages();
    });
    reglages.addEventListener('submit', (evenement) => {
        evenement.preventDefault();
        const tables = tablesChoisies();
        if (tables.length === 0) {
            el('erreur-tables').hidden = false;
            reglages.querySelector('[name="tables"]').focus();
            return;
        }
        const choix = {
            tables,
            ordre: valeur('ordre'),
            nombre: Number(valeur('nombre')),
            qcm: valeur('reponse') === 'qcm',
            secondes: valeur('chrono') === 'oui' ? Number(valeur('secondes')) : 0,
        };
        demarrer(choix, moteur.creerQuestions(choix));
    });

    // --- Partie ---------------------------------------------------------------------------------

    const arreterMinuteries = () => {
        clearInterval(minuterie);
        clearTimeout(suite);
        minuterie = null;
        suite = null;
    };

    const demarrer = (choix, questions) => {
        arreterMinuteries();
        partie = { choix, questions, numero: 0, bonnes: 0, erreurs: [], attend: false };
        saisie.hidden = choix.qcm;
        el('choix').hidden = !choix.qcm;
        el('temps').hidden = choix.secondes === 0;
        montrer('jeu');
        poser();
    };

    const afficherAvancee = () => {
        const total = partie.questions.length;
        el('avancee').textContent = ecrire('avancee', { numero: Math.min(partie.numero + 1, total), total });
        el('bonnes').textContent = ecrire('bonnes', { nombre: partie.bonnes });
        el('progression').style.width = `${(partie.numero / total) * 100}%`;
    };

    const poser = () => {
        const q = partie.questions[partie.numero];
        partie.attend = true;
        partie.depuis = performance.now();
        afficherAvancee();
        el('operation').textContent = `${q.texte} = ?`;
        el('retour').textContent = '';
        el('carte').dataset.etat = '';
        el('continuer').hidden = true;
        if (partie.choix.qcm) {
            const choix = moteur.creerChoix(q);
            boutonsChoix.forEach((b, i) => {
                b.querySelector('[data-cm-valeur]').textContent = String(choix[i]);
                b.dataset.valeur = String(choix[i]);
                b.dataset.etat = '';
                b.removeAttribute('aria-disabled');
            });
        } else {
            champ.value = '';
            champ.readOnly = false;
            champ.focus({ preventScroll: true });
        }
        if (partie.choix.secondes > 0) {
            lancerChronometre();
        }
    };

    const afficherTemps = (reste, duree) => {
        const barre = el('barre-temps');
        barre.style.width = `${(reste / duree) * 100}%`;
        barre.style.backgroundColor = moteur.couleurDuTemps(reste / duree);
        el('secondes-restantes').textContent = ecrire('secondes', { nombre: Math.ceil(reste / 1000) });
    };

    /** Le temps ne s'écoule pas quand la page est cachée (autre onglet, téléphone en veille). */
    const lancerChronometre = () => {
        const duree = partie.choix.secondes * 1000;
        let reste = duree;
        let dernier = performance.now();
        afficherTemps(reste, duree);
        minuterie = setInterval(() => {
            const maintenant = performance.now();
            reste = Math.max(0, reste - moteur.tempsEcoule(maintenant - dernier, document.hidden || pageCachee, PAS));
            pageCachee = document.hidden;
            dernier = maintenant;
            afficherTemps(reste, duree);
            if (reste === 0) {
                repondre(null);
            }
        }, PAS);
    };

    // Retenu jusqu'au passage suivant du chronomètre, même si celui-ci était suspendu pendant l'absence.
    document.addEventListener('visibilitychange', () => { pageCachee = true; });

    /** @param donnee nombre répondu, ou null quand le temps est écoulé */
    const repondre = (donnee) => {
        if (!partie || !partie.attend) {
            return;
        }
        arreterMinuteries();
        partie.attend = false;
        partie.depuis = performance.now();
        const q = partie.questions[partie.numero];
        const juste = donnee === q.resultat;
        const solution = `${q.texte} = ${q.resultat}`.replaceAll(' ', '\u00a0');
        if (juste) {
            partie.bonnes += 1;
        } else {
            partie.erreurs.push({ question: q, donnee });
        }
        el('operation').textContent = solution;
        el('carte').dataset.etat = juste ? 'juste' : 'erreur';
        el('retour').textContent = juste ? ecrire('juste') : ecrire(donnee === null ? 'temps_ecoule' : 'erreur', { solution });
        champ.readOnly = true;
        boutonsChoix.forEach((b) => {
            b.setAttribute('aria-disabled', 'true');
            if (Number(b.dataset.valeur) === q.resultat) {
                b.dataset.etat = 'juste';
            } else if (Number(b.dataset.valeur) === donnee) {
                b.dataset.etat = 'erreur';
            }
        });
        el('bonnes').textContent = ecrire('bonnes', { nombre: partie.bonnes });
        el('continuer').hidden = juste;
        suite = setTimeout(avancer, juste ? PAUSE_JUSTE : PAUSE_ERREUR);
    };

    const avancer = () => {
        arreterMinuteries();
        if (!partie || partie.attend) {
            return;
        }
        partie.numero += 1;
        if (partie.numero < partie.questions.length) {
            if (document.activeElement === el('continuer')) {
                el('operation').focus({ preventScroll: true });
            }
            poser();
        } else {
            terminer();
        }
    };

    /** Évite qu'un double appui passe la correction ou réponde à la question suivante. */
    const tropTot = () => performance.now() - partie.depuis < 300;

    saisie.addEventListener('submit', (evenement) => {
        evenement.preventDefault();
        if (!partie || tropTot()) {
            return;
        }
        if (!partie.attend) {
            avancer();
            return;
        }
        const donnee = moteur.lireReponse(champ.value);
        if (donnee === null) {
            el('retour').textContent = ecrire('saisie_invalide');
            champ.focus();
            return;
        }
        repondre(donnee);
    });
    boutonsChoix.forEach((b) => b.addEventListener('click', () => {
        if (partie && !tropTot()) {
            repondre(Number(b.dataset.valeur));
        }
    }));
    el('continuer').addEventListener('click', () => {
        if (partie && !tropTot()) {
            avancer();
        }
    });
    el('arreter').addEventListener('click', () => {
        arreterMinuteries();
        partie = null;
        montrer('reglages');
    });

    // --- Fin ------------------------------------------------------------------------------------

    /** L'animation se joue une fois, depuis le début ; image fixe si l'appareil demande moins d'animations. */
    const jouerAnimation = async (niveau) => {
        const image = el('blobby');
        const fixe = image.dataset[`${niveau}Fixe`];
        image.removeAttribute('src');
        image.alt = ecrire(`image_${niveau}`);
        if (animation) {
            URL.revokeObjectURL(animation);
            animation = null;
        }
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            image.src = fixe;
            return;
        }
        const enCours = partie;
        try {
            // Une adresse neuve à chaque partie : sinon le navigateur reste sur la dernière image déjà jouée.
            const reponse = await fetch(image.dataset[niveau]);
            if (!reponse.ok) {
                throw new Error(String(reponse.status));
            }
            const contenu = await reponse.blob();
            if (partie === enCours) {
                animation = URL.createObjectURL(contenu);
                image.src = animation;
            }
        } catch {
            if (partie === enCours) {
                image.src = fixe;
            }
        }
    };

    const terminer = () => {
        const total = partie.questions.length;
        const niveau = moteur.palier(partie.bonnes, total);
        ecrans.fin.dataset.palier = niveau;
        el('score').textContent = `${partie.bonnes}/${total}`;
        el('score-texte').textContent = ecrire(partie.bonnes > 1 ? 'score' : 'score_un');
        el('message').textContent = ecrire(partie.bonnes === total ? 'message_parfait' : `message_${niveau}`);
        el('revoir').hidden = partie.erreurs.length === 0;
        el('bloc-erreurs').hidden = partie.erreurs.length === 0;
        el('erreurs').replaceChildren(...partie.erreurs.map(({ question, donnee }) => {
            const ligne = document.createElement('li');
            const solution = document.createElement('strong');
            solution.textContent = `${question.texte} = ${question.resultat}`;
            ligne.append(solution, ` ${donnee === null ? ecrire('sans_reponse') : ecrire('votre_reponse', { reponse: donnee })}`);
            return ligne;
        }));
        montrer('fin');
        jouerAnimation(niveau);
    };

    el('rejouer').addEventListener('click', () => demarrer(partie.choix, moteur.creerQuestions(partie.choix)));
    el('revoir').addEventListener('click', () => {
        const uniques = new Map(partie.erreurs.map(({ question }) => [question.texte, question]));
        demarrer(partie.choix, moteur.melanger([...uniques.values()]));
    });
    el('changer').addEventListener('click', () => {
        partie = null;
        montrer('reglages');
    });

    adapterReglages();
    reglages.hidden = false;
})();
