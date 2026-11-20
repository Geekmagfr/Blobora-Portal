<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Champ;

/**
 * Fiche d'un module qui accepte des champs personnalisés (« stock.objet »…),
 * déclarée par Module::ciblesChamps(). Le noyau gère les définitions ; la cible,
 * seule à connaître sa table, compte les valeurs et entretient l'index des
 * champs filtrables (colonne virtuelle `cp_<code>`, ADR 0018).
 */
interface CibleChampsInterface
{
    /** Code qualifié par le module : « stock.objet ». */
    public function code(): string;

    /** Clé de traduction du libellé (« Objets »). */
    public function libelle(): string;

    /** @return list<TypeChamp> types acceptés */
    public function types(): array;

    /** Les champs peuvent-ils être visibles en consultation publique ? */
    public function publiable(): bool;

    /**
     * Portées proposées à l'administrateur, par clé de formulaire ; la clé ''
     * désigne toute la cible quand elle est permise.
     *
     * @return array<string, array{famille_id: ?int, categorie_id: ?int, libelle: string}>
     */
    public function portees(): array;

    /** Nombre de fiches (corbeille et archives comprises) qui portent une valeur pour ce code. */
    public function nombreValeurs(string $code): int;

    /**
     * Crée ou retire la colonne virtuelle indexée du champ selon qu'il est
     * filtrable et actif. Instruction DDL : jamais appelée dans une transaction.
     */
    public function synchroniserIndex(DefinitionChamp $definition): void;

    /** Supprime la colonne virtuelle d'un champ supprimé (DDL, hors transaction). */
    public function retirerIndex(string $code): void;

    /**
     * Nom d'un lieu (type « lieu »), ou null si la cible n'a pas de lieux ou s'il n'existe pas.
     */
    public function libelleLieu(int $id): ?string;

    /** Le lieu peut-il être choisi (actif ; ou valeur actuelle) ? */
    public function lieuValide(int $id, bool $actuel): bool;
}
