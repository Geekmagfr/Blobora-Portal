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
        'titre' => 'Installation du portail',
        'introduction' => 'Bienvenue ! Quelques informations suffisent pour installer le portail de votre association. Comptez cinq minutes.',
        'sections' => [
            'prerequis' => 'Vérification du serveur',
            'base' => 'Base de données',
            'base_aide' => 'Ces informations sont fournies par votre hébergeur (panneau d\'administration, rubrique « Bases de données »). La base doit déjà exister et être vide.',
            'association' => 'Votre association',
            'administrateur' => 'Compte administrateur',
            'modules' => 'Modules',
        ],
        'statuts' => [
            'ok' => 'OK',
            'avertissement' => 'À vérifier',
            'bloquant' => 'Bloquant',
        ],
        'prerequis' => [
            'reussis' => '{nombre} autres contrôles réussis (PHP, extensions, droits…)',
            'php' => [
                'ok' => 'PHP {version} (minimum {minimum}).',
                'bloquant' => 'PHP {version} est trop ancien : la version {minimum} au minimum est nécessaire. Changez la version de PHP dans le panneau de votre hébergeur.',
            ],
            'extension' => [
                'ok' => 'Extension PHP {extension} présente.',
                'bloquant' => 'Extension PHP {extension} absente : activez-la dans le panneau de votre hébergeur.',
            ],
            'image' => [
                'ok' => 'Traitement des images disponible (gd ou imagick).',
                'bloquant' => 'Ni gd ni imagick n\'est disponible : les photos ne pourront pas être traitées. Activez l\'extension gd.',
            ],
            'var_ecriture' => [
                'ok' => 'Le dossier var/ est accessible en écriture.',
                'bloquant' => 'Le dossier {dossier} n\'est pas accessible en écriture par le serveur web. Donnez-lui les droits d\'écriture (par FTP : droits 770 ou 775).',
            ],
            'mod_rewrite' => [
                'ok' => 'La réécriture d\'adresses (mod_rewrite) fonctionne.',
                'avertissement' => 'Impossible de vérifier la réécriture d\'adresses (mod_rewrite). Si les pages du portail affichent une erreur 404, activez-la.',
                'bloquant' => 'La réécriture d\'adresses (mod_rewrite) est désactivée : activez-la ou contactez votre hébergeur.',
            ],
            'https' => [
                'ok' => 'Connexion sécurisée (HTTPS).',
                'avertissement' => 'Le portail n\'est pas servi en HTTPS : les mots de passe circuleraient en clair et l\'appareil photo des téléphones ne fonctionnera pas. Activez un certificat (Let\'s Encrypt est gratuit).',
            ],
            'var_web' => [
                'ok' => 'Les fichiers internes du portail ne sont pas accessibles depuis le web.',
                'avertissement' => 'Vérification en cours de la protection des fichiers internes… (si ce message reste affiché, la vérification n\'a pas pu être faite)',
                'bloquant' => 'Les fichiers internes du portail sont lisibles depuis le web ! Faites pointer le site sur le dossier public/ ou vérifiez que les fichiers .htaccess sont pris en compte (voir INSTALLATION.md).',
            ],
        ],
        'champs' => [
            'db_hote' => ['libelle' => 'Serveur', 'aide' => 'Souvent « localhost » ; sinon l\'adresse donnée par l\'hébergeur.'],
            'db_port' => ['libelle' => 'Port', 'aide' => '3306 dans la plupart des cas.'],
            'db_base' => ['libelle' => 'Nom de la base', 'aide' => 'Lettres, chiffres, tiret et souligné.'],
            'db_utilisateur' => ['libelle' => 'Utilisateur', 'aide' => 'L\'utilisateur ayant tous les droits sur cette base.'],
            'db_mot_de_passe' => ['libelle' => 'Mot de passe', 'aide' => 'Il sera enregistré dans var/config.php, fichier protégé.'],
            'association' => ['libelle' => 'Nom de l\'association', 'aide' => 'Affiché dans le portail ; modifiable plus tard.'],
            'fuseau' => ['libelle' => 'Fuseau horaire', 'aide' => 'Utilisé pour afficher les dates et heures.'],
            'admin_identifiant' => ['libelle' => 'Identifiant', 'aide' => 'Pour vous connecter : 3 à 50 caractères (lettres, chiffres, point, tiret, souligné).'],
            'admin_nom' => ['libelle' => 'Nom affiché', 'aide' => 'Facultatif : votre prénom et nom, visibles dans l\'historique.'],
            'admin_mot_de_passe' => ['libelle' => 'Mot de passe', 'aide' => '{minimum} caractères au minimum. Une phrase facile à retenir fait un excellent mot de passe.'],
            'admin_confirmation' => ['libelle' => 'Confirmation du mot de passe', 'aide' => 'Saisissez à nouveau le mot de passe.'],
        ],
        'modules' => [
            'aucun' => 'Aucun module n\'est encore disponible : le module Stock arrivera avec une prochaine version. Le portail s\'installe sans module et ils pourront être activés plus tard.',
        ],
        'demo' => [
            'libelle' => 'Charger des données de démonstration',
            'indisponible' => 'Pas encore disponible : les données de démonstration arriveront avec les modules.',
        ],
        'actions' => [
            'tester' => 'Tester la connexion',
            'installer' => 'Lancer l\'installation',
            'acceder' => 'Accéder au portail',
            'reprendre' => 'Revenir à l\'assistant et réessayer',
        ],
        'connexion' => [
            'reussie' => 'Connexion réussie.',
            'identifiants' => 'Connexion refusée : l\'utilisateur ou le mot de passe est incorrect.',
            'base' => 'Le serveur répond, mais cette base n\'existe pas ou l\'utilisateur n\'y a pas accès.',
            'serveur' => 'Impossible de joindre le serveur de base de données : vérifiez le serveur et le port.',
            'echec' => 'La connexion a échoué. Vérifiez les informations ; le détail technique est dans var/logs/.',
        ],
        'etapes' => [
            'connexion' => 'Connexion à la base de données',
            'configuration' => 'Écriture de la configuration',
            'migrations_noyau' => 'Création des tables du portail',
            'migrations_modules' => 'Création des tables des modules',
            'administrateur' => 'Création du compte administrateur',
            'parametres' => 'Valeurs initiales',
            'repertoires' => 'Création des dossiers de données',
            'demo' => 'Données de démonstration',
            'controle' => 'Contrôle final',
            'verrou' => 'Verrouillage de l\'assistant',
            'aucun_module' => 'aucun module choisi',
            'demo_non_demandee' => 'non demandées',
            'demo_indisponible' => 'pas encore disponibles',
            'statuts' => [
                'faite' => 'Fait',
                'deja_faite' => 'Déjà fait',
                'sans_objet' => 'Sans objet',
                'echec' => 'Échec',
                'non_atteinte' => 'Non réalisé',
            ],
        ],
        'resultat' => [
            'titre_succes' => 'Installation terminée avec succès ✅',
            'titre_echec' => 'L\'installation n\'a pas abouti',
            'succes' => 'Le portail est prêt. L\'assistant est maintenant verrouillé.',
            'echec' => 'Corrigez la cause indiquée puis relancez l\'installation : les étapes déjà réussies ne seront pas refaites. Le détail technique se trouve dans var/logs/.',
        ],
        'erreurs' => [
            'formulaire' => 'Certaines informations sont à corriger : voir les messages ci-dessous.',
            'prerequis' => 'Le serveur ne remplit pas toutes les conditions (lignes « Bloquant ») : corrigez-les puis rechargez la page.',
            'hote_invalide' => 'Adresse de serveur invalide.',
            'port_invalide' => 'Le port doit être un nombre entre 1 et 65535.',
            'base_invalide' => 'Nom de base invalide (lettres, chiffres, tiret et souligné, 64 caractères au plus).',
            'utilisateur_invalide' => 'Indiquez l\'utilisateur de la base.',
            'association_vide' => 'Indiquez le nom de l\'association.',
            'association_longue' => '150 caractères au maximum.',
            'fuseau_inconnu' => 'Fuseau horaire inconnu.',
            'identifiant_invalide' => 'Identifiant invalide : 3 à 50 caractères parmi lettres, chiffres, point, tiret et souligné.',
            'nom_long' => '100 caractères au maximum.',
            'mot_de_passe_court' => 'Le mot de passe doit contenir au moins {minimum} caractères.',
            'confirmation_differente' => 'Les deux mots de passe ne sont pas identiques.',
            'module_inconnu' => 'Module inconnu.',
            'deja_installe' => 'Le portail est déjà installé.',
            'base_deja_utilisee' => 'Cette base contient déjà un portail installé (un administrateur existe). Utilisez une base vide, ou restaurez le fichier var/installed.lock si vous avez réinstallé les fichiers.',
            'migration' => 'La création des tables a échoué. Le détail est dans var/logs/ ; la base est peut-être partiellement remplie.',
            'repertoire' => 'Impossible de créer les dossiers de données dans var/ : vérifiez les droits d\'écriture.',
            'ecriture' => 'Impossible d\'écrire dans le dossier var/ : vérifiez les droits d\'écriture.',
            'controle' => 'Le contrôle final a détecté une incohérence. Le détail est dans var/logs/.',
            'etape_echouee' => 'Erreur inattendue. Le détail est dans var/logs/.',
        ],
    ],
    'maintenance' => [
        'titre' => 'Mise à jour en cours',
        'texte' => 'Le portail est en cours de mise à jour et revient dans quelques instants.',
        'administrateur' => 'Administrateur : une nouvelle version a été déployée et la base doit être mise à jour (./deploy.sh ou php bin/console migrate).',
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
