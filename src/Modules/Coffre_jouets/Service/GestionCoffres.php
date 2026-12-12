<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Service;

use Blobora\Core\Domain\Enfant\EnfantsInterface;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Coffre_jouets\Domain\Palette;
use Blobora\Modules\Coffre_jouets\Infrastructure\CoffreDepot;

/**
 * Coffres (SPECIFICATION §4.1) : un par enfant actif du référentiel commun (contrat du
 * noyau EnfantsInterface), plus le coffre « Commun » qui ne s'archive pas.
 */
final class GestionCoffres
{
    public const TYPE = 'coffre_jouets.coffre';

    public function __construct(
        private readonly CoffreDepot $coffres,
        private readonly EnfantsInterface $enfants,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * Crée le coffre d'un enfant visible et actif ; nom proposé « Coffre de <prénom> ».
     *
     * @param array<string, mixed> $saisie enfant_id, nom, couleur
     *
     * @return array<string, string> erreurs
     */
    public function creer(array $saisie, Utilisateur $auteur): array
    {
        $enfantId = \is_string($saisie['enfant_id'] ?? null) && ctype_digit($saisie['enfant_id']) ? (int) $saisie['enfant_id'] : 0;
        $enfant = $this->enfants->enfant($auteur, $enfantId);
        if (null === $enfant || !$enfant->actif) {
            return ['enfant_id' => 'coffre_jouets.coffres.erreurs.enfant'];
        }
        if (null !== $this->coffres->actifDeLEnfant($enfant->id)) {
            return ['enfant_id' => 'coffre_jouets.coffres.erreurs.deja'];
        }
        $nom = self::nom($saisie['nom'] ?? null) ?? 'Coffre de '.$enfant->prenom;
        $couleur = \is_string($saisie['couleur'] ?? null) && Palette::valide($saisie['couleur']) ? strtolower($saisie['couleur']) : Palette::suggerer($this->coffres->couleursUtilisees());
        if (mb_strlen($nom) > 80) {
            return ['nom' => 'coffre_jouets.coffres.erreurs.nom'];
        }
        $this->connexion->transaction(function () use ($nom, $enfant, $couleur, $auteur): void {
            $id = $this->coffres->creer($nom, $enfant->id, $couleur, \count($this->coffres->tous(true)) * 10);
            $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => 'C-'.$id, 'contexte' => ['enfant' => 'E-'.$enfant->id]]);
        });

        return [];
    }

    /**
     * Renomme, recolore, ordonne, archive ou réactive un coffre.
     *
     * @param array<string, mixed> $saisie nom, couleur, ordre, actif, version
     *
     * @return array<string, string> erreurs
     *
     * @throws OperationRefusee conflit de version
     */
    public function modifier(int $id, array $saisie, Utilisateur $auteur): array
    {
        $coffre = $this->coffres->parId($id) ?? throw new OperationRefusee('coffre_jouets.erreurs.introuvable');
        $nom = self::nom($saisie['nom'] ?? null);
        $erreurs = [];
        if (null === $nom || mb_strlen($nom) > 80) {
            $erreurs['nom'] = 'coffre_jouets.coffres.erreurs.nom';
        }
        $couleur = \is_string($saisie['couleur'] ?? null) ? strtolower($saisie['couleur']) : '';
        if (!Palette::valide($couleur)) {
            $erreurs['couleur'] = 'coffre_jouets.coffres.erreurs.couleur';
        }
        $ordre = \is_string($saisie['ordre'] ?? null) && 1 === preg_match('/^-?\d{1,6}$/', $saisie['ordre']) ? (int) $saisie['ordre'] : $coffre['ordre'];
        $actif = $coffre['commun'] || \in_array($saisie['actif'] ?? null, ['1', 'on'], true);
        if (!$actif && $coffre['actif'] && $coffre['nb_jouets'] > 0) {
            $erreurs['actif'] = 'coffre_jouets.coffres.erreurs.non_vide';
        }
        if ($actif && !$coffre['actif'] && null !== $coffre['enfant_id'] && null !== $this->coffres->actifDeLEnfant($coffre['enfant_id'], $id)) {
            $erreurs['actif'] = 'coffre_jouets.coffres.erreurs.deja';
        }
        if ([] !== $erreurs || null === $nom) {
            return $erreurs;
        }
        $this->connexion->transaction(function () use ($coffre, $id, $saisie, $nom, $couleur, $ordre, $actif, $auteur): void {
            if (!$this->coffres->modifier($id, (int) ($saisie['version'] ?? 0), $nom, $couleur, $ordre, $actif)) {
                throw new OperationRefusee('coffre_jouets.erreurs.conflit');
            }
            $changements = [];
            foreach (['nom' => $nom, 'couleur' => $couleur, 'ordre' => $ordre, 'actif' => $actif] as $champ => $nouvelle) {
                if ($coffre[$champ] !== $nouvelle) {
                    $changements[$champ] = [$coffre[$champ], $nouvelle];
                }
            }
            $this->journal->ecrireModifications($auteur, self::TYPE, $id, 'C-'.$id, $changements);
        });

        return [];
    }

    private static function nom(mixed $valeur): ?string
    {
        $nom = \is_string($valeur) ? trim(preg_replace('/\s+/u', ' ', $valeur) ?? '') : '';

        return '' === $nom ? null : $nom;
    }
}
