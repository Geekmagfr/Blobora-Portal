<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Securite;

/** Permissions déclarées par le noyau ; les modules ajoutent les leurs (préfixe du module). */
final class PermissionsNoyau
{
    /** Gérer son propre compte (changer son mot de passe). */
    public const COMPTE_PERSONNEL = 'core.compte.personnel';

    public const UTILISATEURS_GERER = 'core.utilisateur.gerer';

    public const PARAMETRES_GERER = 'core.parametre.gerer';

    public const JOURNAL_CONSULTER = 'core.journal.consulter';

    /** Corbeille : restaurer, supprimer définitivement (gestionnaire, SPECIFICATION.md §19). */
    public const CORBEILLE_GERER = 'core.corbeille.gerer';

    /** Retirer une vue enregistrée partagée par un autre utilisateur (gestionnaire, décision du 20/11/2026). */
    public const VUES_PARTAGEES_GERER = 'core.vue.partagee.gerer';

    /** Champs personnalisés des fiches : administrateur (SPECIFICATION.md §7.1, §17 ; décision du 20/11/2026). */
    public const CHAMPS_GERER = 'core.champ.gerer';

    /** Listes de valeurs (états, destinations, qualités…) : gestionnaire, décision du 20/11/2026. */
    public const LISTES_GERER = 'core.liste.gerer';

    /** Tiers : le bénévole les consulte, crée et modifie ; le gestionnaire anonymise et exporte (décision du 20/11/2026). */
    public const TIERS_CONSULTER = 'core.tiers.consulter';

    public const TIERS_CREER = 'core.tiers.creer';

    public const TIERS_MODIFIER = 'core.tiers.modifier';

    public const TIERS_ANONYMISER = 'core.tiers.anonymiser';

    public const TIERS_EXPORTER = 'core.tiers.exporter';

    /** Mode démonstration : charger ou supprimer le jeu de démo (administrateur, SPECIFICATION.md §22.5). */
    public const DEMO_GERER = 'core.demo.gerer';

    /** Écran Maintenance : contrôles, réparations, fichiers orphelins (administrateur, SECURITY.md). */
    public const MAINTENANCE_GERER = 'core.entretien.gerer';

    /** Applications connectées au fournisseur d'identité (administrateur, SPECIFICATION.md §17.1). */
    public const APPLICATIONS_GERER = 'core.application.gerer';

    /** Groupes transmis aux applications connectées (administrateur, SPECIFICATION.md §17.2). */
    public const GROUPES_GERER = 'core.groupe.gerer';

    /** Activer et désactiver les modules, voir leur détail (administrateur, docs/specifications/modules.md §5). */
    public const MODULES_GERER = 'core.module.gerer';
    /** Mettre à jour le portail depuis l'interface (mises-a-jour.md §14). */
    public const MISES_A_JOUR_INSTALLER = 'core.mises_a_jour.installer';

    /** Page Administration (ADR 0026) : à partir de Gestionnaire ; chaque carte garde sa propre permission. */
    public const ADMINISTRATION_ACCEDER = 'core.administration.acceder';

    /** @return array<string, string> code => clé de traduction du libellé */
    public static function toutes(): array
    {
        return [
            self::COMPTE_PERSONNEL => 'core.permissions.compte_personnel',
            self::UTILISATEURS_GERER => 'core.permissions.utilisateur_gerer',
            self::PARAMETRES_GERER => 'core.permissions.parametre_gerer',
            self::JOURNAL_CONSULTER => 'core.permissions.journal_consulter',
            self::CHAMPS_GERER => 'core.permissions.champ_gerer',
            self::CORBEILLE_GERER => 'core.permissions.corbeille_gerer',
            self::VUES_PARTAGEES_GERER => 'core.permissions.vue_partagee_gerer',
            self::LISTES_GERER => 'core.permissions.liste_gerer',
            self::TIERS_CONSULTER => 'core.permissions.tiers_consulter',
            self::TIERS_CREER => 'core.permissions.tiers_creer',
            self::TIERS_MODIFIER => 'core.permissions.tiers_modifier',
            self::TIERS_ANONYMISER => 'core.permissions.tiers_anonymiser',
            self::TIERS_EXPORTER => 'core.permissions.tiers_exporter',
            self::DEMO_GERER => 'core.permissions.demo_gerer',
            self::MAINTENANCE_GERER => 'core.permissions.maintenance_gerer',
            self::APPLICATIONS_GERER => 'core.permissions.application_gerer',
            self::GROUPES_GERER => 'core.permissions.groupe_gerer',
            self::MODULES_GERER => 'core.permissions.module_gerer',
            self::MISES_A_JOUR_INSTALLER => 'core.permissions.mises_a_jour_installer',
            self::ADMINISTRATION_ACCEDER => 'core.permissions.administration_acceder',
        ];
    }

    /**
     * Matrice du noyau : rôle → permissions accordées à partir de ce rôle.
     * La hiérarchie (Policy) étend chaque ligne aux rôles supérieurs.
     *
     * @return array<string, list<string>>
     */
    public static function matrice(): array
    {
        return [
            Role::Lecteur->value => [self::COMPTE_PERSONNEL],
            Role::Contributeur->value => [self::TIERS_CONSULTER, self::TIERS_CREER, self::TIERS_MODIFIER],
            Role::Gestionnaire->value => [self::ADMINISTRATION_ACCEDER, self::LISTES_GERER, self::TIERS_ANONYMISER, self::TIERS_EXPORTER, self::CORBEILLE_GERER, self::VUES_PARTAGEES_GERER],
            Role::Admin->value => [self::UTILISATEURS_GERER, self::PARAMETRES_GERER, self::JOURNAL_CONSULTER, self::CHAMPS_GERER, self::DEMO_GERER, self::MAINTENANCE_GERER, self::APPLICATIONS_GERER, self::GROUPES_GERER, self::MODULES_GERER, self::MISES_A_JOUR_INSTALLER],
        ];
    }
}
