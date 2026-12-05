<?php

declare(strict_types=1);

return [
    'module' => [
        'nom' => 'Wiki',
        'description' => 'Wiki BookStack affiché dans le portail.',
    ],
    'navigation' => [
        'wiki' => 'Wiki',
        'reglages' => 'Wiki',
        'reglages_resume' => 'Adresse de BookStack, jeton d\'API, affichage dans le portail.',
    ],
    'actions_rapides' => [
        'ouvrir' => 'Ouvrir le wiki',
    ],
    'permissions' => [
        'acceder' => 'Ouvrir le wiki',
        'configurer' => 'Régler le wiki',
    ],
    'journal' => [
        'parametres' => [
            'adresse' => 'adresse de BookStack',
            'jeton_id' => 'identifiant du jeton d\'API BookStack',
            'jeton_secret' => 'secret du jeton d\'API BookStack',
            'affichage' => 'affichage de BookStack dans le portail',
        ],
    ],
    'profil' => [
        'nom' => 'BookStack',
        'description' => 'Wiki BookStack relié par le module Wiki : les membres s\'y connectent avec leur compte du portail, leurs groupes deviennent des rôles BookStack.',
    ],
    'connexion' => [
        'titre' => 'Connexion par le compte du portail',
        'explication' => 'Les membres se connectent à BookStack avec leur compte du portail, sans second mot de passe. Le portail crée l\'application connectée et vous donne la configuration à recopier dans le fichier .env de BookStack.',
        'creer' => 'Créer la connexion unique',
        'adresse_d_abord' => 'Enregistrez d\'abord l\'adresse de BookStack.',
        'ok' => 'Connexion unique active : application « {application} », accès à partir du rôle {role}.',
        'suspendue' => 'L\'application « {application} » est suspendue : personne ne peut se connecter à BookStack avec le portail.',
        'gerer' => 'Gérer l\'application connectée',
        'configuration_perdue' => 'Configuration perdue ? Renouvelez le secret depuis l\'application connectée : la configuration complète s\'affiche à nouveau, avec le nouveau secret.',
        'roles_titre' => 'Groupes et rôles BookStack',
        'roles' => 'BookStack reçoit les groupes de chaque membre (rôles du portail et groupes libres) et leur donne les rôles BookStack qui portent le même nom, par exemple « {exemple} ». Créez ces rôles dans BookStack (Paramètres › Rôles) avec les permissions voulues.',
        'prerequis' => 'BookStack 24.02 ou plus récent. Chaque membre doit avoir une adresse courriel dans le portail : BookStack la demande pour créer son compte. Désactiver un compte dans le portail empêche toute nouvelle connexion, mais une session BookStack déjà ouverte reste valable jusqu\'à son expiration.',
    ],
    'tuile' => [
        'non_configure' => 'Le wiki n\'est pas encore relié à BookStack.',
        'ouvrir' => 'Ouvrir le wiki',
    ],
    'cadre' => [
        'titre' => 'Wiki BookStack',
        'nouvel_onglet' => 'Ouvrir le wiki dans un nouvel onglet',
        'aide' => 'Rien ne s\'affiche ? Ouvrez le wiki dans un nouvel onglet et prévenez un administrateur.',
    ],
    'non_configure' => 'Le wiki n\'est pas encore relié à BookStack. Un administrateur doit d\'abord le régler.',
    'titre' => 'Wiki',
    'retour_administration' => 'Administration',
    'introduction' => 'Reliez le portail à votre wiki BookStack : il s\'affiche dans le portail, sous l\'en-tête et au-dessus de la barre du bas.',
    'bookstack' => [
        'titre' => 'BookStack',
        'adresse' => 'Adresse de BookStack',
        'adresse_aide' => 'Par exemple https://wiki.exemple.fr. Laissez vide pour délier le wiki.',
        'jeton_id' => 'Identifiant du jeton d\'API',
        'jeton_aide' => 'Dans BookStack : Mon compte › Jetons d\'API › Créer un jeton, avec un compte dont le rôle peut « Accéder à l\'API du système ».',
        'jeton_secret' => 'Secret du jeton d\'API',
        'secret_defini' => 'Un secret est enregistré. Laissez vide pour le garder.',
        'secret_absent' => 'Aucun secret enregistré.',
        'effacer_jeton' => 'Retirer le jeton d\'API',
    ],
    'affichage' => [
        'titre' => 'Affichage dans le portail',
        'choix' => 'Le wiki s\'ouvre',
        'integre' => 'dans le portail (recommandé)',
        'onglet' => 'à la place de la page du portail',
        'explication' => 'Pour que BookStack accepte d\'être affiché dans le portail, ajoutez cette ligne dans son fichier .env, puis rechargez BookStack :',
        'domaine' => 'BookStack et le portail doivent être sur le même domaine (par exemple wiki.exemple.fr et portail.exemple.fr) : sinon le navigateur bloque la session dans le cadre. Choisissez alors « à la place de la page du portail ».',
    ],
    'essai' => [
        'titre' => 'Essai de connexion',
        'explication' => 'Le portail demande à BookStack la liste de ses livres, avec le jeton enregistré. Rien n\'est modifié dans BookStack.',
        'reussi' => 'Connexion réussie : BookStack répond et accepte le jeton.',
        'jeton_refuse' => 'BookStack refuse le jeton : vérifiez son identifiant et son secret, et qu\'il n\'a pas expiré.',
        'droits_insuffisants' => 'Le jeton est reconnu, mais le rôle de son compte n\'a pas la permission « Accéder à l\'API du système » dans BookStack.',
        'pas_bookstack' => 'Le serveur répond, mais pas comme BookStack : vérifiez l\'adresse.',
        'injoignable' => 'BookStack est injoignable à cette adresse : vérifiez l\'adresse et que le serveur est en marche.',
        'erreur' => 'BookStack a répondu par une erreur. Réessayez plus tard ; si cela continue, consultez ses journaux.',
    ],
    'actions' => [
        'enregistrer' => 'Enregistrer',
        'essayer' => 'Essayer la connexion',
    ],
    'messages' => [
        'enregistre' => 'Réglages du wiki enregistrés.',
    ],
    'erreurs' => [
        'adresse' => 'Adresse invalide : elle doit commencer par https:// (http:// accepté hors production), sans paramètres.',
        'jeton_id' => 'L\'identifiant du jeton ne contient que des lettres et des chiffres.',
        'jeton_secret' => 'Le secret du jeton ne contient que des lettres et des chiffres.',
        'jeton_incomplet' => 'Saisissez l\'identifiant et le secret du jeton.',
        'affichage' => 'Choisissez un mode d\'affichage.',
        'non_configure' => 'Réglez d\'abord l\'adresse de BookStack et le jeton d\'API.',
    ],
];
