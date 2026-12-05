<?php

declare(strict_types=1);

namespace Blobora\Modules\Catalogue_blobora\Infrastructure;

use Blobora\Core\Infrastructure\Catalogue\SignatureCatalogue;
use Blobora\Core\Infrastructure\Securite\Chiffreur;
use Blobora\Modules\Catalogue_blobora\Domain\CleSsh;
use Blobora\Modules\Catalogue_blobora\Domain\ElementSecret;

/**
 * Clés et accès de la Gestion du catalogue (catalogue-blobora.md §4.2, ADR 0047), rangés dans
 * `var/cles/catalogue_blobora/` en droits 600, **jamais en base** :
 * - un fichier chiffré, inutilisable seul (clé de signature, clé SSH protégée), est gardé une fois importé ;
 * - un secret utilisable seul (phrase secrète, jeton GitHub, clé SSH sans phrase) n'est gardé que si
 *   l'administrateur coche « Mémoriser » ; il est alors chiffré avec la clé du portail (Chiffreur).
 * Rien de ce qui est gardé ici n'est journalisé ni affiché après sa saisie.
 */
final class CoffreCles
{
    private const USAGE = 'catalogue_blobora.secret';

    public function __construct(
        private readonly string $dossier,
        private readonly Chiffreur $chiffreur,
        private readonly ?string $clePubliqueProjet,
        private readonly ?string $clePubliqueRevue,
    ) {
    }

    /** Clé publique attendue pour une clé de signature (celle de noyau.json), ou null si le noyau n'en livre pas. */
    public function clePubliqueAttendue(ElementSecret $element): ?string
    {
        return match ($element) {
            ElementSecret::CleProjet => $this->clePubliqueProjet,
            ElementSecret::CleRevue => $this->clePubliqueRevue,
            default => null,
        };
    }

    /**
     * Importe le fichier chiffré d'une clé de signature (produit par `bin/catalogue cles`). La clé
     * publique doit être celle que livre le noyau.
     *
     * @throws \InvalidArgumentException fichier illisible ou autre clé
     */
    public function importerCleDeSignature(ElementSecret $element, string $contenu): string
    {
        if (!$element->estCleDeSignature()) {
            throw new \InvalidArgumentException('catalogue_blobora.erreurs.element');
        }
        try {
            $publique = SignatureCatalogue::clePubliqueDuFichier($contenu);
        } catch (\Throwable) {
            throw new \InvalidArgumentException('catalogue_blobora.erreurs.cle_illisible');
        }
        $attendue = $this->clePubliqueAttendue($element);
        if (null === $attendue || !hash_equals($attendue, $publique)) {
            throw new \InvalidArgumentException('catalogue_blobora.erreurs.cle_autre');
        }
        $this->ecrire($element->value.'.json', $contenu);

        return $publique;
    }

    /**
     * Importe la clé privée SSH dédiée au serveur du catalogue. Protégée par une phrase, elle est
     * gardée ; sans phrase, seulement si `$memoriser` (sinon elle est demandée à chaque publication).
     *
     * @return bool vrai si la clé a été gardée
     *
     * @throws \InvalidArgumentException clé illisible
     */
    public function importerCleSsh(string $contenu, bool $memoriser): bool
    {
        $contenu = str_replace("\r\n", "\n", trim($contenu))."\n";
        if (!CleSsh::clePriveeValide($contenu)) {
            throw new \InvalidArgumentException('catalogue_blobora.erreurs.ssh_illisible');
        }
        $this->supprimer('sftp.a-telecharger');
        if (!CleSsh::protegee($contenu) && !$memoriser) {
            $this->supprimer('sftp.cle');

            return false;
        }
        $this->ecrire('sftp.cle', $contenu);

        return true;
    }

    /**
     * Génère une clé SSH dédiée, sans phrase, et la garde : générer vaut accord pour la garder
     * (catalogue-blobora.md §4.2, décision du 05/12/2026). La clé privée peut être téléchargée
     * **une seule fois**, pour une sauvegarde hors ligne (KeePass) ; elle remplace l'ancienne.
     *
     * @return string clé publique, à ajouter dans authorized_keys du serveur
     */
    public function genererCleSsh(string $commentaire): string
    {
        $paire = CleSsh::generer($commentaire);
        $this->ecrire('sftp.cle', $paire['privee']);
        $this->oublier(ElementSecret::Sftp, false);
        $this->ecrire('sftp.a-telecharger', '1');

        return $paire['publique'];
    }

    /** Clé publique de la clé SSH gardée (lisible même si la clé est protégée), ou null. */
    public function clePubliqueSsh(): ?string
    {
        $cle = $this->cleSsh();

        return null === $cle ? null : CleSsh::clePublique($cle);
    }

    /** Vrai tant que la clé privée générée n'a pas été téléchargée. */
    public function telechargementSshPossible(): bool
    {
        return is_file($this->chemin('sftp.a-telecharger')) && null !== $this->cleSsh();
    }

    /** Clé privée générée, une seule fois : ensuite, plus aucun écran ne la donne. */
    public function telechargerCleSshUneFois(): ?string
    {
        if (!$this->telechargementSshPossible()) {
            return null;
        }
        $this->supprimer('sftp.a-telecharger');

        return $this->cleSsh();
    }

    public function cleSsh(): ?string
    {
        return $this->lire('sftp.cle');
    }

    public function cleSshProtegee(): bool
    {
        $cle = $this->cleSsh();

        return null !== $cle && CleSsh::protegee($cle);
    }

    /** Fichier chiffré d'une clé de signature, ou null s'il n'a pas été importé. */
    public function cleDeSignature(ElementSecret $element): ?string
    {
        return $element->estCleDeSignature() ? $this->lire($element->value.'.json') : null;
    }

    /** Mémorise un secret utilisable seul (phrase, jeton), chiffré avec la clé du portail. */
    public function memoriser(ElementSecret $element, string $secret): void
    {
        $this->ecrire($element->value.'.secret', $this->chiffreur->chiffrer($secret, self::USAGE.'.'.$element->value));
    }

    /** Secret mémorisé, ou null (rien de mémorisé, ou illisible après un changement de clé du portail). */
    public function secret(ElementSecret $element): ?string
    {
        $chiffre = $this->lire($element->value.'.secret');
        if (null === $chiffre) {
            return null;
        }
        try {
            return $this->chiffreur->dechiffrer(trim($chiffre), self::USAGE.'.'.$element->value);
        } catch (\Throwable) {
            return null;
        }
    }

    public function memorise(ElementSecret $element): bool
    {
        return is_file($this->chemin($element->value.'.secret'));
    }

    /** Oublie le secret mémorisé d'un élément et, si demandé, son fichier de clé. */
    public function oublier(ElementSecret $element, bool $aussiLaCle): void
    {
        $this->supprimer($element->value.'.secret');
        if ($aussiLaCle) {
            $this->supprimer(ElementSecret::Sftp === $element ? 'sftp.cle' : $element->value.'.json');
            if (ElementSecret::Sftp === $element) {
                $this->supprimer('sftp.a-telecharger');
            }
        }
    }

    /**
     * Ce que le coffre contient, pour l'écran (jamais un secret).
     *
     * @return array<string, array{cle: bool, memorise: bool, empreinte: ?string}>
     */
    public function etat(): array
    {
        $etat = [];
        foreach (ElementSecret::cases() as $element) {
            $cle = match (true) {
                $element->estCleDeSignature() => null !== $this->cleDeSignature($element),
                ElementSecret::Sftp === $element => null !== $this->cleSsh(),
                default => false,
            };
            $empreinte = null;
            if ($element->estCleDeSignature() && null !== ($fichier = $this->cleDeSignature($element))) {
                try {
                    $empreinte = SignatureCatalogue::empreinte(SignatureCatalogue::clePubliqueDuFichier($fichier));
                } catch (\Throwable) {
                }
            }
            $etat[$element->value] = ['cle' => $cle, 'memorise' => $this->memorise($element), 'empreinte' => $empreinte];
        }

        return $etat;
    }

    /** Fichier de travail temporaire (clé SSH, hôtes connus) pour une connexion, en droits 600. */
    public function fichierTemporaire(string $contenu): string
    {
        $this->preparerDossier();
        $chemin = $this->dossier.'/tmp-'.bin2hex(random_bytes(8));
        file_put_contents($chemin, $contenu);
        chmod($chemin, 0o600);

        return $chemin;
    }

    private function chemin(string $nom): string
    {
        return $this->dossier.'/'.$nom;
    }

    private function lire(string $nom): ?string
    {
        $contenu = @file_get_contents($this->chemin($nom));

        return false === $contenu || '' === $contenu ? null : $contenu;
    }

    private function ecrire(string $nom, string $contenu): void
    {
        $this->preparerDossier();
        $temporaire = $this->chemin($nom).'.'.bin2hex(random_bytes(4));
        if (false === file_put_contents($temporaire, $contenu)) {
            throw new \RuntimeException('catalogue_blobora.erreurs.ecriture');
        }
        chmod($temporaire, 0o600);
        if (!rename($temporaire, $this->chemin($nom))) {
            @unlink($temporaire);
            throw new \RuntimeException('catalogue_blobora.erreurs.ecriture');
        }
    }

    private function supprimer(string $nom): void
    {
        if (is_file($this->chemin($nom))) {
            unlink($this->chemin($nom));
        }
    }

    private function preparerDossier(): void
    {
        if (!is_dir($this->dossier) && !mkdir($this->dossier, 0o700, true) && !is_dir($this->dossier)) {
            throw new \RuntimeException('catalogue_blobora.erreurs.ecriture');
        }
        // Le dossier var/ est déjà protégé ; une protection de plus ne coûte rien.
        if (!is_file($this->dossier.'/.htaccess')) {
            file_put_contents($this->dossier.'/.htaccess', "Require all denied\n");
        }
    }
}
