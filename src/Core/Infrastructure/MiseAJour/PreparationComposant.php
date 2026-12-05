<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\MiseAJour;

use Blobora\Core\Domain\Environnement\EnvironnementPortail;
use Blobora\Core\Domain\MiseAJour\EchecMiseAJour;
use Blobora\Core\Infrastructure\Archive\ArchiveRefusee;
use Blobora\Core\Infrastructure\Archive\ExtracteurArchive;
use Blobora\Core\Infrastructure\Catalogue\SignatureModule;
use Blobora\Core\Infrastructure\Http\ClientHttpInterface;
use Blobora\Core\Kernel\Module\Manifeste;
use Blobora\Core\Kernel\Module\ModuleRegistry;
use Blobora\Core\MiseAJour\Secours;

/**
 * Prépare l'archive d'un composant (docs/specifications/mises-a-jour.md §4.3, §7 étape 1, §12.3) :
 * téléchargement depuis l'adresse du catalogue signé, empreinte et taille vérifiées AVANT
 * l'extraction, extraction prudente, puis signature.json vérifié avec la clé du projet AVANT
 * toute copie. Sert à la mise à jour comme à l'assistant d'installation.
 */
final class PreparationComposant
{
    /**
     * @param ?string $cleRevue clé de la revue Blobora (ADR 0046), exigée pour un composant marqué `revue`
     * @param ?EnvironnementPortail $environnement environnement du portail : un module réservé à d'autres
     *                                             environnements n'y est pas **installé** (ADR 0045) ; déjà présent, il peut être mis à jour
     */
    public function __construct(
        private readonly ClientHttpInterface $client,
        private readonly ?string $clePublique,
        private readonly ?string $cleRevue = null,
        private readonly ?EnvironnementPortail $environnement = null,
    ) {
    }

    /**
     * Environnements déclarés par un manifeste lu sans validation complète (archive pas encore installée),
     * ou null s'il n'en déclare pas. Une valeur inconnue ne correspond à aucun environnement.
     *
     * @param array<mixed>|null $manifeste
     *
     * @return list<EnvironnementPortail>|null
     */
    public static function environnementsDuManifeste(?array $manifeste): ?array
    {
        if (null === $manifeste || !\array_key_exists('environnements', $manifeste)) {
            return null;
        }
        $liste = [];
        foreach (\is_array($manifeste['environnements']) ? $manifeste['environnements'] : [] as $valeur) {
            $environnement = \is_string($valeur) ? EnvironnementPortail::tryFrom($valeur) : null;
            if (null !== $environnement) {
                $liste[] = $environnement;
            }
        }

        return $liste;
    }

    /**
     * Archive d'un module d'un autre auteur (`tiers`) : un dossier `<id>/` avec `src/Module.php`, signé
     * par la clé attendue (`cle` : celle de l'auteur, approuvée) ; sinon portail ou module officiel,
     * signés par la clé du projet. Une archive téléversée est déposée d'avance (pas de téléchargement).
     *
     * @param array{archive: string, sha256: string, taille: int, apres: string, avant?: ?string, tiers?: bool, cle?: ?string, revue?: bool} $composant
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
        $tiers = true === ($composant['tiers'] ?? false);
        if ($tiers) {
            if ($nom !== $id || \in_array($id, Manifeste::IDENTIFIANTS_RESERVES, true) || !is_file($racine.'/src/Module.php') || !is_file($racine.'/module.json')) {
                throw new EchecMiseAJour('L\'archive ne contient pas le module '.$id.' d\'un autre auteur (dossier '.$id.'/ avec module.json et src/Module.php).');
            }
            $manifeste = Secours::lireJson($racine.'/module.json');
        } elseif ('core' === $id) {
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
        $autorises = 'core' === $id ? null : self::environnementsDuManifeste($manifeste);
        if (null !== $this->environnement && null !== $autorises && null === ($composant['avant'] ?? null) && !\in_array($this->environnement, $autorises, true)) {
            throw new EchecMiseAJour('Le module '.$id.' n\'a pas été installé : '.ModuleRegistry::raisonReserve($autorises, $this->environnement).'.');
        }
        $verification = SignatureModule::verifier($racine, $id, $composant['apres']);
        $attendue = $tiers ? ($composant['cle'] ?? null) : $this->clePublique;
        if ('valide' !== $verification['etat'] || null === $attendue || $verification['cle_publique'] !== $attendue) {
            throw new EchecMiseAJour('La signature des fichiers de '.$id.' n\'est pas celle '.($tiers ? 'de son auteur de confiance' : 'du projet').' ('.($verification['raison'] ?? ('valide' === $verification['etat'] ? 'autre clé' : $verification['etat'])).') : rien n\'a été installé.');
        }
        // Auteur reconnu par la seule revue Blobora : cette version doit avoir été revue elle aussi (ADR 0046).
        if ($tiers && true === ($composant['revue'] ?? false)
            && (null === $this->cleRevue || null === SignatureModule::revue($racine, $id, $composant['apres'], $this->cleRevue))) {
            throw new EchecMiseAJour('La version '.$composant['apres'].' de '.$id.' n\'a pas été revue par Blobora et la clé de son auteur n\'est pas approuvée sur ce portail : rien n\'a été installé.');
        }

        return $racine;
    }
}
