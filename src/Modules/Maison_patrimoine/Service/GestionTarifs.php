<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\TiersDepot;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Modules\Maison_patrimoine\Domain\Energie;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;
use Blobora\Modules\Maison_patrimoine\Domain\NatureTaxe;
use Blobora\Modules\Maison_patrimoine\Domain\OptionTarifaire;
use Blobora\Modules\Maison_patrimoine\Domain\PrixUnitaire;
use Blobora\Modules\Maison_patrimoine\Infrastructure\TarifDepot;

/**
 * Tarifs de l'énergie et détail de leurs taxes (SPECIFICATION §8), réservés à `finances`.
 * Un changement de prix s'enregistre comme un nouveau tarif daté ; modifier un tarif sert à
 * corriger une saisie. Aucun taux de taxe n'est fourni : l'utilisateur recopie sa facture.
 */
final class GestionTarifs
{
    public const TYPE = 'maison_patrimoine.tarif';

    /** Une taxe porte sur le prix unitaire ou sur l'abonnement. */
    public const PORTEES = ['prix', 'abonnement'];

    public function __construct(
        private readonly TarifDepot $tarifs,
        private readonly TiersDepot $tiers,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly Traducteur $traducteur,
    ) {
    }

    /** Champ de formulaire d'une part de taxe. */
    public static function champTaxe(NatureTaxe $nature, string $porteSur): string
    {
        return 'taxe_'.$nature->value.'_'.$porteSur;
    }

    /**
     * Ajoute un tarif, ou corrige $t.
     *
     * @param array<string, mixed>|null $t
     * @param array<string, mixed> $saisie
     *
     * @return array{0: ?int, 1: array<string, string>} identifiant, erreurs
     *
     * @throws ConflitDeVersion
     */
    public function enregistrer(?array $t, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        [$d, $taxes] = $this->valider($s, $t);
        if ([] !== $s->erreurs) {
            return [null, $s->erreurs];
        }

        return $this->connexion->transaction(function () use ($t, $d, $taxes, $s, $auteur): array {
            if ($this->tarifs->dateOccupee($d['energie'], $d['option_tarifaire'], $d['date_effet'], (int) ($t['id'] ?? 0))) {
                return [null, ['date_effet' => 'maison_patrimoine.tarifs.erreurs.date_prise']];
            }
            if (null === $t) {
                $id = $this->tarifs->creer($d, $auteur->id);
                $this->tarifs->remplacerTaxes($id, $taxes);
                $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'commentaire' => $this->resume($d)]);

                return [$id, []];
            }
            $id = (int) $t['id'];
            if (!$this->tarifs->modifier($id, $s->version(), $d)) {
                throw new ConflitDeVersion();
            }
            $this->tarifs->remplacerTaxes($id, $taxes);
            $this->journal->ecrireModifications($auteur, self::TYPE, $id, null, [
                'energie' => [$t['energie'], $d['energie']],
                'option' => [$t['option_tarifaire'], $d['option_tarifaire']],
                'date_effet' => [$t['date_effet'], $d['date_effet']],
                'prix_unitaire' => [PrixUnitaire::versBase((int) $t['prix']), PrixUnitaire::versBase($d['prix'])],
                'abonnement' => [Montant::versBase(null === $t['abonnement'] ? null : (int) $t['abonnement']), Montant::versBase($d['abonnement'])],
                'tiers' => [null === $t['tiers_id'] ? null : 'T-'.$t['tiers_id'], null === $d['tiers_id'] ? null : 'T-'.$d['tiers_id']],
                'taxes' => [self::taxesJournal($t['taxes']), self::taxesJournal($taxes)],
            ]);

            return [$id, []];
        });
    }

    /** @param array<string, mixed> $t */
    public function supprimer(array $t, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($t, $auteur): void {
            $this->tarifs->supprimer((int) $t['id']);
            $this->journal->ecrire($auteur, self::TYPE, 'suppression', ['entite_id' => (int) $t['id'], 'commentaire' => $this->resume([
                'energie' => (string) $t['energie'], 'option_tarifaire' => (string) $t['option_tarifaire'], 'date_effet' => (string) $t['date_effet'], 'prix' => (int) $t['prix']])]);
        });
    }

    /**
     * @param array<string, mixed>|null $actuel
     *
     * @return array{0: array{energie: string, option_tarifaire: string, date_effet: string, prix: int, abonnement: ?int, tiers_id: ?int}, 1: array<string, array<string, int>>}
     */
    private function valider(Saisie $s, ?array $actuel): array
    {
        $energie = Energie::tryFrom($s->brut('energie'));
        $option = OptionTarifaire::tryFrom($s->brut('option_tarifaire'));
        if (null === $energie) {
            $s->erreurs['energie'] = 'maison_patrimoine.erreurs.valeur';
        }
        if (null === $option || (null !== $energie && !\in_array($option, $energie->options(), true))) {
            $s->erreurs['option_tarifaire'] = 'maison_patrimoine.tarifs.erreurs.option';
        }
        $date = $s->date('date_effet');
        if (null === $date && !isset($s->erreurs['date_effet'])) {
            $s->erreurs['date_effet'] = 'maison_patrimoine.erreurs.requis';
        }
        $prix = self::lirePrix($s, 'prix_unitaire', true);
        $abonnement = null;
        try {
            $abonnement = Montant::lire($s->brut('abonnement_mensuel'));
        } catch (\InvalidArgumentException) {
            $s->erreurs['abonnement_mensuel'] = 'maison_patrimoine.erreurs.montant';
        }
        $tiersId = $s->id('tiers_id');
        if ('' !== $s->brut('tiers_id')) {
            $tiers = null === $tiersId ? null : $this->tiers->parId($tiersId);
            if (null === $tiers || ($tiers->estAnonymise() && $tiersId !== (int) ($actuel['tiers_id'] ?? 0))) {
                $s->erreurs['tiers_id'] = 'maison_patrimoine.erreurs.valeur';
            }
        }
        // Taxes : chaque part est facultative ; leur somme ne dépasse pas le prix ni l'abonnement.
        $taxes = [];
        $sommes = ['prix' => 0, 'abonnement' => 0];
        foreach (NatureTaxe::cases() as $nature) {
            foreach (self::PORTEES as $porteSur) {
                $champ = self::champTaxe($nature, $porteSur);
                $part = self::lirePrix($s, $champ, false);
                if (null === $part) {
                    continue;
                }
                if ('abonnement' === $porteSur && null === $abonnement && !isset($s->erreurs['abonnement_mensuel'])) {
                    $s->erreurs[$champ] = 'maison_patrimoine.tarifs.erreurs.taxe_sans_abonnement';
                    continue;
                }
                $taxes[$nature->value][$porteSur] = $part;
                $sommes[$porteSur] += $part;
            }
        }
        if (null !== $prix && $sommes['prix'] > $prix) {
            $s->erreurs['taxes_prix'] = 'maison_patrimoine.tarifs.erreurs.taxes_prix';
        }
        if (null !== $abonnement && $sommes['abonnement'] > $abonnement * 1_000) {
            $s->erreurs['taxes_abonnement'] = 'maison_patrimoine.tarifs.erreurs.taxes_abonnement';
        }

        return [['energie' => $energie->value ?? '', 'option_tarifaire' => $option->value ?? '', 'date_effet' => $date ?? '', 'prix' => $prix ?? 0, 'abonnement' => $abonnement,
            'tiers_id' => $tiersId], $taxes];
    }

    private static function lirePrix(Saisie $s, string $champ, bool $requis): ?int
    {
        try {
            $valeur = PrixUnitaire::lire($s->brut($champ));
        } catch (\InvalidArgumentException) {
            $s->erreurs[$champ] = 'maison_patrimoine.tarifs.erreurs.prix';

            return null;
        }
        if (null === $valeur && $requis) {
            $s->erreurs[$champ] = 'maison_patrimoine.erreurs.requis';
        }

        return $valeur;
    }

    /** @param array{energie: string, option_tarifaire: string, date_effet: string, prix: int} $d */
    private function resume(array $d): string
    {
        return $this->traducteur->t('maison_patrimoine.energies.'.$d['energie']).' — '.$this->traducteur->t('maison_patrimoine.options_tarifaires.'.$d['option_tarifaire'])
            .' — '.$d['date_effet'].' — '.PrixUnitaire::versBase($d['prix']);
    }

    /** @param mixed $taxes nature => porte_sur => montant */
    private static function taxesJournal(mixed $taxes): ?string
    {
        if (!\is_array($taxes) || [] === $taxes) {
            return null;
        }
        $parts = [];
        foreach ($taxes as $nature => $portees) {
            foreach ((array) $portees as $porteSur => $montant) {
                $parts[] = $nature.'/'.$porteSur.' '.PrixUnitaire::versBase((int) $montant);
            }
        }
        sort($parts);

        return implode(', ', $parts);
    }
}
