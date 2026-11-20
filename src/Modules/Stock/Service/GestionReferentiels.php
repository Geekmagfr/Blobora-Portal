<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Service;

use PortailAsso\Core\Domain\Codes;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Infrastructure\Persistence\ListeDepot;
use PortailAsso\Core\Infrastructure\Persistence\TiersDepot;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Stock\Domain\Categorie;
use PortailAsso\Modules\Stock\Domain\Famille;
use PortailAsso\Modules\Stock\Domain\Lieu;
use PortailAsso\Modules\Stock\Domain\ReferentielInvalide;
use PortailAsso\Modules\Stock\Domain\ReglesReferentiels;
use PortailAsso\Modules\Stock\Infrastructure\CategorieDepot;
use PortailAsso\Modules\Stock\Infrastructure\FamilleDepot;
use PortailAsso\Modules\Stock\Infrastructure\LieuDepot;

/**
 * Familles, catégories et lieux du Stock (SPECIFICATION.md §4.1, §12.1 ;
 * ACCEPTANCE_TESTS 5.6). Gestionnaire et au-delà (décision du 20/11/2026).
 *
 * - Famille : jamais supprimée (son préfixe identifie des étiquettes) ; préfixe
 *   modifiable tant qu'aucun code n'a été attribué.
 * - Catégorie et lieu : supprimables tant qu'ils ne sont pas utilisés ;
 *   sinon, désactivation (ils restent affichés sur les fiches existantes).
 * - Chaque écriture produit sa ligne de journal dans la même transaction.
 */
final class GestionReferentiels
{
    public const FAMILLE = 'stock.famille';

    public const CATEGORIE = 'stock.categorie';

    public const LIEU = 'stock.lieu';

    public const LISTE_TYPES_LIEU = 'stock.type_lieu';

    /** Un lieu « chez un bénévole » a pour adresse celle d'une personne : valeur non journalisée (ADR 0016). */
    public const CHAMPS_PERSONNELS_LIEU = ['adresse'];

    public function __construct(
        private readonly FamilleDepot $familles,
        private readonly CategorieDepot $categories,
        private readonly LieuDepot $lieux,
        private readonly ListeDepot $listes,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly TiersDepot $tiers,
    ) {
    }

    // ---- Familles -------------------------------------------------------

    /**
     * @param array<string, mixed> $saisie libelle, prefixe, pretable
     *
     * @return array{0: ?Famille, 1: array<string, string>}
     */
    public function creerFamille(array $saisie, Utilisateur $auteur): array
    {
        $erreurs = [];
        $libelle = $this->champ($erreurs, 'libelle', static fn () => ReglesReferentiels::libelle($saisie['libelle'] ?? null));
        $prefixe = $this->champ($erreurs, 'prefixe', static fn () => ReglesReferentiels::prefixe($saisie['prefixe'] ?? null));
        if (null !== $libelle && $this->familles->libelleExiste($libelle)) {
            $erreurs['libelle'] = 'stock.referentiels.erreurs.libelle_pris';
        }
        if (null !== $prefixe && $this->familles->prefixeExiste($prefixe)) {
            $erreurs['prefixe'] = 'stock.referentiels.erreurs.prefixe_pris';
        }
        if ([] !== $erreurs || null === $libelle || null === $prefixe) {
            return [null, $erreurs];
        }
        $pretable = self::coche($saisie, 'pretable');
        $id = $this->connexion->transaction(function () use ($libelle, $prefixe, $pretable, $auteur): int {
            $code = Codes::libre(Codes::depuisLibelle($libelle, 20), fn (string $c): bool => 'nouvelle' === $c || $this->familles->codeExiste($c), 20);
            $id = $this->familles->creer($code, $libelle, $prefixe, $pretable);
            $this->journal->ecrire($auteur, self::FAMILLE, 'creation', ['entite_id' => $id, 'entite_code' => $code, 'nouvelle' => $libelle, 'contexte' => ['prefixe' => $prefixe, 'pretable' => $pretable]]);

            return $id;
        });

        return [$this->familles->parId($id), []];
    }

    /**
     * @param array<string, mixed> $saisie libelle, prefixe, pretable, version
     *
     * @return array<string, string>
     *
     * @throws OperationRefusee conflit
     */
    public function modifierFamille(Famille $famille, array $saisie, Utilisateur $auteur): array
    {
        $erreurs = [];
        $libelle = $this->champ($erreurs, 'libelle', static fn () => ReglesReferentiels::libelle($saisie['libelle'] ?? null));
        $prefixe = $famille->prefixeCode;
        if ($famille->prefixeModifiable() && \array_key_exists('prefixe', $saisie)) {
            $prefixe = $this->champ($erreurs, 'prefixe', static fn () => ReglesReferentiels::prefixe($saisie['prefixe'])) ?? $prefixe;
            if (!isset($erreurs['prefixe']) && $this->familles->prefixeExiste($prefixe, $famille->id)) {
                $erreurs['prefixe'] = 'stock.referentiels.erreurs.prefixe_pris';
            }
        }
        if (null !== $libelle && $this->familles->libelleExiste($libelle, $famille->id)) {
            $erreurs['libelle'] = 'stock.referentiels.erreurs.libelle_pris';
        }
        if ([] !== $erreurs || null === $libelle) {
            return $erreurs;
        }
        $pretable = self::coche($saisie, 'pretable');
        $this->connexion->transaction(function () use ($famille, $saisie, $libelle, $prefixe, $pretable, $auteur): void {
            if (!$this->familles->modifier($famille->id, self::version($saisie), $libelle, $prefixe, $pretable)) {
                throw new OperationRefusee('stock.referentiels.erreurs.conflit');
            }
            $apres = $this->familles->parId($famille->id);
            $this->journal->ecrireModifications($auteur, self::FAMILLE, $famille->id, $famille->code, [
                'libelle' => [$famille->libelle, $libelle],
                'prefixe_code' => [$famille->prefixeCode, $apres->prefixeCode ?? $prefixe],
                'pretable' => [self::ouiNon($famille->pretable), self::ouiNon($pretable)],
            ]);
        });

        return [];
    }

    public function deplacerFamille(Famille $famille, int $sens, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($famille, $sens, $auteur): void {
            $ids = array_map(static fn (Famille $f): int => $f->id, $this->familles->toutes());
            if (null !== ($rangs = self::echanger($ids, $famille->id, $sens))) {
                $this->familles->reordonner($rangs[0]);
                $this->journal->ecrire($auteur, self::FAMILLE, 'reordonnancement', ['entite_id' => $famille->id, 'entite_code' => $famille->code, 'champ' => 'ordre', 'ancienne' => (string) $rangs[1], 'nouvelle' => (string) $rangs[2]]);
            }
        });
    }

    public function activerFamille(Famille $famille, bool $actif, Utilisateur $auteur): void
    {
        if ($famille->actif === $actif) {
            return;
        }
        $this->connexion->transaction(function () use ($famille, $actif, $auteur): void {
            $this->familles->definirActif($famille->id, $actif);
            $this->journal->ecrire($auteur, self::FAMILLE, $actif ? 'reactivation' : 'desactivation', ['entite_id' => $famille->id, 'entite_code' => $famille->code]);
        });
    }

    // ---- Catégories -----------------------------------------------------

    /**
     * @param array<string, mixed> $saisie libelle
     *
     * @return array{0: ?int, 1: array<string, string>}
     */
    public function creerCategorie(Famille $famille, array $saisie, Utilisateur $auteur): array
    {
        $erreurs = [];
        $libelle = $this->champ($erreurs, 'libelle', static fn () => ReglesReferentiels::libelle($saisie['libelle'] ?? null));
        if (null !== $libelle && $this->categories->libelleExiste($famille->id, $libelle)) {
            $erreurs['libelle'] = 'stock.referentiels.erreurs.libelle_pris';
        }
        if ([] !== $erreurs || null === $libelle) {
            return [null, $erreurs];
        }
        $id = $this->connexion->transaction(function () use ($famille, $libelle, $auteur): int {
            $code = Codes::libre(Codes::depuisLibelle($libelle), fn (string $c): bool => $this->categories->codeExiste($famille->id, $c));
            $id = $this->categories->creer($famille->id, $code, $libelle);
            $this->journal->ecrire($auteur, self::CATEGORIE, 'creation', ['entite_id' => $id, 'entite_code' => $famille->code.'/'.$code, 'nouvelle' => $libelle]);

            return $id;
        });

        return [$id, []];
    }

    /**
     * @param array<string, mixed> $saisie libelle, version
     *
     * @return array<string, string>
     *
     * @throws OperationRefusee conflit
     */
    public function modifierCategorie(Famille $famille, Categorie $categorie, array $saisie, Utilisateur $auteur): array
    {
        $erreurs = [];
        $libelle = $this->champ($erreurs, 'libelle', static fn () => ReglesReferentiels::libelle($saisie['libelle'] ?? null));
        if (null !== $libelle && $this->categories->libelleExiste($famille->id, $libelle, $categorie->id)) {
            $erreurs['libelle'] = 'stock.referentiels.erreurs.libelle_pris';
        }
        if ([] !== $erreurs || null === $libelle) {
            return $erreurs;
        }
        $this->connexion->transaction(function () use ($famille, $categorie, $saisie, $libelle, $auteur): void {
            if (!$this->categories->modifier($categorie->id, self::version($saisie), $libelle)) {
                throw new OperationRefusee('stock.referentiels.erreurs.conflit');
            }
            $this->journal->ecrireModifications($auteur, self::CATEGORIE, $categorie->id, $famille->code.'/'.$categorie->code, ['libelle' => [$categorie->libelle, $libelle]]);
        });

        return [];
    }

    public function deplacerCategorie(Famille $famille, Categorie $categorie, int $sens, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($famille, $categorie, $sens, $auteur): void {
            $ids = array_map(static fn (Categorie $c): int => $c->id, $this->categories->deLaFamille($famille->id));
            if (null !== ($rangs = self::echanger($ids, $categorie->id, $sens))) {
                $this->categories->reordonner($rangs[0]);
                $this->journal->ecrire($auteur, self::CATEGORIE, 'reordonnancement', ['entite_id' => $categorie->id, 'entite_code' => $famille->code.'/'.$categorie->code, 'champ' => 'ordre', 'ancienne' => (string) $rangs[1], 'nouvelle' => (string) $rangs[2]]);
            }
        });
    }

    public function activerCategorie(Famille $famille, Categorie $categorie, bool $actif, Utilisateur $auteur): void
    {
        if ($categorie->actif === $actif) {
            return;
        }
        $this->connexion->transaction(function () use ($famille, $categorie, $actif, $auteur): void {
            $this->categories->definirActif($categorie->id, $actif);
            $this->journal->ecrire($auteur, self::CATEGORIE, $actif ? 'reactivation' : 'desactivation', ['entite_id' => $categorie->id, 'entite_code' => $famille->code.'/'.$categorie->code]);
        });
    }

    /** @throws OperationRefusee catégorie utilisée */
    public function supprimerCategorie(Famille $famille, Categorie $categorie, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($famille, $categorie, $auteur): void {
            if ($this->categories->utilisations($categorie->id) > 0) {
                throw new OperationRefusee('stock.referentiels.erreurs.utilisee');
            }
            $this->categories->supprimer($categorie->id);
            $this->journal->ecrire($auteur, self::CATEGORIE, 'suppression', ['entite_id' => $categorie->id, 'entite_code' => $famille->code.'/'.$categorie->code, 'ancienne' => $categorie->libelle]);
        });
    }

    public function utilisationsCategorie(Categorie $categorie): int
    {
        return $this->categories->utilisations($categorie->id);
    }

    // ---- Lieux ----------------------------------------------------------

    /**
     * @param array<string, mixed> $saisie nom, type, adresse, commentaire
     *
     * @return array{0: ?int, 1: array<string, string>}
     */
    public function creerLieu(array $saisie, Utilisateur $auteur): array
    {
        [$donnees, $erreurs] = $this->validerLieu($saisie, 0);
        if (null === $donnees) {
            return [null, $erreurs];
        }
        $id = $this->connexion->transaction(function () use ($donnees, $auteur): int {
            $id = $this->lieux->creer($donnees['nom'], $donnees['type']->id, $donnees['adresse'], $donnees['commentaire'], $donnees['tiers']);
            $this->journal->ecrire($auteur, self::LIEU, 'creation', ['entite_id' => $id, 'entite_code' => $donnees['nom'], 'contexte' => ['type' => $donnees['type']->code]]);

            return $id;
        });

        return [$id, []];
    }

    /**
     * @param array<string, mixed> $saisie nom, type, adresse, commentaire, version
     *
     * @return array<string, string>
     *
     * @throws OperationRefusee conflit
     */
    public function modifierLieu(Lieu $lieu, array $saisie, Utilisateur $auteur): array
    {
        [$donnees, $erreurs] = $this->validerLieu($saisie, $lieu->id, $lieu->typeId, $lieu->tiersId);
        if (null === $donnees) {
            return $erreurs;
        }
        $this->connexion->transaction(function () use ($lieu, $saisie, $donnees, $auteur): void {
            if (!$this->lieux->modifier($lieu->id, self::version($saisie), $donnees['nom'], $donnees['type']->id, $donnees['adresse'], $donnees['commentaire'], $donnees['tiers'])) {
                throw new OperationRefusee('stock.referentiels.erreurs.conflit');
            }
            $this->journal->ecrireModifications($auteur, self::LIEU, $lieu->id, $donnees['nom'], [
                'nom' => [$lieu->nom, $donnees['nom']],
                'type' => [$this->listes->valeur($lieu->typeId)?->libelle, $donnees['type']->libelle],
                'adresse' => [$lieu->adresse, $donnees['adresse']],
                'commentaire' => [$lieu->commentaire, $donnees['commentaire']],
                // Le tiers est noté par son numéro, jamais par son nom (ADR 0016).
                'tiers' => [null === $lieu->tiersId ? null : 'T-'.$lieu->tiersId, null === $donnees['tiers'] ? null : 'T-'.$donnees['tiers']],
            ], self::CHAMPS_PERSONNELS_LIEU);
        });

        return [];
    }

    /**
     * Contrôle la saisie d'un nouveau lieu sans rien écrire (création d'un lieu
     * depuis le formulaire d'un objet).
     *
     * @param array<string, mixed> $saisie nom, type
     *
     * @return array<string, string> erreurs par champ (nom, type)
     */
    public function verifierNouveauLieu(array $saisie): array
    {
        return $this->validerLieu($saisie, 0)[1];
    }

    public function activerLieu(Lieu $lieu, bool $actif, Utilisateur $auteur): void
    {
        if ($lieu->actif === $actif) {
            return;
        }
        $this->connexion->transaction(function () use ($lieu, $actif, $auteur): void {
            $this->lieux->definirActif($lieu->id, $actif);
            $this->journal->ecrire($auteur, self::LIEU, $actif ? 'reactivation' : 'desactivation', ['entite_id' => $lieu->id, 'entite_code' => $lieu->nom]);
        });
    }

    /** @throws OperationRefusee lieu utilisé */
    public function supprimerLieu(Lieu $lieu, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($lieu, $auteur): void {
            if ($this->lieux->utilisations($lieu->id) > 0) {
                throw new OperationRefusee('stock.referentiels.erreurs.utilisee');
            }
            $this->lieux->supprimer($lieu->id);
            $this->journal->ecrire($auteur, self::LIEU, 'suppression', ['entite_id' => $lieu->id, 'entite_code' => $lieu->nom]);
        });
    }

    public function utilisationsLieu(Lieu $lieu): int
    {
        return $this->lieux->utilisations($lieu->id);
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array{0: ?array{nom: string, type: \PortailAsso\Core\Domain\Listes\ValeurListe, adresse: ?string, commentaire: ?string, tiers: ?int}, 1: array<string, string>}
     */
    private function validerLieu(array $saisie, int $saufId, ?int $typeActuel = null, ?int $tiersActuel = null): array
    {
        $erreurs = [];
        $nom = $this->champ($erreurs, 'nom', static fn () => ReglesReferentiels::libelle($saisie['nom'] ?? null));
        if (null !== $nom && $this->lieux->nomExiste($nom, $saufId)) {
            $erreurs['nom'] = 'stock.lieux.erreurs.nom_pris';
        }
        $type = $this->listes->valeur((int) (\is_scalar($saisie['type'] ?? null) ? $saisie['type'] : 0));
        $liste = $this->listes->liste(self::LISTE_TYPES_LIEU);
        // Un type désactivé reste acceptable pour un lieu qui l'avait déjà.
        if (null === $type || null === $liste || $type->listeId !== $liste->id || (!$type->actif && $type->id !== $typeActuel)) {
            $erreurs['type'] = 'stock.lieux.erreurs.type';
            $type = null;
        }
        $adresse = $this->champ($erreurs, 'adresse', static fn () => ReglesReferentiels::texteLibre($saisie['adresse'] ?? null));
        $commentaire = $this->champ($erreurs, 'commentaire', static fn () => ReglesReferentiels::texteLibre($saisie['commentaire'] ?? null, 2000));
        $tiersId = (int) (\is_scalar($saisie['tiers'] ?? null) ? $saisie['tiers'] : 0);
        $tiers = 0 === $tiersId ? null : $this->tiers->parId($tiersId);
        if (0 !== $tiersId && (null === $tiers || ($tiers->estAnonymise() && $tiers->id !== $tiersActuel))) {
            $erreurs['tiers'] = 'stock.lieux.erreurs.tiers';
        }
        if ([] !== $erreurs || null === $nom || null === $type) {
            return [null, $erreurs];
        }

        return [['nom' => $nom, 'type' => $type, 'adresse' => $adresse, 'commentaire' => $commentaire, 'tiers' => $tiers?->id], []];
    }

    // ---- Outils ---------------------------------------------------------

    /**
     * @template T
     *
     * @param array<string, string> $erreurs
     * @param \Closure(): T $regle
     *
     * @return T|null
     */
    private function champ(array &$erreurs, string $nom, \Closure $regle): mixed
    {
        try {
            return $regle();
        } catch (ReferentielInvalide $e) {
            $erreurs[$nom] = $e->cleMessage;

            return null;
        }
    }

    /**
     * Échange un élément avec son voisin.
     *
     * @param list<int> $ids
     *
     * @return array{0: list<int>, 1: int, 2: int}|null nouvel ordre, ancien et nouveau rang (1 = premier)
     */
    private static function echanger(array $ids, int $id, int $sens): ?array
    {
        $rang = array_search($id, $ids, true);
        if (false === $rang) {
            return null;
        }
        $voisin = $rang + ($sens < 0 ? -1 : 1);
        if ($voisin < 0 || $voisin >= \count($ids)) {
            return null;
        }
        [$ids[$rang], $ids[$voisin]] = [$ids[$voisin], $ids[$rang]];

        return [$ids, $rang + 1, $voisin + 1];
    }

    /** @param array<string, mixed> $saisie */
    private static function version(array $saisie): int
    {
        return (int) (\is_scalar($saisie['version'] ?? null) ? $saisie['version'] : 0);
    }

    /** @param array<string, mixed> $saisie */
    private static function coche(array $saisie, string $nom): bool
    {
        return \in_array($saisie[$nom] ?? null, ['1', 'on', 1, true], true);
    }

    private static function ouiNon(bool $valeur): string
    {
        return $valeur ? 'oui' : 'non';
    }
}
