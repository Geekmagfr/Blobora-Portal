/*
 * Moteur du calcul mental (module Vie scolaire, SCO-10, SCO-11) : questions par classe ou par table, choix du QCM, score et couleur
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

    // --- Nombres --------------------------------------------------------------------------------

    /** n / 10^d : les décimaux se calculent en entiers, sans erreur d'arrondi (0,1 + 0,2 = 0,3). */
    const dec = (n, d) => n / 10 ** d;
    const decimales = (x) => (String(x).split('.')[1] || '').length;
    /** Écriture française : virgule, et espace fine insécable entre les milliers. */
    const ecrireNombre = (x) => {
        const [entier, fraction] = String(x).split('.');
        const milliers = entier.replace(/\B(?=(\d{3})+$)/g, '\u202f');
        return fraction ? `${milliers},${fraction}` : milliers;
    };
    const entre = (h, min, max) => min + Math.floor(h() * (max - min + 1));
    const parmi = (h, liste) => liste[Math.floor(h() * liste.length)];
    /** Numérateur d'un décimal inférieur à `max`, à `d` chiffres après la virgule dont le dernier n'est pas nul. */
    const decimal = (h, max, d) => entre(h, 0, max * 10 ** (d - 1) - 1) * 10 + entre(h, 1, 9);

    // --- Questions ------------------------------------------------------------------------------

    /** `modele` contient « ? » à la place du nombre cherché ; `pieges` : erreurs plausibles, pour le QCM. */
    const poser = (modele, resultat, pieges = []) => ({
        texte: modele, resultat, pieges, solution: modele.replace('?', ecrireNombre(resultat)),
    });
    const n = ecrireNombre;
    const plus = (a, b, r = a + b, pieges = []) => poser(`${n(a)} + ${n(b)} = ?`, r, pieges);
    const moins = (a, b, r = a - b, pieges = []) => poser(`${n(a)} − ${n(b)} = ?`, r, pieges);
    const fois = (a, b, r = a * b, pieges = []) => poser(`${n(a)} × ${n(b)} = ?`, r, pieges);
    const divise = (a, b, r = a / b, pieges = []) => poser(`${n(a)} ÷ ${n(b)} = ?`, r, pieges);
    const double = (a, mots) => poser(`${mots.double} ${n(a)} = ?`, a * 2, [a + 2]);
    const moitie = (a, mots) => poser(`${mots.moitie} ${n(a)} = ?`, a / 2, [a * 2]);

    /** Une ligne d'une table, dans chacune des quatre opérations. */
    const LIGNES = {
        addition: (a, t) => plus(a, t),
        soustraction: (a, t) => moins(a + t, t, a, [a + 2 * t]),
        multiplication: (a, t) => fois(a, t, a * t, [(a - 1) * t, (a + 1) * t, a * (t - 1), a * (t + 1), a + t]),
        division: (a, t) => divise(a * t, t, a, [t]),
    };

    // --- Compétences des programmes de mathématiques --------------------------------------------
    // Cycle 2 : BO n° 41 du 31 octobre 2024. Cycle 3 : BO n° 16 du 17 avril 2025.
    // Le « ÷ » n'est introduit qu'au CE2 : avant, la division passe par les moitiés et les égalités à trou.

    const suite = (debut, fin, pas = 1) => Array.from({ length: Math.floor((fin - debut) / pas) + 1 }, (_, i) => debut + i * pas);
    const MOITIES_CE1 = [...suite(2, 30, 2), ...suite(40, 100, 10), 200, 300, 400, 500, 600, 1000];
    const MOITIES_CE2 = [...suite(2, 40, 2), ...suite(50, 100, 10), 120, 150, 200, 300, 400, 500, 600, 800, 1000, 1200];
    const DOUBLES_CE1 = [...suite(1, 15), 20, 25, 30, 35, 40, 45, 50, 100, 150, 200, 250, 300, 500];
    const DOUBLES_CE2 = [...suite(1, 20), 25, 30, 35, 40, 45, 50, 60, 75, 100, 150, 200, 250, 300, 400, 500, 600];
    const FACTEURS_60 = [2, 3, 4, 5, 6, 10, 12, 15, 20, 30];
    const PRESQUE_CM1 = [8, 9, 18, 19, 28, 29, 38, 39];
    const PRESQUE_CM2 = suite(0, 9).flatMap((d) => [d * 10 + 8, d * 10 + 9]);

    const ajouter = (h, liste, max) => {
        const b = parmi(h, liste);
        const a = entre(h, 11, max - b);
        return plus(a, b, a + b, [a + b - 10, a + b + 10]);
    };
    const retirer = (h, liste, max) => {
        const b = parmi(h, liste);
        const a = entre(h, b + 2, max);
        return moins(a, b, a - b, [a - b - 10, a - b + 10]);
    };
    /** Multiplier ou diviser par une puissance de dix : le piège est la virgule d'un rang trop loin. */
    const parPuissance = (h, [x, d], exposants, division = false) => {
        const e = parmi(h, exposants);
        const de = (k) => (d + k >= 0 ? dec(x, d + k) : x * 10 ** -(d + k));
        const vers = division ? e : -e;
        const pieges = [de(vers + 1), de(vers - 1), de(-vers)];
        return division ? divise(dec(x, d), 10 ** e, de(vers), pieges) : fois(dec(x, d), 10 ** e, de(vers), pieges);
    };
    const unDecimal = (h, max = 99) => {
        const d = entre(h, 1, 2);
        return [decimal(h, max, d), d];
    };
    /** Chiffre `c` ajouté ou retiré à un rang d'un décimal, sans retenue. */
    const sansRetenue = (h, retrait) => {
        const x = entre(h, 11111, 88888);
        const rang = entre(h, 0, 4);
        const chiffre = Math.floor(x / 10 ** rang) % 10;
        const c = retrait ? entre(h, 0, chiffre) || 1 : entre(h, 1, Math.max(1, 9 - chiffre));
        if (retrait ? c > chiffre : c + chiffre > 9) {
            return sansRetenue(h, retrait);
        }
        const y = c * 10 ** rang;
        const pieges = [0, 1, 2, 3].filter((r) => r !== rang).map((r) => dec(retrait ? Math.abs(x - c * 10 ** r) : x + c * 10 ** r, 2));
        return retrait ? moins(dec(x, 2), dec(y, 2), dec(x - y, 2), pieges) : plus(dec(x, 2), dec(y, 2), dec(x + y, 2), pieges);
    };
    /** Deux décimaux à un chiffre après la virgule ; piège : la retenue oubliée. */
    const deuxDecimaux = (h, max, retrait = false) => {
        const a = decimal(h, max, 1);
        const b = decimal(h, max, 1);
        if (retrait) {
            const [grand, petit] = a > b ? [a, b] : [b + 1, a];
            return moins(dec(grand, 1), dec(petit, 1), dec(grand - petit, 1), [dec(grand - petit + 10, 1)]);
        }
        return plus(dec(a, 1), dec(b, 1), dec(a + b, 1), a + b >= 10 ? [dec(a + b - 10, 1)] : []);
    };

    const COMPETENCES = {
        // Addition
        tables_addition: ['addition', (h) => {
            const [a, b] = [entre(h, 0, 10), entre(h, 0, 10)];
            return h() < 0.35 ? poser(`${a} + ? = ${a + b}`, b, [a + b]) : plus(a, b);
        }],
        plus_1_2: ['addition', (h) => plus(entre(h, 5, 98), entre(h, 1, 2))],
        plus_dizaines_100: ['addition', (h) => {
            const b = entre(h, 1, 9) * 10;
            const a = entre(h, 1, 100 - b);
            return plus(a, b, a + b, [a + b / 10]);
        }],
        complement_dizaine: ['addition', (h) => {
            const a = entre(h, 1, 9) * 10 + entre(h, 1, 9);
            const dizaine = Math.ceil(a / 10) * 10;
            return poser(`${a} + ? = ${dizaine}`, dizaine - a);
        }],
        plus_unites_100: ['addition', (h) => {
            const b = entre(h, 3, 8);
            const a = entre(h, 11, 100 - b);
            return plus(a, b, a + b, [a + b - 10, a + b + 10]);
        }],
        plus_9: ['addition', (h) => ajouter(h, [9], 100)],
        plus_deux_nombres_100: ['addition', (h) => {
            const a = entre(h, 11, 80);
            const b = entre(h, 11, 100 - a);
            return plus(a, b, a + b, [a + b - 10, a + b + 10]);
        }],
        plus_dizaines_centaines: ['addition', (h) => {
            const b = entre(h, 1, 9) * parmi(h, [10, 100]);
            const a = entre(h, Math.min(101, 1000 - b), 1000 - b);
            return plus(a, b, a + b, [a + b / 10, a + b * 10, a + b - 100]);
        }],
        plus_9_19_29: ['addition', (h) => ajouter(h, [9, 19, 29], 1000)],
        plus_8_a_39: ['addition', (h) => ajouter(h, PRESQUE_CM1, 2000)],
        plus_8_a_99: ['addition', (h) => ajouter(h, PRESQUE_CM2, 5000)],
        plus_rang_decimal: ['addition', (h) => sansRetenue(h, false)],
        plus_entier_decimal: ['addition', (h) => {
            const [x, d] = unDecimal(h, 50);
            const b = entre(h, 2, 50);
            return plus(dec(x, d), b, dec(x + b * 10 ** d, d), [dec(x + b, d)]);
        }],
        plus_decimaux_10: ['addition', (h) => deuxDecimaux(h, 10)],
        plus_decimaux: ['addition', (h) => deuxDecimaux(h, 50)],
        // Soustraction
        moins_1_2: ['soustraction', (h) => moins(entre(h, 5, 100), entre(h, 1, 2))],
        tables_soustraction: ['soustraction', (h) => LIGNES.soustraction(entre(h, 0, 10), entre(h, 1, 10))],
        moins_dizaines_100: ['soustraction', (h) => {
            const b = entre(h, 1, 9) * 10;
            const a = entre(h, b, 100);
            return moins(a, b, a - b, [a - b / 10]);
        }],
        moins_dizaines_centaines: ['soustraction', (h) => {
            // Sans retenue, comme au programme : le chiffre du rang visé suffit.
            const a = entre(h, 1, 9) * 100 + entre(h, 1, 9) * 10 + entre(h, 0, 9);
            const rang = parmi(h, [10, 100]);
            const b = entre(h, 1, Math.floor(a / rang) % 10) * rang;
            return moins(a, b, a - b, [a - b / 10, Math.abs(a - (rang === 10 ? b * 10 : b / 10))]);
        }],
        moins_unites: ['soustraction', (h) => retirer(h, suite(2, 8), 999)],
        moins_9: ['soustraction', (h) => retirer(h, [9], 999)],
        moins_9_a_39: ['soustraction', (h) => retirer(h, [9, 19, 29, 39], 2000)],
        moins_8_a_39: ['soustraction', (h) => retirer(h, PRESQUE_CM1, 2000)],
        moins_8_a_99: ['soustraction', (h) => retirer(h, PRESQUE_CM2, 5000)],
        moins_rang_decimal: ['soustraction', (h) => sansRetenue(h, true)],
        moins_entier_decimal: ['soustraction', (h) => {
            // Sans retenue : chaque chiffre retiré tient dans celui du nombre de départ.
            const [dizaines, unites, d] = [entre(h, 1, 9), entre(h, 1, 9), entre(h, 1, 2)];
            const x = (dizaines * 10 + unites) * 10 ** d + entre(h, 0, 10 ** (d - 1) - 1) * 10 + entre(h, 1, 9);
            const b = entre(h, 0, dizaines) * 10 + entre(h, 1, unites);
            return moins(dec(x, d), b, dec(x - b * 10 ** d, d), [dec(x - b, d)]);
        }],
        moins_decimaux: ['soustraction', (h) => deuxDecimaux(h, 20, true)],
        // Multiplication
        doubles_mots: ['multiplication', (h, mots) => double(parmi(h, [...suite(1, 10), 20, 30, 40, 50]), mots)],
        tables_multiplication: ['multiplication', (h) => LIGNES.multiplication(entre(h, 0, 10), entre(h, 1, 10))],
        doubles_ce1: ['multiplication', (h) => fois(2, parmi(h, DOUBLES_CE1))],
        doubles_ce2: ['multiplication', (h) => fois(2, parmi(h, DOUBLES_CE2))],
        multiples_25: ['multiplication', (h) => fois(entre(h, 1, 4), 25, undefined, [25, 50, 75, 100])],
        fois_10: ['multiplication', (h) => parPuissance(h, [entre(h, 2, 99), 0], [1])],
        fois_11_a_19: ['multiplication', (h) => {
            const [a, b] = [entre(h, 11, 19), entre(h, 2, 9)];
            return fois(a, b, a * b, [a * b - 10, a * b + 10, 10 * b + (a - 10)]);
        }],
        fois_10_100: ['multiplication', (h) => {
            const e = entre(h, 1, 2);
            return parPuissance(h, [entre(h, 2, e === 1 ? 999 : 99), 0], [e]);
        }],
        fois_4_8: ['multiplication', (h) => {
            const [a, b] = [entre(h, 11, 60), parmi(h, [4, 8])];
            return fois(a, b, a * b, [a * b / 2, a * b * 2]);
        }],
        fois_dizaines: ['multiplication', (h) => {
            const [a, b] = [entre(h, 2, 9), entre(h, 2, 9) * 10];
            return fois(a, b, a * b, [a * b / 10, a * b * 10]);
        }],
        fois_11_a_99: ['multiplication', (h) => {
            const [a, b] = [entre(h, 11, 99), entre(h, 2, 9)];
            return fois(a, b, a * b, [a * b - 10, a * b + 10]);
        }],
        fois_10_100_1000: ['multiplication', (h) => parPuissance(h, [entre(h, 2, 999), 0], [1, 2, 3])],
        decimal_fois_10: ['multiplication', (h) => parPuissance(h, unDecimal(h), [1])],
        fois_dizaines_centaines: ['multiplication', (h) => {
            const [a, b] = [entre(h, 2, 9), entre(h, 2, 9) * parmi(h, [10, 100])];
            return fois(a, b, a * b, [a * b / 10, a * b * 10]);
        }],
        fois_5: ['multiplication', (h) => {
            const a = entre(h, 11, 99);
            return fois(a, 5, a * 5, [a * 10, a * 5 - 10]);
        }],
        decimal_fois_10_100_1000: ['multiplication', (h) => parPuissance(h, unDecimal(h), [1, 2, 3])],
        fois_grands_rangs: ['multiplication', (h) => {
            const [a, b] = [entre(h, 2, 9) * parmi(h, [10, 100]), entre(h, 2, 9) * parmi(h, [10, 100, 1000])];
            return fois(a, b, a * b, [a * b / 10, a * b * 10]);
        }],
        double_decimal: ['multiplication', (h) => {
            const a = decimal(h, 20, 1);
            return fois(2, dec(a, 1), dec(a * 2, 1), [dec(a * 2 + 10, 1), dec(a * 2, 2)]);
        }],
        decimal_fois_5_50: ['multiplication', (h) => {
            const [a, b] = [decimal(h, 10, 1), parmi(h, [5, 50])];
            return fois(dec(a, 1), b, dec(a * b, 1), [dec(a * b, 2), a * b]);
        }],
        fois_dixieme: ['multiplication', (h) => {
            const [x, d] = h() < 0.5 ? [entre(h, 2, 999), 0] : [decimal(h, 99, 1), 1];
            const e = entre(h, 1, 3);
            return fois(dec(x, d), dec(1, e), dec(x, d + e), [dec(x, d + e + 1), dec(x, d + e - 1), x * 10]);
        }],
        produit_decimaux: ['multiplication', (h) => {
            const [a, b] = [entre(h, 2, 12), entre(h, 2, 9)];
            return fois(dec(a, 1), dec(b, 1), dec(a * b, 2), [dec(a * b, 1), dec(a * b, 3)]);
        }],
        // Division
        moities_mots: ['division', (h, mots) => moitie(parmi(h, [...suite(2, 20, 2), 40, 60, 80, 100]), mots)],
        moitie_pair_100: ['division', (h, mots) => moitie(entre(h, 1, 4) * 20 + entre(h, 1, 4) * 2, mots)],
        moities_ce1: ['division', (h, mots) => moitie(parmi(h, MOITIES_CE1), mots)],
        moitie_pair_1000: ['division', (h, mots) => moitie(h() < 0.5 ? entre(h, 16, 49) * 2 : entre(h, 11, 99) * 10, mots)],
        tables_a_trou: ['division', (h) => {
            // Jamais 0 × ? = 0 : tous les nombres conviendraient.
            const [a, b] = [entre(h, 1, 10), entre(h, 0, 10)];
            return poser(`${a} × ? = ${a * b}`, b, [a]);
        }],
        tables_division: ['division', (h) => LIGNES.division(entre(h, 0, 10), entre(h, 1, 10))],
        moities_ce2: ['division', (h) => divise(parmi(h, MOITIES_CE2), 2)],
        faits_60_100: ['division', (h) => {
            const [a, b] = h() < 0.3 ? parmi(h, [[50, 2], [50, 25], [75, 3], [75, 25], [100, 4], [100, 25]]) : [60, parmi(h, FACTEURS_60)];
            return divise(a, b);
        }],
        decimal_divise_10: ['division', (h) => parPuissance(h, h() < 0.4 ? [entre(h, 11, 999), 0] : [decimal(h, 99, 1), 1], [1], true)],
        decimal_divise_10_100_1000: ['division', (h) => parPuissance(h, h() < 0.5 ? [entre(h, 11, 999), 0] : [decimal(h, 99, 1), 1], [1, 2, 3], true)],
        divise_4_8: ['division', (h) => {
            const [r, b] = [entre(h, 11, 50), parmi(h, [4, 8])];
            return divise(r * b, b, r, [r * 2, r + 10]);
        }],
        moities_impairs: ['division', (h) => {
            const a = entre(h, 0, 7) * 2 + 1;
            return divise(a, 2, a / 2, [(a - 1) / 2, (a + 1) / 2]);
        }],
        moitie_decimal: ['division', (h) => {
            const r = decimal(h, 10, 1);
            return divise(dec(r * 2, 1), 2, dec(r, 1), [dec(r, 2), dec(r + 10, 1)]);
        }],
        decimal_divise_chiffre: ['division', (h) => {
            const [r, b] = [entre(h, 2, 12), entre(h, 2, 9)];
            return divise(dec(r * b, 1), b, dec(r, 1), [r, dec(r, 2)]);
        }],
    };

    /** Compétences travaillées par classe, et secondes par calcul proposées avec le chronomètre. */
    const NIVEAUX = {
        cp: { secondes: 20, competences: ['tables_addition', 'plus_1_2', 'plus_dizaines_100', 'complement_dizaine', 'plus_unites_100', 'plus_9', 'plus_deux_nombres_100',
            'moins_1_2', 'tables_soustraction', 'moins_dizaines_100', 'doubles_mots', 'moities_mots', 'moitie_pair_100'] },
        ce1: { secondes: 15, competences: ['tables_addition', 'plus_dizaines_centaines', 'plus_9_19_29', 'moins_dizaines_centaines', 'moins_unites', 'moins_9',
            'tables_multiplication', 'doubles_ce1', 'multiples_25', 'fois_10', 'fois_11_a_19', 'moities_ce1', 'moitie_pair_1000', 'tables_a_trou'] },
        ce2: { secondes: 15, competences: ['tables_addition', 'plus_dizaines_centaines', 'plus_8_a_39', 'moins_dizaines_centaines', 'moins_unites', 'moins_9_a_39',
            'tables_multiplication', 'doubles_ce2', 'fois_10_100', 'fois_4_8', 'fois_dizaines', 'fois_11_a_99', 'tables_division', 'moities_ce2', 'faits_60_100'] },
        cm1: { secondes: 15, competences: ['tables_addition', 'plus_8_a_39', 'plus_rang_decimal', 'moins_8_a_39', 'moins_rang_decimal',
            'tables_multiplication', 'fois_10_100_1000', 'decimal_fois_10', 'fois_dizaines_centaines', 'fois_4_8', 'fois_5', 'fois_11_a_99', 'tables_division', 'decimal_divise_10'] },
        cm2: { secondes: 15, competences: ['plus_8_a_99', 'plus_entier_decimal', 'plus_decimaux_10', 'moins_8_a_99', 'moins_entier_decimal',
            'tables_multiplication', 'decimal_fois_10_100_1000', 'fois_grands_rangs', 'fois_11_a_99', 'double_decimal', 'decimal_fois_5_50',
            'tables_division', 'decimal_divise_10_100_1000', 'divise_4_8', 'moities_impairs', 'moitie_decimal'] },
        sixieme: { secondes: 15, competences: ['plus_8_a_99', 'plus_decimaux', 'moins_8_a_99', 'moins_decimaux',
            'tables_multiplication', 'decimal_fois_10_100_1000', 'fois_dixieme', 'produit_decimaux', 'tables_division', 'decimal_divise_10_100_1000', 'decimal_divise_chiffre'] },
    };

    /** Compétences d'une classe pour les opérations choisies, dans l'ordre de la liste. */
    const competencesDe = (niveau, operations) => NIVEAUX[niveau].competences.filter((c) => operations.includes(COMPETENCES[c][0]));

    /** Tire les éléments d'une liste dans un ordre mélangé, tous avant qu'un seul revienne. */
    const pioche = (liste, hasard) => {
        let reste = [];
        return () => {
            reste = reste.length > 0 ? reste : melanger(liste, hasard);
            return reste.pop();
        };
    };

    /** Pioche qui rend d'abord cet élément, puis continue comme avant. */
    const remettre = (suivante, element) => {
        let rendu = false;
        return () => {
            if (rendu) {
                return suivante();
            }
            rendu = true;
            return element;
        };
    };

    /**
     * Exercice d'une classe : les opérations choisies, puis leurs compétences, reviennent à tour de rôle.
     * Un calcul ne revient que si la compétence n'en a plus d'autre, et jamais deux fois de suite.
     */
    const creerSerie = ({ niveau, operations, nombre = 10, mots = { double: 'double', moitie: 'moitié' } }, hasard = Math.random) => {
        const operation = pioche(operations, hasard);
        const competence = Object.fromEntries(operations.map((o) => [o, pioche(competencesDe(niveau, [o]), hasard)]));
        const vus = new Set();
        const serie = [];
        while (serie.length < nombre) {
            const [, creer] = COMPETENCES[competence[operation()]()];
            let q = creer(hasard, mots);
            for (let essai = 0; essai < 40 && vus.has(q.texte); essai += 1) {
                q = creer(hasard, mots);
            }
            while (serie.length > 0 && q.texte === serie[serie.length - 1].texte) {
                q = creer(hasard, mots);
            }
            vus.add(q.texte);
            serie.push(q);
        }
        return serie;
    };

    /**
     * Tables au choix. Une table d'une opération : ses 11 lignes, dans l'ordre ou mélangées. Sinon `nombre`
     * calculs au hasard, les opérations à parts égales ; tous ceux d'une opération passent avant qu'un seul
     * revienne, et jamais deux fois de suite le même.
     */
    const creerQuestions = ({ operations = ['multiplication'], tables, ordre = 'ordre', nombre = 10 }, hasard = Math.random) => {
        const lignes = (o) => tables.flatMap((t) => MULTIPLICATEURS.map((a) => LIGNES[o](a, t)));
        if (tables.length === 1 && operations.length === 1) {
            const table = lignes(operations[0]);
            return ordre === 'aleatoire' ? melanger(table, hasard) : table;
        }
        if (tables.length === 0 || operations.length === 0) {
            return [];
        }
        const operation = pioche(operations, hasard);
        const calcul = Object.fromEntries(operations.map((o) => [o, pioche(lignes(o), hasard)]));
        const serie = [];
        while (serie.length < nombre) {
            const o = operation();
            let q = calcul[o]();
            if (serie.length > 0 && q.texte === serie[serie.length - 1].texte) {
                // Fin d'un tour : le calcul suivant passe devant, celui-ci revient juste après.
                const suivant = calcul[o]();
                calcul[o] = remettre(calcul[o], q);
                q = suivant;
            }
            serie.push(q);
        }
        return serie;
    };

    /** Quatre réponses différentes, dont la bonne ; les autres sont des erreurs plausibles (`pieges`, puis petits écarts). */
    const creerChoix = ({ resultat, pieges }, hasard = Math.random) => {
        const d = decimales(resultat);
        const base = Math.round(resultat * 10 ** d);
        // Écart à la mesure du nombre : 1 pour 56, 10 pour 360, 0,1 pour 4,2.
        let pas = 1;
        while (base >= pas * 100 && base % (pas * 10) === 0) {
            pas *= 10;
        }
        const possibles = (valeurs) => [...new Set(valeurs)].filter((v) => v >= 0 && v !== resultat);
        const ecarts = possibles([-2, -1, 1, 2, 10].map((k) => dec(base + k * pas, d)));
        const mauvais = [...new Set([...melanger(possibles(pieges), hasard).slice(0, 2), ...melanger(ecarts, hasard)])].slice(0, NOMBRE_CHOIX - 1);
        return melanger([resultat, ...mauvais], hasard);
    };

    /** Nombre saisi, entier ou décimal (virgule ou point, espaces admis), ou null si la saisie n'en est pas un. */
    const lireReponse = (texte) => {
        const nu = texte.replace(/\s/g, '').replace(',', '.');
        return /^\d{1,8}(\.\d{1,6})?$/.test(nu) ? Number(nu) : null;
    };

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

    const moteur = {
        NIVEAUX, COMPETENCES, competencesDe, creerSerie, creerQuestions, creerChoix, ecrireNombre, decimales, lireReponse, palier, couleurDuTemps, tempsEcoule, melanger,
    };
    if (typeof module !== 'undefined' && module.exports) {
        module.exports = moteur;
    } else {
        window.CalculMental = moteur;
    }
})();
