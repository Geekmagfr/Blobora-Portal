<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Infrastructure;

use PortailAsso\Core\Domain\Tiers\LiensTiersInterface;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;

/**
 * Ce que le Stock rattache à un tiers : objets dont il est la provenance ou le
 * propriétaire, lieux de stockage chez lui, prêts (phase 10), interventions
 * demandées (phase 11). La phase 13 ajoute les sorties.
 */
final class LiensTiersStock implements LiensTiersInterface
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function liens(int $tiersId): array
    {
        $pdo = $this->connexion->pdo();
        $objets = static function (string $colonne) use ($pdo, $tiersId): array {
            $requete = $pdo->prepare("SELECT code, designation, date_entree FROM stock_objets WHERE {$colonne} = :t AND supprime_le IS NULL ORDER BY date_entree DESC, id DESC");
            $requete->execute(['t' => $tiersId]);

            return array_map(static fn (array $o): array => [
                'libelle' => $o['code'].' — '.$o['designation'],
                'url' => '/objets/'.$o['code'],
                'detail' => (new \DateTimeImmutable((string) $o['date_entree']))->format('d/m/Y'),
            ], $requete->fetchAll(\PDO::FETCH_ASSOC));
        };
        $prets = $pdo->prepare('SELECT p.id, p.date_debut, p.date_retour_prevue, (SELECT GROUP_CONCAT(o.code ORDER BY o.code SEPARATOR \', \') FROM stock_prets_lignes l '
            .'JOIN stock_objets o ON o.id = l.objet_id WHERE l.pret_id = p.id) AS codes FROM stock_prets p WHERE p.tiers_id = :t ORDER BY p.date_debut DESC, p.id DESC LIMIT 50');
        $prets->execute(['t' => $tiersId]);
        $interventions = $pdo->prepare('SELECT i.id, i.cree_le, o.code, o.designation FROM stock_interventions i JOIN stock_objets o ON o.id = i.objet_id '
            .'WHERE i.demandeur_id = :t ORDER BY i.cree_le DESC LIMIT 50');
        $interventions->execute(['t' => $tiersId]);
        $lieux = $pdo->prepare('SELECT id, nom FROM stock_lieux WHERE tiers_id = :t ORDER BY nom');
        $lieux->execute(['t' => $tiersId]);

        return [
            ['titre' => 'stock.tiers.provenance', 'elements' => $objets('provenance_id')],
            ['titre' => 'stock.tiers.proprietaire', 'elements' => $objets('proprietaire_id')],
            ['titre' => 'stock.tiers.prets', 'elements' => array_map(static fn (array $p): array => [
                'libelle' => 'P-'.$p['id'].' — '.$p['codes'],
                'url' => '/prets/'.$p['id'],
                'detail' => (new \DateTimeImmutable((string) $p['date_debut']))->format('d/m/Y').' → '.(new \DateTimeImmutable((string) $p['date_retour_prevue']))->format('d/m/Y'),
            ], $prets->fetchAll(\PDO::FETCH_ASSOC))],
            ['titre' => 'stock.tiers.interventions', 'elements' => array_map(static fn (array $i): array => [
                'libelle' => 'I-'.$i['id'].' — '.$i['code'].' '.$i['designation'],
                'url' => '/interventions/'.$i['id'],
                'detail' => (new \DateTimeImmutable((string) $i['cree_le']))->format('d/m/Y'),
            ], $interventions->fetchAll(\PDO::FETCH_ASSOC))],
            ['titre' => 'stock.tiers.lieux', 'elements' => array_map(static fn (array $l): array => ['libelle' => (string) $l['nom'], 'url' => '/stock/lieux/'.$l['id']], $lieux->fetchAll(\PDO::FETCH_ASSOC))],
        ];
    }

    public function engagementsEnCours(int $tiersId): array
    {
        $pdo = $this->connexion->pdo();
        $engagements = [];
        $prets = $pdo->prepare("SELECT COUNT(*) FROM stock_prets WHERE tiers_id = :t AND statut IN ('reserve', 'en_cours')");
        $prets->execute(['t' => $tiersId]);
        if ((int) $prets->fetchColumn() > 0) {
            $engagements[] = 'stock.tiers.engagements.pret';
        }
        $confies = $pdo->prepare("SELECT COUNT(*) FROM stock_objets WHERE proprietaire_id = :t AND detention = 'confie' AND (confie_etape IS NULL OR confie_etape <> 'rendu') AND supprime_le IS NULL");
        $confies->execute(['t' => $tiersId]);
        if ((int) $confies->fetchColumn() > 0) {
            $engagements[] = 'stock.tiers.engagements.confie';
        }
        $interventions = $pdo->prepare("SELECT COUNT(*) FROM stock_interventions WHERE demandeur_id = :t AND statut IN ('a_faire', 'en_cours')");
        $interventions->execute(['t' => $tiersId]);
        if ((int) $interventions->fetchColumn() > 0) {
            $engagements[] = 'stock.tiers.engagements.intervention';
        }

        return $engagements;
    }
}
