<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\MiseAJour;

use Blobora\Core\Domain\MiseAJour\EchecMiseAJour;
use Blobora\Core\Infrastructure\Archive\ArchiveRefusee;
use Blobora\Core\Infrastructure\Archive\ExtracteurArchive;
use Blobora\Core\Infrastructure\Catalogue\SignatureModule;
use Blobora\Core\Infrastructure\Http\ClientHttpInterface;
use Blobora\Core\MiseAJour\Secours;

/**
 * Prépare l'archive d'un composant (docs/specifications/mises-a-jour.md §4.3, §7 étape 1, §12.3) :
 * téléchargement depuis l'adresse du catalogue signé, empreinte et taille vérifiées AVANT
 * l'extraction, extraction prudente, puis signature.json vérifié avec la clé du projet AVANT
 * toute copie. Sert à la mise à jour comme à l'assistant d'installation.
 */
final class PreparationComposant
{
    public function __construct(
        private readonly ClientHttpInterface $client,
        private readonly ?string $clePublique,
    ) {
    }

    /**
     * @param array{archive: string, sha256: string, taille: int, apres: string} $composant
     *
     * @return string dossier racine extrait (blobora-X.Y.Z pour le portail, <Nom> pour un module)
     *
     * @throws EchecMiseAJour
     */
    public function preparer(string $id, array $composant, string $dossier): string
    {
        if (!is_dir($dossier) && !mkdir($dossier, 0o750, true) && !is_dir($dossier)) {
            throw new EchecMiseAJour('Impossible de créer '.$dossier.'.');
        }
        $archive = $dossier.'/archive.zip';
        if (!is_file($archive) || filesize($archive) !== $composant['taille']) {
            $statut = $this->client->telechargerFichier($composant['archive'], $archive, $composant['taille']);
            if (200 !== $statut) {
                throw new EchecMiseAJour(sprintf('Téléchargement de l\'archive de %s impossible (réponse %d). Vérifiez que ce serveur peut joindre %s.', $id, $statut, (string) parse_url($composant['archive'], \PHP_URL_HOST)));
            }
        }
        if (filesize($archive) !== $composant['taille'] || !hash_equals($composant['sha256'], (string) hash_file('sha256', $archive))) {
            @unlink($archive);
            throw new EchecMiseAJour('L\'archive de '.$id.' ne correspond pas à l\'empreinte du catalogue signé : elle a été refusée.');
        }
        $extrait = $dossier.'/extrait';
        Secours::supprimer($extrait);
        mkdir($extrait, 0o750, true);
        try {
            $racine = (new ExtracteurArchive())->extraire($archive, $extrait);
        } catch (ArchiveRefusee $e) {
            throw new EchecMiseAJour('Archive de '.$id.' refusée : '.$e->getMessage());
        }
        $nom = basename($racine);
        if ('core' === $id) {
            if ($nom !== 'blobora-'.$composant['apres'] || !is_file($racine.'/public/index.php') || !is_file($racine.'/src/Core/noyau.json')) {
                throw new EchecMiseAJour('L\'archive ne contient pas le portail '.$composant['apres'].'.');
            }
            $manifeste = Secours::lireJson($racine.'/src/Core/noyau.json');
        } else {
            if (1 !== preg_match('/^[A-Z][A-Za-z0-9_]{1,29}$/', $nom) || strtolower($nom) !== $id || !is_file($racine.'/Module.php')) {
                throw new EchecMiseAJour('L\'archive ne contient pas le module '.$id.'.');
            }
            $manifeste = Secours::lireJson($racine.'/module.json');
        }
        if (($manifeste['id'] ?? null) !== $id || ($manifeste['version'] ?? null) !== $composant['apres']) {
            throw new EchecMiseAJour('L\'archive de '.$id.' annonce une autre version que celle du catalogue.');
        }
        $verification = SignatureModule::verifier($racine, $id, $composant['apres']);
        if ('valide' !== $verification['etat'] || null === $this->clePublique || $verification['cle_publique'] !== $this->clePublique) {
            throw new EchecMiseAJour('La signature des fichiers de '.$id.' n\'est pas celle du projet ('.($verification['raison'] ?? $verification['etat']).') : rien n\'a été installé.');
        }

        return $racine;
    }
}
