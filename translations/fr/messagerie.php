<?php

declare(strict_types=1);

return [
    'module' => [
        'nom' => 'Messagerie',
    ],
    'navigation' => [
        'messagerie' => 'Messagerie',
        'reglages' => 'Messagerie',
        'reglages_resume' => 'Nextcloud Talk, préfixe des groupes, notifications diffusées.',
    ],
    'journal' => [
        'entites' => [
            'reglages' => 'Réglages de la messagerie',
        ],
    ],
    'tuile' => [
        'non_configuree' => 'La messagerie n\'est pas encore reliée à Nextcloud Talk.',
        'ouvrir' => 'Ouvrir Talk',
        'aucune' => 'Aucune notification publiée pour l\'instant.',
        'dernieres' => 'Dernières notifications publiées',
        'notification' => 'Notification',
    ],
    'a_faire' => [
        'etiquette' => 'Messagerie',
        'abandonnes' => '{nombre} notification(s) non publiée(s) dans Talk',
        'action' => 'Renvoyer',
    ],
    'actions_rapides' => [
        'ouvrir' => 'Ouvrir la messagerie',
    ],
    'permissions' => [
        'acceder' => 'Ouvrir la messagerie (Nextcloud Talk) depuis le menu',
        'configurer' => 'Régler la messagerie : Nextcloud, robot, notifications',
    ],
    'titre' => 'Messagerie',
    'retour_parametres' => 'Paramètres',
    'introduction' => 'La messagerie de l\'association est Nextcloud Talk. Toutes ses options sont réunies ici : adresse de Nextcloud, connexion par le compte du portail, groupes, robot et notifications.',
    'non_configuree' => 'La messagerie n\'est pas encore réglée : un administrateur doit indiquer l\'adresse de Nextcloud.',
    'nextcloud' => [
        'titre' => 'Nextcloud',
        'adresse' => 'Adresse de Nextcloud',
        'adresse_aide' => 'Par exemple https://cloud.exemple.fr, sans « /index.php ». Le lien « Messagerie » du menu ouvre Talk à cette adresse.',
        'robot_nom' => 'Nom du robot',
        'robot_nom_aide' => 'Nom sous lequel les notifications apparaissent dans Talk (64 caractères au plus).',
    ],
    'connexion' => [
        'titre' => 'Connexion avec le compte du portail',
        'ok' => 'Nextcloud est déclaré comme application connectée (« {application} ») : accès à partir du rôle {role}.',
        'absente' => 'Aucune application connectée ne correspond à cette adresse de Nextcloud : les membres ne peuvent pas encore s\'y connecter avec leur compte du portail.',
        'modifier' => 'Rôles autorisés, adresses de retour et de déconnexion',
        'creer' => 'Déclarer Nextcloud dans Paramètres → Applications connectées',
    ],
    'groupes' => [
        'titre' => 'Groupes et préfixe',
        'explication' => 'Nextcloud reçoit les groupes de chaque membre à sa connexion, par exemple « {exemple} ». Dans Talk, réservez chaque conversation à un groupe.',
        'gerer' => 'Groupes libres et leurs membres',
    ],
    'robot' => [
        'titre' => 'Robot de notifications',
        'explication' => 'Le portail publie les notifications dans Talk par un robot, identifié par un secret partagé. Générez le secret ici, puis installez le robot sur Nextcloud avec les commandes affichées.',
        'absent' => 'Aucun secret n\'est encore généré.',
        'defini' => 'Un secret est enregistré (chiffré). Il n\'est jamais réaffiché ; en cas de perte, générez-en un autre et réinstallez le robot.',
        'une_fois' => 'Recopiez maintenant ces commandes : le secret ne sera plus jamais affiché.',
        'commande_installer' => 'Sur le serveur Nextcloud, installer le robot :',
        'commande_lister' => 'Repérer son numéro :',
        'commande_activer' => 'L\'activer dans chaque conversation destinataire (le jeton est la fin de l\'adresse de la conversation, après /call/) :',
        'occ_installer' => 'sudo -u www-data php occ talk:bot:install "{nom}" "{secret}" "{url}" --feature=response',
        'occ_lister' => 'sudo -u www-data php occ talk:bot:list',
        'occ_activer' => 'sudo -u www-data php occ talk:bot:setup <numéro-du-robot> <jeton-de-la-conversation>',
        'confirmer' => 'Je comprends que le robot déjà installé ne fonctionnera plus tant que je ne l\'aurai pas réinstallé avec le nouveau secret',
    ],
    'diffusions' => [
        'titre' => 'Notifications',
        'explication' => 'Pour chaque événement, choisissez la conversation Talk où le portail publie un message.',
        'aucun' => 'Aucun module actif ne propose de notification.',
        'actif' => 'Publier cette notification',
        'conversation' => 'Conversation Talk',
        'conversation_aide' => 'Adresse de la conversation (https://…/call/abc123de) ou son seul jeton.',
        'vie_privee' => 'Les notifications ne contiennent ni nom ni coordonnées : seulement le code, la désignation et le lien vers la fiche, protégée par les droits du portail.',
    ],
    'essai' => [
        'titre' => 'Message d\'essai',
        'message' => '👋 Message d\'essai du portail : le robot fonctionne.',
        'reussi' => 'Message d\'essai publié dans la conversation.',
        'echec' => 'Le message d\'essai n\'a pas été publié : {raison}.',
    ],
    'envois' => [
        'titre' => 'Dernières notifications',
        'aucun' => 'Aucune notification envoyée pour le moment.',
        'date' => 'Date',
        'objet' => 'Fiche',
        'etat' => 'État',
        'actions' => 'Actions',
        'etats' => [
            'attente' => 'En attente ({tentatives} essai(s))',
            'envoye' => 'Publiée',
            'abandonne' => 'Abandonnée après {tentatives} essai(s)',
        ],
    ],
    'actions' => [
        'enregistrer' => 'Enregistrer',
        'generer' => 'Générer le secret du robot',
        'regenerer' => 'Générer un nouveau secret',
        'tester' => 'Envoyer un message d\'essai',
        'renvoyer' => 'Renvoyer',
    ],
    'messages' => [
        'enregistre' => 'Réglages enregistrés.',
        'renvoye' => 'Notification remise dans la file d\'envoi.',
    ],
    'erreurs' => [
        'adresse' => 'L\'adresse doit être complète, en https, sans fragment (#), identifiants ni paramètres.',
        'robot_nom' => 'Indiquez un nom de 64 caractères au plus.',
        'conversation' => 'Indiquez l\'adresse d\'une conversation Talk (…/call/abc123de) ou son jeton (lettres minuscules et chiffres).',
        'confirmer' => 'Cochez la case de confirmation pour générer un nouveau secret.',
        'non_configuree' => 'Indiquez d\'abord l\'adresse de Nextcloud et générez le secret du robot.',
    ],
];
