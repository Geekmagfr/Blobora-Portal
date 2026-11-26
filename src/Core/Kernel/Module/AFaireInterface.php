<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel\Module;

use PortailAsso\Core\Domain\Securite\Utilisateur;

/**
 * Source d'éléments « À faire » de l'accueil du portail (ADR 0026). Le noyau
 * réunit les sources de tous les modules actifs, n'interroge que celles dont
 * l'utilisateur a la permission et trie par urgence. Une source en erreur est
 * ignorée sans empêcher les autres.
 */
interface AFaireInterface
{
    /** Identifiant préfixé par le composant : « stock.prets_en_retard ». */
    public function id(): string;

    /** Permission requise, ou null pour tout compte connecté. */
    public function permission(): ?string;

    /**
     * Éléments à traiter, les plus urgents d'abord ; une source en rend peu
     * (le noyau en montre au plus quelques-uns par source).
     *
     * @return list<ElementAFaire>
     */
    public function elements(Utilisateur $utilisateur): array;
}
