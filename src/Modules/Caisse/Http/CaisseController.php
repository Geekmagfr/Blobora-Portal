<?php

declare(strict_types=1);

namespace Blobora\Modules\Caisse\Http;

use Blobora\Core\Domain\Environnement\Effet;
use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Http\Controller\ControleurAbstrait;
use Blobora\Core\Infrastructure\Export\Csv;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Core\Infrastructure\Persistence\TiersDepot;
use Blobora\Core\Kernel\GardeEnvironnement;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Caisse\Domain\Encaissement;
use Blobora\Modules\Caisse\Domain\Montant;
use Blobora\Modules\Caisse\Domain\Moyen;
use Blobora\Modules\Caisse\Infrastructure\EncaissementDepot;
use Blobora\Modules\Caisse\Infrastructure\EnvoiDepot;
use Blobora\Modules\Caisse\Infrastructure\ReferentielsCaisseDepot;
use Blobora\Modules\Caisse\Permissions;
use Blobora\Modules\Caisse\Service\ExportComptable;
use Blobora\Modules\Caisse\Service\GestionEncaissements;

/**
 * Encaisser, consulter, annuler, exporter (modules/adherents/SPECIFICATION.md §3.1
 * à §3.3, §7.6). Un bénévole ne voit que ses propres encaissements.
 */
final class CaisseController extends ControleurAbstrait
{
    private const CHAMPS = ['montant', 'nature', 'moyen', 'caisse', 'cheque_numero', 'cheque_banque', 'tiers', 'tiers_nom', 'tiers_prenom', 'tiers_telephone', 'tiers_email',
        'tiers_informee', 'date', 'commentaire', 'entite_type', 'entite_id'];

    private const FILTRES = ['du', 'au', 'nature', 'moyen', 'caisse', 'auteur', 'etat', 'remise'];

    public function __construct(
        private readonly Vues $vues,
        private readonly GestionEncaissements $gestion,
        private readonly EncaissementDepot $encaissements,
        private readonly ReferentielsCaisseDepot $referentiels,
        private readonly TiersDepot $tiers,
        private readonly Policy $policy,
        private readonly ExportComptable $exportComptable,
        private readonly ParametreDepot $parametres,
        private readonly Traducteur $traducteur,
        private readonly EnvoiDepot $envois,
        private readonly GardeEnvironnement $garde,
    ) {
    }

    public function accueil(Request $requete): Response
    {
        $utilisateur = $this->utilisateur($requete);
        $toutVoir = $this->policy->autorise($utilisateur, Permissions::VOIR_TOUT);
        $filtres = $this->filtres($requete, $toutVoir);
        $page = max(1, (int) (\is_scalar($requete->query('page')) ? $requete->query('page') : 1));
        [$lignes, $total] = $this->encaissements->rechercher($filtres, $page);
        $soldes = $toutVoir ? $this->encaissements->soldes() : [];

        return $this->vues->reponse('@caisse/accueil.html.twig', [
            'lignes' => $lignes,
            'montants' => array_combine(array_map(static fn (Encaissement $e): int => $e->id, $lignes), array_map(static fn (Encaissement $e): string => Montant::afficher($e->montantCentimes), $lignes)),
            'total' => $total,
            'somme' => Montant::afficher($this->encaissements->totaux($filtres)['total']),
            'page' => $page,
            'pages' => max(1, (int) ceil($total / EncaissementDepot::PAR_PAGE)),
            'filtres' => $filtres,
            'requete_filtres' => http_build_query(array_filter($filtres, static fn ($v): bool => null !== $v && '' !== $v)),
            'tout_voir' => $toutVoir,
            'options_natures' => array_map(static fn ($n): array => ['valeur' => (string) $n->id, 'libelle' => $n->libelle], $this->referentiels->natures()),
            'options_caisses' => array_map(static fn ($c): array => ['valeur' => (string) $c->id, 'libelle' => $c->libelle], $this->referentiels->caisses()),
            'options_moyens' => array_map(static fn (Moyen $m): array => ['valeur' => $m->value, 'libelle' => $m->libelle()], Moyen::cases()),
            'caisses' => $toutVoir ? array_map(static fn ($c): array => [
                'id' => $c->id, 'libelle' => $c->libelle,
                'especes' => Montant::afficher($soldes[$c->id]['especes'] ?? 0),
                'cheques' => Montant::afficher($soldes[$c->id]['cheques'] ?? 0),
                'nombre_cheques' => $soldes[$c->id]['nombre_cheques'] ?? 0,
                'vide' => 0 === ($soldes[$c->id]['especes'] ?? 0) + ($soldes[$c->id]['cheques'] ?? 0),
            ], $this->referentiels->caisses(true)) : [],
        ], $requete);
    }

    public function formulaire(Request $requete): Response
    {
        $valeurs = ['moyen' => Moyen::Especes->value, 'date' => (new \DateTimeImmutable('today'))->format('Y-m-d')];
        foreach (['montant', 'tiers', 'entite_type', 'entite_id', 'commentaire'] as $champ) {
            $valeur = $requete->query($champ);
            if (\is_string($valeur)) {
                $valeurs[$champ] = mb_substr($valeur, 0, 500);
            }
        }
        $code = $requete->query('nature');
        $natures = $this->gestion->naturesLibres();
        foreach ($natures as $n) {
            if ($n->code === (\is_string($code) ? $code : 'don')) {
                $valeurs['nature'] = (string) $n->id;
            }
        }

        return $this->afficher($requete, $valeurs, [], []);
    }

    public function encaisser(Request $requete): Response
    {
        try {
            [$numero, $erreurs, $doublons] = $this->gestion->encaisser($requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->afficher($requete, $this->saisie($requete), ['general' => $e->cleMessage], [], 409);
        }
        if (null === $numero) {
            return $this->afficher($requete, $this->saisie($requete), $erreurs, $doublons, 422);
        }

        return $this->rediriger($requete, '/caisse/encaissements/'.$numero, 'caisse.messages.encaisse', 'succes', ['numero' => $numero]);
    }

    public function fiche(Request $requete, string $numero): Response
    {
        $encaissement = $this->trouver($requete, $numero);

        return $this->afficherFiche($requete, $encaissement, []);
    }

    public function annuler(Request $requete, string $numero): Response
    {
        $encaissement = $this->trouver($requete, $numero);
        $utilisateur = $this->utilisateur($requete);
        try {
            $this->gestion->annuler($encaissement, $requete->post('motif'), $utilisateur, $this->policy->autorise($utilisateur, Permissions::ANNULER));
        } catch (OperationRefusee $e) {
            return $this->afficherFiche($requete, $encaissement, ['general' => $e->cleMessage], 409);
        }

        return $this->rediriger($requete, '/caisse/encaissements/'.$numero, 'caisse.messages.annule');
    }

    public function export(Request $requete): Response
    {
        $csv = Csv::depuisReglage((string) $this->parametres->lire(Csv::PARAMETRE, 'point_virgule'));
        $t = $this->traducteur->t(...);
        $corps = Csv::BOM.$csv->ligne(array_map(static fn (string $c): string => $t('caisse.export.colonnes.'.$c),
            ['numero', 'date', 'montant', 'nature', 'moyen', 'cheque', 'caisse', 'payeur', 'encaisse_par', 'remise', 'annule_le', 'motif', 'commentaire']));
        foreach ($this->encaissements->pourExport($this->filtres($requete, true)) as $e) {
            $corps .= $csv->ligne([
                $e->numero, $e->date->format('Y-m-d'), $csv->montant(Montant::decimal($e->montantCentimes)), $e->natureLibelle, $t($e->moyen->libelle()),
                trim(($e->chequeNumero ?? '').' '.($e->chequeBanque ?? '')), $e->caisseLibelle, $e->tiersNom, $e->encaisseParNom, $e->remiseNumero,
                $e->annuleLe?->format('Y-m-d H:i'), $e->motifAnnulation, $e->commentaire,
            ]);
        }

        return $this->fichierCsv($corps, 'encaissements');
    }

    public function exportComptable(Request $requete): Response
    {
        $filtres = $this->filtres($requete, true);
        $csv = Csv::depuisReglage((string) $this->parametres->lire(Csv::PARAMETRE, 'point_virgule'));
        $t = $this->traducteur->t(...);
        $corps = Csv::BOM.$csv->ligne(array_map(static fn (string $c): string => $t('caisse.export.comptable.'.$c),
            ['date', 'piece', 'type', 'libelle', 'debit', 'credit', 'montant', 'moyen', 'caisse', 'reference_paiement']));
        foreach ($this->exportComptable->ecritures($filtres['du'], $filtres['au']) as $e) {
            $corps .= $csv->ligne([$e->date->format('Y-m-d'), $e->piece, $e->type, $e->libelle, $e->debit, $e->credit, $csv->montant(Montant::decimal($e->montantCentimes)),
                null === $e->moyen ? null : $t('caisse.moyens.'.$e->moyen), $e->caisse, $e->referencePaiement]);
        }

        return $this->fichierCsv($corps, 'ecritures');
    }

    /**
     * @param array<string, string> $valeurs
     * @param array<string, string> $erreurs
     * @param list<array{id: int, nom: string}> $doublons
     */
    private function afficher(Request $requete, array $valeurs, array $erreurs, array $doublons, int $statut = 200): Response
    {
        $caisses = $this->referentiels->caisses(true);
        $defaut = '';
        foreach ($caisses as $c) {
            if ($c->parDefaut) {
                $defaut = (string) $c->id;
            }
        }
        $valeurs += ['caisse' => '' === $defaut && [] !== $caisses ? (string) $caisses[0]->id : $defaut];
        $natures = $this->gestion->naturesLibres();
        $tiersId = (int) ($valeurs['tiers'] ?? 0);

        return $this->vues->reponse('@caisse/encaisser.html.twig', [
            'valeurs' => $valeurs + array_fill_keys(self::CHAMPS, ''),
            'erreurs' => $erreurs,
            'doublons' => $doublons,
            'options_natures' => array_map(static fn ($n): array => ['valeur' => (string) $n->id, 'libelle' => $n->libelle], $natures),
            'natures_nom_obligatoire' => array_values(array_map(static fn ($n): string => (string) $n->id, array_filter($natures, static fn ($n): bool => $n->nomObligatoire))),
            'options_moyens' => array_map(static fn (Moyen $m): array => ['valeur' => $m->value, 'libelle' => $m->libelle()], Moyen::cases()),
            'options_caisses' => array_map(static fn ($c): array => ['valeur' => (string) $c->id, 'libelle' => $c->libelle], $caisses),
            'options_tiers' => $this->tiers->choix($tiersId > 0 ? $tiersId : null),
            'aujourdhui' => (new \DateTimeImmutable('today'))->format('Y-m-d'),
            'date_min' => (new \DateTimeImmutable('today'))->modify('-30 days')->format('Y-m-d'),
        ], $requete, $statut);
    }

    /** @param array<string, string> $erreurs */
    private function afficherFiche(Request $requete, Encaissement $encaissement, array $erreurs, int $statut = 200): Response
    {
        $utilisateur = $this->utilisateur($requete);
        $peutAnnuler = !$encaissement->estAnnule() && !$encaissement->estRemis()
            && ($this->policy->autorise($utilisateur, Permissions::ANNULER) || $this->gestion->annulableParAuteur($encaissement, $utilisateur));

        return $this->vues->reponse('@caisse/fiche.html.twig', [
            'e' => $encaissement,
            'montant' => Montant::afficher($encaissement->montantCentimes),
            'erreurs' => $erreurs,
            'peut_annuler' => $peutAnnuler,
            'annulation_auteur' => $peutAnnuler && !$this->policy->autorise($utilisateur, Permissions::ANNULER),
            'envois' => $this->policy->autorise($utilisateur, Permissions::VOIR_TOUT) ? $this->envois->deSource('encaissement', $encaissement->id) : [],
        ], $requete, $statut);
    }

    private function trouver(Request $requete, string $numero): Encaissement
    {
        $encaissement = $this->encaissements->parNumero($numero);
        if (null === $encaissement) {
            throw HttpException::introuvable();
        }
        $utilisateur = $this->utilisateur($requete);
        if ($encaissement->encaissePar !== $utilisateur->id && !$this->policy->autorise($utilisateur, Permissions::VOIR_TOUT)) {
            throw HttpException::interdit();
        }

        return $encaissement;
    }

    /** @return array<string, string|int|null> */
    private function filtres(Request $requete, bool $toutVoir): array
    {
        $filtres = [];
        foreach (self::FILTRES as $nom) {
            $valeur = $requete->query($nom);
            $filtres[$nom] = \is_string($valeur) ? trim($valeur) : null;
        }
        foreach (['du', 'au'] as $date) {
            if (null !== $filtres[$date] && 1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/', $filtres[$date])) {
                $filtres[$date] = null;
            }
        }
        if (!$toutVoir) {
            $filtres['auteur'] = $this->utilisateur($requete)->id;
        }

        return $filtres;
    }

    /** @return array<string, string> */
    private function saisie(Request $requete): array
    {
        $saisie = [];
        foreach (self::CHAMPS as $champ) {
            $valeur = $requete->post($champ);
            $saisie[$champ] = \is_string($valeur) ? $valeur : '';
        }

        return $saisie;
    }

    private function fichierCsv(string $corps, string $nom): Response
    {
        // Hors production (ADR 0043) : le nom du fichier dit qu'il ne s'agit pas de vraies écritures.
        $prefixe = $this->garde->autorise(Effet::DocumentOfficiel) ? '' : 'SPECIMEN-';

        return new Response($corps, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$prefixe.'caisse-'.$nom.'-'.(new \DateTimeImmutable('today'))->format('Y-m-d').'.csv"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
