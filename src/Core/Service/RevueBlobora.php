<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Infrastructure\Catalogue\SignatureCatalogue;
use Blobora\Core\Infrastructure\Catalogue\SignatureModule;
use Blobora\Core\Kernel\Module\Manifeste;

/**
 * Revue Blobora des modules d'autres auteurs (docs/specifications/catalogue-blobora.md §6, ADR 0046).
 *
 * La clé publique de revue est livrée dans `noyau.json` (`cle_revue`). Une version d'un module d'un
 * autre auteur est « Vérifiée par Blobora » quand la signature de son auteur est valide **et** qu'une
 * revue de cette clé porte sur ces fichiers et sur cette clé d'auteur. La revue :
 * - permet d'installer l'archive sans que la clé de l'auteur soit approuvée localement (l'acceptation
 *   du module reste obligatoire) ;
 * - fait reconnaître la clé de l'auteur pour lire **son** catalogue, pour ce module seulement.
 *
 * Désactivée sans clé dans `noyau.json`, ou par `'modules' => ['revue_blobora' => false]`.
 * La clé de revue n'a aucun pouvoir sur le catalogue officiel ni sur les modules officiels.
 */
final class RevueBlobora
{
    /** @var array<string, array{revu_le: string, cle_auteur: string}|null> dossier|version => revue */
    private array $cache = [];

    public function __construct(private readonly ?string $cle)
    {
    }

    public function active(): bool
    {
        return null !== $this->cle;
    }

    public function cle(): ?string
    {
        return $this->cle;
    }

    public function empreinte(): ?string
    {
        return null === $this->cle ? null : SignatureCatalogue::empreinte($this->cle);
    }

    /**
     * Revue valide des fichiers d'un dossier de module, ou null (pas de revue, revue invalide,
     * signature de l'auteur invalide, revue désactivée).
     *
     * @return array{revu_le: string, cle_auteur: string}|null
     */
    public function revueDuDossier(string $dossier, string $id, string $version): ?array
    {
        if (null === $this->cle) {
            return null;
        }
        $cle = $dossier.'|'.$version;
        if (!\array_key_exists($cle, $this->cache)) {
            $this->cache[$cle] = SignatureModule::revue($dossier, $id, $version, $this->cle);
        }

        return $this->cache[$cle];
    }

    /** @return array{revu_le: string, cle_auteur: string}|null */
    public function revue(Manifeste $manifeste): ?array
    {
        return null === $manifeste->dossier ? null : $this->revueDuDossier($manifeste->dossier, $manifeste->id, $manifeste->version);
    }

    /**
     * Clé d'auteur reconnue par la revue de la version installée, pour lire le catalogue de ce module :
     * celle de la revue, et seulement si le manifeste annonce la même.
     */
    public function cleAuteurReconnue(Manifeste $manifeste): ?string
    {
        $revue = $this->revue($manifeste);
        if (null === $revue || null === $manifeste->clePublique || !hash_equals($revue['cle_auteur'], $manifeste->clePublique)) {
            return null;
        }

        return $revue['cle_auteur'];
    }
}
