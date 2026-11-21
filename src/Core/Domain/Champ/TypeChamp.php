<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Champ;

/** Types de champs personnalisés (SPECIFICATION.md §7.1). La valeur est celle de `champs_definitions.type`. */
enum TypeChamp: string
{
    case Texte = 'texte';
    case TexteLong = 'texte_long';
    case Nombre = 'nombre';
    case Montant = 'montant';
    case Date = 'date';
    case DateHeure = 'datetime';
    case Booleen = 'booleen';
    case Liste = 'liste';
    case Multi = 'multi';
    case Tiers = 'tiers';
    case Lieu = 'lieu';
    case Url = 'url';

    public function libelle(): string
    {
        return 'core.champs.types.'.$this->value;
    }

    /** Liste, nombre, date et oui/non sont filtrables (§7.1) ; le montant, nombre lui aussi, l'est également. */
    public function estFiltrable(): bool
    {
        return \in_array($this, [self::Nombre, self::Montant, self::Date, self::Booleen, self::Liste], true);
    }

    /** Filtre par intervalle (« de… à… ») plutôt que par valeur exacte. */
    public function filtreParIntervalle(): bool
    {
        return \in_array($this, [self::Nombre, self::Montant, self::Date], true);
    }

    /** Valeurs incluses dans la recherche en texte intégral. */
    public function estTextuel(): bool
    {
        return \in_array($this, [self::Texte, self::TexteLong, self::Liste, self::Multi, self::Url], true);
    }

    /** Valeurs proposées dans une liste saisie par l'administrateur. */
    public function aDesValeurs(): bool
    {
        return self::Liste === $this || self::Multi === $this;
    }

    /** Bornes min/max et unité. */
    public function estNumerique(): bool
    {
        return self::Nombre === $this || self::Montant === $this;
    }

    /**
     * Peut être montré en consultation publique : jamais un tiers (donnée personnelle)
     * ni un lieu (lieux précis, SPECIFICATION.md §18).
     */
    public function estPubliable(): bool
    {
        return self::Tiers !== $this && self::Lieu !== $this;
    }
}
