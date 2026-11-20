<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Domain\Securite\PermissionsNoyau;
use PortailAsso\Core\Domain\Securite\Policy;
use PortailAsso\Core\Domain\Tiers\Tiers;
use PortailAsso\Core\Domain\Tiers\TypeTiers;
use PortailAsso\Core\Infrastructure\Export\Csv;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalLecteur;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;
use PortailAsso\Core\Infrastructure\Persistence\TiersDepot;
use PortailAsso\Core\Infrastructure\Persistence\UtilisateurDepot;
use PortailAsso\Core\Kernel\Container;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;
use PortailAsso\Core\Kernel\Traducteur;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\GestionTiers;
use PortailAsso\Core\Service\OperationRefusee;

/**
 * Tiers (SPECIFICATION.md §8, §21) : liste, recherche, fiche en consultation,
 * édition explicite, lien au compte (administrateur), anonymisation et export
 * (gestionnaire).
 */
final class TiersController extends ControleurAbstrait
{
    private const FILTRES = ['q', 'type', 'qualite', 'anonymises'];

    private const CHAMPS = ['type', 'nom', 'prenom', 'email', 'telephone', 'adresse', 'identifiant_externe', 'notes', 'version'];

    public function __construct(
        private readonly Vues $vues,
        private readonly TiersDepot $tiers,
        private readonly GestionTiers $gestion,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly JournalLecteur $journal,
        private readonly JournalWriter $journalWriter,
        private readonly Connexion $connexion,
        private readonly ParametreDepot $parametres,
        private readonly ModuleRegistry $modules,
        private readonly Container $conteneur,
        private readonly Policy $policy,
        private readonly Traducteur $traducteur,
    ) {
    }

    public function liste(Request $requete): Response
    {
        $filtres = $this->filtres($requete);
        $page = max(1, (int) $requete->query('page', '1'));
        [$lignes, $total] = $this->tiers->rechercher($filtres, $page);

        return $this->vues->reponse('tiers/liste.html.twig', [
            'lignes' => $lignes,
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / TiersDepot::PAR_PAGE)),
            'filtres' => $filtres,
            'requete_filtres' => http_build_query(array_filter($filtres, static fn (string $v): bool => '' !== $v)),
            'qualites' => $this->gestion->qualitesProposees(),
        ], $requete);
    }

    public function nouveau(Request $requete): Response
    {
        return $this->formulaire($requete, null, ['type' => TypeTiers::Personne->value], [], []);
    }

    public function creer(Request $requete): Response
    {
        [$tiers, $erreurs, $doublons] = $this->gestion->creer($requete->toutPost(), $this->utilisateur($requete));
        if (null === $tiers) {
            return $this->formulaire($requete, null, $this->saisie($requete), $erreurs, $doublons, 422);
        }

        return $this->rediriger($requete, '/tiers/'.$tiers->id, 'core.tiers.messages.cree');
    }

    public function fiche(Request $requete, string $id): Response
    {
        $tiers = $this->trouver($id);
        $liens = [];
        foreach ($this->modules->liensTiers($this->conteneur) as $fournisseur) {
            array_push($liens, ...$fournisseur->liens($tiers->id));
        }
        $compte = null === $tiers->utilisateurId ? null : $this->utilisateurs->parId($tiers->utilisateurId);
        $peutLier = $this->policy->autorise($this->utilisateur($requete), PermissionsNoyau::UTILISATEURS_GERER);

        return $this->vues->reponse('tiers/fiche.html.twig', [
            'tiers' => $tiers,
            'qualites' => $this->libellesQualites($tiers),
            'liens' => $liens,
            'compte' => $compte,
            'comptes' => $peutLier && !$tiers->estAnonymise() ? $this->comptesLiables($tiers) : [],
            'historique' => $this->journal->historique(GestionTiers::TYPE, $tiers->id, 50),
        ], $requete);
    }

    public function edition(Request $requete, string $id): Response
    {
        $tiers = $this->modifiable($id);

        return $this->formulaire($requete, $tiers, self::valeurs($tiers), [], []);
    }

    public function enregistrer(Request $requete, string $id): Response
    {
        $tiers = $this->trouver($id);
        try {
            $erreurs = $this->gestion->modifier($tiers, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->formulaire($requete, $tiers, $this->saisie($requete), ['general' => $e->cleMessage], [], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $tiers, $this->saisie($requete), $erreurs, [], 422);
        }

        return $this->rediriger($requete, '/tiers/'.$tiers->id, 'core.tiers.messages.modifie');
    }

    public function lierCompte(Request $requete, string $id): Response
    {
        $tiers = $this->trouver($id);
        $compte = $requete->post('utilisateur');
        try {
            $this->gestion->lierCompte($tiers, \is_string($compte) && ctype_digit($compte) && '0' !== $compte ? (int) $compte : null, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/tiers/'.$tiers->id.'#compte', $e->cleMessage, 'erreur');
        }

        return $this->rediriger($requete, '/tiers/'.$tiers->id.'#compte', 'core.tiers.messages.compte');
    }

    public function anonymiser(Request $requete, string $id): Response
    {
        $tiers = $this->trouver($id);
        if ('ANONYMISER' !== strtoupper(trim((string) $requete->post('confirmation')))) {
            return $this->rediriger($requete, '/tiers/'.$tiers->id.'#anonymiser', 'core.tiers.erreurs.confirmation', 'erreur');
        }
        $this->gestion->anonymiser($tiers, $this->utilisateur($requete));

        return $this->rediriger($requete, '/tiers/'.$tiers->id, 'core.tiers.messages.anonymise');
    }

    /** Export CSV de la liste filtrée (gestionnaire) ; l'export de données personnelles est journalisé. */
    public function exporter(Request $requete): Response
    {
        $filtres = $this->filtres($requete);
        $csv = Csv::depuisReglage((string) $this->parametres->lire(Csv::PARAMETRE, 'point_virgule'));
        $colonnes = ['id' => 'core.tiers.export.numero', 'type' => 'core.tiers.champs.type', 'nom' => 'core.tiers.champs.nom', 'prenom' => 'core.tiers.champs.prenom',
            'email' => 'core.tiers.champs.email', 'telephone' => 'core.tiers.champs.telephone', 'adresse' => 'core.tiers.champs.adresse', 'qualites' => 'core.tiers.champs.qualites',
            'identifiant_externe' => 'core.tiers.champs.identifiant_externe', 'consentement_le' => 'core.tiers.export.informee_le', 'anonymise_le' => 'core.tiers.export.anonymise_le', 'cree_le' => 'core.tiers.export.cree_le'];
        $corps = Csv::BOM.$csv->ligne(array_map(fn (string $cle): string => $this->traducteur->t($cle), array_values($colonnes)));
        $nombre = 0;
        foreach ($this->tiers->pourExport($filtres) as $ligne) {
            $cellules = [];
            foreach (array_keys($colonnes) as $colonne) {
                $valeur = $ligne[$colonne] ?? null;
                $cellules[] = match (true) {
                    'type' === $colonne => $this->traducteur->t('core.tiers.types.'.$valeur),
                    \in_array($colonne, ['consentement_le', 'anonymise_le', 'cree_le'], true) => null === $valeur ? null : (new \DateTimeImmutable((string) $valeur, new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z'),
                    default => null === $valeur ? null : (string) $valeur,
                };
            }
            $corps .= $csv->ligne($cellules);
            ++$nombre;
        }
        // La recherche saisie peut contenir un nom : elle n'est pas recopiée dans le journal.
        $auteur = $this->utilisateur($requete);
        $this->connexion->transaction(fn () => $this->journalWriter->ecrire($auteur, GestionTiers::TYPE, 'export', ['contexte' => ['nombre' => $nombre, 'filtres' => array_filter(array_diff_key($filtres, ['q' => true]), static fn (string $v): bool => '' !== $v), 'recherche' => '' !== $filtres['q']]]));

        return new Response($corps, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="tiers-'.(new \DateTimeImmutable('today'))->format('Y-m-d').'.csv"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function trouver(string $id): Tiers
    {
        return $this->tiers->parId((int) $id) ?? throw HttpException::introuvable();
    }

    private function modifiable(string $id): Tiers
    {
        $tiers = $this->trouver($id);
        if ($tiers->estAnonymise()) {
            throw HttpException::introuvable();
        }

        return $tiers;
    }

    /** @return array<string, string> */
    private function filtres(Request $requete): array
    {
        $filtres = [];
        foreach (self::FILTRES as $nom) {
            $valeur = $requete->query($nom);
            $filtres[$nom] = \is_string($valeur) ? trim($valeur) : '';
        }

        return $filtres;
    }

    /** @return list<string> */
    private function libellesQualites(Tiers $tiers): array
    {
        $libelles = [];
        foreach ($this->gestion->qualitesProposees($tiers) as $qualite) {
            if (\in_array($qualite->id, $tiers->qualites, true)) {
                $libelles[] = $qualite->libelle;
            }
        }

        return $libelles;
    }

    /** @return list<array{valeur: string, libelle: string}> comptes actifs non liés à un autre tiers */
    private function comptesLiables(Tiers $tiers): array
    {
        $comptes = [];
        foreach ($this->utilisateurs->tous() as $compte) {
            $lie = $this->tiers->parUtilisateur($compte->id);
            if (!$compte->estAnonymise() && (null === $lie || $lie->id === $tiers->id)) {
                $comptes[] = ['valeur' => (string) $compte->id, 'libelle' => $compte->nomAffiche.' ('.$compte->identifiant.')'];
            }
        }

        return $comptes;
    }

    /**
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     * @param list<array{id: int, nom: string}> $doublons
     */
    private function formulaire(Request $requete, ?Tiers $tiers, array $valeurs, array $erreurs, array $doublons, int $statut = 200): Response
    {
        $choisies = \is_array($valeurs['qualites'] ?? null) ? array_map('intval', $valeurs['qualites']) : ($tiers->qualites ?? []);

        return $this->vues->reponse('tiers/formulaire.html.twig', [
            'tiers' => $tiers,
            'valeurs' => $valeurs + array_fill_keys(self::CHAMPS, ''),
            'qualites' => $this->gestion->qualitesProposees($tiers),
            'qualites_choisies' => $choisies,
            'erreurs' => $erreurs,
            'doublons' => $doublons,
            'deja_informee' => null !== $tiers?->consentementLe,
        ], $requete, $statut);
    }

    /** @return array<string, mixed> */
    private function saisie(Request $requete): array
    {
        $saisie = [];
        foreach (self::CHAMPS as $champ) {
            $valeur = $requete->post($champ);
            $saisie[$champ] = \is_string($valeur) ? $valeur : '';
        }
        $qualites = $requete->post('qualites');
        $saisie['qualites'] = \is_array($qualites) ? array_values(array_filter($qualites, 'is_string')) : [];
        $saisie['informee'] = $requete->post('informee');

        return $saisie;
    }

    /** @return array<string, mixed> */
    private static function valeurs(Tiers $t): array
    {
        return [
            'type' => $t->type->value,
            'nom' => $t->nom,
            'prenom' => (string) $t->prenom,
            'email' => (string) $t->email,
            'telephone' => (string) $t->telephone,
            'adresse' => (string) $t->adresse,
            'identifiant_externe' => (string) $t->identifiantExterne,
            'notes' => (string) $t->notes,
            'version' => (string) $t->version,
            'qualites' => array_map('strval', $t->qualites),
        ];
    }
}
