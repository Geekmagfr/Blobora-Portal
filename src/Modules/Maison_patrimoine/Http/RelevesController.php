<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Http\Televersements;
use Blobora\Core\Infrastructure\Persistence\JournalLecteur;
use Blobora\Core\Kernel\Environnement;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Maison_patrimoine\Domain\Fluide;
use Blobora\Modules\Maison_patrimoine\Domain\LectureEcheancier;
use Blobora\Modules\Maison_patrimoine\Domain\ModeReleve;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;
use Blobora\Modules\Maison_patrimoine\Domain\OptionTarifaire;
use Blobora\Modules\Maison_patrimoine\Domain\Quantite;
use Blobora\Modules\Maison_patrimoine\Domain\Releve;
use Blobora\Modules\Maison_patrimoine\Domain\TableauCsv;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\CompteurDepot;
use Blobora\Modules\Maison_patrimoine\Permissions;
use Blobora\Modules\Maison_patrimoine\Service\ConflitDeVersion;
use Blobora\Modules\Maison_patrimoine\Service\GestionCompteurs;
use Blobora\Modules\Maison_patrimoine\Service\GestionReleves;
use Blobora\Modules\Maison_patrimoine\Service\Saisie;
use Blobora\Modules\Maison_patrimoine\Service\SuiviReleves;

/**
 * Compteurs, relevés et tableau de bord quotidien (SPECIFICATION §10.1). Volumes visibles de
 * `consulter` ; saisie et import avec `creer` ; retrait d'un relevé avec `modifier` ; compteurs
 * avec `gerer` (Module::routes). La valeur en euros n'est calculée qu'avec `finances`.
 */
final class RelevesController extends ControleurMaison
{
    private const URL = '/maison-patrimoine/releves';

    /** Jours montrés sur la fiche d'un compteur, et relevés listés. */
    private const JOURS = 31;

    private const RELEVES = 100;

    public function __construct(
        Policy $policy,
        ChantierDepot $chantiers,
        private readonly Vues $vues,
        private readonly Kernel $kernel,
        private readonly CompteurDepot $compteurs,
        private readonly GestionCompteurs $gestionCompteurs,
        private readonly GestionReleves $gestion,
        private readonly SuiviReleves $suivi,
        private readonly JournalLecteur $journal,
    ) {
        parent::__construct($policy, $chantiers);
    }

    public function tableau(Request $requete): Response
    {
        return $this->afficherTableau($requete, ['date_releve' => self::aujourdhui()], [], 200);
    }

    public function saisir(Request $requete): Response
    {
        $c = $this->compteurs->parCode(trim((string) ($requete->toutPost()['compteur'] ?? '')));
        if (null === $c || 1 !== (int) $c['actif']) {
            return $this->afficherTableau($requete, self::saisie($requete), ['compteur' => 'maison_patrimoine.erreurs.valeur'], 422);
        }
        $erreurs = $this->gestion->saisir($c, $requete->toutPost(), $this->utilisateur($requete));
        if ([] !== $erreurs) {
            return $this->afficherTableau($requete, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, self::URL, 'maison_patrimoine.releves.messages.ajoute');
    }

    public function compteur(Request $requete, string $code): Response
    {
        $c = $this->trouver($code);
        $au = self::aujourdhui();
        $du = (new \DateTimeImmutable($au))->modify('-'.(self::JOURS - 1).' days')->format('Y-m-d');
        $jours = array_reverse($this->suivi->parJour($c, $du, $au), true);
        $releves = array_reverse($this->compteurs->releves((int) $c['id']));

        return $this->vues->reponse('@maison_patrimoine/releves/compteur.html.twig', [
            'c' => $c,
            'jours' => array_map(static fn (?int $q): ?string => null === $q ? null : Quantite::afficher($q), $jours),
            'releves' => array_map(static fn (array $r): array => ['id' => $r['id'], 'date' => $r['releve']->date, 'valeur' => Quantite::afficher($r['releve']->valeur), 'changement' => $r['releve']->changement],
                \array_slice($releves, 0, self::RELEVES)),
            'autres' => max(0, \count($releves) - self::RELEVES),
            'peut_modifier' => $this->policy->autorise($this->utilisateur($requete), Permissions::MODIFIER),
            'peut_creer' => $this->policy->autorise($this->utilisateur($requete), Permissions::CREER),
            'peut_gerer' => $this->policy->autorise($this->utilisateur($requete), Permissions::GERER),
            'evenements' => $this->journal->historique(GestionCompteurs::TYPE, (int) $c['id']),
        ], $requete);
    }

    public function supprimerReleve(Request $requete, string $code, string $id): Response
    {
        $c = $this->trouver($code);
        try {
            $this->gestion->supprimer($c, (int) $id, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            if ('maison_patrimoine.erreurs.introuvable' === $e->cleMessage) {
                throw HttpException::introuvable();
            }

            return $this->rediriger($requete, self::URL.'/compteurs/'.$code.'#releves', $e->cleMessage, 'erreur');
        }

        return $this->rediriger($requete, self::URL.'/compteurs/'.$code.'#releves', 'maison_patrimoine.releves.messages.supprime');
    }

    public function nouveauCompteur(Request $requete): Response
    {
        return $this->formulaire($requete, null, ['fluide' => Fluide::Electricite->value, 'unite' => 'kwh', 'mode' => ModeReleve::Index->value, 'option_tarifaire' => 'base', 'actif' => '1'], [], 200);
    }

    public function creerCompteur(Request $requete): Response
    {
        [$code, $erreurs] = $this->gestionCompteurs->creer($requete->toutPost(), $this->utilisateur($requete));
        if (null === $code) {
            return $this->formulaire($requete, null, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, self::URL.'/compteurs/'.$code, 'maison_patrimoine.releves.messages.compteur_cree');
    }

    public function editionCompteur(Request $requete, string $code): Response
    {
        $c = $this->trouver($code);

        return $this->formulaire($requete, $c, array_map(static fn (mixed $v): string => (string) $v, $c), [], 200);
    }

    public function enregistrerCompteur(Request $requete, string $code): Response
    {
        $c = $this->trouver($code);
        try {
            $erreurs = $this->gestionCompteurs->modifier($c, $requete->toutPost(), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->formulaire($requete, $c, self::saisie($requete), ['general' => ConflitDeVersion::CLE], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $c, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, self::URL.'/compteurs/'.$code, 'maison_patrimoine.releves.messages.compteur_enregistre');
    }

    public function supprimerCompteur(Request $requete, string $code): Response
    {
        $c = $this->trouver($code);
        try {
            $this->gestionCompteurs->supprimer($c, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, self::URL.'/compteurs/'.$code, $e->cleMessage, 'erreur');
        }

        return $this->rediriger($requete, self::URL, 'maison_patrimoine.releves.messages.compteur_supprime');
    }

    public function importer(Request $requete, string $code): Response
    {
        return $this->depot($requete, $this->trouver($code), [], 200);
    }

    public function apercu(Request $requete, string $code): Response
    {
        $c = $this->trouver($code);
        $s = new Saisie($requete->toutPost());
        [$texte, $erreur] = $this->texteImporte($requete, $s);
        if (null !== $erreur || null === $texte) {
            return $this->depot($requete, $c, ['fichier' => $erreur ?? 'maison_patrimoine.credits.import.erreurs.vide'], 422);
        }
        try {
            $tableau = TableauCsv::lire($texte);
        } catch (\InvalidArgumentException $e) {
            return $this->depot($requete, $c, ['fichier' => 'maison_patrimoine.credits.import.erreurs.'.$e->getMessage()], 422);
        }
        if ('' !== $s->brut('colonnes_choisies')) {
            [$date, $valeur, $entete] = [self::colonne($s, 'col_date'), self::colonne($s, 'col_valeur'), $s->coche('entete')];
        } else {
            [$date, $valeur] = self::deviner($tableau);
            $entete = null === LectureEcheancier::date($tableau->lignes[0][$date ?? 0] ?? '');
        }

        return $this->afficherApercu($requete, $c, $texte, $tableau, $date, $valeur, $entete, false);
    }

    public function enregistrerImport(Request $requete, string $code): Response
    {
        $c = $this->trouver($code);
        $s = new Saisie($requete->toutPost());
        $texte = self::decoder($s->brut('contenu'));
        try {
            $tableau = TableauCsv::lire($texte ?? '');
        } catch (\InvalidArgumentException) {
            return $this->depot($requete, $c, ['fichier' => 'maison_patrimoine.credits.import.erreurs.vide'], 422);
        }

        return $this->afficherApercu($requete, $c, (string) $texte, $tableau, self::colonne($s, 'col_date'), self::colonne($s, 'col_valeur'), $s->coche('entete'), true);
    }

    /** @param array<string, mixed> $c */
    private function afficherApercu(Request $requete, array $c, string $texte, TableauCsv $tableau, ?int $date, ?int $valeur, bool $entete, bool $enregistrer): Response
    {
        $a = $enregistrer
            ? self::surFiche(fn (): array => $this->gestion->importer($c, $tableau, $date, $valeur, $entete, $this->utilisateur($requete)))
            : $this->gestion->analyser($c, $tableau, $date, $valeur, $entete);
        if ($enregistrer && [] === $a['erreurs'] && [] === $a['doublons']) {
            return $this->rediriger($requete, self::URL.'/compteurs/'.$c['code'].'#releves', 'maison_patrimoine.releves.messages.importes', 'succes', ['nombre' => \count($a['releves'])]);
        }

        return $this->vues->reponse('@maison_patrimoine/releves/apercu.html.twig', [
            'c' => $c,
            'contenu' => base64_encode($texte),
            'entete' => $entete,
            'titres' => $tableau->lignes[0],
            'nombre_colonnes' => $tableau->colonnes(),
            'colonnes' => ['date' => $date, 'valeur' => $valeur],
            'erreurs' => array_map(static fn (array $e): array => $e + ['date' => null], $a['erreurs']),
            'doublons' => $a['doublons'],
            'nombre' => \count($a['releves']),
            'apercu' => array_map(static fn (Releve $r): array => ['date' => $r->date, 'valeur' => Quantite::afficher($r->valeur)], \array_slice($a['releves'], 0, 12)),
        ], $requete, $enregistrer ? 422 : 200);
    }

    /**
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function afficherTableau(Request $requete, array $valeurs, array $erreurs, int $statut): Response
    {
        $euros = $this->finances($requete);
        $lignes = $this->suivi->tableauDeBord(self::aujourdhui(), $euros);

        return $this->vues->reponse('@maison_patrimoine/releves/tableau.html.twig', [
            'lignes' => array_map(static fn (array $l): array => $l + ['affiche' => array_map(static fn (array $p): array => $p + [
                'quantite_affichee' => null === $p['quantite'] ? null : Quantite::afficher($p['quantite']),
                'euros_affiches' => null === $p['euros'] ? null : Montant::afficher($p['euros']),
            ], $l['periodes'])], $lignes),
            'periodes' => ['aujourdhui', 'hier', 'mois', 'an_passe'],
            'euros' => $euros,
            'compteurs' => $this->compteurs->tous(),
            'peut_creer' => $this->policy->autorise($this->utilisateur($requete), Permissions::CREER),
            'peut_gerer' => $this->policy->autorise($this->utilisateur($requete), Permissions::GERER),
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
        ], $requete, $statut);
    }

    /**
     * @param array<string, mixed> $c
     * @param array<string, string> $erreurs
     */
    private function depot(Request $requete, array $c, array $erreurs, int $statut): Response
    {
        return $this->vues->reponse('@maison_patrimoine/releves/import.html.twig', ['c' => $c, 'erreurs' => $erreurs], $requete, $statut);
    }

    /**
     * @param array<string, mixed>|null $c
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, ?array $c, array $valeurs, array $erreurs, int $statut): Response
    {
        return $this->vues->reponse('@maison_patrimoine/releves/formulaire.html.twig', [
            'c' => $c,
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'fluides' => array_map(static fn (Fluide $f): array => ['valeur' => $f->value, 'libelle' => 'maison_patrimoine.releves.fluides.'.$f->value], Fluide::cases()),
            'unites' => [['valeur' => 'kwh', 'libelle' => 'maison_patrimoine.unites.kwh'], ['valeur' => 'm3', 'libelle' => 'maison_patrimoine.unites.m3']],
            'modes' => array_map(static fn (ModeReleve $m): array => ['valeur' => $m->value, 'libelle' => 'maison_patrimoine.releves.modes.'.$m->value], ModeReleve::cases()),
            'options' => array_map(static fn (OptionTarifaire $o): array => ['valeur' => $o->value, 'libelle' => 'maison_patrimoine.options_tarifaires.'.$o->value], OptionTarifaire::cases()),
        ], $requete, $statut);
    }

    /** @return array{0: ?string, 1: ?string} texte, clé d'erreur */
    private function texteImporte(Request $requete, Saisie $s): array
    {
        $fichier = Televersements::choisis($requete->fichiers(), ['fichier'], 1)[0] ?? null;
        if (null !== $fichier) {
            $temporaire = (string) ($fichier['tmp_name'] ?? '');
            $verifier = Environnement::Test !== $this->kernel->config()->environnement();
            if (UPLOAD_ERR_OK !== (int) ($fichier['error'] ?? UPLOAD_ERR_NO_FILE) || '' === $temporaire || ($verifier && !is_uploaded_file($temporaire))) {
                return [null, 'maison_patrimoine.credits.import.erreurs.envoi'];
            }
            if ((int) ($fichier['size'] ?? 0) > TableauCsv::TAILLE_MAX || filesize($temporaire) > TableauCsv::TAILLE_MAX) {
                return [null, 'maison_patrimoine.credits.import.erreurs.taille'];
            }

            return [(string) file_get_contents($temporaire), null];
        }
        $texte = '' !== $s->brut('contenu') ? (self::decoder($s->brut('contenu')) ?? '') : $s->brut('texte');
        if (\strlen($texte) > TableauCsv::TAILLE_MAX) {
            return [null, 'maison_patrimoine.credits.import.erreurs.taille'];
        }

        return '' === trim($texte) ? [null, 'maison_patrimoine.credits.import.erreurs.vide'] : [$texte, null];
    }

    private static function decoder(string $contenu): ?string
    {
        if (\strlen($contenu) > TableauCsv::TAILLE_MAX * 2) {
            return null;
        }
        $texte = base64_decode($contenu, true);

        return false === $texte ? null : $texte;
    }

    private static function colonne(Saisie $s, string $champ): ?int
    {
        $v = $s->brut($champ);

        return '' !== $v && ctype_digit($v) && (int) $v < TableauCsv::COLONNES_MAX ? (int) $v : null;
    }

    /** @return array{0: ?int, 1: ?int} colonne de la date, colonne de la valeur */
    private static function deviner(TableauCsv $tableau): array
    {
        $date = null;
        $valeur = null;
        foreach ($tableau->lignes[0] as $i => $titre) {
            $t = mb_strtolower($titre);
            if (null === $date && (str_contains($t, 'date') || null !== LectureEcheancier::date($titre))) {
                $date = $i;
            } elseif (null === $valeur && $i !== $date) {
                $valeur = $i;
            }
        }

        return [$date, $valeur];
    }

    /** @return array<string, mixed> */
    private function trouver(string $code): array
    {
        return $this->compteurs->parCode($code) ?? throw HttpException::introuvable();
    }

    private static function aujourdhui(): string
    {
        return Saisie::aujourdhui()->format('Y-m-d');
    }
}
