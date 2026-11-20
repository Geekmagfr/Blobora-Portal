<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Corbeille;

use PortailAsso\Core\Domain\Securite\Utilisateur;

/**
 * Fiches d'un module qui passent par la corbeille (SPECIFICATION.md §19),
 * déclarées par Module::corbeilles(). Le noyau présente la corbeille, applique
 * la durée de rétention et appelle le module pour restaurer ou supprimer
 * définitivement : seul le module connaît ses tables et ses dépendances. Chaque
 * opération écrit son journal dans sa propre transaction ; le journal n'est
 * jamais effacé.
 */
interface CorbeilleInterface
{
    /** Type qualifié des fiches, tel qu'il figure au journal : « stock.objet ». */
    public function type(): string;

    /** Clé de traduction du libellé du groupe (« Objets »). */
    public function libelle(): string;

    /** @return list<ElementCorbeille> fiches dans la corbeille, les plus récentes d'abord */
    public function elements(): array;

    /**
     * Fiches entrées dans la corbeille avant cette date (UTC), pour la purge automatique.
     *
     * @return list<int>
     */
    public function expirees(\DateTimeImmutable $avant): array;

    /** @throws \PortailAsso\Core\Service\OperationRefusee absente de la corbeille, ou restauration impossible */
    public function restaurer(int $id, Utilisateur $auteur): void;

    /**
     * Supprime définitivement la fiche et ce qui en dépend (photos comprises) ;
     * le journal la conserve. $auteur null : purge automatique.
     *
     * @throws \PortailAsso\Core\Service\OperationRefusee absente de la corbeille
     */
    public function supprimerDefinitivement(int $id, ?Utilisateur $auteur): void;
}
