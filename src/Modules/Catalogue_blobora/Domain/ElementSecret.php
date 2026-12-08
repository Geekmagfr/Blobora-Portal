<?php

declare(strict_types=1);

namespace Blobora\Modules\Catalogue_blobora\Domain;

/**
 * Clés et accès gérés par la Gestion du catalogue (docs/specifications/catalogue-blobora.md §4.2).
 * Rangés dans var/cles/catalogue_blobora/, jamais en base.
 */
enum ElementSecret: string
{
    /** Clé du projet : signe le catalogue officiel et les archives officielles. */
    case CleProjet = 'cle_projet';

    /** Clé de revue : contresigne les modules d'autres auteurs (phase 66). */
    case CleRevue = 'cle_revue';

    /** Accès SFTP au serveur du catalogue (clé SSH dédiée). */
    case Sftp = 'sftp';

    /** Jeton GitHub limité au dépôt, pour déposer les fichiers d'une version. */
    case Github = 'github';

    public function libelle(): string
    {
        return 'catalogue_blobora.secrets.'.$this->value.'.libelle';
    }

    /** Vrai pour une clé de signature (fichier chiffré produit par bin/catalogue cles). */
    public function estCleDeSignature(): bool
    {
        return self::CleProjet === $this || self::CleRevue === $this;
    }
}
