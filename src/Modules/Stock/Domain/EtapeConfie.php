<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain;

/**
 * Cycle d'un objet confié par son propriétaire (SPECIFICATION.md §4.3) :
 * déposé → en cours → à récupérer → rendu. Jusqu'aux interventions (phase 11),
 * l'étape avance par des actions manuelles (décision du 20/11/2026). Un objet
 * rendu peut revenir : « nouveau dépôt » sur la même fiche.
 */
enum EtapeConfie: string
{
    case Depose = 'depose';
    case EnCours = 'en_cours';
    case ARecuperer = 'a_recuperer';
    case Rendu = 'rendu';

    /** Étape atteinte par l'action, ou null si l'action n'est pas permise depuis cette étape. */
    public function apres(ActionConfie $action): ?self
    {
        return match ($action) {
            ActionConfie::Commencer => \in_array($this, [self::Depose, self::ARecuperer], true) ? self::EnCours : null,
            ActionConfie::Terminer => \in_array($this, [self::Depose, self::EnCours], true) ? self::ARecuperer : null,
            ActionConfie::Rendre => self::Rendu !== $this ? self::Rendu : null,
            ActionConfie::NouveauDepot => self::Rendu === $this ? self::Depose : null,
        };
    }

    /** Le propriétaire peut-il encore en faire don à l'association ? (pas une fois l'objet rendu) */
    public function donPossible(): bool
    {
        return self::Rendu !== $this;
    }

    /** @return list<ActionConfie> actions possibles depuis cette étape, dans l'ordre d'affichage */
    public function actions(): array
    {
        return array_values(array_filter(ActionConfie::cases(), fn (ActionConfie $a): bool => null !== $this->apres($a)));
    }
}
