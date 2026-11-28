<?php

declare(strict_types=1);

/*
 * Chaînes d'interface du module Aide (français). Le contenu des articles, lui,
 * est dans les dossiers Aide/fr/ du noyau et de chaque module.
 */
return [
    'module' => [
        'nom' => 'Aide en ligne',
        'description' => 'Centre d\'aide et aide de chaque écran, limités aux modules actifs et à votre rôle.',
    ],
    'permissions' => [
        'consulter' => 'Consulter le centre d\'aide et l\'aide de chaque écran',
    ],
    'centre' => [
        'titre' => 'Centre d\'aide',
        'introduction' => 'Choisissez un sujet, ou touchez le bouton Aide en haut de n\'importe quel écran : l\'article qui le concerne s\'ouvre directement.',
        'vide' => 'Aucun article d\'aide n\'est disponible pour l\'instant.',
        'tous_les_articles' => 'Voir les {nombre} articles',
        'autres_composants' => 'Autres sujets',
        'retour' => 'Retour au centre d\'aide',
    ],
    'article' => [
        'sommaire' => 'Dans cet article',
        'ouvrir_ecran' => 'Ouvrir l\'écran concerné',
        'voir_aussi' => 'Voir aussi',
        'suite' => 'Article précédent et suivant',
        'dans_composant' => 'Aide : {composant}',
        'reserve_gestionnaire' => 'Réservé aux gestionnaires et aux administrateurs',
        'reserve_admin' => 'Réservé aux administrateurs',
    ],
    'presentation' => [
        'titre' => 'Présentation',
        'inactif' => 'Ce module n\'est pas activé sur votre portail. Voici sa présentation, pour décider de l\'activer ; son aide complète apparaîtra une fois le module activé.',
        'articles' => 'Son aide en ligne ({nombre} articles)',
        'activer' => 'Activer {module}…',
        'retour' => 'Retour aux modules',
    ],
    'code' => [
        'copier' => 'Copier',
        'copie' => 'Copié ✓',
        'copie_echec' => 'Texte sélectionné : copiez-le avec Ctrl+C (ou ⌘+C)',
    ],
    'encadres' => [
        'astuce' => 'Astuce',
        'attention' => 'Attention',
        'gestionnaires' => 'Réservé aux gestionnaires',
    ],
    'panneau' => [
        'ouvrir' => 'Ouvrir en pleine page',
        'autres' => 'Autres articles : {composant}',
        'centre' => 'Tout le centre d\'aide',
    ],
];
