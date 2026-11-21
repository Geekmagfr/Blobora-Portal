<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service\Identite;

use PortailAsso\Core\Domain\Identite\Groupe;
use PortailAsso\Core\Domain\Identite\ReglesGroupe;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Identite\GroupeDepot;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;
use PortailAsso\Core\Infrastructure\Persistence\UtilisateurDepot;

/**
 * Paramètres → Groupes (SPECIFICATION.md §17.2) : préfixe transmis aux
 * applications connectées, groupes libres et leurs membres. Les changements
 * sont journalisés ; les applications les reçoivent à la connexion suivante.
 */
final class GestionGroupes
{
    public const TYPE = 'core.groupe';

    public function __construct(
        private readonly GroupeDepot $groupes,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly ParametreDepot $parametres,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /** @return array<string, string> erreurs */
    public function enregistrerPrefixe(string $saisie, Utilisateur $auteur): array
    {
        [$prefixe, $erreur] = ReglesGroupe::prefixe($saisie);
        if (null !== $erreur) {
            return ['prefixe' => $erreur];
        }
        $this->parametres->ecrire(GroupesTransmis::PARAMETRE_PREFIXE, $prefixe, $auteur);

        return [];
    }

    /**
     * @param array<string, mixed> $saisie nom, description
     *
     * @return array{0: ?int, 1: array<string, string>}
     */
    public function creer(array $saisie, Utilisateur $auteur): array
    {
        [$nom, $description, $erreurs] = $this->valider($saisie, null);
        if ([] !== $erreurs) {
            return [null, $erreurs];
        }
        $id = $this->connexion->transaction(function () use ($nom, $description, $auteur): int {
            $id = $this->groupes->creer($nom, $description);
            $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => $nom]);

            return $id;
        });

        return [$id, []];
    }

    /**
     * @param array<string, mixed> $saisie nom, description, actif, version, membres (liste d'identifiants)
     *
     * @return array<string, string> erreurs ; « version » en cas de conflit
     */
    public function modifier(Groupe $groupe, array $saisie, Utilisateur $auteur): array
    {
        [$nom, $description, $erreurs] = $this->valider($saisie, $groupe->id);
        if ([] !== $erreurs) {
            return $erreurs;
        }
        $actif = '1' === ($saisie['actif'] ?? null);
        $comptes = [];
        foreach ($this->utilisateurs->tous() as $compte) {
            if ($compte->actif && !$compte->estAnonymise()) {
                $comptes[$compte->id] = true;
            }
        }
        $voulus = [];
        foreach (\is_array($saisie['membres'] ?? null) ? $saisie['membres'] : [] as $id) {
            if (\is_string($id) && ctype_digit($id) && isset($comptes[(int) $id])) {
                $voulus[(int) $id] = (int) $id;
            }
        }
        $actuels = $this->groupes->membres($groupe->id);
        $ajouts = array_values(array_diff($voulus, $actuels));
        // On ne retire que des comptes actifs : les membres désactivés ne figurent pas dans le formulaire.
        $retraits = array_values(array_filter(array_diff($actuels, $voulus), static fn (int $id): bool => isset($comptes[$id])));

        $enregistre = $this->connexion->transaction(function () use ($groupe, $saisie, $nom, $description, $actif, $ajouts, $retraits, $auteur): bool {
            if (!$this->groupes->modifier($groupe->id, (int) ($saisie['version'] ?? 0), $nom, $description, $actif)) {
                return false;
            }
            $this->groupes->changerMembres($groupe->id, $ajouts, $retraits);
            $this->journal->ecrireModifications($auteur, self::TYPE, $groupe->id, $nom, array_filter([
                'nom' => [$groupe->nom, $nom],
                'description' => [$groupe->description, $description],
                'actif' => [$groupe->actif, $actif],
            ], static fn (array $c): bool => $c[0] !== $c[1]));
            if ([] !== $ajouts || [] !== $retraits) {
                $this->journal->ecrire($auteur, self::TYPE, 'membres', ['entite_id' => $groupe->id, 'entite_code' => $nom, 'contexte' => ['ajouts' => $ajouts, 'retraits' => $retraits]]);
            }

            return true;
        });

        return $enregistre ? [] : ['version' => 'core.groupes.erreurs.conflit'];
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array{0: string, 1: ?string, 2: array<string, string>}
     */
    private function valider(array $saisie, ?int $id): array
    {
        [$nom, $erreurNom] = ReglesGroupe::nom(\is_string($saisie['nom'] ?? null) ? $saisie['nom'] : '');
        [$description, $erreurDescription] = ReglesGroupe::description(\is_string($saisie['description'] ?? null) ? $saisie['description'] : '');
        if (null === $erreurNom && $this->groupes->nomPris($nom, $id)) {
            $erreurNom = 'core.groupes.erreurs.nom_pris';
        }

        return [$nom, $description, array_filter(['nom' => $erreurNom, 'description' => $erreurDescription])];
    }
}
