<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Domain\Listes\ValeurListe;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Domain\Tiers\ReglesTiers;
use Blobora\Core\Domain\Tiers\SaisieTiers;
use Blobora\Core\Domain\Tiers\Tiers;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\ListeDepot;
use Blobora\Core\Infrastructure\Persistence\TiersDepot;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;

/**
 * Tiers (SPECIFICATION.md §8, §21) : création, modification, lien avec un
 * compte, anonymisation. Toutes les données d'un tiers sont personnelles : le
 * journal note quels champs changent, jamais leurs valeurs (ADR 0016), et le
 * code d'entité est l'identifiant « T-n », jamais le nom.
 */
final class GestionTiers
{
    public const TYPE = 'tiers';

    public const LISTE_QUALITES = QualitesTiers::LISTE;

    /** Champs personnels : valeurs jamais recopiées dans le journal. */
    public const CHAMPS_PERSONNELS = ['nom', 'prenom', 'email', 'telephone', 'adresse', 'identifiant_externe', 'notes'];

    public function __construct(
        private readonly TiersDepot $tiers,
        private readonly ListeDepot $listes,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly QualitesTiers $qualites,
    ) {
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array{0: ?Tiers, 1: array<string, string>, 2: list<array{id: int, nom: string}>} tiers créé, erreurs, doublons possibles
     */
    public function creer(array $saisie, Utilisateur $auteur): array
    {
        [$donnees, $erreurs] = ReglesTiers::valider($saisie);
        $erreurs += $this->verifierQualites($saisie, null);
        if (null === $donnees || [] !== $erreurs) {
            return [null, $erreurs, []];
        }
        $doublons = $this->tiers->doublons($donnees);
        if ([] !== $doublons && '1' !== ($saisie['confirmer_doublon'] ?? null)) {
            return [null, ['doublon' => 'core.tiers.erreurs.doublon'], $doublons];
        }
        $id = $this->connexion->transaction(function () use ($donnees, $auteur): int {
            $id = $this->tiers->creer($donnees, $auteur->id);
            $this->journal->ecrire($auteur, self::TYPE, 'creation', [
                'entite_id' => $id,
                'entite_code' => self::code($id),
                'contexte' => ['type' => $donnees->type->value, 'qualites' => $this->libelles($donnees->qualites), 'informee' => $donnees->informee],
            ]);

            return $id;
        });

        return [$this->tiers->parId($id), [], []];
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws OperationRefusee tiers anonymisé ou modifié entre-temps
     */
    public function modifier(Tiers $tiers, array $saisie, Utilisateur $auteur): array
    {
        if ($tiers->estAnonymise()) {
            throw new OperationRefusee('core.tiers.erreurs.anonymise');
        }
        [$donnees, $erreurs] = ReglesTiers::valider($saisie, null !== $tiers->consentementLe);
        $erreurs += $this->verifierQualites($saisie, $tiers);
        if (null === $donnees || [] !== $erreurs) {
            return $erreurs;
        }
        $version = (int) (\is_scalar($saisie['version'] ?? null) ? $saisie['version'] : 0);
        $this->connexion->transaction(function () use ($tiers, $donnees, $version, $auteur): void {
            if (!$this->tiers->modifier($tiers, $version, $donnees)) {
                throw new OperationRefusee('core.tiers.erreurs.conflit');
            }
            $this->journal->ecrireModifications($auteur, self::TYPE, $tiers->id, self::code($tiers->id), $this->changements($tiers, $donnees), self::CHAMPS_PERSONNELS);
        });

        return [];
    }

    /**
     * Lie le tiers à un compte utilisateur (un compte au plus par tiers et inversement), ou retire le lien.
     *
     * @throws OperationRefusee compte inconnu ou déjà lié
     */
    public function lierCompte(Tiers $tiers, ?int $utilisateurId, Utilisateur $auteur): void
    {
        if ($tiers->estAnonymise()) {
            throw new OperationRefusee('core.tiers.erreurs.anonymise');
        }
        if (null !== $utilisateurId) {
            $compte = $this->utilisateurs->parId($utilisateurId);
            $deja = $this->tiers->parUtilisateur($utilisateurId);
            if (null === $compte || $compte->estAnonymise() || (null !== $deja && $deja->id !== $tiers->id)) {
                throw new OperationRefusee('core.tiers.erreurs.compte');
            }
        }
        if ($utilisateurId === $tiers->utilisateurId) {
            return;
        }
        $this->connexion->transaction(function () use ($tiers, $utilisateurId, $auteur): void {
            $this->tiers->lierCompte($tiers->id, $utilisateurId);
            $this->journal->ecrire($auteur, self::TYPE, 'modification', [
                'entite_id' => $tiers->id,
                'entite_code' => self::code($tiers->id),
                'champ' => 'compte',
                'ancienne' => null === $tiers->utilisateurId ? null : '#'.$tiers->utilisateurId,
                'nouvelle' => null === $utilisateurId ? null : '#'.$utilisateurId,
            ]);
        });
    }

    /**
     * Anonymisation (droit à l'effacement) : les données identifiantes sont remplacées,
     * le lien au compte est retiré ; les références (objets, prêts…) et le journal restent.
     * Irréversible.
     */
    public function anonymiser(Tiers $tiers, Utilisateur $auteur): void
    {
        if ($tiers->estAnonymise()) {
            return;
        }
        $this->connexion->transaction(function () use ($tiers, $auteur): void {
            $this->tiers->anonymiser($tiers->id);
            $this->journal->ecrire($auteur, self::TYPE, 'anonymisation', ['entite_id' => $tiers->id, 'entite_code' => self::code($tiers->id)]);
        });
    }

    /**
     * Ajoute une qualité à un tiers depuis un module (« adhérent » à la première
     * adhésion) ; journalisé seulement si elle est nouvelle.
     */
    public function ajouterQualite(int $tiersId, string $code, Utilisateur $auteur): void
    {
        $this->qualites->synchroniser();
        $this->connexion->transaction(function () use ($tiersId, $code, $auteur): void {
            if ($this->tiers->ajouterQualite($tiersId, $code)) {
                $this->journal->ecrire($auteur, self::TYPE, 'qualite_ajoutee', ['entite_id' => $tiersId, 'entite_code' => self::code($tiersId), 'contexte' => ['qualite' => $code]]);
            }
        });
    }

    /**
     * Qualités proposées : actives, neutres ou déclarées par un module actif (ADR 0055),
     * plus celles que le tiers a déjà.
     *
     * @return list<ValeurListe>
     */
    public function qualitesProposees(?Tiers $tiers = null): array
    {
        $this->qualites->synchroniser();
        $liste = $this->listes->liste(self::LISTE_QUALITES);
        $declarees = $this->qualites->declarees();

        return array_values(array_filter(
            null === $liste ? [] : $this->listes->valeurs($liste->id),
            static fn (ValeurListe $v): bool => QualitesTiers::proposable($v, $declarees) || \in_array($v->id, $tiers->qualites ?? [], true),
        ));
    }

    public static function code(int $id): string
    {
        return 'T-'.$id;
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string>
     */
    private function verifierQualites(array $saisie, ?Tiers $tiers): array
    {
        $permises = array_map(static fn (ValeurListe $v): int => $v->id, $this->qualitesProposees($tiers));
        foreach (\is_array($saisie['qualites'] ?? null) ? $saisie['qualites'] : [] as $qualite) {
            if (!\in_array((int) (\is_scalar($qualite) ? $qualite : 0), $permises, true)) {
                return ['qualites' => 'core.tiers.erreurs.qualite'];
            }
        }

        return [];
    }

    /** @return array<string, array{0: ?string, 1: ?string}> */
    private function changements(Tiers $t, SaisieTiers $s): array
    {
        $avant = $t->qualites;
        $apres = $s->qualites;
        sort($avant);
        sort($apres);

        return [
            'type' => [$t->type->value, $s->type->value],
            'nom' => [$t->nom, $s->nom],
            'prenom' => [$t->prenom, $s->prenom],
            'email' => [$t->email, $s->email],
            'telephone' => [$t->telephone, $s->telephone],
            'adresse' => [$t->adresse, $s->adresse],
            'identifiant_externe' => [$t->identifiantExterne, $s->identifiantExterne],
            'notes' => [$t->notes, $s->notes],
            'qualites' => $avant === $apres ? [null, null] : [implode(', ', $this->libelles($avant)), implode(', ', $this->libelles($apres))],
            'informee' => [null === $t->consentementLe ? null : 'oui', null !== $t->consentementLe || $s->informee ? 'oui' : null],
        ];
    }

    /**
     * @param list<int> $ids
     *
     * @return list<string>
     */
    private function libelles(array $ids): array
    {
        return array_values(array_filter(array_map(fn (int $id): ?string => $this->listes->valeur($id)?->libelle, $ids)));
    }
}
