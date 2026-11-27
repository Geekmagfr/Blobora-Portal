<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Adherents\Http;

use PortailAsso\Core\Domain\Securite\Policy;
use PortailAsso\Core\Http\Controller\ControleurAbstrait;
use PortailAsso\Core\Infrastructure\Export\Csv;
use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;
use PortailAsso\Core\Infrastructure\Persistence\TiersDepot;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Traducteur;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Adherents\Domain\Periode;
use PortailAsso\Modules\Adherents\Infrastructure\AdhesionDepot;
use PortailAsso\Modules\Adherents\Service\GestionAdhesions;
use PortailAsso\Modules\Adherents\Service\ReglagesAdherents;
use PortailAsso\Modules\Caisse\Domain\Montant;
use PortailAsso\Modules\Caisse\Domain\Moyen;
use PortailAsso\Modules\Caisse\Infrastructure\ReferentielsCaisseDepot;

/** Adhérents : liste, fiche, adhérer ou renouveler, export (§4.1, §4.5). */
final class AdherentsController extends ControleurAbstrait
{
    public const STATUTS = ['tous', 'a_jour', 'expire_bientot', 'expiree', 'a_renouveler'];

    private const CHAMPS = ['tiers', 'tiers_nom', 'tiers_prenom', 'tiers_telephone', 'tiers_email', 'tiers_informee', 'tarif', 'montant', 'moyen', 'caisse',
        'cheque_numero', 'cheque_banque', 'date', 'commentaire', 'retour'];

    public function __construct(
        private readonly Vues $vues,
        private readonly GestionAdhesions $gestion,
        private readonly AdhesionDepot $adhesions,
        private readonly ReglagesAdherents $reglages,
        private readonly ReferentielsCaisseDepot $referentielsCaisse,
        private readonly TiersDepot $tiers,
        private readonly Policy $policy,
        private readonly ParametreDepot $parametres,
        private readonly Traducteur $traducteur,
    ) {
    }

    public function liste(Request $requete): Response
    {
        $statut = \is_string($requete->query('statut')) && \in_array($requete->query('statut'), self::STATUTS, true) ? $requete->query('statut') : 'tous';
        $q = \is_string($requete->query('q')) ? mb_substr(trim($requete->query('q')), 0, 100) : '';
        $page = max(1, (int) (\is_scalar($requete->query('page')) ? $requete->query('page') : 1));
        $jour = new \DateTimeImmutable('today');
        $seuil = $this->reglages->seuilJours();
        [$lignes, $total] = $this->adhesions->rechercher(['statut' => $statut, 'q' => $q], $jour, $seuil, $page);

        return $this->vues->reponse('@adherents/liste.html.twig', [
            'lignes' => array_map(static fn (array $l): array => $l + ['statut' => Periode::statut(new \DateTimeImmutable($l['fin']), $jour, $seuil)], $lignes),
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / AdhesionDepot::PAR_PAGE)),
            'statut' => $statut,
            'statuts' => self::STATUTS,
            'q' => $q,
            'compteurs' => $this->adhesions->compteurs($jour),
        ], $requete);
    }

    public function fiche(Request $requete, string $id): Response
    {
        $tiers = $this->tiers->parId((int) $id);
        if (null === $tiers) {
            throw HttpException::introuvable();
        }
        $adhesions = $this->adhesions->duTiers($tiers->id);
        $fin = $this->adhesions->derniereFin($tiers->id);

        return $this->vues->reponse('@adherents/fiche.html.twig', [
            'tiers' => $tiers,
            'nom' => $this->tiers->nomDe($tiers->id),
            'statut' => Periode::statut($fin, new \DateTimeImmutable('today'), $this->reglages->seuilJours()),
            'fin' => $fin,
            'adhesions' => array_map(static fn ($a): array => ['a' => $a, 'montant' => Montant::afficher($a->montantCentimes)], $adhesions),
            'voir_caisse' => $this->policy->autorise($this->utilisateur($requete), 'caisse.voir_tout'),
        ], $requete);
    }

    public function formulaire(Request $requete): Response
    {
        $valeurs = ['moyen' => Moyen::Especes->value, 'date' => (new \DateTimeImmutable('today'))->format('Y-m-d')];
        foreach (['tiers', 'retour'] as $champ) {
            if (\is_string($requete->query($champ))) {
                $valeurs[$champ] = mb_substr($requete->query($champ), 0, 300);
            }
        }
        $tarifs = $this->gestion->tarifsActifs();
        if (1 === \count($tarifs)) {
            $valeurs['tarif'] = (string) $tarifs[0]->id;
        }

        return $this->afficher($requete, $valeurs, [], []);
    }

    public function adherer(Request $requete): Response
    {
        try {
            [$resultat, $erreurs, $doublons] = $this->gestion->adherer($requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->afficher($requete, $this->saisie($requete), ['general' => $e->cleMessage], [], 409);
        }
        if (null === $resultat) {
            return $this->afficher($requete, $this->saisie($requete), $erreurs, $doublons, 422);
        }
        $retour = self::retourSur($requete->post('retour'));

        return $this->rediriger($requete, '/' !== $retour ? $retour : '/adherents/'.$resultat['tiers'], 'adherents.messages.adhesion', 'succes',
            ['fin' => $resultat['fin']->format('d/m/Y'), 'numero' => $resultat['numero']]);
    }

    public function export(Request $requete): Response
    {
        $statut = \is_string($requete->query('statut')) && \in_array($requete->query('statut'), self::STATUTS, true) ? $requete->query('statut') : 'tous';
        $jour = new \DateTimeImmutable('today');
        $seuil = $this->reglages->seuilJours();
        $csv = Csv::depuisReglage((string) $this->parametres->lire(Csv::PARAMETRE, 'point_virgule'));
        $t = $this->traducteur->t(...);
        $corps = Csv::BOM.$csv->ligne([$t('adherents.export.code'), $t('adherents.export.nom'), $t('adherents.export.statut'), $t('adherents.export.fin'), $t('adherents.export.premiere')]);
        foreach ($this->adhesions->rechercher(['statut' => $statut], $jour, $seuil, 1, null)[0] as $l) {
            $corps .= $csv->ligne(['T-'.$l['tiers_id'], $l['nom'], $t('adherents.statuts.'.Periode::statut(new \DateTimeImmutable($l['fin']), $jour, $seuil)), $l['fin'], $l['premiere']]);
        }

        return new Response($corps, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="adherents-'.$jour->format('Y-m-d').'.csv"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @param array<string, string> $valeurs
     * @param array<string, string> $erreurs
     * @param list<array{id: int, nom: string}> $doublons
     */
    private function afficher(Request $requete, array $valeurs, array $erreurs, array $doublons, int $statut = 200): Response
    {
        $caisses = $this->referentielsCaisse->caisses(true);
        $defaut = '';
        foreach ($caisses as $c) {
            if ($c->parDefaut) {
                $defaut = (string) $c->id;
            }
        }
        $valeurs += ['caisse' => '' === $defaut && [] !== $caisses ? (string) $caisses[0]->id : $defaut];
        $tiersId = (int) ($valeurs['tiers'] ?? 0);
        $statutTiers = null;
        if ($tiersId > 0) {
            $fin = $this->adhesions->derniereFin($tiersId);
            $statutTiers = ['code' => Periode::statut($fin, new \DateTimeImmutable('today'), $this->reglages->seuilJours()), 'fin' => $fin,
                'nouvelle_fin' => Periode::fin(Periode::debut(new \DateTimeImmutable('today'), $fin))];
        }

        return $this->vues->reponse('@adherents/adherer.html.twig', [
            'valeurs' => $valeurs + array_fill_keys(self::CHAMPS, ''),
            'erreurs' => $erreurs,
            'doublons' => $doublons,
            'options_tarifs' => array_map(static fn ($t): array => ['valeur' => (string) $t->id, 'libelle' => $t->libelle.($t->montantCentimes > 0 ? ' — '.Montant::afficher($t->montantCentimes) : '')],
                $this->gestion->tarifsActifs()),
            'options_moyens' => array_map(static fn (Moyen $m): array => ['valeur' => $m->value, 'libelle' => $m->libelle()], Moyen::cases()),
            'options_caisses' => array_map(static fn ($c): array => ['valeur' => (string) $c->id, 'libelle' => $c->libelle], $caisses),
            'options_tiers' => $this->tiers->choix($tiersId > 0 ? $tiersId : null),
            'statut_tiers' => $statutTiers,
            'fin_si_aujourdhui' => Periode::fin(new \DateTimeImmutable('today')),
            'aujourdhui' => (new \DateTimeImmutable('today'))->format('Y-m-d'),
            'date_min' => (new \DateTimeImmutable('today'))->modify('-30 days')->format('Y-m-d'),
        ], $requete, $statut);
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
}
