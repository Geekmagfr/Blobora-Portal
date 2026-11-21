<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service;

use PortailAsso\Core\Domain\Securite\PermissionsNoyau;
use PortailAsso\Core\Domain\Securite\Policy;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\VueDepot;

/**
 * Vues enregistrées (SPECIFICATION.md §14 ; décision du 20/11/2026) : chacun
 * mémorise des filtres de liste sous un nom ; une vue peut être partagée avec
 * toute l'équipe. Partager et supprimer une vue partagée : son auteur ; un
 * gestionnaire peut aussi retirer une vue partagée.
 *
 * Les filtres sont gardés tels qu'ils figurent dans l'adresse de la liste,
 * nettoyés : sans pagination, longueur bornée. La liste les revalide à chaque
 * affichage, comme toute adresse saisie.
 */
final class GestionVues
{
    public const CIBLE = '/^[a-z][a-z0-9_]{1,29}\.[a-z][a-z0-9_]{1,30}$/';

    public function __construct(
        private readonly VueDepot $depot,
        private readonly Policy $policy,
    ) {
    }

    /**
     * @param array<string, mixed> $saisie cible, nom, filtres, partagee
     *
     * @return array<string, string> erreurs
     */
    public function enregistrer(array $saisie, Utilisateur $auteur): array
    {
        $cible = \is_string($saisie['cible'] ?? null) ? $saisie['cible'] : '';
        $nom = trim(\is_string($saisie['nom'] ?? null) ? $saisie['nom'] : '');
        $filtres = self::filtres($saisie['filtres'] ?? null);
        if (1 !== preg_match(self::CIBLE, $cible)) {
            return ['general' => 'core.vues.erreurs.cible'];
        }
        if ('' === $nom || mb_strlen($nom) > 80) {
            return ['nom' => 'core.vues.erreurs.nom'];
        }
        if ('' === $filtres) {
            return ['nom' => 'core.vues.erreurs.sans_filtre'];
        }
        if ($this->depot->nomPris($cible, $auteur->id, $nom)) {
            return ['nom' => 'core.vues.erreurs.nom_pris'];
        }
        $this->depot->creer($auteur->id, $cible, $nom, $filtres, \in_array($saisie['partagee'] ?? null, ['1', 'on'], true));

        return [];
    }

    /** @throws OperationRefusee vue introuvable ou d'un autre utilisateur */
    public function supprimer(int $id, Utilisateur $auteur): void
    {
        $vue = $this->depot->parId($id);
        if (null === $vue || !$this->peutSupprimer($vue, $auteur)) {
            throw new OperationRefusee('core.vues.erreurs.interdit');
        }
        $this->depot->supprimer($id);
    }

    /** @param array{partagee: bool, utilisateur_id: int} $vue */
    public function peutSupprimer(array $vue, Utilisateur $utilisateur): bool
    {
        return $vue['utilisateur_id'] === $utilisateur->id || ($vue['partagee'] && $this->policy->autorise($utilisateur, PermissionsNoyau::VUES_PARTAGEES_GERER));
    }

    /**
     * @return list<array{id: int, nom: string, filtres: string, partagee: bool, utilisateur_id: int, auteur: string, supprimable: bool}>
     */
    public function visibles(string $cible, Utilisateur $utilisateur): array
    {
        return array_map(fn (array $v): array => $v + ['supprimable' => $this->peutSupprimer($v, $utilisateur)], $this->depot->visibles($cible, $utilisateur->id));
    }

    /** Chaîne de requête nettoyée : paramètres non vides, sans page, 2000 caractères au plus. */
    public static function filtres(mixed $brut): string
    {
        if (!\is_string($brut)) {
            return '';
        }
        parse_str(ltrim($brut, '?'), $parametres);
        unset($parametres['page']);
        $parametres = self::sansVides($parametres);
        $filtres = http_build_query($parametres);

        return \strlen($filtres) > 2000 ? '' : $filtres;
    }

    /**
     * @param array<array-key, mixed> $parametres
     *
     * @return array<array-key, mixed>
     */
    private static function sansVides(array $parametres): array
    {
        $resultat = [];
        foreach ($parametres as $cle => $valeur) {
            $valeur = \is_array($valeur) ? self::sansVides($valeur) : (\is_string($valeur) ? trim($valeur) : '');
            if ('' !== $valeur && [] !== $valeur) {
                $resultat[$cle] = $valeur;
            }
        }

        return $resultat;
    }
}
