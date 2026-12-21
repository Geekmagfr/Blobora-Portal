<?php

declare(strict_types=1);

namespace Blobora\Core\Kernel\Module;

use Blobora\Core\Kernel\Container;
use Blobora\Core\Kernel\Http\RouteCollection;

/**
 * Contrat d'un module (ARCHITECTURE.md §2.1). Le noyau ne connaît aucun module
 * par son nom : tout passe par ces déclarations.
 */
interface ModuleInterface
{
    /** Identifiant court, stable, en minuscules : "stock", "adherents"… Sert de préfixe de tables et de permissions. */
    public function id(): string;

    public function libelle(): string;

    public function version(): string;

    /** @return array<string, string> contraintes : ['core' => '>=0.1', 'stock' => '>=0.2'] */
    public function dependances(): array;

    /**
     * Manifeste déclaratif `module.json` (nom, description, icône, auteur, licence,
     * liens… ; ADR 0036), ou null pour un module sans manifeste (modules de test).
     */
    public function manifeste(): ?Manifeste;

    /** Enregistre les routes du module ; le noyau a déjà ouvert un groupe portant le composant. */
    public function routes(RouteCollection $routes): void;

    /** Services à déclarer dans le conteneur (fabriques explicites si l'autowiring ne suffit pas). */
    public function services(Container $conteneur): void;

    /**
     * Permissions déclarées, préfixées par l'identifiant du module.
     *
     * @return array<string, string> code => libellé, ex. ['stock.objet.modifier' => 'Modifier un objet']
     */
    public function permissions(): array;

    /**
     * Matrice rôle → permissions accordées (les rôles sont ceux du noyau).
     *
     * @return array<string, list<string>> ex. ['contributeur' => ['stock.objet.modifier']]
     */
    public function matrice(): array;

    /**
     * Espace du module dans la navigation (ADR 0026) : libellé (et libellé court
     * pour la barre du téléphone), icône, ordre.
     * `route` désigne la page d'arrivée ; sans elle, c'est le tableau de bord de
     * l'espace s'il a des widgets, sinon la première entrée de menu visible.
     * `externe` signale un espace qui ouvre une autre application (Talk).
     * `barre` : priorité dans la barre du bas du téléphone (les deux plus petites
     * y figurent, les autres vont dans « Plus ») ; par défaut, l'ordre.
     * Null : le module n'a pas d'espace (ses entrées vont alors en administration).
     *
     * @return array{libelle: string, libelle_court?: string, icone?: string, ordre?: int, route?: string, externe?: bool, barre?: int}|null
     */
    public function espace(): ?array;

    /**
     * Entrées de menu : par défaut dans l'espace du module ; `section` =
     * 'administration' les range dans la page Administration (réglages du
     * module) ; `prefixe` y rattache toutes les pages dont le chemin commence ainsi.
     *
     * @return list<array{libelle: string, route: string, icone?: string, permission?: string, ordre?: int, section?: string, resume?: string, prefixe?: string}>
     */
    public function menu(): array;

    /**
     * Widgets du tableau de bord de l'espace du module (« Stock › Tableau de bord »).
     *
     * @return list<WidgetInterface>
     */
    public function widgets(Container $conteneur): array;

    /**
     * Tuiles de l'accueil du portail : un résumé court de l'espace (chiffres clés).
     *
     * @return list<WidgetInterface>
     */
    public function tuiles(Container $conteneur): array;

    /**
     * Sources « À faire » de l'accueil du portail.
     *
     * @return list<AFaireInterface>
     */
    public function aFaire(Container $conteneur): array;

    /**
     * Actions rapides de l'accueil et du bouton « Ajouter » sur téléphone.
     *
     * @return list<array{libelle: string, route: string, icone?: string, permission?: string, ordre?: int}>
     */
    public function actionsRapides(): array;

    /**
     * Sources de la recherche globale.
     *
     * @return list<RechercheInterface>
     */
    public function recherches(Container $conteneur): array;

    /**
     * Tâches planifiées du module (purges, rappels…), exécutées par le planificateur du noyau.
     *
     * @return list<\Blobora\Core\Taches\TacheInterface>
     */
    public function taches(Container $conteneur): array;

    /**
     * Colonnes du module qui référencent une valeur de liste du noyau : le noyau
     * les interroge avant de supprimer une valeur et les met à jour lors d'une fusion.
     *
     * @return list<\Blobora\Core\Domain\Listes\ReferencesListesInterface>
     */
    public function referencesListes(Container $conteneur): array;

    /**
     * Ce que le module rattache à un tiers, montré sur la fiche du tiers.
     *
     * @return list<\Blobora\Core\Domain\Tiers\LiensTiersInterface>
     */
    public function liensTiers(Container $conteneur): array;

    /**
     * Ce que le module rattache à un enfant du référentiel commun (ADR 0056) :
     * montré sur la fiche de l'enfant, et utilisations qui empêchent sa suppression.
     *
     * @return list<\Blobora\Core\Domain\Enfant\LiensEnfantsInterface>
     */
    public function liensEnfants(Container $conteneur): array;

    /**
     * Suites de l'anonymisation d'un compte : le module retire ses propres liens
     * vers ce compte, dans la même transaction.
     *
     * @return list<\Blobora\Core\Domain\Securite\AnonymisationCompteInterface>
     */
    public function anonymisationComptes(Container $conteneur): array;

    /**
     * Fiches du module qui acceptent des champs personnalisés (SPECIFICATION.md §7.1).
     *
     * @return list<\Blobora\Core\Domain\Champ\CibleChampsInterface>
     */
    public function ciblesChamps(Container $conteneur): array;

    /**
     * Fiches du module qui passent par la corbeille (SPECIFICATION.md §19).
     *
     * @return list<\Blobora\Core\Domain\Corbeille\CorbeilleInterface>
     */
    public function corbeilles(Container $conteneur): array;

    /**
     * Types d'entité dont les photos ne sont servies que par une route du module, qui vérifie
     * qui peut les voir (ex. « sco.photo_classe ») : `/media/{uuid}` les refuse à tous.
     * Lu même quand le module est inactif : le désactiver n'ouvre pas ses photos.
     *
     * @return list<string>
     */
    public function photosRestreintes(): array;

    /**
     * Contrôles de cohérence de l'écran Maintenance (ADR 0022).
     *
     * @return list<\Blobora\Core\Domain\Maintenance\ControleInterface>
     */
    public function controles(Container $conteneur): array;

    /**
     * Jeu de données de démonstration du module (SPECIFICATION.md §22.5, ADR 0021).
     *
     * @return list<\Blobora\Core\Domain\Demo\JeuDemoInterface>
     */
    public function jeuxDemo(Container $conteneur): array;

    /**
     * Contenus publiés en consultation publique (SPECIFICATION.md §18, ADR 0020).
     *
     * @return list<\Blobora\Core\Domain\Public\PublicationInterface>
     */
    public function publications(Container $conteneur): array;

    /**
     * Événements que le module peut émettre (SPECIFICATION.md §17.3, ADR 0024) :
     * code préfixé => clés de traduction du libellé et du message (paramètres
     * {code}, {designation}, {lien}).
     *
     * `interne` : diffusé seulement vers la destination du module (écriture comptable),
     * jamais proposé aux autres destinations (conversations Talk).
     *
     * @return array<string, array{libelle: string, message: string, interne?: bool}>
     */
    public function evenements(): array;

    /**
     * Destinations qui diffusent les événements (au départ : Talk, module Messagerie).
     *
     * @return list<\Blobora\Core\Domain\Evenements\DestinationInterface>
     */
    public function destinations(Container $conteneur): array;

    /**
     * Profils d'application connectée que ce module sait relier (ADR 0049) :
     * description, adresses, portées, format des groupes, configuration à
     * recopier. Codes qualifiés par l'identifiant du module (« wiki.bookstack »).
     *
     * @return list<\Blobora\Core\Domain\Identite\ProfilApplication>
     */
    public function profilsApplications(): array;

    /**
     * Commandes `bin/console` du module (nom préfixé par l'identifiant du module).
     *
     * @return list<\Blobora\Core\Kernel\Console\CommandeInterface>
     */
    public function commandes(Container $conteneur): array;

    /** Dossier des migrations SQL du module, ou null s'il n'en a pas. */
    public function dossierMigrations(): ?string;

    /** Dossier des gabarits Twig (exposé sous "@<id>"), ou null. */
    public function dossierTemplates(): ?string;

    /** Dossier des traductions (translations/<langue>/<id>.php est lu par le noyau), ou null. */
    public function dossierTraductions(): ?string;

    /**
     * Dossier de l'aide en ligne du module (src/Modules/<Nom>/Aide, un sous-dossier
     * par langue), ou null. Affiché par le module Aide quand les deux sont actifs
     * (modules/aide/SPECIFICATION.md §4.1, ADR 0035).
     */
    public function dossierAide(): ?string;
}
