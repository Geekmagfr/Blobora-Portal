<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock;

use PortailAsso\Core\Domain\Securite\Role;

/** Permissions du module Stock (préfixe « stock. »). */
final class Permissions
{
    /** Familles, catégories et lieux : gestionnaire, décision du 20/11/2026. */
    public const REFERENTIELS_GERER = 'stock.referentiel.gerer';

    /** Consulter les fiches, listes et historiques d'objets : tout compte (lecteur et au-delà). */
    public const OBJET_CONSULTER = 'stock.objet.consulter';

    /** Créer, corriger, déplacer un objet et gérer ses photos : bénévole et au-delà (SPECIFICATION.md §17). */
    public const OBJET_CREER = 'stock.objet.creer';

    public const OBJET_MODIFIER = 'stock.objet.modifier';

    public const OBJET_DEPLACER = 'stock.objet.deplacer';

    public const PHOTO_GERER = 'stock.photo.gerer';

    /** Exporter la liste des objets en CSV : bénévole et au-delà (ACCEPTANCE_TESTS 7.2). */
    public const OBJET_EXPORTER = 'stock.objet.exporter';

    /**
     * Objets confiés : faire avancer, rendre au propriétaire, nouveau dépôt, proposer
     * le don (bénévole) ; accepter ou refuser le don (gestionnaire). Décision du 20/11/2026.
     */
    public const CONFIE_GERER = 'stock.confie.gerer';

    public const CONFIE_DON = 'stock.confie.don';

    /**
     * Prêts : consulter (l'emprunteur est une donnée personnelle : pas pour le
     * lecteur, comme les tiers) ; prêter, remettre, enregistrer un retour, prolonger,
     * annuler une réservation, rendre la caution (bénévole, SPECIFICATION.md §15).
     */
    public const PRET_CONSULTER = 'stock.pret.consulter';

    public const PRET_CREER = 'stock.pret.creer';

    /**
     * Interventions : la vue Atelier et les fiches sont consultables par le lecteur
     * (tablette au mur de l'atelier) ; le bénévole fait tout le reste : signaler,
     * corriger, prendre en charge, clôturer, annuler (décision du 20/11/2026).
     */
    public const INTERVENTION_CONSULTER = 'stock.intervention.consulter';

    public const INTERVENTION_GERER = 'stock.intervention.gerer';

    /**
     * Articles : consultation pour tous ; le bénévole crée, corrige, fait entrées,
     * sorties, ajustements (motif) et transferts, consomme et récupère des pièces
     * (SPECIFICATION.md §15, décision du 20/11/2026).
     */
    public const ARTICLE_CONSULTER = 'stock.article.consulter';

    public const ARTICLE_GERER = 'stock.article.gerer';

    /**
     * Sorties définitives et ventes, annulation d'une sortie, correction d'une fiche
     * archivée : gestionnaire (SPECIFICATION.md §15, décision du 20/11/2026).
     */
    public const SORTIE_GERER = 'stock.sortie.gerer';

    /** Regroupements (ensembles, lots) : consultés par tous, composés par le gestionnaire (décision du 20/11/2026, phase 15). */
    public const REGROUPEMENT_CONSULTER = 'stock.regroupement.consulter';

    public const REGROUPEMENT_GERER = 'stock.regroupement.gerer';

    /** Inventaire : le bénévole ouvre, pointe et compte ; le gestionnaire clôt (écarts) ou annule (décision du 20/11/2026, phase 17). */
    public const INVENTAIRE_POINTER = 'stock.inventaire.pointer';

    public const INVENTAIRE_CLOTURER = 'stock.inventaire.cloturer';

    /** Statistiques simples, montants des ventes compris : gestionnaire (décision du 21/11/2026). */
    public const STATISTIQUES_CONSULTER = 'stock.statistiques.consulter';

    /** @return array<string, string> code => clé du libellé */
    public static function toutes(): array
    {
        return [
            self::OBJET_CONSULTER => 'stock.permissions.objet_consulter',
            self::OBJET_CREER => 'stock.permissions.objet_creer',
            self::OBJET_MODIFIER => 'stock.permissions.objet_modifier',
            self::OBJET_DEPLACER => 'stock.permissions.objet_deplacer',
            self::PHOTO_GERER => 'stock.permissions.photo_gerer',
            self::OBJET_EXPORTER => 'stock.permissions.objet_exporter',
            self::CONFIE_GERER => 'stock.permissions.confie_gerer',
            self::CONFIE_DON => 'stock.permissions.confie_don',
            self::PRET_CONSULTER => 'stock.permissions.pret_consulter',
            self::PRET_CREER => 'stock.permissions.pret_creer',
            self::INTERVENTION_CONSULTER => 'stock.permissions.intervention_consulter',
            self::INTERVENTION_GERER => 'stock.permissions.intervention_gerer',
            self::ARTICLE_CONSULTER => 'stock.permissions.article_consulter',
            self::ARTICLE_GERER => 'stock.permissions.article_gerer',
            self::SORTIE_GERER => 'stock.permissions.sortie_gerer',
            self::REGROUPEMENT_CONSULTER => 'stock.permissions.regroupement_consulter',
            self::REGROUPEMENT_GERER => 'stock.permissions.regroupement_gerer',
            self::INVENTAIRE_POINTER => 'stock.permissions.inventaire_pointer',
            self::INVENTAIRE_CLOTURER => 'stock.permissions.inventaire_cloturer',
            self::REFERENTIELS_GERER => 'stock.permissions.referentiel_gerer',
            self::STATISTIQUES_CONSULTER => 'stock.permissions.statistiques_consulter',
        ];
    }

    /** @return array<string, list<string>> permissions ajoutées par chaque rôle (cumulées vers le haut) */
    public static function matrice(): array
    {
        return [
            Role::Lecteur->value => [self::OBJET_CONSULTER, self::INTERVENTION_CONSULTER, self::ARTICLE_CONSULTER, self::REGROUPEMENT_CONSULTER],
            Role::Benevole->value => [self::OBJET_CREER, self::OBJET_MODIFIER, self::OBJET_DEPLACER, self::PHOTO_GERER, self::OBJET_EXPORTER, self::CONFIE_GERER, self::PRET_CONSULTER, self::PRET_CREER, self::INTERVENTION_GERER, self::ARTICLE_GERER, self::INVENTAIRE_POINTER],
            Role::Gestionnaire->value => [self::REFERENTIELS_GERER, self::CONFIE_DON, self::SORTIE_GERER, self::REGROUPEMENT_GERER, self::INVENTAIRE_CLOTURER, self::STATISTIQUES_CONSULTER],
        ];
    }
}
