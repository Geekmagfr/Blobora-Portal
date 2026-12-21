/*
 * Moteur du calcul mental (module Vie scolaire, SCO-10) : questions, choix du QCM, score et couleur
 * du temps restant. Aucun accès à la page : testé par `node --test tests/js`.
 */
'use strict';
(() => {
    const MULTIPLICATEURS = Array.from({ length: 11 }, (_, n) => n);
    const NOMBRE_CHOIX = 4;
    /* Couleurs de Blobby, du début (violet) à la fin du temps (jaune). */
    const COULEURS = [[139, 92, 246], [56, 189, 248], [52, 211, 153], [250, 204, 21]];

    const melanger = (liste, hasard = Math.random) => {
        const copie = liste.slice();
        for (let i = copie.length - 1; i > 0; i -= 1) {
            const j = Math.floor(hasard() * (i + 1));
            [copie[i], copie[j]] = [copie[j], copie[i]];
        }
        return copie;
    };

    const question = (a, table) => ({ a, table, resultat: a * table, texte: `${a} × ${table}` });
    const tableEntiere = (table) => MULTIPLICATEURS.map((a) => question(a, table));

    /**
     * Une table : ses 11 opérations, dans l'ordre ou mélangées. Plusieurs tables : `nombre` opérations
     * au hasard ; toutes passent avant qu'une seule revienne, et jamais deux fois de suite la même.
     */
    const creerQuestions = ({ tables, ordre = 'ordre', nombre = 10 }, hasard = Math.random) => {
        if (tables.length === 1) {
            const serie = tableEntiere(tables[0]);
            return ordre === 'aleatoire' ? melanger(serie, hasard) : serie;
        }
        const toutes = tables.flatMap(tableEntiere);
        const serie = [];
        while (toutes.length > 0 && serie.length < nombre) {
            const tour = melanger(toutes, hasard);
            if (serie.length > 0 && tour[0].texte === serie[serie.length - 1].texte) {
                tour.push(tour.shift());
            }
            serie.push(...tour);
        }
        return serie.slice(0, nombre);
    };

    /** Quatre réponses différentes, dont la bonne ; les autres sont des erreurs plausibles (ligne voisine de la table, petit écart). */
    const creerChoix = ({ a, table, resultat }, hasard = Math.random) => {
        const possibles = (valeurs) => [...new Set(valeurs)].filter((v) => v >= 0 && v !== resultat);
        const voisins = possibles([(a - 1) * table, (a + 1) * table, a * (table - 1), a * (table + 1)]);
        const ecarts = possibles([resultat - 2, resultat - 1, resultat + 1, resultat + 2, resultat + 10, a + table]);
        const mauvais = [...new Set([...melanger(voisins, hasard).slice(0, 2), ...melanger(ecarts, hasard)])].slice(0, NOMBRE_CHOIX - 1);
        return melanger([resultat, ...mauvais], hasard);
    };

    /** Nombre entier saisi, ou null si la saisie n'en est pas un. */
    const lireReponse = (texte) => (/^\d{1,4}$/.test(texte.trim()) ? Number(texte.trim()) : null);

    /** Palier du score : « reussite » dès 80 %, « ecrit » dès 50 %, sinon « try_again ». */
    const palier = (bonnes, total) => {
        const part = total > 0 ? bonnes / total : 0;
        if (part >= 0.8) {
            return 'reussite';
        }
        return part >= 0.5 ? 'ecrit' : 'try_again';
    };

    /** Couleur de la barre du temps : violet quand tout le temps reste (1), jaune à la fin (0). */
    const couleurDuTemps = (reste) => {
        const position = (1 - Math.min(1, Math.max(0, reste))) * (COULEURS.length - 1);
        const i = Math.min(COULEURS.length - 2, Math.floor(position));
        const canaux = COULEURS[i].map((c, n) => Math.round(c + (COULEURS[i + 1][n] - c) * (position - i)));
        return `rgb(${canaux.join(', ')})`;
    };

    /**
     * Temps à décompter entre deux passages du chronomètre. Rien si la page est ou vient d'être cachée ;
     * un trou de plus d'une seconde est une mise en veille : on ne compte qu'un passage normal.
     */
    const tempsEcoule = (ecart, cachee, pas) => {
        if (cachee) {
            return 0;
        }
        return ecart > 1000 ? pas : Math.max(0, ecart);
    };

    const moteur = { creerQuestions, creerChoix, lireReponse, palier, couleurDuTemps, tempsEcoule, melanger };
    if (typeof module !== 'undefined' && module.exports) {
        module.exports = moteur;
    } else {
        window.CalculMental = moteur;
    }
})();
