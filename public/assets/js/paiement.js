/*
 * Moyen de paiement (caisse, vente du stock) — amélioration progressive (sans ce script, tout reste affiché et utilisable).
 * N'affiche que les champs utiles au moyen de paiement choisi (<input data-moyen> et <div data-moyens="especes cheque">),
 * et ouvre la saisie d'une nouvelle personne quand « Nouvelle personne » est choisie.
 * Les champs masqués sont désactivés ; le serveur ignore de toute façon ceux qui ne s'appliquent pas.
 */
(function () {
    'use strict';

    function basculer(element, visible) {
        element.hidden = !visible;
        element.querySelectorAll('input, select, textarea').forEach(function (champ) {
            champ.disabled = !visible;
        });
    }

    var moyens = document.querySelectorAll('form input[data-moyen]');
    var encaisser = document.querySelector('form input[data-encaisser]');
    var detail = document.querySelector('[data-encaisser-detail]');
    if (encaisser && detail) {
        var majEncaisser = function () { basculer(detail, encaisser.checked); };
        encaisser.addEventListener('change', majEncaisser);
        majEncaisser();
    }
    var blocs = document.querySelectorAll('[data-moyens]');
    if (moyens.length && blocs.length) {
        var maj = function () {
            var choisi = document.querySelector('form input[data-moyen]:checked');
            var valeur = choisi ? choisi.value : '';
            blocs.forEach(function (bloc) {
                basculer(bloc, bloc.getAttribute('data-moyens').split(' ').indexOf(valeur) !== -1);
            });
        };
        moyens.forEach(function (radio) { radio.addEventListener('change', maj); });
        maj();
    }

    // Vente du stock : la partie « Encaissement » ne sert que pour le type « vendu ».
    var bloc = document.querySelector('[data-type-vente]');
    var typeSortie = document.querySelector('form select[name="type_sortie"]');
    if (bloc && typeSortie) {
        var majType = function () {
            bloc.hidden = typeSortie.value !== bloc.getAttribute('data-type-vente');
        };
        typeSortie.addEventListener('change', majType);
        majType();
    }

    var tiers = document.querySelector('form select[name="tiers"]');
    var nouveau = document.querySelector('[data-nouveau-tiers]');
    if (tiers && nouveau) {
        tiers.addEventListener('change', function () {
            nouveau.open = tiers.value === 'nouveau';
        });
    }
})();
