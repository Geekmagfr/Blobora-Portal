<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\TiersDepot;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Maison_patrimoine\Domain\CodePublic;
use Blobora\Modules\Maison_patrimoine\Domain\ControleEcheancier;
use Blobora\Modules\Maison_patrimoine\Domain\EcheancierCredit;
use Blobora\Modules\Maison_patrimoine\Domain\LigneEcheance;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;
use Blobora\Modules\Maison_patrimoine\Domain\NatureEcheancier;
use Blobora\Modules\Maison_patrimoine\Infrastructure\CreditDepot;

/**
 * Crédits immobiliers et leurs échéanciers (SPECIFICATION §9.1), réservés à `finances`. Un
 * échéancier n'est enregistré qu'après l'aperçu, et seulement si ses écarts de contrôle ont été
 * confirmés. Il n'est jamais modifié : une renégociation en ajoute un autre, daté.
 */
final class GestionCredits
{
    public const TYPE = 'maison_patrimoine.credit';

    public const ASSURANCES = ['comprise', 'separee'];

    private const LIBELLE_MAX = 150;

    public function __construct(
        private readonly CreditDepot $credits,
        private readonly TiersDepot $tiers,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * @param array<string, mixed> $saisie libelle, tiers_id, capital, date_debut, assurance
     *
     * @return array{0: ?string, 1: array<string, string>} code, erreurs
     */
    public function creer(array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = $this->valider($s, null);
        if ([] !== $s->erreurs) {
            return [null, $s->erreurs];
        }
        $code = CodePublic::generer();
        $this->connexion->transaction(function () use ($code, $d, $auteur): void {
            $id = $this->credits->creer($code, $d, $auteur->id);
            $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => $code, 'commentaire' => $d['libelle']]);
        });

        return [$code, []];
    }

    /**
     * @param array<string, mixed> $c crédit enregistré
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws ConflitDeVersion
     * @throws OperationRefusee crédit mis à la corbeille entre-temps
     */
    public function modifier(array $c, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = $this->valider($s, $c);
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $id = (int) $c['id'];

        return $this->connexion->transaction(function () use ($c, $d, $s, $id, $auteur): array {
            $this->verrouiller($c);
            $assurances = array_filter($this->credits->echeanciers($id), static fn (array $e): bool => NatureEcheancier::Assurance->value === $e['nature']);
            if ('comprise' === $d['assurance'] && [] !== $assurances) {
                return ['assurance' => 'maison_patrimoine.credits.erreurs.assurance_utilisee'];
            }
            if (!$this->credits->modifier($id, $s->version(), $d)) {
                throw new ConflitDeVersion();
            }
            $this->journal->ecrireModifications($auteur, self::TYPE, $id, (string) $c['code'], [
                'libelle' => [$c['libelle'], $d['libelle']],
                'tiers' => [self::tiersJournal($c['tiers_id']), self::tiersJournal($d['tiers_id'])],
                'capital' => [Montant::versBase(Montant::depuisBase($c['capital'])), $d['capital']],
                'date_debut' => [$c['date_debut'], $d['date_debut']],
                'assurance' => [$c['assurance'], $d['assurance']],
            ]);

            return [];
        });
    }

    /**
     * Ce que donnerait l'import, sans rien enregistrer : échéances retenues, erreurs bloquantes,
     * écarts de contrôle à confirmer.
     *
     * @param array<string, mixed> $c
     * @param list<LigneEcheance> $lignes
     *
     * @return array{date_effet: ?string, lignes: list<LigneEcheance>, ignorees: int, erreurs: list<string>, ecarts: list<array{cle: string, parametres: array<string, int|string>}>}
     */
    public function analyser(array $c, NatureEcheancier $nature, ?string $dateEffet, array $lignes): array
    {
        $resultat = ['date_effet' => null, 'lignes' => [], 'ignorees' => 0, 'erreurs' => [], 'ecarts' => []];
        if (NatureEcheancier::Assurance === $nature && 'separee' !== $c['assurance']) {
            return ['erreurs' => ['maison_patrimoine.credits.erreurs.assurance_comprise']] + $resultat;
        }
        if ([] === $lignes) {
            return ['erreurs' => ['maison_patrimoine.credits.import.erreurs.vide']] + $resultat;
        }
        $dateEffet ??= $lignes[0]->date;
        $retenues = array_values(array_filter($lignes, static fn (LigneEcheance $l): bool => $l->date >= $dateEffet));
        $resultat = ['date_effet' => $dateEffet, 'lignes' => $retenues, 'ignorees' => \count($lignes) - \count($retenues)] + $resultat;
        if ([] === $retenues) {
            return ['erreurs' => ['maison_patrimoine.credits.import.erreurs.aucune_apres_effet']] + $resultat;
        }
        $existants = $this->credits->echeanciers((int) $c['id']);
        foreach ($existants as $e) {
            if ($e['nature'] === $nature->value && $e['date_effet'] === $dateEffet) {
                return ['erreurs' => ['maison_patrimoine.credits.import.erreurs.date_prise']] + $resultat;
            }
        }
        if (NatureEcheancier::Pret === $nature) {
            // Premier échéancier : le capital emprunté. Après une renégociation ou un remboursement anticipé,
            // le capital restant dû que la banque indique avant la première échéance, sinon le calcul.
            $remplace = [] !== array_filter($existants, static fn (array $e): bool => NatureEcheancier::Pret->value === $e['nature'] && $e['date_effet'] < $dateEffet);
            $attendu = $remplace && null !== $retenues[0]->restantDu
                ? $retenues[0]->restantDu + $retenues[0]->capital
                : (int) Montant::depuisBase($c['capital']) - EcheancierCredit::capitalAmortiAvant($existants, $dateEffet);
            $resultat['ecarts'] = ControleEcheancier::ecarts($retenues, $attendu);
        }

        return $resultat;
    }

    /**
     * Enregistre l'échéancier après l'aperçu.
     *
     * @param array<string, mixed> $c
     * @param list<LigneEcheance> $lignes
     *
     * @return array{erreurs: list<string>, ecarts: list<array{cle: string, parametres: array<string, int|string>}>, ignorees: int} rien n'est écrit si erreurs, ou écarts non confirmés
     *
     * @throws OperationRefusee crédit mis à la corbeille entre-temps
     */
    public function importer(array $c, NatureEcheancier $nature, ?string $dateEffet, array $lignes, bool $ecartConfirme, Utilisateur $auteur): array
    {
        return $this->connexion->transaction(function () use ($c, $nature, $dateEffet, $lignes, $ecartConfirme, $auteur): array {
            $this->verrouiller($c);
            $a = $this->analyser($c, $nature, $dateEffet, $lignes);
            if ([] !== $a['erreurs'] || ([] !== $a['ecarts'] && !$ecartConfirme) || null === $a['date_effet']) {
                return ['erreurs' => $a['erreurs'], 'ecarts' => $a['ecarts'], 'ignorees' => $a['ignorees']];
            }
            $this->credits->ajouterEcheancier((int) $c['id'], $nature->value, $a['date_effet'], [] !== $a['ecarts'], $a['lignes'], $auteur->id);
            $this->journal->ecrire($auteur, self::TYPE, 'echeancier_importe', ['entite_id' => (int) $c['id'], 'entite_code' => (string) $c['code'],
                'nouvelle' => $a['date_effet'], 'commentaire' => (NatureEcheancier::Pret === $nature ? 'Prêt' : 'Assurance').' : '.\count($a['lignes']).' échéance(s)'.([] !== $a['ecarts'] ? ', écart confirmé' : '')]);

            return ['erreurs' => [], 'ecarts' => [], 'ignorees' => $a['ignorees']];
        });
    }

    /**
     * Retire un échéancier importé par erreur ; le précédent de même nature reprend effet.
     *
     * @param array<string, mixed> $c
     *
     * @throws OperationRefusee introuvable
     */
    public function supprimerEcheancier(array $c, int $echeancierId, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($c, $echeancierId, $auteur): void {
            $this->verrouiller($c);
            $trouve = array_values(array_filter($this->credits->echeanciers((int) $c['id']), static fn (array $e): bool => $e['id'] === $echeancierId))[0]
                ?? throw new OperationRefusee('maison_patrimoine.erreurs.introuvable');
            $this->credits->supprimerEcheancier($echeancierId);
            $this->journal->ecrire($auteur, self::TYPE, 'echeancier_supprime', ['entite_id' => (int) $c['id'], 'entite_code' => (string) $c['code'],
                'ancienne' => $trouve['date_effet'], 'commentaire' => NatureEcheancier::Pret->value === $trouve['nature'] ? 'Prêt' : 'Assurance']);
        });
    }

    /**
     * @param array<string, mixed> $c
     *
     * @throws OperationRefusee
     */
    public function mettreALaCorbeille(array $c, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($c, $auteur): void {
            $this->verrouiller($c);
            $this->credits->definirCorbeille((int) $c['id'], true);
            $this->journal->ecrire($auteur, self::TYPE, 'corbeille', ['entite_id' => (int) $c['id'], 'entite_code' => (string) $c['code']]);
        });
    }

    /**
     * @param array<string, mixed>|null $actuel
     *
     * @return array{libelle: string, tiers_id: ?int, capital: string, date_debut: string, assurance: string}
     */
    private function valider(Saisie $s, ?array $actuel): array
    {
        $d = ['libelle' => $s->ligne('libelle', self::LIBELLE_MAX, true) ?? '', 'tiers_id' => $s->id('tiers_id'), 'capital' => '', 'date_debut' => $s->date('date_debut') ?? '',
            'assurance' => $s->brut('assurance')];
        try {
            $d['capital'] = (string) Montant::versBase(Montant::lire($s->brut('capital')) ?? throw new \InvalidArgumentException('montant'));
        } catch (\InvalidArgumentException) {
            $s->erreurs['capital'] = 'maison_patrimoine.erreurs.montant';
        }
        if ('' === $d['date_debut'] && !isset($s->erreurs['date_debut'])) {
            $s->erreurs['date_debut'] = 'maison_patrimoine.erreurs.requis';
        }
        if (!\in_array($d['assurance'], self::ASSURANCES, true)) {
            $s->erreurs['assurance'] = 'maison_patrimoine.erreurs.valeur';
        }
        if ('' !== $s->brut('tiers_id')) {
            $tiers = null === $d['tiers_id'] ? null : $this->tiers->parId($d['tiers_id']);
            if (null === $tiers || ($tiers->estAnonymise() && $d['tiers_id'] !== (int) ($actuel['tiers_id'] ?? 0))) {
                $s->erreurs['tiers_id'] = 'maison_patrimoine.erreurs.valeur';
            }
        }

        return $d;
    }

    private static function tiersJournal(mixed $id): ?string
    {
        return null === $id ? null : 'T-'.$id;
    }

    /**
     * @param array<string, mixed> $c
     *
     * @throws OperationRefusee
     */
    private function verrouiller(array $c): void
    {
        $this->credits->parId((int) $c['id'], false, true) ?? throw new OperationRefusee('maison_patrimoine.erreurs.introuvable');
    }
}
