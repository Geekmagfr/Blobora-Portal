<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Core\Domain\Tiers\LiensTiersInterface;
use Blobora\Core\Infrastructure\Persistence\Connexion;

/**
 * Ce que la fiche d'un tiers montre du module (SPECIFICATION §16) : les chantiers et les
 * équipements où il figure, sans montant ; un chantier en cours retarde l'anonymisation.
 */
final class LiensTiersMaison implements LiensTiersInterface
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function liens(int $tiersId): array
    {
        $liens = [];
        foreach ([
            ['maison_patrimoine.tiers.chantiers', 'chantiers', 'SELECT c.code, c.titre AS nom FROM maison_patrimoine_chantiers c WHERE c.supprime_le IS NULL
                AND (EXISTS (SELECT 1 FROM maison_patrimoine_lignes l WHERE l.chantier_id = c.id AND l.tiers_id = :ligne)
                    OR EXISTS (SELECT 1 FROM maison_patrimoine_interventions i WHERE i.chantier_id = c.id AND i.tiers_id = :intervention)) ORDER BY c.titre LIMIT 50', ['ligne' => $tiersId, 'intervention' => $tiersId]],
            ['maison_patrimoine.tiers.equipements', 'equipements', 'SELECT e.code, e.nom FROM maison_patrimoine_equipements e WHERE e.supprime_le IS NULL
                AND EXISTS (SELECT 1 FROM maison_patrimoine_interventions i WHERE i.equipement_id = e.id AND i.tiers_id = :intervention) ORDER BY e.nom LIMIT 50', ['intervention' => $tiersId]],
        ] as [$titre, $adresse, $sql, $parametres]) {
            $requete = $this->connexion->pdo()->prepare($sql);
            $requete->execute($parametres);
            $elements = array_map(static fn (array $l): array => ['libelle' => (string) $l['nom'], 'url' => '/maison-patrimoine/'.$adresse.'/'.$l['code']], $requete->fetchAll(\PDO::FETCH_ASSOC));
            if ([] !== $elements) {
                $liens[] = ['titre' => $titre, 'elements' => $elements];
            }
        }

        return $liens;
    }

    public function engagementsEnCours(int $tiersId): array
    {
        $requete = $this->connexion->pdo()->prepare("SELECT COUNT(*) FROM maison_patrimoine_lignes l JOIN maison_patrimoine_chantiers c ON c.id = l.chantier_id WHERE l.tiers_id = :id AND c.etat = 'en_cours' AND c.supprime_le IS NULL");
        $requete->execute(['id' => $tiersId]);

        $engagements = (int) $requete->fetchColumn() > 0 ? ['maison_patrimoine.tiers.engagement'] : [];
        // Frais fixe en cours : seul le fait est dit, ni libellé ni montant (réservés à `finances`).
        $frais = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM maison_patrimoine_frais WHERE tiers_id = :id AND supprime_le IS NULL AND (fin IS NULL OR fin >= CURDATE())');
        $frais->execute(['id' => $tiersId]);

        if ((int) $frais->fetchColumn() > 0) {
            $engagements[] = 'maison_patrimoine.tiers.frais_en_cours';
        }
        // Crédit non remboursé (ou sans échéancier) : même discrétion que pour les frais.
        $credits = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM maison_patrimoine_credits c WHERE c.tiers_id = :id AND c.supprime_le IS NULL AND (
            NOT EXISTS (SELECT 1 FROM maison_patrimoine_echeanciers e WHERE e.credit_id = c.id)
            OR EXISTS (SELECT 1 FROM maison_patrimoine_echeanciers e JOIN maison_patrimoine_echeances l ON l.echeancier_id = e.id WHERE e.credit_id = c.id AND l.date_echeance > CURDATE()
                AND l.date_echeance >= e.date_effet
                -- Une échéance remplacée par un échéancier plus récent de même nature ne compte plus (EcheancierCredit::enVigueur).
                AND NOT EXISTS (SELECT 1 FROM maison_patrimoine_echeanciers r WHERE r.credit_id = c.id AND r.nature = e.nature AND r.date_effet > e.date_effet AND r.date_effet <= l.date_echeance)))');
        $credits->execute(['id' => $tiersId]);

        return (int) $credits->fetchColumn() > 0 ? [...$engagements, 'maison_patrimoine.tiers.credit_en_cours'] : $engagements;
    }
}
