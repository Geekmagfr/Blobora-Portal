<?php

declare(strict_types=1);

namespace Blobora\Modules\Famille\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Core\Service\EvenementsDiffuses;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Famille\Domain\Palette;
use Blobora\Modules\Famille\Domain\Visibilite;
use Blobora\Modules\Famille\Infrastructure\EnfantDepot;
use Blobora\Modules\Famille\Module;

/**
 * Enfants du référentiel (modules/famille/SPECIFICATION.md §4) : fiche, comptes
 * rattachés, archivage, compte de l'enfant, photo, corbeille. Un parent gère les
 * enfants auxquels il est rattaché et le reste toujours ; un gestionnaire les gère
 * tous. Le journal désigne l'enfant par « E-12 », jamais par son prénom.
 *
 * @phpstan-import-type LigneEnfant from EnfantDepot
 */
final class GestionEnfants
{
    public const TYPE = 'famille.enfant';

    public const PRENOM_MAX = 60;

    public function __construct(
        private readonly EnfantDepot $enfants,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly EvenementsDiffuses $evenements,
        private readonly PhotoService $photos,
        private readonly LiensEnfants $liens,
    ) {
    }

    /**
     * Ajoute (id null) ou modifie un enfant.
     *
     * @param array<string, mixed> $saisie prenom, date_naissance, couleur, ordre, comptes[], actif, version
     * @param bool $gere l'auteur gère-t-il tout le référentiel ? Sinon il doit rester rattaché
     *
     * @return array{0: ?int, 1: array<string, string>} identifiant, erreurs
     */
    public function enregistrer(?int $id, array $saisie, Utilisateur $auteur, bool $gere): array
    {
        $avant = null === $id ? null : ($this->enfants->parId($id) ?? throw new OperationRefusee('famille.enfants.erreurs.introuvable'));
        $prenom = trim(preg_replace('/\s+/u', ' ', \is_string($saisie['prenom'] ?? null) ? $saisie['prenom'] : '') ?? '');
        $naissance = \is_string($saisie['date_naissance'] ?? null) ? trim($saisie['date_naissance']) : '';
        $couleur = \is_string($saisie['couleur'] ?? null) ? strtolower(trim($saisie['couleur'])) : '';
        $ordre = \is_string($saisie['ordre'] ?? null) && 1 === preg_match('/^-?\d{1,3}$/', trim($saisie['ordre'])) ? (int) trim($saisie['ordre']) : ($avant['ordre'] ?? 0);
        $comptes = array_values(array_unique(array_map('intval', array_filter(\is_array($saisie['comptes'] ?? null) ? $saisie['comptes'] : [], static fn (mixed $v): bool => \is_string($v) && ctype_digit($v) || \is_int($v)))));
        if (null === $avant && !$gere && !\in_array($auteur->id, $comptes, true)) {
            // Le parent qui crée l'enfant y est toujours rattaché (case verrouillée).
            $comptes[] = $auteur->id;
        }
        $erreurs = [];
        if ('' === $prenom || mb_strlen($prenom) > self::PRENOM_MAX) {
            $erreurs['prenom'] = 'famille.enfants.erreurs.prenom';
        }
        if ('' !== $naissance) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $naissance);
            if (false === $date || $date->format('Y-m-d') !== $naissance || $naissance > (new \DateTimeImmutable('today'))->format('Y-m-d') || $naissance < '1990-01-01') {
                $erreurs['date_naissance'] = 'famille.enfants.erreurs.naissance';
            }
        }
        if ('' === $couleur) {
            $couleur = $avant['couleur'] ?? Palette::suggerer($this->enfants->couleursUtilisees());
        } elseif (!Palette::valide($couleur)) {
            $erreurs['couleur'] = 'famille.enfants.erreurs.couleur';
        }
        foreach ($comptes as $compte) {
            // Un compte désactivé déjà rattaché le reste ; un nouveau doit être actif et non anonymisé.
            $u = $this->utilisateurs->parId($compte);
            $dejaLa = \in_array($compte, $avant['rattaches'] ?? [], true);
            if (null === $u || $u->estAnonymise() || (!$u->actif && !$dejaLa)) {
                $erreurs['comptes'] = 'famille.enfants.erreurs.comptes';
            }
        }
        if (!$gere && !\in_array($auteur->id, $comptes, true)) {
            $erreurs['comptes'] = 'famille.enfants.erreurs.soi_meme';
        }
        if ([] !== $erreurs) {
            return [$id, $erreurs];
        }
        $naissance = '' === $naissance ? null : $naissance;
        $actif = null === $avant || '1' === ($saisie['actif'] ?? null);

        $id = $this->connexion->transaction(function () use ($avant, $prenom, $naissance, $couleur, $ordre, $actif, $comptes, $saisie, $auteur): int {
            if (null === $avant) {
                $id = $this->enfants->creer($prenom, $naissance, $couleur, $ordre, $auteur->id);
                $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => Visibilite::code($id)]);
            } else {
                $id = $avant['id'];
                if (!$this->enfants->modifier($id, (int) ($saisie['version'] ?? 0), $prenom, $naissance, $couleur, $ordre, $actif)) {
                    throw new OperationRefusee('famille.erreurs.conflit');
                }
                // Prénom et date de naissance : données personnelles, journalisées sans leur valeur.
                $this->journal->ecrireModifications($auteur, self::TYPE, $id, Visibilite::code($id), [
                    'prenom' => [$avant['prenom'], $prenom], 'date_naissance' => [$avant['date_naissance'], $naissance],
                    'couleur' => [$avant['couleur'], $couleur], 'ordre' => [$avant['ordre'], $ordre], 'actif' => [$avant['actif'], $actif],
                ], ['prenom', 'date_naissance']);
                if ($avant['actif'] !== $actif) {
                    $this->evenements->emettre($actif ? Module::EVENEMENT_REACTIVE : Module::EVENEMENT_ARCHIVE, self::donneesEvenement($id), $avant['is_demo']);
                }
            }
            $this->rattacher($id, $avant['rattaches'] ?? [], $comptes, $auteur);

            return $id;
        });

        return [$id, []];
    }

    /**
     * Compte que l'enfant utilise lui-même (gestionnaires) : un par enfant, un enfant par compte.
     */
    public function definirCompte(int $id, int $version, ?int $compte, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $version, $compte, $auteur): void {
            $e = $this->enfants->parId($id) ?? throw new OperationRefusee('famille.enfants.erreurs.introuvable');
            if (null !== $compte) {
                $u = $this->utilisateurs->parId($compte);
                if (null === $u || $u->estAnonymise() || !$u->actif) {
                    throw new OperationRefusee('famille.enfants.erreurs.comptes');
                }
                if ($this->enfants->compteDejaPris($compte, $id)) {
                    throw new OperationRefusee('famille.admin.erreurs.compte_pris');
                }
            }
            if ($e['compte_id'] === $compte) {
                return;
            }
            if (!$this->enfants->definirCompte($id, $version, $compte)) {
                throw new OperationRefusee('famille.erreurs.conflit');
            }
            $this->journal->ecrire($auteur, self::TYPE, 'compte_enfant', ['entite_id' => $id, 'entite_code' => Visibilite::code($id),
                'contexte' => ['avant' => $e['compte_id'], 'apres' => $compte]]);
        });
    }

    /**
     * Corbeille : refusée tant qu'un module actif déclare une utilisation de l'enfant.
     *
     * @return string prénom, pour le message de confirmation
     */
    public function mettreALaCorbeille(int $id, int $version, Utilisateur $auteur): string
    {
        return $this->connexion->transaction(function () use ($id, $version, $auteur): string {
            $e = $this->enfants->parId($id) ?? throw new OperationRefusee('famille.enfants.erreurs.introuvable');
            if ([] !== $this->liens->utilisations($id)) {
                throw new OperationRefusee('famille.enfants.erreurs.utilise', ['prenom' => $e['prenom']]);
            }
            if (!$this->enfants->mettreALaCorbeille($id, $version)) {
                throw new OperationRefusee('famille.erreurs.conflit');
            }
            $this->journal->ecrire($auteur, self::TYPE, 'corbeille', ['entite_id' => $id, 'entite_code' => Visibilite::code($id)]);

            return $e['prenom'];
        });
    }

    /**
     * Remplace la photo (une seule par enfant).
     *
     * @param LigneEnfant $e
     * @param array<string, mixed> $televersement
     *
     * @throws \Blobora\Core\Domain\Fichier\FichierRefuse
     */
    public function remplacerPhoto(array $e, array $televersement, Utilisateur $auteur, bool $verifierOrigine = true): void
    {
        $anciennes = $this->photos->photos(self::TYPE, $e['id']);
        $nouvelle = $this->photos->ajouter(self::TYPE, $e['id'], Visibilite::code($e['id']), $televersement, $auteur, $verifierOrigine);
        foreach ($anciennes as $photo) {
            if ($photo->id !== $nouvelle->id) {
                $this->photos->retirer($photo, Visibilite::code($e['id']), $auteur);
            }
        }
    }

    /** @param LigneEnfant $e */
    public function retirerPhoto(array $e, Utilisateur $auteur): void
    {
        foreach ($this->photos->photos(self::TYPE, $e['id']) as $photo) {
            $this->photos->retirer($photo, Visibilite::code($e['id']), $auteur);
        }
    }

    /** @return array{code: string, designation: string, lien: string} sans donnée personnelle */
    public static function donneesEvenement(int $id): array
    {
        return ['code' => Visibilite::code($id), 'designation' => Visibilite::code($id), 'lien' => '/famille/enfants/'.$id];
    }

    /**
     * @param list<int> $avant
     * @param list<int> $apres
     */
    private function rattacher(int $id, array $avant, array $apres, Utilisateur $auteur): void
    {
        $ajoutes = array_values(array_diff($apres, $avant));
        $retires = array_values(array_diff($avant, $apres));
        if ([] === $ajoutes && [] === $retires) {
            return;
        }
        $this->enfants->definirRattachements($id, $apres);
        $this->journal->ecrire($auteur, self::TYPE, 'rattachements', ['entite_id' => $id, 'entite_code' => Visibilite::code($id),
            'contexte' => ['ajoutes' => $ajoutes, 'retires' => $retires]]);
    }
}
