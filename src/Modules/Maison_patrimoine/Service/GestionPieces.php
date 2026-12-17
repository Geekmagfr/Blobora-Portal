<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Maison_patrimoine\Domain\Niveau;
use Blobora\Modules\Maison_patrimoine\Infrastructure\PieceDepot;

/** Pièces et zones de la maison (SPECIFICATION §4.1). */
final class GestionPieces
{
    public const TYPE = 'maison_patrimoine.piece';

    private const NOM_MAX = 80;

    /** Sélection courante, proposée tant qu'il n'y a aucune pièce : clé de traduction du nom => niveau. */
    public const COURANTES = [
        'salon' => Niveau::RezDeChaussee, 'cuisine' => Niveau::RezDeChaussee, 'entree' => Niveau::RezDeChaussee, 'chambre' => Niveau::Etage,
        'salle_de_bain' => Niveau::Etage, 'combles' => Niveau::Combles, 'cave' => Niveau::SousSol, 'garage' => Niveau::RezDeChaussee,
        'toiture' => Niveau::Toiture, 'jardin' => Niveau::Exterieur,
    ];

    public function __construct(
        private readonly PieceDepot $pieces,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly Traducteur $traducteur,
    ) {
    }

    /**
     * @param array<string, mixed> $saisie nom, niveau
     *
     * @return array<string, string> erreurs
     */
    public function creer(array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $nom = $s->ligne('nom', self::NOM_MAX, true);
        $niveau = Niveau::tryFrom($s->brut('niveau'));
        if (null === $niveau) {
            $s->erreurs['niveau'] = 'maison_patrimoine.erreurs.valeur';
        }
        if ([] === $s->erreurs && null !== $nom && null !== $niveau) {
            $this->connexion->transaction(fn () => $this->ajouter($nom, $niveau, $auteur));
        }

        return $s->erreurs;
    }

    /**
     * Ajoute d'un coup les pièces cochées parmi les courantes.
     *
     * @return int nombre de pièces ajoutées
     */
    public function creerCourantes(mixed $cles, Utilisateur $auteur): int
    {
        $choisies = \is_array($cles) ? array_intersect_key(self::COURANTES, array_flip(array_filter($cles, 'is_string'))) : [];
        $this->connexion->transaction(function () use ($choisies, $auteur): void {
            foreach ($choisies as $cle => $niveau) {
                $this->ajouter($this->traducteur->t('maison_patrimoine.pieces.courantes.'.$cle), $niveau, $auteur);
            }
        });

        return \count($choisies);
    }

    /**
     * Renomme, change de niveau ou d'ordre, archive ou réactive.
     *
     * @param array<string, mixed> $saisie nom, niveau, ordre, actif, version
     *
     * @return array<string, string> erreurs
     *
     * @throws OperationRefusee pièce inconnue ou modifiée entre-temps
     */
    public function modifier(int $id, array $saisie, Utilisateur $auteur): array
    {
        $piece = $this->pieces->parId($id) ?? throw new OperationRefusee('maison_patrimoine.erreurs.introuvable');
        $s = new Saisie($saisie);
        $nom = $s->ligne('nom', self::NOM_MAX, true);
        $niveau = Niveau::tryFrom($s->brut('niveau'));
        if (null === $niveau) {
            $s->erreurs['niveau'] = 'maison_patrimoine.erreurs.valeur';
        }
        $ordre = 1 === preg_match('/^\d{1,6}$/', $s->brut('ordre')) ? (int) $s->brut('ordre') : $piece['ordre'];
        $actif = $s->coche('actif');
        if ([] !== $s->erreurs || null === $nom || null === $niveau) {
            return $s->erreurs;
        }
        $this->connexion->transaction(function () use ($piece, $id, $s, $nom, $niveau, $ordre, $actif, $auteur): void {
            if (!$this->pieces->modifier($id, $s->version(), $nom, $niveau->value, $ordre, $actif)) {
                throw new ConflitDeVersion();
            }
            $this->journal->ecrireModifications($auteur, self::TYPE, $id, $nom, ['nom' => [$piece['nom'], $nom], 'niveau' => [$this->niveau($piece['niveau']), $this->niveau($niveau->value)],
                'ordre' => [$piece['ordre'], $ordre], 'actif' => [$piece['actif'], $actif]]);
        });

        return [];
    }

    /** @throws OperationRefusee pièce utilisée : elle s'archive */
    public function supprimer(int $id, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $auteur): void {
            $this->pieces->verrouiller($id);
            $piece = $this->pieces->parId($id) ?? throw new OperationRefusee('maison_patrimoine.erreurs.introuvable');
            if ($piece['utilisations'] > 0) {
                throw new OperationRefusee('maison_patrimoine.pieces.erreurs.utilisee', ['nom' => $piece['nom']]);
            }
            $this->pieces->supprimer($id);
            $this->journal->ecrire($auteur, self::TYPE, 'suppression', ['entite_id' => $id, 'entite_code' => $piece['nom']]);
        });
    }

    private function ajouter(string $nom, Niveau $niveau, Utilisateur $auteur): void
    {
        $id = $this->pieces->creer($nom, $niveau->value, $this->pieces->prochainOrdre(), $auteur->id);
        $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => $nom]);
    }

    private function niveau(string $niveau): string
    {
        return $this->traducteur->t('maison_patrimoine.niveaux.'.$niveau);
    }
}
