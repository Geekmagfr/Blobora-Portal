<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Persistence;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Catalogue\SignatureCatalogue;
use PortailAsso\Core\Service\OperationRefusee;

/**
 * Auteurs de confiance des modules tiers (table `modules_auteurs_confiance`, ADR 0037) :
 * clés publiques Ed25519 approuvées par un administrateur. Une clé n'est jamais supprimée,
 * seulement retirée ; approbation et retrait sont journalisés.
 */
final class AuteursConfianceDepot
{
    public function __construct(
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /** @return list<array{id: int, nom: string, cle_publique: string, empreinte: string, approuve_le: string, retire_le: ?string}> */
    public function lister(bool $avecRetirees = true): array
    {
        if (!$this->connexion->tableExiste('modules_auteurs_confiance')) {
            return [];
        }
        $sql = 'SELECT id, nom, cle_publique, empreinte, approuve_le, retire_le FROM modules_auteurs_confiance'
            .($avecRetirees ? '' : ' WHERE retire_le IS NULL').' ORDER BY retire_le IS NOT NULL, nom';
        $auteurs = [];
        foreach ($this->connexion->pdo()->query($sql)->fetchAll() as $ligne) {
            if (\is_array($ligne)) {
                $auteurs[] = [
                    'id' => (int) $ligne['id'],
                    'nom' => (string) $ligne['nom'],
                    'cle_publique' => (string) $ligne['cle_publique'],
                    'empreinte' => (string) $ligne['empreinte'],
                    'approuve_le' => (string) $ligne['approuve_le'],
                    'retire_le' => null === $ligne['retire_le'] ? null : (string) $ligne['retire_le'],
                ];
            }
        }

        return $auteurs;
    }

    /** Auteur approuvé (non retiré) pour cette clé publique, ou null. */
    public function auteurDeCle(string $clePublique): ?string
    {
        foreach ($this->lister(false) as $auteur) {
            if (hash_equals($auteur['cle_publique'], trim($clePublique))) {
                return $auteur['nom'];
            }
        }

        return null;
    }

    /** @throws OperationRefusee nom vide, clé invalide ou déjà connue */
    public function ajouter(string $nom, string $clePublique, Utilisateur $auteur): void
    {
        $nom = trim($nom);
        $cle = trim($clePublique);
        $octets = base64_decode($cle, true);
        if ('' === $nom || mb_strlen($nom) > 120) {
            throw new OperationRefusee('core.modules.auteurs.erreurs.nom');
        }
        if (false === $octets || 32 !== \strlen($octets)) {
            throw new OperationRefusee('core.modules.auteurs.erreurs.cle');
        }
        $cle = base64_encode($octets);
        $existe = $this->connexion->pdo()->prepare('SELECT id, retire_le FROM modules_auteurs_confiance WHERE cle_publique = :cle');
        $existe->execute(['cle' => $cle]);
        $ligne = $existe->fetch();
        $empreinte = SignatureCatalogue::empreinte($cle);
        $this->connexion->transaction(function () use ($ligne, $nom, $cle, $empreinte, $auteur): void {
            if (\is_array($ligne)) {
                if (null === $ligne['retire_le']) {
                    throw new OperationRefusee('core.modules.auteurs.erreurs.doublon');
                }
                // Une clé retirée puis approuvée à nouveau reprend sa ligne.
                $this->connexion->pdo()->prepare('UPDATE modules_auteurs_confiance SET nom = :nom, approuve_le = NOW(), approuve_par = :par, retire_le = NULL, retire_par = NULL WHERE id = :id')
                    ->execute(['nom' => $nom, 'par' => $auteur->id, 'id' => $ligne['id']]);
            } else {
                $this->connexion->pdo()->prepare('INSERT INTO modules_auteurs_confiance (nom, cle_publique, empreinte, approuve_le, approuve_par) VALUES (:nom, :cle, :e, NOW(), :par)')
                    ->execute(['nom' => $nom, 'cle' => $cle, 'e' => $empreinte, 'par' => $auteur->id]);
            }
            $this->journal->ecrire($auteur, EtatModulesDepot::TYPE, 'auteur_approuve', ['entite_code' => $empreinte, 'nouvelle' => $nom]);
        });
    }

    public function retirer(int $id, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $auteur): void {
            $requete = $this->connexion->pdo()->prepare('SELECT nom, empreinte FROM modules_auteurs_confiance WHERE id = :id AND retire_le IS NULL');
            $requete->execute(['id' => $id]);
            $ligne = $requete->fetch();
            if (!\is_array($ligne)) {
                throw new OperationRefusee('core.modules.auteurs.erreurs.inconnu');
            }
            $this->connexion->pdo()->prepare('UPDATE modules_auteurs_confiance SET retire_le = NOW(), retire_par = :par WHERE id = :id')->execute(['par' => $auteur->id, 'id' => $id]);
            $this->journal->ecrire($auteur, EtatModulesDepot::TYPE, 'auteur_retire', ['entite_code' => (string) $ligne['empreinte'], 'ancienne' => (string) $ligne['nom']]);
        });
    }
}
