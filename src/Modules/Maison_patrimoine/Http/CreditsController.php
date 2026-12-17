<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Http\Televersements;
use Blobora\Core\Kernel\Environnement;
use Blobora\Core\Infrastructure\Persistence\JournalLecteur;
use Blobora\Core\Infrastructure\Persistence\TiersDepot;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Vues;
use Blobora\Modules\Maison_patrimoine\Domain\ColonneEcheance;
use Blobora\Modules\Maison_patrimoine\Domain\LectureEcheancier;
use Blobora\Modules\Maison_patrimoine\Domain\LigneEcheance;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;
use Blobora\Modules\Maison_patrimoine\Domain\NatureEcheancier;
use Blobora\Modules\Maison_patrimoine\Domain\TableauCsv;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\CreditDepot;
use Blobora\Modules\Maison_patrimoine\Service\ConflitDeVersion;
use Blobora\Modules\Maison_patrimoine\Service\GestionCredits;
use Blobora\Modules\Maison_patrimoine\Service\Saisie;
use Blobora\Modules\Maison_patrimoine\Service\SuiviCredits;

/**
 * Crédit immobilier (SPECIFICATION §9.1, §9.2) : chaque route exige `finances` (Module::routes).
 * L'import d'un échéancier passe toujours par un aperçu : le tableau lu voyage dans le formulaire
 * de l'aperçu, rien n'est écrit sur le serveur avant la validation, et il est relu et recontrôlé
 * entièrement à l'enregistrement.
 */
final class CreditsController extends ControleurMaison
{
    private const LISTE = '/maison-patrimoine/credits';

    /** Échéances montrées dans l'aperçu. */
    private const APERCU = 12;

    public function __construct(
        Policy $policy,
        ChantierDepot $chantiers,
        private readonly Vues $vues,
        private readonly Kernel $kernel,
        private readonly CreditDepot $credits,
        private readonly GestionCredits $gestion,
        private readonly SuiviCredits $suivi,
        private readonly TiersDepot $tiers,
        private readonly JournalLecteur $journal,
    ) {
        parent::__construct($policy, $chantiers);
    }

    public function liste(Request $requete): Response
    {
        return $this->vues->reponse('@maison_patrimoine/credits/liste.html.twig', [
            'credits' => array_map(static fn (array $c): array => $c + [
                'capital_affiche' => Montant::afficher(Montant::depuisBase($c['capital'])),
                'du_affiche' => Montant::afficher($c['indicateurs']['du']['total']),
            ], $this->suivi->liste(self::aujourdhui())),
        ], $requete);
    }

    public function nouveau(Request $requete): Response
    {
        return $this->formulaire($requete, null, ['assurance' => 'comprise'], [], 200);
    }

    public function creer(Request $requete): Response
    {
        [$code, $erreurs] = $this->gestion->creer($requete->toutPost(), $this->utilisateur($requete));
        if (null === $code) {
            return $this->formulaire($requete, null, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, self::LISTE.'/'.$code, 'maison_patrimoine.credits.messages.cree');
    }

    public function fiche(Request $requete, string $code): Response
    {
        $c = $this->trouver($code);
        $fiche = $this->suivi->fiche($c, self::aujourdhui());
        $i = $fiche['indicateurs'];
        $montants = static fn (array $m): array => array_map(static fn (int $v): string => Montant::afficher($v), $m);

        return $this->vues->reponse('@maison_patrimoine/credits/fiche.html.twig', [
            'c' => $c,
            'capital' => Montant::afficher(Montant::depuisBase($c['capital'])),
            'etablissement' => $fiche['etablissement'],
            'indicateurs' => ['paye' => $montants($i['paye']), 'du' => $montants($i['du'])] + $i,
            'echeanciers' => $fiche['echeanciers'],
            'lignes' => array_map(static fn (LigneEcheance $l): array => self::ligne($l, self::aujourdhui()), $fiche['lignes']),
            'evenements' => $this->journal->historique(GestionCredits::TYPE, (int) $c['id']),
        ], $requete);
    }

    public function edition(Request $requete, string $code): Response
    {
        $c = $this->trouver($code);
        $valeurs = ['libelle' => (string) $c['libelle'], 'tiers_id' => (string) $c['tiers_id'], 'capital' => Montant::saisie(Montant::depuisBase($c['capital'])),
            'date_debut' => (string) $c['date_debut'], 'assurance' => (string) $c['assurance'], 'version' => (string) $c['version']];

        return $this->formulaire($requete, $c, $valeurs, [], 200);
    }

    public function enregistrer(Request $requete, string $code): Response
    {
        $c = $this->trouver($code);
        try {
            $erreurs = self::surFiche(fn (): array => $this->gestion->modifier($c, $requete->toutPost(), $this->utilisateur($requete)));
        } catch (ConflitDeVersion) {
            return $this->formulaire($requete, $c, self::saisie($requete), ['general' => ConflitDeVersion::CLE], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $c, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, self::LISTE.'/'.$code, 'maison_patrimoine.credits.messages.enregistre');
    }

    public function corbeille(Request $requete, string $code): Response
    {
        $c = $this->trouver($code);
        self::surFiche(fn () => $this->gestion->mettreALaCorbeille($c, $this->utilisateur($requete)));

        return $this->rediriger($requete, self::LISTE, 'maison_patrimoine.credits.messages.corbeille');
    }

    public function supprimerEcheancier(Request $requete, string $code, string $id): Response
    {
        $c = $this->trouver($code);
        self::surFiche(fn () => $this->gestion->supprimerEcheancier($c, (int) $id, $this->utilisateur($requete)));

        return $this->rediriger($requete, self::LISTE.'/'.$code.'#echeanciers', 'maison_patrimoine.credits.messages.echeancier_supprime');
    }

    /** Étape 1 : nature, date d'effet, fichier ou tableau collé. */
    public function importer(Request $requete, string $code): Response
    {
        $c = $this->trouver($code);

        return $this->depot($requete, $c, ['nature' => NatureEcheancier::Pret->value], [], 200);
    }

    /** Étape 2 : aperçu, colonnes à associer ; rien n'est enregistré. */
    public function apercu(Request $requete, string $code): Response
    {
        $c = $this->trouver($code);
        $s = new Saisie($requete->toutPost());
        [$texte, $erreur] = $this->texteImporte($requete, $s);
        if (null !== $erreur || null === $texte) {
            return $this->depot($requete, $c, self::saisie($requete), ['fichier' => $erreur ?? 'maison_patrimoine.credits.import.erreurs.vide'], 422);
        }
        try {
            $tableau = TableauCsv::lire($texte);
        } catch (\InvalidArgumentException $e) {
            return $this->depot($requete, $c, self::saisie($requete), ['fichier' => 'maison_patrimoine.credits.import.erreurs.'.$e->getMessage()], 422);
        }
        $premiere = '' !== $s->brut('colonnes_choisies');
        $colonnes = $premiere ? self::colonnesChoisies($s) : self::colonnesDevinees($tableau);
        $entete = $premiere ? $s->coche('entete') : null === LectureEcheancier::date($tableau->lignes[0][$colonnes['date'] ?? 0] ?? '');

        return $this->afficherApercu($requete, $c, $s, $texte, $tableau, $colonnes, $entete, false, 200);
    }

    /** Étape 3 : relecture complète, contrôles, puis enregistrement si tout est confirmé. */
    public function enregistrerImport(Request $requete, string $code): Response
    {
        $c = $this->trouver($code);
        $s = new Saisie($requete->toutPost());
        $texte = self::decoder($s->brut('contenu'));
        try {
            $tableau = TableauCsv::lire($texte ?? '');
        } catch (\InvalidArgumentException) {
            return $this->depot($requete, $c, self::saisie($requete), ['fichier' => 'maison_patrimoine.credits.import.erreurs.vide'], 422);
        }

        return $this->afficherApercu($requete, $c, $s, (string) $texte, $tableau, self::colonnesChoisies($s), $s->coche('entete'), true, 422);
    }

    /**
     * @param array<string, mixed> $c
     * @param array<string, int> $colonnes
     */
    private function afficherApercu(Request $requete, array $c, Saisie $s, string $texte, TableauCsv $tableau, array $colonnes, bool $entete, bool $enregistrer, int $statut): Response
    {
        $nature = NatureEcheancier::tryFrom($s->brut('nature')) ?? NatureEcheancier::Pret;
        $dateEffet = $s->date('date_effet');
        [$lignes, $erreursLecture] = LectureEcheancier::lire($tableau, $colonnes, $entete, $nature);
        $analyse = [] === $erreursLecture ? $this->gestion->analyser($c, $nature, $dateEffet, $lignes) : ['date_effet' => $dateEffet, 'lignes' => [], 'ignorees' => 0, 'erreurs' => [], 'ecarts' => []];
        if ($enregistrer && [] === $erreursLecture && [] === $analyse['erreurs'] && !isset($s->erreurs['date_effet'])) {
            $resultat = self::surFiche(fn (): array => $this->gestion->importer($c, $nature, $dateEffet, $lignes, $s->coche('confirmer_ecart'), $this->utilisateur($requete)));
            // L'import réussi ne rend ni erreur ni écart en suspens.
            if ([] === $resultat['erreurs'] && [] === $resultat['ecarts']) {
                return $this->rediriger($requete, self::LISTE.'/'.$c['code'].'#echeanciers', 'maison_patrimoine.credits.messages.importe');
            }
        }
        $retenues = $analyse['lignes'];
        $total = static fn (string $champ): string => Montant::afficher(array_sum(array_map(static fn (LigneEcheance $l): int => $l->{$champ}, $retenues)));

        return $this->vues->reponse('@maison_patrimoine/credits/apercu.html.twig', [
            'c' => $c,
            'nature' => $nature->value,
            'date_effet' => $s->brut('date_effet'),
            'erreur_date' => $s->erreurs['date_effet'] ?? null,
            'contenu' => base64_encode($texte),
            'entete' => $entete,
            'titres' => $tableau->lignes[0],
            'nombre_colonnes' => $tableau->colonnes(),
            'colonnes' => $colonnes,
            'champs' => array_map(static fn (ColonneEcheance $col): string => $col->value, ColonneEcheance::cases()),
            'erreurs_lecture' => $erreursLecture,
            'erreurs' => $analyse['erreurs'],
            'ecarts' => array_map(static fn (array $e): array => ['cle' => $e['cle'], 'parametres' => array_map(static fn (int|string $v): string => \is_int($v) ? Montant::afficher($v) : (string) (new \DateTimeImmutable($v))->format('d/m/Y'), $e['parametres'])], $analyse['ecarts']),
            'ecart_a_confirmer' => $enregistrer && [] !== $analyse['ecarts'] && !$s->coche('confirmer_ecart'),
            'effet' => $analyse['date_effet'],
            'nombre' => \count($retenues),
            'ignorees' => $analyse['ignorees'],
            'apercu' => array_map(static fn (LigneEcheance $l): array => self::ligne($l, null), \array_slice($retenues, 0, self::APERCU)),
            'totaux' => ['capital' => $total('capital'), 'interets' => $total('interets'), 'assurance' => $total('assurance')],
        ], $requete, $statut);
    }

    /**
     * Texte du fichier envoyé, ou du tableau collé.
     *
     * @return array{0: ?string, 1: ?string} texte, clé d'erreur
     */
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
        // Actualisation de l'aperçu : le tableau déjà lu revient du formulaire.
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

    /** @return array<string, int> */
    private static function colonnesChoisies(Saisie $s): array
    {
        $colonnes = [];
        foreach (ColonneEcheance::cases() as $col) {
            $valeur = $s->brut('col_'.$col->value);
            if ('' !== $valeur && ctype_digit($valeur) && (int) $valeur < TableauCsv::COLONNES_MAX) {
                $colonnes[$col->value] = (int) $valeur;
            }
        }

        return $colonnes;
    }

    /** @return array<string, int> colonnes devinées d'après la première ligne */
    private static function colonnesDevinees(TableauCsv $tableau): array
    {
        $colonnes = [];
        foreach ($tableau->lignes[0] as $index => $titre) {
            $col = ColonneEcheance::deviner($titre);
            if (null !== $col && !isset($colonnes[$col->value])) {
                $colonnes[$col->value] = $index;
            }
        }
        if (!isset($colonnes['date'])) {
            foreach ($tableau->lignes[0] as $index => $cellule) {
                if (null !== LectureEcheancier::date($cellule)) {
                    $colonnes['date'] = $index;
                    break;
                }
            }
        }

        return $colonnes;
    }

    /** @return array<string, mixed> */
    private static function ligne(LigneEcheance $l, ?string $aujourdhui): array
    {
        return ['date' => $l->date, 'numero' => $l->numero, 'capital' => Montant::afficher($l->capital), 'interets' => Montant::afficher($l->interets),
            'assurance' => Montant::afficher($l->assurance), 'total' => Montant::afficher($l->total()), 'restant' => null === $l->restantDu ? null : Montant::afficher($l->restantDu),
            'payee' => null !== $aujourdhui && $l->date <= $aujourdhui];
    }

    /** @return array<string, mixed> crédit hors corbeille */
    private function trouver(string $code): array
    {
        return $this->credits->parCode($code) ?? throw HttpException::introuvable();
    }

    private static function aujourdhui(): string
    {
        return Saisie::aujourdhui()->format('Y-m-d');
    }

    /**
     * @param array<string, mixed> $c
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function depot(Request $requete, array $c, array $valeurs, array $erreurs, int $statut): Response
    {
        $natures = [['valeur' => NatureEcheancier::Pret->value, 'libelle' => 'maison_patrimoine.credits.natures.pret']];
        if ('separee' === $c['assurance']) {
            $natures[] = ['valeur' => NatureEcheancier::Assurance->value, 'libelle' => 'maison_patrimoine.credits.natures.assurance'];
        }
        unset($valeurs['fichier'], $valeurs['contenu']);

        return $this->vues->reponse('@maison_patrimoine/credits/import.html.twig', ['c' => $c, 'valeurs' => $valeurs, 'erreurs' => $erreurs, 'natures' => $natures], $requete, $statut);
    }

    /**
     * @param array<string, mixed>|null $c
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, ?array $c, array $valeurs, array $erreurs, int $statut): Response
    {
        return $this->vues->reponse('@maison_patrimoine/credits/formulaire.html.twig', [
            'c' => $c,
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'assurances' => array_map(static fn (string $a): array => ['valeur' => $a, 'libelle' => 'maison_patrimoine.credits.assurances.'.$a], GestionCredits::ASSURANCES),
            'tiers' => $this->tiers->choix(null === $c || null === $c['tiers_id'] ? null : (int) $c['tiers_id']),
        ], $requete, $statut);
    }
}
