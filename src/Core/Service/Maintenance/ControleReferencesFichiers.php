<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service\Maintenance;

use PortailAsso\Core\Domain\Maintenance\ControleInterface;
use PortailAsso\Core\Domain\Maintenance\Ecarts;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;

/**
 * Compteur `fichiers.nb_references` comparé aux références réelles (photos et
 * logo de l'association). C'est un cache : corrigé chaque jour sans intervention.
 * Un compteur juste est la condition pour ne jamais effacer un fichier utilisé.
 */
final class ControleReferencesFichiers implements ControleInterface
{
    private const REELLES = "(SELECT COUNT(*) FROM photos p WHERE p.fichier_id = f.id)
        + IF(f.uuid = (SELECT JSON_UNQUOTE(valeur) FROM parametres WHERE cle = 'association.logo'), 1, 0)";

    public function __construct(private readonly Connexion $connexion, private readonly JournalWriter $journal)
    {
    }

    public function code(): string
    {
        return 'core.references_fichiers';
    }

    public function libelle(): string
    {
        return 'core.entretien.controles.references_fichiers';
    }

    public function aide(): string
    {
        return 'core.entretien.controles.references_fichiers_aide';
    }

    public function automatique(): bool
    {
        return true;
    }

    public function verifier(): Ecarts
    {
        $exemples = [];
        foreach ($this->connexion->pdo()->query('SELECT f.chemin, f.nb_references, '.self::REELLES.' AS reelles FROM fichiers f HAVING COALESCE(reelles, 0) <> nb_references ORDER BY f.id')->fetchAll() as $l) {
            $exemples[] = sprintf('%s : %d enregistrée(s), %d réelle(s)', $l['chemin'], $l['nb_references'], (int) $l['reelles']);
        }

        return Ecarts::depuis($exemples);
    }

    public function reparer(?Utilisateur $auteur): int
    {
        return $this->connexion->transaction(function () use ($auteur): int {
            $nombre = (int) $this->connexion->pdo()->exec('UPDATE fichiers f SET f.nb_references = COALESCE('.self::REELLES.', 0) WHERE f.nb_references <> COALESCE('.self::REELLES.', 0)');
            if ($nombre > 0) {
                $this->journal->ecrire($auteur, GestionMaintenance::TYPE, 'reparation', ['contexte' => ['controle' => $this->code(), 'nombre' => $nombre]]);
            }

            return $nombre;
        });
    }
}
