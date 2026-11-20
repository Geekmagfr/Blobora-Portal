<?php

declare(strict_types=1);

/* Chaînes d'interface du module Stock. */
return [
    'module' => [
        'nom' => 'Stock',
    ],
    'navigation' => [
        'referentiels' => 'Référentiels',
    ],
    'permissions' => [
        'referentiel_gerer' => 'Gérer les familles, catégories et lieux du stock',
    ],
    'referentiels' => [
        'titre' => 'Référentiels du stock',
        'explication' => 'Familles et catégories d\'objets, lieux de stockage et listes de valeurs proposées dans les fiches.',
        'listes' => 'Listes de valeurs',
        'utilisations' => 'Utilisé par {nombre} fiche(s).',
        'etats' => [
            'inactif' => 'Désactivé',
            'inactive' => 'Désactivée',
        ],
        'aides' => [
            'supprimer' => 'Rien ne l\'utilise : la suppression est définitive (elle reste tracée dans le journal).',
        ],
        'erreurs' => [
            'libelle' => 'Indiquez un libellé (100 caractères au maximum).',
            'libelle_pris' => 'Ce libellé est déjà utilisé.',
            'prefixe' => 'Préfixe de 2 à 10 caractères : lettres majuscules et chiffres, en commençant par une lettre (ex. VELO).',
            'prefixe_pris' => 'Ce préfixe est déjà utilisé par une autre famille.',
            'trop_long' => 'Texte trop long.',
            'conflit' => 'Cette fiche a été modifiée entre-temps par quelqu\'un d\'autre. Vérifiez puis enregistrez à nouveau.',
            'utilisee' => 'Cet élément est utilisé : désactivez-le plutôt que de le supprimer.',
        ],
    ],
    'familles' => [
        'titre' => 'Familles et catégories',
        'nouvelle' => 'Nouvelle famille',
        'resume' => 'préfixe {prefixe} · {nombre} catégorie(s)',
        'exemple_code' => 'Prochain code attribué : {code}',
        'champs' => [
            'libelle' => 'Nom de la famille',
            'prefixe' => 'Préfixe des codes',
            'pretable' => 'Les objets de cette famille peuvent être prêtés',
        ],
        'aides' => [
            'libelle' => 'Exemple : Trottinette.',
            'prefixe' => 'Début des codes des objets, imprimé sur les étiquettes : VELO donne VELO-000123.',
            'prefixe_fige' => 'fixé : des codes ont déjà été attribués.',
            'pretable' => 'Décochez pour une famille d\'objets qu\'on ne prête jamais.',
            'desactiver' => 'Une famille désactivée n\'est plus proposée à la création d\'objets ; ses objets restent consultables. Une famille n\'est jamais supprimée.',
        ],
        'actions' => [
            'nouvelle' => 'Nouvelle famille',
            'creer' => 'Créer la famille',
        ],
        'messages' => [
            'creee' => 'Famille créée.',
            'modifiee' => 'Famille modifiée.',
            'desactivee' => 'Famille désactivée.',
            'reactivee' => 'Famille réactivée.',
        ],
    ],
    'categories' => [
        'titre' => 'Catégories',
        'aucune' => 'Aucune catégorie.',
        'ajouter' => 'Ajouter une catégorie',
        'champs' => [
            'libelle' => 'Nom de la catégorie',
        ],
        'aides' => [
            'desactiver' => 'Une catégorie désactivée n\'est plus proposée dans les formulaires ; les objets qui l\'ont la gardent.',
        ],
        'messages' => [
            'creee' => 'Catégorie ajoutée.',
            'modifiee' => 'Catégorie modifiée.',
            'desactivee' => 'Catégorie désactivée.',
            'reactivee' => 'Catégorie réactivée.',
            'supprimee' => 'Catégorie supprimée.',
        ],
    ],
    'lieux' => [
        'titre' => 'Lieux de stockage',
        'nouveau' => 'Nouveau lieu',
        'aucun' => 'Aucun lieu pour l\'instant : créez au moins l\'atelier avant d\'enregistrer des objets.',
        'resume' => '{nombre} lieu(x) actif(s).',
        'choisir_type' => '— Choisir —',
        'champs' => [
            'nom' => 'Nom du lieu',
            'type' => 'Type de lieu',
            'adresse' => 'Adresse',
            'commentaire' => 'Commentaire',
        ],
        'aides' => [
            'tiers' => 'Pour un lieu « chez un bénévole » ou « chez un partenaire », la personne ou l\'organisation pourra être rattachée quand la gestion des tiers sera disponible.',
            'desactiver' => 'Un lieu désactivé n\'est plus proposé ; les objets qui s\'y trouvent y restent.',
        ],
        'actions' => [
            'gerer' => 'Gérer les lieux',
            'nouveau' => 'Nouveau lieu',
            'creer' => 'Créer le lieu',
        ],
        'messages' => [
            'cree' => 'Lieu créé.',
            'modifie' => 'Lieu modifié.',
            'desactive' => 'Lieu désactivé.',
            'reactive' => 'Lieu réactivé.',
            'supprime' => 'Lieu supprimé.',
        ],
        'erreurs' => [
            'nom_pris' => 'Un lieu porte déjà ce nom.',
            'type' => 'Choisissez un type de lieu.',
        ],
    ],
    'journal' => [
        'entites' => [
            'famille' => 'Famille',
            'categorie' => 'Catégorie',
            'lieu' => 'Lieu',
        ],
        'champs' => [
            'libelle' => 'libellé',
            'prefixe_code' => 'préfixe',
            'pretable' => 'prêtable',
            'ordre' => 'ordre',
            'nom' => 'nom',
            'type' => 'type',
            'adresse' => 'adresse',
            'commentaire' => 'commentaire',
        ],
    ],
];
