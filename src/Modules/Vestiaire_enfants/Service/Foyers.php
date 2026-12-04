<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Vestiaire_enfants\Domain\Palette;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\FoyerDepot;

/**
 * Foyers de la garde-robe : des comptes du portail (décision du 03/12/2026), avec
 * leur couleur. Le nom et l'adresse viennent du compte, lu par le service du
 * noyau (UtilisateurDepot), jamais copiés dans le module.
 */
final class Foyers
{
    public const TYPE = 'vestiaire_enfants.foyer';

    /** @var array<int, array{id: int, nom: string, couleur: string, actif: bool, compte_actif: bool, email: ?string, version: int, is_demo: bool}>|null */
    private ?array $cache = null;

    public function __construct(
        private readonly FoyerDepot $depot,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /** @return array<int, array{id: int, nom: string, couleur: string, actif: bool, compte_actif: bool, email: ?string, version: int, is_demo: bool}> par identifiant, triés par nom */
    public function tous(): array
    {
        if (null === $this->cache) {
            $inscrits = $this->depot->tous();
            $this->cache = [];
            foreach ($this->utilisateurs->tous() as $u) {
                if (isset($inscrits[$u->id])) {
                    $f = $inscrits[$u->id];
                    $this->cache[$u->id] = ['id' => $u->id, 'nom' => $u->nomAffiche, 'couleur' => $f['couleur'], 'actif' => $f['actif'] && !$u->estAnonymise(),
                        'compte_actif' => $u->actif && !$u->estAnonymise(), 'email' => $u->actif ? $u->email : null, 'version' => $f['version'], 'is_demo' => $f['is_demo']];
                }
            }
            uasort($this->cache, static fn (array $a, array $b): int => [!$a['actif'], mb_strtolower($a['nom'])] <=> [!$b['actif'], mb_strtolower($b['nom'])]);
        }

        return $this->cache;
    }

    /** @return array<int, array{id: int, nom: string, couleur: string, actif: bool, compte_actif: bool, email: ?string, version: int, is_demo: bool}> */
    public function actifs(): array
    {
        return array_filter($this->tous(), static fn (array $f): bool => $f['actif']);
    }

    public function estActif(?int $id): bool
    {
        return null !== $id && ($this->tous()[$id]['actif'] ?? false);
    }

    /** Foyer du compte connecté (s'il est inscrit et actif). */
    public function de(?Utilisateur $utilisateur): ?int
    {
        return null !== $utilisateur && $this->estActif($utilisateur->id) ? $utilisateur->id : null;
    }

    public function nom(?int $id): ?string
    {
        return null === $id ? null : ($this->tous()[$id]['nom'] ?? null);
    }

    /** @return list<Utilisateur> comptes actifs pas encore inscrits */
    public function comptesDisponibles(): array
    {
        $inscrits = $this->depot->tous();

        return array_values(array_filter($this->utilisateurs->tous(), static fn (Utilisateur $u): bool => $u->actif && !$u->estAnonymise() && !isset($inscrits[$u->id])));
    }

    public function couleurSuggeree(): string
    {
        return Palette::suggerer(array_values(array_map(static fn (array $f): string => $f['couleur'], $this->depot->tous())));
    }

    public function inscrire(int $utilisateurId, string $couleur, Utilisateur $auteur): void
    {
        $compte = $this->utilisateurs->parId($utilisateurId);
        if (null === $compte || !$compte->actif || $compte->estAnonymise()) {
            throw new OperationRefusee('vestiaire_enfants.foyers.erreurs.compte');
        }
        if (isset($this->depot->tous()[$utilisateurId])) {
            throw new OperationRefusee('vestiaire_enfants.foyers.erreurs.deja');
        }
        if (!Palette::valide($couleur)) {
            throw new OperationRefusee('vestiaire_enfants.foyers.erreurs.couleur');
        }
        $this->connexion->transaction(function () use ($utilisateurId, $couleur, $auteur): void {
            $this->depot->inscrire($utilisateurId, strtolower($couleur));
            $this->journal->ecrire($auteur, self::TYPE, 'inscription', ['entite_id' => $utilisateurId, 'nouvelle' => strtolower($couleur)]);
        });
        $this->cache = null;
    }

    public function modifier(int $utilisateurId, int $version, string $couleur, bool $actif, Utilisateur $auteur): void
    {
        $avant = $this->depot->tous()[$utilisateurId] ?? throw new OperationRefusee('vestiaire_enfants.foyers.erreurs.introuvable');
        if (!Palette::valide($couleur)) {
            throw new OperationRefusee('vestiaire_enfants.foyers.erreurs.couleur');
        }
        $this->connexion->transaction(function () use ($utilisateurId, $version, $couleur, $actif, $avant, $auteur): void {
            if (!$this->depot->modifier($utilisateurId, $version, strtolower($couleur), $actif)) {
                throw new OperationRefusee('vestiaire_enfants.erreurs.conflit');
            }
            $this->journal->ecrireModifications($auteur, self::TYPE, $utilisateurId, null, ['couleur' => [$avant['couleur'], strtolower($couleur)], 'actif' => [$avant['actif'], $actif]]);
        });
        $this->cache = null;
    }
}
