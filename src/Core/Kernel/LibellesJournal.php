<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel;

/**
 * Libellé d'une opération du journal (« Prêt », « Caisse ajoutée »…).
 *
 * Le noyau ne nomme que ses propres opérations (`core.journal.types.*`) ;
 * chaque module nomme les siennes dans `<module>.journal.types.*`. On cherche,
 * dans l'ordre : le module de la fiche (`stock.objet` → `stock`), le noyau,
 * puis les autres composants actifs (une opération d'un module notée sur une
 * fiche du noyau, ou le filtre « Opération » du journal, qui n'a pas de fiche).
 * Sans libellé, le code est rendu lisible plutôt que d'afficher une clé.
 */
final class LibellesJournal
{
    /**
     * @param \Closure(): list<string> $composants identifiants des modules actifs
     */
    public function __construct(
        private readonly Traducteur $traducteur,
        private readonly \Closure $composants,
    ) {
    }

    public function operation(string $type, ?string $entiteType = null): string
    {
        foreach ($this->candidats($entiteType) as $composant) {
            $cle = $composant.'.journal.types.'.$type;
            if ($this->traducteur->existe($cle)) {
                return $this->traducteur->t($cle);
            }
        }

        return ucfirst(str_replace('_', ' ', $type));
    }

    /** @return list<string> */
    private function candidats(?string $entiteType): array
    {
        $premier = null !== $entiteType && str_contains($entiteType, '.') ? strstr($entiteType, '.', true) : null;
        $candidats = ['core'];
        if (\is_string($premier) && 'core' !== $premier) {
            array_unshift($candidats, $premier);
        }
        foreach (($this->composants)() as $id) {
            if (!\in_array($id, $candidats, true)) {
                $candidats[] = $id;
            }
        }

        return $candidats;
    }
}
