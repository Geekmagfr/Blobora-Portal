<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel;

/**
 * Libellés du journal : opérations (« Prêt », « Caisse ajoutée »…) et champs modifiés.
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

    /**
     * Libellé d'un champ modifié. Pour un paramètre (fiche « parametre » du noyau), la clé
     * « caisse.paheko.adresse » est nommée par son module : `caisse.journal.parametres.paheko_adresse` ;
     * une clé du noyau par `core.journal.parametres.*` (ou, pour les plus anciennes, `core.journal.champs.*`).
     * Sans libellé, on montre la clé elle-même plutôt qu'une clé de traduction.
     */
    public function champ(string $champ, ?string $entiteType = null): string
    {
        $cles = [];
        if ('parametre' === $entiteType) {
            $prefixe = strstr($champ, '.', true);
            if (\is_string($prefixe) && \in_array($prefixe, ($this->composants)(), true)) {
                $cles[] = $prefixe.'.journal.parametres.'.str_replace('.', '_', substr($champ, \strlen($prefixe) + 1));
            }
            $cles[] = 'core.journal.parametres.'.str_replace('.', '_', $champ);
            $cles[] = 'core.journal.champs.'.str_replace('.', '_', $champ);
        } else {
            // Comme dans _evenements.html.twig : le module de la fiche, puis le noyau.
            $module = null !== $entiteType && str_contains($entiteType, '.') ? strstr($entiteType, '.', true) : 'core';
            foreach (array_unique([$module, 'core']) as $composant) {
                $cles[] = $composant.'.journal.champs.'.str_replace('.', '_', $champ);
            }
        }
        foreach ($cles as $cle) {
            if ($this->traducteur->existe($cle)) {
                return $this->traducteur->t($cle);
            }
        }

        return 'parametre' === $entiteType ? $champ : str_replace('_', ' ', $champ);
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
