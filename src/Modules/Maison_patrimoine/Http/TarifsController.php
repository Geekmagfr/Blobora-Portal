<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Infrastructure\Persistence\TiersDepot;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Modules\Maison_patrimoine\Domain\Energie;
use Blobora\Modules\Maison_patrimoine\Domain\GrilleTarifs;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;
use Blobora\Modules\Maison_patrimoine\Domain\NatureTaxe;
use Blobora\Modules\Maison_patrimoine\Domain\OptionTarifaire;
use Blobora\Modules\Maison_patrimoine\Domain\PrixUnitaire;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\TarifDepot;
use Blobora\Modules\Maison_patrimoine\Service\ConflitDeVersion;
use Blobora\Modules\Maison_patrimoine\Service\GestionTarifs;
use Blobora\Modules\Maison_patrimoine\Service\Saisie;

/** Tarifs de l'énergie et détail de leurs taxes (SPECIFICATION §8) : chaque route exige `finances`. */
final class TarifsController extends ControleurMaison
{
    private const LISTE = '/maison-patrimoine/tarifs';

    public function __construct(
        Policy $policy,
        ChantierDepot $chantiers,
        private readonly Vues $vues,
        private readonly TarifDepot $tarifs,
        private readonly GestionTarifs $gestion,
        private readonly TiersDepot $tiers,
    ) {
        parent::__construct($policy, $chantiers);
    }

    public function liste(Request $requete): Response
    {
        $aujourdhui = Saisie::aujourdhui()->format('Y-m-d');
        $groupes = [];
        foreach (GrilleTarifs::periodes($this->tarifs->tous()) as $t) {
            $cle = $t['energie'].'/'.$t['option_tarifaire'];
            $groupes[$cle] ??= ['energie' => $t['energie'], 'option' => $t['option_tarifaire'], 'unite' => Energie::from((string) $t['energie'])->unite(), 'tarifs' => []];
            $groupes[$cle]['tarifs'][] = $t + self::affichage($t) + [
                'en_vigueur' => $t['date_effet'] <= $aujourdhui && (null === $t['jusqu_au'] || $t['jusqu_au'] >= $aujourdhui),
                'a_venir' => $t['date_effet'] > $aujourdhui,
                'fournisseur' => null === $t['tiers_id'] ? null : $this->tiers->nomDe((int) $t['tiers_id']),
            ];
        }

        return $this->vues->reponse('@maison_patrimoine/tarifs/liste.html.twig', ['groupes' => array_values($groupes)], $requete);
    }

    public function nouveau(Request $requete): Response
    {
        $valeurs = ['date_effet' => Saisie::aujourdhui()->format('Y-m-d')];
        $energie = $requete->query('energie');
        $option = $requete->query('option');
        if (\is_string($energie) && null !== Energie::tryFrom($energie)) {
            $valeurs['energie'] = $energie;
        }
        if (\is_string($option) && null !== OptionTarifaire::tryFrom($option)) {
            $valeurs['option_tarifaire'] = $option;
        }

        return $this->formulaire($requete, null, $valeurs, [], 200);
    }

    public function creer(Request $requete): Response
    {
        [$id, $erreurs] = $this->gestion->enregistrer(null, $requete->toutPost(), $this->utilisateur($requete));
        if (null === $id) {
            return $this->formulaire($requete, null, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, self::LISTE.'#tarif-'.$id, 'maison_patrimoine.tarifs.messages.ajoute');
    }

    public function edition(Request $requete, string $id): Response
    {
        $t = $this->trouver($id);
        $valeurs = ['energie' => (string) $t['energie'], 'option_tarifaire' => (string) $t['option_tarifaire'], 'date_effet' => (string) $t['date_effet'], 'version' => (string) $t['version'],
            'prix_unitaire' => PrixUnitaire::saisie((int) $t['prix']), 'abonnement_mensuel' => Montant::saisie(null === $t['abonnement'] ? null : (int) $t['abonnement']),
            'tiers_id' => (string) $t['tiers_id']];
        foreach ((array) $t['taxes'] as $nature => $portees) {
            foreach ((array) $portees as $porteSur => $montant) {
                $valeurs[GestionTarifs::champTaxe(NatureTaxe::from((string) $nature), (string) $porteSur)] = PrixUnitaire::saisie((int) $montant);
            }
        }

        return $this->formulaire($requete, $t, $valeurs, [], 200);
    }

    public function enregistrer(Request $requete, string $id): Response
    {
        $t = $this->trouver($id);
        try {
            [, $erreurs] = $this->gestion->enregistrer($t, $requete->toutPost(), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->formulaire($requete, $t, self::saisie($requete), ['general' => ConflitDeVersion::CLE], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $t, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, self::LISTE.'#tarif-'.$id, 'maison_patrimoine.tarifs.messages.enregistre');
    }

    public function supprimer(Request $requete, string $id): Response
    {
        $this->gestion->supprimer($this->trouver($id), $this->utilisateur($requete));

        return $this->rediriger($requete, self::LISTE, 'maison_patrimoine.tarifs.messages.supprime');
    }

    /** @return array<string, mixed> */
    private function trouver(string $id): array
    {
        return $this->tarifs->parId((int) $id) ?? throw HttpException::introuvable();
    }

    /**
     * Prix, abonnement et taxes prêts à afficher ; « dont taxes » additionne les parts saisies.
     *
     * @param array<string, mixed> $t
     *
     * @return array<string, mixed>
     */
    private static function affichage(array $t): array
    {
        $sommes = ['prix' => 0, 'abonnement' => 0];
        $taxes = [];
        foreach ((array) $t['taxes'] as $nature => $portees) {
            foreach ((array) $portees as $porteSur => $montant) {
                $sommes[$porteSur] += (int) $montant;
                $taxes[] = ['nature' => $nature, 'porte_sur' => $porteSur, 'affiche' => PrixUnitaire::afficher((int) $montant)];
            }
        }

        return [
            'prix_affiche' => PrixUnitaire::afficher((int) $t['prix']),
            'abonnement_affiche' => Montant::afficher(null === $t['abonnement'] ? null : (int) $t['abonnement']),
            'taxes_prix' => 0 === $sommes['prix'] ? null : PrixUnitaire::afficher($sommes['prix']),
            'taxes_abonnement' => 0 === $sommes['abonnement'] ? null : PrixUnitaire::afficher($sommes['abonnement']),
            'taxes_detail' => $taxes,
        ];
    }

    /**
     * @param array<string, mixed>|null $t
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, ?array $t, array $valeurs, array $erreurs, int $statut): Response
    {
        return $this->vues->reponse('@maison_patrimoine/tarifs/formulaire.html.twig', [
            'tarif' => $t,
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'energies' => array_map(static fn (Energie $e): array => ['valeur' => $e->value, 'libelle' => 'maison_patrimoine.energies.'.$e->value], Energie::cases()),
            'options' => array_map(static fn (OptionTarifaire $o): array => ['valeur' => $o->value, 'libelle' => 'maison_patrimoine.options_tarifaires.'.$o->value], OptionTarifaire::cases()),
            'natures' => array_map(static fn (NatureTaxe $n): string => $n->value, NatureTaxe::cases()),
            'portees' => GestionTarifs::PORTEES,
            'tiers' => $this->tiers->choix(null === $t || null === $t['tiers_id'] ? null : (int) $t['tiers_id']),
        ], $requete, $statut);
    }
}
