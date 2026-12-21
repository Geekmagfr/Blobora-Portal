<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Domain;

/** Personne identifiée par un repère sur une photo de classe (SPECIFICATION §8). */
enum TypeRepere: string
{
    /** Enfant de la famille, choisi dans le référentiel. */
    case Enfant = 'enfant';
    /** Enseignant, choisi parmi les tiers. */
    case Enseignant = 'enseignant';
    /** Camarade : prénom et nom en texte, sans coordonnées. */
    case Camarade = 'camarade';
    /** Adulte de l'école qui n'est pas un tiers (ATSEM, AESH…) : en texte, masqué comme un camarade (décision d'Eric du 21/12/2026). */
    case Adulte = 'adulte';

    /** Nom saisi en texte, que le réglage « Prénom et initiale du nom » masque. */
    public function enTexte(): bool
    {
        return self::Camarade === $this || self::Adulte === $this;
    }
}
