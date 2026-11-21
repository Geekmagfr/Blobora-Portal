<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Public;

/**
 * Contenu qu'un module publie en consultation publique (SPECIFICATION.md §18),
 * déclaré par Module::publications(). Le noyau présente les réglages et applique
 * l'accès, le cache et le CORS ; le module seul décide de ce qui sort de ses
 * tables, par une liste blanche de colonnes (ADR 0020).
 */
interface PublicationInterface
{
    /** Code qualifié : « stock.objets ». Clé des choix enregistrés dans `public.publications`. */
    public function code(): string;

    /** Clé de traduction du libellé (« Objets du stock »). */
    public function libelle(): string;

    /** Clé de traduction de la question posée par les choix (« Destinations publiées »). */
    public function libelleChoix(): string;

    /** @return array<string, string> choix proposés à l'administrateur : code => libellé lisible */
    public function choix(): array;

    /** @return list<string> choix retenus tant que l'administrateur n'a rien enregistré */
    public function choixParDefaut(): array;

    /**
     * Nombre de fiches publiées avec ces choix (aperçu dans les réglages).
     *
     * @param list<string> $choix
     */
    public function nombrePublie(array $choix): int;

    /** Nom de la route de la liste publique (lien depuis les réglages et la page de connexion). */
    public function routeListe(): string;
}
