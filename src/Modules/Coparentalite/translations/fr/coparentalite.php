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
        'partage_enfant' => 'Autoriser le compte de l’enfant à consulter ce planning (les négociations restent cachées)',
        'enregistrer' => 'Enregistrer le planning',
    ],
    'rythmes' => ['semaine_semaine' => 'Une semaine / une semaine', 'deux_deux_trois' => '2-2-3', 'deux_deux_cinq_cinq' => '2-2-5-5', 'trois_quatre_quatre_trois' => '3-4-4-3', 'weekend_alterne' => 'Week-ends alternés (5-2-5-2)', 'personnalise' => 'Motif personnalisé'],
    'zones' => ['A' => 'Zone A', 'B' => 'Zone B', 'C' => 'Zone C', 'CORSE' => 'Corse'],
    'vacances_modes' => ['aucun' => 'Le rythme habituel continue', 'moitie' => 'Chaque période est partagée en deux', 'alternee' => 'Les périodes scolaires alternent', 'personnalise' => 'Dates personnalisées'],
    'compteurs' => ['titre' => 'Répartition annuelle — {annee}', 'annee' => 'Année civile', 'afficher' => 'Afficher', 'parent' => 'Parent', 'jours' => 'Jours équivalents', 'nuits' => 'Nuits', 'feries' => 'Jours fériés équivalents', 'feries_weekend' => 'Fériés le week-end', 'liste_feries' => 'Détail des jours fériés', 'weekend' => 'samedi ou dimanche', 'aucun_ferie' => 'Aucun jour férié applicable.', 'vacances' => 'Vacances scolaires officielles', 'vacances_absentes' => 'Aucune période officielle n’est publiée pour cette zone et ces années.', 'vacances_periode' => '{nom} : du {debut} au {fin} ({zone})', 'export_pdf' => 'Télécharger le rapport PDF', 'export_pmd' => 'Télécharger le Portable Markdown', 'export_pmd_nom' => 'Inclure le prénom dans le Portable Markdown', 'export_pdf_nom' => 'Inclure le prénom de l’enfant dans le PDF', 'export_ics' => 'Télécharger le calendrier ICS', 'export_ics_nom' => 'Inclure aussi le prénom de l’enfant dans les événements'],
    'erreurs' => ['parents' => 'Aucun compte parent rattaché n’est disponible.', 'parent' => 'Choisissez un parent rattaché valide.', 'rattachement' => 'Votre compte doit être rattaché à cet enfant comme parent.', 'libelle' => 'Saisissez un nom affiché.', 'date' => 'Choisissez une date valide.', 'heure' => 'Choisissez une heure valide.', 'zone' => 'Choisissez une zone de vacances reconnue.', 'departement' => 'Saisissez un département français valide.', 'vacances' => 'Choisissez un mode de partage valide et vérifiez les plages personnalisées.', 'durees' => 'Indiquez de 1 à 20 durées entières, chacune comprise entre 1 et 60 jours.', 'rythme' => 'Choisissez un rythme proposé.', 'motif' => 'Le motif de garde est invalide.', 'conflit' => 'Le planning a été modifié entre-temps. Rechargez la page avant de réessayer.', 'planning_absent' => 'Configurez d’abord un planning actif pour cet enfant.', 'dates_echange' => 'Choisissez des dates valides couvrant au plus 60 jours.', 'decision' => 'Choisissez une décision valide.', 'proposition_inaccessible' => 'Cette proposition n’est plus en attente ou vous n’en êtes pas le destinataire.', 'planning_modifie' => 'Le planning a changé depuis cette proposition. Elle est marquée à reformuler; aucun jour n’a été modifié.'],
    'messages' => ['enregistre' => 'Le planning a été enregistré.', 'proposition_envoyee' => 'La proposition a été envoyée; le calendrier reste inchangé tant que l’autre parent n’a pas accepté.', 'reponse_enregistree' => 'Votre décision a été enregistrée.'],
    'echanges' => [
        'titre' => 'Propositions d’échange', 'intro' => 'Un changement proposé ne touche pas au calendrier avant l’accord explicite de l’autre parent.',
        'proposer' => 'Proposer un échange', 'debut' => 'Premier jour concerné', 'fin' => 'Dernier jour concerné (inclus)', 'parent' => 'Parent qui héberge',
        'commentaire' => 'Motif ou note facultative', 'envoyer' => 'Envoyer la proposition', 'historique' => 'Historique des propositions', 'aucune' => 'Aucune proposition pour le moment.',
        'chez' => 'garde chez', 'plage' => 'Du {debut} au {fin} — garde chez {parent}.', 'proposee_par' => 'Proposition de {parent}', 'accepter' => 'Accepter', 'refuser' => 'Refuser',
        'contreproposer' => 'Faire une contre-proposition', 'envoyer_contreproposition' => 'Envoyer la contre-proposition',
        'statuts' => ['en_attente' => 'En attente de réponse', 'contre_proposee' => 'Contre-proposition envoyée', 'acceptee' => 'Acceptée', 'refusee' => 'Refusée', 'obsolete' => 'À reformuler (planning modifié)'],
    ],
    'evenements' => [
        'planning_creer' => ['libelle' => 'Planning de garde créé', 'message' => 'Un planning de garde a été créé.'],
        'planning_modifier' => ['libelle' => 'Planning de garde modifié', 'message' => 'Un planning de garde a été modifié.'],
        'proposer' => ['libelle' => 'Échange proposé', 'message' => 'Une proposition d’échange a été créée.'],
        'accepter' => ['libelle' => 'Échange accepté', 'message' => 'Une proposition d’échange a été acceptée.'],
        'refuser' => ['libelle' => 'Échange refusé', 'message' => 'Une proposition d’échange a été refusée.'],
        'contreproposer' => ['libelle' => 'Contre-proposition envoyée', 'message' => 'Une contre-proposition d’échange a été envoyée.'],
        'obsolete' => ['libelle' => 'Proposition à reformuler', 'message' => 'La version du planning a changé; la proposition est obsolète.'],
    ],
    'journal' => ['types' => ['creer' => 'Planning de garde créé', 'modifier' => 'Planning de garde modifié', 'proposer' => 'Échange proposé', 'accepter' => 'Échange accepté', 'refuser' => 'Échange refusé', 'contreproposer' => 'Contre-proposition envoyée', 'obsolete' => 'Proposition à reformuler']],
];
