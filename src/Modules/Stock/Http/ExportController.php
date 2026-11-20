<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Http;

use PortailAsso\Core\Http\Controller\ControleurAbstrait;
use PortailAsso\Core\Infrastructure\Export\Csv;
use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Traducteur;
use PortailAsso\Modules\Stock\Infrastructure\ObjetDepot;
use PortailAsso\Modules\Stock\Service\ChampsStock;

/**
 * Export CSV de la liste d'objets courante, filtres appliqués (ACCEPTANCE_TESTS 7.1) :
 * toutes les colonnes du noyau puis les champs personnalisés actifs, en-têtes en français,
 * dates ISO, UTF-8 avec BOM.
 */
final class ExportController extends ControleurAbstrait
{
    /** Colonnes exportées : clé de la requête => clé du libellé d'en-tête. */
    private const COLONNES = [
        'code' => 'stock.export.colonnes.code',
        'famille' => 'stock.objets.champs.famille',
        'categorie' => 'stock.objets.champs.categorie',
        'designation' => 'stock.objets.champs.designation',
        'marque' => 'stock.objets.champs.marque',
        'modele' => 'stock.objets.champs.modele',
        'couleur' => 'stock.objets.champs.couleur',
        'taille' => 'stock.objets.champs.taille',
        'numero_serie' => 'stock.objets.champs.numero_serie',
        'numero_marquage' => 'stock.export.colonnes.numero_marquage',
        'etat' => 'stock.objets.champs.etat',
        'destination' => 'stock.objets.champs.destination',
        'disponibilite_cache' => 'stock.objets.champs.disponibilite',
        'detention' => 'stock.export.colonnes.detention',
        'lieu' => 'stock.objets.champs.lieu',
        'date_entree' => 'stock.objets.champs.date_entree',
        'mode_entree' => 'stock.objets.champs.mode_entree',
        'prix_vente_envisage' => 'stock.export.colonnes.prix_vente_envisage',
        'commentaire' => 'stock.objets.champs.commentaire',
        'cree_le' => 'stock.export.colonnes.cree_le',
        'modifie_le' => 'stock.export.colonnes.modifie_le',
        'type_sortie' => 'stock.sorties.champs.type',
        'date_sortie' => 'stock.sorties.champs.date',
        'prix_sortie' => 'stock.sorties.champs.prix',
    ];

    public function __construct(
        private readonly ObjetDepot $objets,
        private readonly ParametreDepot $parametres,
        private readonly Traducteur $traducteur,
        private readonly ChampsStock $champs,
    ) {
    }

    public function objets(Request $requete): Response
    {
        $filtres = [];
        foreach (ObjetDepot::FILTRES as $nom) {
            $valeur = $requete->query($nom);
            $filtres[$nom] = \is_string($valeur) ? trim($valeur) : '';
        }
        $cp = $this->champs->filtres($this->champs->objets(), $filtres['famille'], $requete->query('cp'), 'o');
        // Champs personnalisés actifs : une colonne chacun, après les colonnes du noyau (§7.1, §14).
        $personnalises = $this->champs->exportes($this->champs->objets());
        $csv = Csv::depuisReglage((string) $this->parametres->lire(Csv::PARAMETRE, 'point_virgule'));
        $entetes = [...array_map(fn (string $cle): string => $this->traducteur->t($cle), array_values(self::COLONNES)), ...array_map(static fn ($d): string => $d->libelle, $personnalises)];
        $corps = Csv::BOM.$csv->ligne($entetes);
        foreach ($this->objets->pourExport($filtres, $cp['conditions']) as $ligne) {
            $cellules = [];
            foreach (array_keys(self::COLONNES) as $colonne) {
                $valeur = $ligne[$colonne] ?? null;
                $cellules[] = match ($colonne) {
                    'disponibilite_cache' => $this->traducteur->t('stock.disponibilites.'.$valeur),
                    'detention' => $this->traducteur->t('stock.export.detentions.'.$valeur),
                    'prix_vente_envisage', 'prix_sortie' => $csv->montant(null === $valeur ? null : (string) $valeur),
                    // Horodatages en base en UTC : ISO 8601 avec le fuseau.
                    'cree_le', 'modifie_le' => (new \DateTimeImmutable((string) $valeur, new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z'),
                    default => null === $valeur ? null : (string) $valeur,
                };
            }
            foreach ($this->champs->cellules($this->champs->objets(), $personnalises, $ligne['champs_perso'] ?? null) as $i => $cellule) {
                $cellules[] = '' === $cellule ? null : ($personnalises[$i]->type->estNumerique() ? $csv->montant($cellule) : $cellule);
            }
            $corps .= $csv->ligne($cellules);
        }

        return new Response($corps, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="stock-'.(new \DateTimeImmutable('today'))->format('Y-m-d').'.csv"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
