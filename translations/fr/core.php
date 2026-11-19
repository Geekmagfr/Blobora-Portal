<?php

declare(strict_types=1);

/*
 * Chaînes d'interface du noyau (français). Aucune chaîne affichée ne doit être
 * écrite en dur dans les gabarits ou les contrôleurs (ACCEPTANCE_TESTS 3.11).
 */
return [
    'portail' => [
        'nom' => 'portail-asso',
        'licence' => 'Logiciel libre sous licence AGPLv3',
        'aller_au_contenu' => 'Aller au contenu',
    ],
    'accueil' => [
        'titre' => 'Bienvenue sur le portail',
        'introduction' => 'Le socle technique est en place. La connexion et les modules arrivent dans les prochaines phases.',
        'modules_actifs' => 'Modules actifs',
        'aucun_module' => 'Aucun module n\'est encore activé.',
    ],
    'installation' => [
        'non_installe' => [
            'titre' => 'Portail non installé',
            'texte' => 'Ce portail n\'est pas encore configuré. L\'assistant d\'installation sera disponible prochainement ; en attendant, la configuration se fait dans var/config.php.',
        ],
    ],
    'erreur' => [
        'generique' => [
            'titre' => 'Une erreur est survenue',
            'texte' => 'L\'opération n\'a pas pu aboutir. Réessayez dans un instant ; si le problème persiste, contactez un administrateur en lui indiquant la référence ci-dessous.',
        ],
        '400' => [
            'titre' => 'Requête invalide',
            'texte' => 'La demande envoyée n\'est pas valide.',
        ],
        '401' => [
            'titre' => 'Connexion requise',
            'texte' => 'Vous devez être connecté pour accéder à cette page.',
        ],
        '403' => [
            'titre' => 'Accès refusé',
            'texte' => 'Votre rôle ne vous permet pas d\'effectuer cette action.',
        ],
        '404' => [
            'titre' => 'Page introuvable',
            'texte' => 'La page demandée n\'existe pas ou a été déplacée.',
        ],
        '405' => [
            'titre' => 'Action non autorisée',
            'texte' => 'Cette adresse n\'accepte pas ce type de requête.',
        ],
        '409' => [
            'titre' => 'Modification concurrente',
            'texte' => 'Quelqu\'un a modifié cette fiche entre-temps. Rechargez-la avant de recommencer.',
        ],
        '500' => [
            'titre' => 'Erreur interne',
            'texte' => 'Le portail a rencontré un problème inattendu. L\'incident a été enregistré.',
        ],
        '503' => [
            'titre' => 'Service indisponible',
            'texte' => 'Le portail est momentanément indisponible.',
        ],
        'retour_accueil' => 'Retour à l\'accueil',
        'reference' => 'Référence de l\'incident : {reference}',
        'detail_technique' => 'Détail technique (visible uniquement hors production)',
    ],
];
