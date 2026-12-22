<?php

declare(strict_types=1);

return [
    'module' => ['nom' => 'Coparentalité', 'description' => 'Planning de résidence, alternance et compteurs annuels pour les enfants rattachés.', 'description_longue' => 'Configurez un motif de garde, visualisez les jours fériés et les vacances scolaires publiées, puis suivez les jours équivalents et les nuits par parent.'],
    'navigation' => ['titre' => 'Coparentalité', 'court' => 'Garde', 'plannings' => 'Plannings de garde'],
    'permissions' => ['consulter' => 'Consulter les plannings de garde des enfants visibles', 'creer' => 'Créer et modifier un planning pour un enfant rattaché', 'gerer' => 'Administrer les plannings de garde'],
    'accueil' => ['intro' => 'Les enfants visibles dans votre espace apparaissent ici. Chaque planning est partagé uniquement avec les comptes rattachés à l’enfant.', 'referentiel_absent' => 'Le référentiel des enfants n’est pas disponible. Aucun enfant ne peut être affiché pour le moment.', 'vide' => 'Aucun enfant n’est accessible dans cet espace.', 'configure' => 'Planning configuré', 'non_configure' => 'À configurer', 'voir' => 'Consulter', 'voir_modifier' => 'Consulter ou modifier', 'configurer' => 'Configurer le planning'],
    'enfant' => ['titre' => 'Garde de {enfant}', 'lecture_seule' => 'Vous pouvez consulter ce planning, mais seuls les parents rattachés peuvent le modifier.'],
    'assistant' => [
        'titre' => 'Assistant de configuration', 'intro' => 'Choisissez les parents, le départ du cycle et les règles de passage. Les modifications du rythme remplacent la version active du planning.',
        'parents' => 'Parents participants', 'parent_a' => 'Compte du parent A', 'parent_b' => 'Compte du parent B', 'sans_second_parent' => 'Aucun compte rattaché',
        'libelle_a' => 'Nom affiché du parent A', 'libelle_b' => 'Nom affiché du parent B', 'motif' => 'Départ et rythme', 'date_debut' => 'Date de départ',
        'parent_debut' => 'Parent qui commence', 'rythme' => 'Rythme d’alternance', 'durees' => 'Durées du motif personnalisé (jours)',
        'durees_aide' => 'Saisissez une suite de durées séparées par des virgules. Les parents A et B alternent à chaque durée.',
        'heure' => 'Heure de passage', 'lieu' => 'Lieu de passage', 'calendrier' => 'Calendrier français', 'zone' => 'Zone de vacances scolaires',
        'departement' => 'Département (fériés locaux)', 'vacances_note' => 'Les dates personnalisées sont inclusives. Écrivez par exemple 2027-02-13/2027-02-20:a; 2027-02-21/2027-02-28:b. Les plages doivent utiliser les dates ISO et les parents A ou B.',
        'partage_vacances' => 'Règle de partage des vacances', 'parent_vacances' => 'Parent qui commence le partage', 'dates_vacances' => 'Plages personnalisées (début/fin:parent; séparées par ;)',
        'enregistrer' => 'Enregistrer le planning',
    ],
    'rythmes' => ['semaine_semaine' => 'Une semaine / une semaine', 'deux_deux_trois' => '2-2-3', 'deux_deux_cinq_cinq' => '2-2-5-5', 'trois_quatre_quatre_trois' => '3-4-4-3', 'weekend_alterne' => 'Week-ends alternés (5-2-5-2)', 'personnalise' => 'Motif personnalisé'],
    'zones' => ['A' => 'Zone A', 'B' => 'Zone B', 'C' => 'Zone C', 'CORSE' => 'Corse'],
    'vacances_modes' => ['aucun' => 'Le rythme habituel continue', 'moitie' => 'Chaque période est partagée en deux', 'alternee' => 'Les périodes scolaires alternent', 'personnalise' => 'Dates personnalisées'],
    'compteurs' => ['titre' => 'Répartition annuelle — {annee}', 'annee' => 'Année civile', 'afficher' => 'Afficher', 'parent' => 'Parent', 'jours' => 'Jours équivalents', 'nuits' => 'Nuits', 'feries' => 'Jours fériés équivalents', 'feries_weekend' => 'Fériés le week-end', 'liste_feries' => 'Détail des jours fériés', 'weekend' => 'samedi ou dimanche', 'aucun_ferie' => 'Aucun jour férié applicable.', 'vacances' => 'Vacances scolaires officielles', 'vacances_absentes' => 'Aucune période officielle n’est publiée pour cette zone et ces années.', 'vacances_periode' => '{nom} : du {debut} au {fin} ({zone})'],
    'erreurs' => ['parents' => 'Aucun compte parent rattaché n’est disponible.', 'parent' => 'Choisissez un parent rattaché valide.', 'rattachement' => 'Votre compte doit être rattaché à cet enfant comme parent.', 'libelle' => 'Saisissez un nom affiché.', 'date' => 'Choisissez une date valide.', 'heure' => 'Choisissez une heure valide.', 'zone' => 'Choisissez une zone de vacances reconnue.', 'departement' => 'Saisissez un département français valide.', 'vacances' => 'Choisissez un mode de partage valide et vérifiez les plages personnalisées.', 'durees' => 'Indiquez de 1 à 20 durées entières, chacune comprise entre 1 et 60 jours.', 'rythme' => 'Choisissez un rythme proposé.', 'motif' => 'Le motif de garde est invalide.', 'conflit' => 'Le planning a été modifié entre-temps. Rechargez la page avant de réessayer.'],
    'journal' => ['types' => ['creer' => 'Planning de garde créé', 'modifier' => 'Planning de garde modifié']],
    'messages' => ['enregistre' => 'Le planning a été enregistré.'],
];
