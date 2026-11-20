/*
 * Champs personnalisés — amélioration progressive (sans ce script, tout reste affiché et utilisable).
 *
 * 1. Administration : n'affiche que les options utiles au type choisi
 *    (<fieldset data-types="liste multi">), d'après <select name="type">.
 * 2. Fiches : n'affiche que les champs de la catégorie choisie
 *    (<div data-categorie="12">), d'après <select name="categorie">. Les champs
 *    masqués sont désactivés et ne sont donc pas envoyés ; le serveur ignore de
 *    toute façon un champ qui ne s'applique pas à la catégorie.
 */
(function () {
    'use strict';

    function basculer(element, visible) {
        element.hidden = !visible;
        element.querySelectorAll('input, select, textarea').forEach(function (champ) {
            champ.disabled = !visible;
        });
    }

    var type = document.querySelector('form select[name="type"], form input[type="hidden"][name="type"]');
    var options = document.querySelectorAll('[data-types]');
    if (type && options.length) {
        var majTypes = function () {
            options.forEach(function (bloc) {
                basculer(bloc, bloc.getAttribute('data-types').split(' ').indexOf(type.value) !== -1);
            });
        };
        type.addEventListener('change', majTypes);
        majTypes();
    }

    var categorie = document.querySelector('form select[name="categorie"]');
    var restreints = document.querySelectorAll('[data-categorie]');
    if (categorie && restreints.length) {
        var majCategories = function () {
            restreints.forEach(function (bloc) {
                basculer(bloc, bloc.getAttribute('data-categorie') === categorie.value);
            });
        };
        categorie.addEventListener('change', majCategories);
        majCategories();
    }
})();
