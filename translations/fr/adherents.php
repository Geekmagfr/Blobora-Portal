<?php

declare(strict_types=1);

return [
    'module' => [
        'nom' => 'Adhérents',
    ],
    'espace' => [
        'libelle' => 'Adhérents',
        'court' => 'Adhérents',
    ],
    'navigation' => [
        'liste' => 'Adhérents',
        'adherer' => 'Adhérer',
        'reglages' => 'Adhérents',
        'reglages_resume' => 'Tarifs d\'adhésion, alerte avant expiration.',
    ],
    'actions_rapides' => [
        'adherer' => 'Adhérer',
    ],
    'permissions' => [
        'voir' => 'Voir les adhérents, leur statut et les adhésions à renouveler',
        'adherer' => 'Enregistrer une adhésion ou un renouvellement (encaisse la cotisation)',
        'exporter' => 'Exporter la liste des adhérents',
        'configurer' => 'Régler les tarifs et l\'alerte avant expiration',
    ],
    'journal' => [
        'entites' => [
            'adhesion' => 'Adhésion',
            'reglages' => 'Réglages des adhérents',
        ],
    ],
    'statuts' => [
        'a_jour' => 'À jour',
        'expire_bientot' => 'Expire bientôt',
        'expiree' => 'Expirée',
        'jamais' => 'Pas encore adhérent',
    ],
    'filtres' => [
        'tous' => 'Tous',
        'a_jour' => 'À jour',
        'expire_bientot' => 'Expire bientôt',
        'expiree' => 'Expirée',
        'a_renouveler' => 'À renouveler',
    ],
    'liste' => [
        'titre' => 'Adhérents',
        'a_jour' => '{nombre} à jour',
        'lien_a_renouveler' => 'À renouveler',
        'recherche' => 'Nom',
        'statut' => 'Statut',
        'chercher' => 'Filtrer',
        'effacer' => 'Effacer',
        'exporter' => 'Exporter (CSV)',
        'total' => '{nombre} adhérent(s)',
        'aucun' => 'Aucun adhérent.',
        'jusqu_au' => 'jusqu\'au {date}',
        'expiree_le' => 'expirée le {date}',
    ],
    'fiche' => [
        'renouveler' => 'Renouveler',
        'voir_tiers' => 'Fiche de la personne',
        'adhesions' => 'Adhésions',
        'aucune' => 'Aucune adhésion.',
        'periode' => 'Du {debut} au {fin}',
        'annulee' => 'Annulée',
        'paye_le' => 'payée le {date}',
        'annulation_aide' => 'Une adhésion s\'annule en annulant l\'encaissement de sa cotisation, dans la caisse. Les adhésions suivantes sont alors recalculées.',
    ],
    'adherer' => [
        'titre' => 'Adhérer ou renouveler',
        'personne' => 'Personne',
        'choisir' => '— Choisir —',
        'tarif' => 'Tarif',
        'aide_montant' => 'Laissez vide pour le montant du tarif ; modifiable, par exemple pour un geste de solidarité.',
        'date' => 'Date du paiement',
        'enregistrer' => 'Enregistrer l\'adhésion',
        'valable' => 'Une adhésion payée aujourd\'hui est valable jusqu\'au {fin}.',
        'statut' => [
            'jamais' => 'Première adhésion : valable jusqu\'au {nouvelle_fin}.',
            'a_jour' => 'Adhésion en cours jusqu\'au {fin}. Le renouvellement commencera le lendemain : valable jusqu\'au {nouvelle_fin}.',
            'expire_bientot' => 'L\'adhésion se termine le {fin}. Le renouvellement commencera le lendemain : valable jusqu\'au {nouvelle_fin}.',
            'expiree' => 'Adhésion expirée le {fin}. La nouvelle sera valable jusqu\'au {nouvelle_fin}.',
        ],
    ],
    'messages' => [
        'adhesion' => 'Adhésion enregistrée, valable jusqu\'au {fin} (encaissement {numero}).',
    ],
    'tuile' => [
        'a_jour' => '{nombre} adhérent(s) à jour.',
        'nouveaux' => '{nombre} nouveau(x) ce mois-ci',
        'a_renouveler' => '{nombre} adhésion(s) à renouveler',
    ],
    'a_faire' => [
        'etiquette' => 'Adhérents',
        'a_renouveler' => '{nombre} adhésion(s) à renouveler : personnes à relancer',
        'action' => 'Voir la liste',
    ],
    'tiers' => [
        'adhesions' => 'Adhésions',
    ],
    'export' => [
        'code' => 'Code',
        'nom' => 'Nom',
        'statut' => 'Statut',
        'fin' => 'Fin de la dernière adhésion',
        'premiere' => 'Première adhésion',
    ],
    'reglages' => [
        'titre' => 'Adhérents',
        'tarifs' => [
            'titre' => 'Tarifs',
            'aide' => 'Le montant du tarif est proposé à l\'adhésion et peut être modifié. Un tarif déjà utilisé se désactive, il ne se supprime pas.',
            'a_saisir' => 'montant à saisir',
            'ajouter' => 'Ajouter un tarif',
        ],
        'seuil' => [
            'titre' => 'Alerte avant expiration',
            'libelle' => 'Signaler « expire bientôt » (jours avant la fin)',
            'aide' => 'Entre 1 et 365 jours ; 30 par défaut.',
        ],
        'messages' => [
            'seuil' => 'Alerte enregistrée.',
            'tarif_ajoute' => 'Tarif ajouté.',
            'tarif_modifie' => 'Tarif enregistré.',
        ],
    ],
    'erreurs' => [
        'tarif' => 'Choisissez un tarif.',
        'tiers' => 'Choisissez la personne, ou « Nouvelle personne ».',
        'nature' => 'La nature « Cotisation » manque dans la caisse.',
        'seuil' => 'Indiquez un nombre de jours entre 1 et 365.',
        'libelle' => 'Indiquez un libellé (100 caractères au plus).',
        'libelle_existe' => 'Un tarif porte déjà ce nom.',
        'montant_tarif' => 'Indiquez un montant supérieur à zéro.',
        'dernier_tarif' => 'Il faut garder au moins un tarif actif.',
        'conflit' => 'Modifié entre-temps par quelqu\'un d\'autre : rechargez la page.',
    ],
];
