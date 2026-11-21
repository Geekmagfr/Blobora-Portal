<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service\Maintenance;

use PortailAsso\Core\Domain\Maintenance\ControleInterface;
use PortailAsso\Core\Domain\Maintenance\Ecarts;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;
use PortailAsso\Core\Service\FichierService;
use PortailAsso\Core\Service\PhotoService;

/**
 * Fichiers référencés en base mais absents de var/uploads (restauration
 * incomplète…). Réparation : les photos introuvables sont retirées de leurs
 * fiches (journalisé), le logo absent est oublié (décision du 21/11/2026).
 */
final class ControleFichiersAbsents implements ControleInterface
{
    public function __construct(
        private readonly Connexion $connexion,
        private readonly FichierService $fichiers,
        private readonly PhotoService $photos,
        private readonly ParametreDepot $parametres,
        private readonly JournalWriter $journal,
    ) {
    }

    public function code(): string
    {
        return 'core.fichiers_absents';
    }

    public function libelle(): string
    {
        return 'core.entretien.controles.fichiers_absents';
    }

    public function aide(): string
    {
        return 'core.entretien.controles.fichiers_absents_aide';
    }

    public function automatique(): bool
    {
        return false;
    }

    public function verifier(): Ecarts
    {
        $exemples = [];
        foreach ($this->absents() as $f) {
            $exemples[] = $f['description'].' — '.$f['chemin'];
        }

        return Ecarts::depuis($exemples);
    }

    public function reparer(?Utilisateur $auteur): int
    {
        if (null === $auteur) {
            throw new \LogicException('Réparation manuelle : un administrateur est requis.');
        }
        $absents = $this->absents();
        foreach ($absents as $f) {
            foreach ($f['photos'] as $photoId) {
                $photo = $this->photos->photo($photoId);
                if (null !== $photo) {
                    $this->photos->retirer($photo, null, $auteur);
                }
            }
            if ($f['logo']) {
                $this->connexion->transaction(function () use ($f, $auteur): void {
                    $this->parametres->ecrire('association.logo', null, $auteur);
                    $fichier = $this->fichiers->parUuid($f['uuid']);
                    if (null !== $fichier) {
                        $this->fichiers->dereferencer($fichier);
                    }
                });
            }
            $fichier = $this->fichiers->parUuid($f['uuid']);
            if (null !== $fichier && 0 === $fichier->nbReferences) {
                $this->fichiers->supprimer($fichier);
            }
        }
        if ([] !== $absents) {
            $this->connexion->transaction(fn () => $this->journal->ecrire($auteur, GestionMaintenance::TYPE, 'reparation', ['contexte' => ['controle' => $this->code(), 'nombre' => \count($absents)]]));
        }

        return \count($absents);
    }

    /** @return list<array{uuid: string, chemin: string, description: string, photos: list<int>, logo: bool}> */
    private function absents(): array
    {
        $logo = $this->parametres->lire('association.logo');
        $absents = [];
        $pdo = $this->connexion->pdo();
        foreach ($pdo->query('SELECT id, uuid, chemin, chemin_miniature FROM fichiers ORDER BY id')->fetchAll() as $ligne) {
            $fichier = $this->fichiers->parUuid((string) $ligne['uuid']);
            if (null === $fichier) {
                continue;
            }
            $manque = !is_file($this->fichiers->cheminAbsolu($fichier)) || (null !== $ligne['chemin_miniature'] && !is_file($this->fichiers->cheminAbsolu($fichier, true)));
            if (!$manque) {
                continue;
            }
            $requete = $pdo->prepare('SELECT id, entite_type, entite_id FROM photos WHERE fichier_id = :id ORDER BY id');
            $requete->execute(['id' => $ligne['id']]);
            $photos = $requete->fetchAll();
            $estLogo = $logo === $ligne['uuid'];
            $description = $estLogo ? 'Logo de l\'association' : ([] === $photos ? 'Fichier sans fiche' : 'Photo de '.implode(', ', array_map(
                static fn (array $p): string => $p['entite_type'].' n° '.$p['entite_id'],
                $photos,
            )));
            $absents[] = ['uuid' => (string) $ligne['uuid'], 'chemin' => (string) $ligne['chemin'], 'description' => $description,
                'photos' => array_map(static fn (array $p): int => (int) $p['id'], $photos), 'logo' => $estLogo];
        }

        return $absents;
    }
}
