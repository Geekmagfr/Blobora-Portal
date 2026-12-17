<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Core\Domain\Fichier\FichierRefuse;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Service\FichierService;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Maison_patrimoine\Domain\Cadrage;
use Blobora\Modules\Maison_patrimoine\Domain\Moment;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ComparaisonDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\JalonDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\PhotoChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\PieceDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\Rangement;

/**
 * Photos d'un chantier et comparaisons Avant / Après (SPECIFICATION §4.5). Les fichiers
 * passent par le service des photos du noyau : type vérifié, ré-encodage, GPS retiré.
 */
final class GestionPhotos
{
    public const PAR_ENVOI = 10;

    public const PAR_CHANTIER = 100;

    private const LEGENDE_MAX = 200;

    private const TITRE_MAX = 150;

    public function __construct(
        private readonly PhotoChantierDepot $photos,
        private readonly ComparaisonDepot $comparaisons,
        private readonly ChantierDepot $chantiers,
        private readonly JalonDepot $jalons,
        private readonly PieceDepot $pieces,
        private readonly PhotoService $service,
        private readonly FichierService $fichiers,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * Photos du chantier par date, avec l'identifiant de leur fichier.
     *
     * @return list<array<string, mixed>>
     */
    public function galerie(int $chantierId): array
    {
        $noyau = [];
        foreach ($this->service->photos(GestionChantiers::TYPE, $chantierId) as $p) {
            $noyau[$p->id] = $p;
        }
        $galerie = [];
        foreach ($this->photos->duChantier($chantierId) as $p) {
            $photo = $noyau[(int) $p['photo_id']] ?? null;
            if (null !== $photo) {
                $galerie[] = $p + ['uuid' => $photo->uuid, 'principale' => $photo->principale];
            }
        }

        return $galerie;
    }

    /**
     * Ajoute des photos ; moment, date, pièce, jalon et légende valent pour tout l'envoi.
     * Les photos acceptées avant un refus restent enregistrées.
     *
     * @param array<string, mixed> $c chantier
     * @param list<array<string, mixed>> $televersements
     * @param array<string, mixed> $saisie
     *
     * @return array{0: int, 1: array<string, string>, 2: ?FichierRefuse} nombre ajouté, erreurs de saisie, premier refus
     *
     * @throws OperationRefusee limite du chantier atteinte
     */
    public function ajouter(array $c, array $televersements, array $saisie, Utilisateur $auteur, bool $verifierOrigine = true): array
    {
        $s = new Saisie($saisie);
        $d = $this->valider($s, $c, null);
        if ([] !== $s->erreurs) {
            return [0, $s->erreurs, null];
        }
        $id = (int) $c['id'];
        $nombre = 0;
        foreach (\array_slice($televersements, 0, self::PAR_ENVOI) as $televersement) {
            try {
                $this->connexion->transaction(function () use ($id, $c, $televersement, $d, $auteur, $verifierOrigine): void {
                    $this->chantiers->parId($id, false, true) ?? throw new OperationRefusee('maison_patrimoine.erreurs.introuvable');
                    if ($this->photos->nombre($id) >= self::PAR_CHANTIER) {
                        throw new OperationRefusee('maison_patrimoine.photos.erreurs.limite', ['max' => self::PAR_CHANTIER]);
                    }
                    $photo = $this->service->ajouter(GestionChantiers::TYPE, $id, (string) $c['code'], $televersement, $auteur, $verifierOrigine);
                    $this->photos->ajouter($id, $photo->id, $d);
                });
            } catch (FichierRefuse $e) {
                return [$nombre, [], $e];
            }
            ++$nombre;
        }

        return [$nombre, [], null];
    }

    /**
     * @param array<string, mixed> $c
     * @param array<string, mixed> $p photo du chantier
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws ConflitDeVersion
     */
    public function modifier(array $c, array $p, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = $this->valider($s, $c, $p);
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $this->connexion->transaction(function () use ($c, $p, $d, $s, $auteur): void {
            if (!$this->photos->modifier((int) $p['id'], $s->version(), $d)) {
                throw new ConflitDeVersion();
            }
            $this->tracer($c, $auteur, 'photo_modifiee', $d['legende']);
        });

        return [];
    }

    /**
     * @param array<string, mixed> $c
     * @param array<string, mixed> $p
     */
    public function definirPrincipale(array $c, array $p, Utilisateur $auteur): void
    {
        $photo = $this->service->photo((int) $p['photo_id']);
        if (null !== $photo) {
            $this->service->definirPrincipale($photo, (string) $c['code'], $auteur);
        }
    }

    /**
     * Retire une photo ; celle d'une comparaison demande une confirmation, qui retire aussi la comparaison.
     *
     * @param array<string, mixed> $c
     * @param array<string, mixed> $p
     *
     * @return bool faux si la confirmation manque (rien n'est retiré)
     */
    public function supprimer(array $c, array $p, bool $confirmee, Utilisateur $auteur): bool
    {
        if ((int) $p['nb_comparaisons'] > 0 && !$confirmee) {
            return false;
        }
        $photo = $this->service->photo((int) $p['photo_id']);
        if (null !== $photo) {
            // La ligne du module et ses comparaisons suivent par ON DELETE CASCADE.
            $this->service->retirer($photo, (string) $c['code'], $auteur);
        }

        return true;
    }

    /**
     * Comparaisons du chantier avec leurs deux photos ; `cadrage` : proportions différentes de plus de 10 %.
     *
     * @param list<array<string, mixed>> $galerie
     *
     * @return list<array<string, mixed>>
     */
    public function comparaisons(int $chantierId, array $galerie): array
    {
        $photos = array_column($galerie, null, 'id');
        $resultat = [];
        foreach ($this->comparaisons->duChantier($chantierId) as $c) {
            $avant = $photos[$c['avant_id']] ?? null;
            $apres = $photos[$c['apres_id']] ?? null;
            if (null === $avant || null === $apres) {
                continue;
            }
            $a = $this->fichiers->parUuid((string) $avant['uuid']);
            $b = $this->fichiers->parUuid((string) $apres['uuid']);
            $resultat[] = ['avant' => $avant, 'apres' => $apres, 'largeur' => $b?->largeur, 'hauteur' => $b?->hauteur,
                'cadrage' => Cadrage::differe($a?->largeur, $a?->hauteur, $b?->largeur, $b?->hauteur)] + $c;
        }

        return $resultat;
    }

    /**
     * Couple proposé d'abord : une photo « Avant » et une photo « Après » de la même pièce, sinon du chantier.
     *
     * @param list<array<string, mixed>> $galerie
     *
     * @return array{avant_id: string, apres_id: string}
     */
    public static function proposer(array $galerie): array
    {
        $du = static fn (Moment $m): array => array_values(array_filter($galerie, static fn (array $p): bool => $m->value === $p['moment']));
        $avants = $du(Moment::Avant);
        $apres = $du(Moment::Apres);
        foreach ($avants as $a) {
            foreach ($apres as $b) {
                if (null !== $a['piece_id'] && $a['piece_id'] === $b['piece_id']) {
                    return ['avant_id' => (string) $a['id'], 'apres_id' => (string) $b['id']];
                }
            }
        }

        return ['avant_id' => (string) ($avants[0]['id'] ?? ''), 'apres_id' => (string) ($apres[0]['id'] ?? '')];
    }

    /**
     * Crée ou modifie une comparaison ; les deux photos appartiennent à ce chantier.
     *
     * @param array<string, mixed> $c
     * @param array<string, mixed>|null $comparaison
     * @param array<string, mixed> $saisie avant_id, apres_id, titre, version
     *
     * @return array<string, string> erreurs
     *
     * @throws ConflitDeVersion
     */
    public function comparer(array $c, ?array $comparaison, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $id = (int) $c['id'];
        $avant = $s->id('avant_id');
        $apres = $s->id('apres_id');
        $titre = $s->ligne('titre', self::TITRE_MAX);
        foreach (['avant_id' => $avant, 'apres_id' => $apres] as $champ => $photo) {
            if (null === $photo || null === $this->photos->parId($photo, $id)) {
                $s->erreurs[$champ] = 'maison_patrimoine.comparaisons.erreurs.photo';
            }
        }
        if ([] === $s->erreurs && $avant === $apres) {
            $s->erreurs['apres_id'] = 'maison_patrimoine.comparaisons.erreurs.identiques';
        }
        if ([] !== $s->erreurs || null === $avant || null === $apres) {
            return $s->erreurs;
        }
        $this->connexion->transaction(function () use ($c, $comparaison, $id, $avant, $apres, $titre, $s, $auteur): void {
            if (null === $comparaison) {
                $this->comparaisons->creer($id, $avant, $apres, $titre);
            } elseif (!$this->comparaisons->modifier((int) $comparaison['id'], $s->version(), $avant, $apres, $titre)) {
                throw new ConflitDeVersion();
            }
            $this->tracer($c, $auteur, null === $comparaison ? 'comparaison_ajoutee' : 'comparaison_modifiee', $titre);
        });

        return [];
    }

    /** @param array<string, mixed> $c */
    public function deplacerComparaison(array $c, int $comparaison, int $sens, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($c, $comparaison, $sens, $auteur): void {
            if (Rangement::deplacer($this->connexion, Rangement::COMPARAISONS, (int) $c['id'], $comparaison, $sens)) {
                $this->tracer($c, $auteur, 'comparaison_deplacee', null);
            }
        });
    }

    /**
     * @param array<string, mixed> $c
     * @param array<string, mixed> $comparaison
     */
    public function supprimerComparaison(array $c, array $comparaison, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($c, $comparaison, $auteur): void {
            $this->comparaisons->supprimer((int) $comparaison['id']);
            $this->tracer($c, $auteur, 'comparaison_supprimee', null === $comparaison['titre'] ? null : (string) $comparaison['titre']);
        });
    }

    /**
     * @param array<string, mixed> $c
     * @param array<string, mixed>|null $actuelle
     *
     * @return array{moment: string, prise_le: string, piece_id: ?int, jalon_id: ?int, legende: ?string}
     */
    private function valider(Saisie $s, array $c, ?array $actuelle): array
    {
        $moment = '' === $s->brut('moment') ? Moment::Pendant : Moment::tryFrom($s->brut('moment'));
        if (null === $moment) {
            $s->erreurs['moment'] = 'maison_patrimoine.erreurs.valeur';
        }
        $piece = $s->id('piece_id');
        if ('' !== $s->brut('piece_id')) {
            $fiche = null === $piece ? null : $this->pieces->parId($piece);
            if (null === $fiche || (!$fiche['actif'] && $piece !== (int) ($actuelle['piece_id'] ?? 0))) {
                $s->erreurs['piece_id'] = 'maison_patrimoine.erreurs.valeur';
            }
        }
        $jalon = $s->id('jalon_id');
        if ('' !== $s->brut('jalon_id') && (null === $jalon || null === $this->jalons->parId($jalon, (int) $c['id']))) {
            $s->erreurs['jalon_id'] = 'maison_patrimoine.photos.erreurs.jalon';
        }

        return ['moment' => ($moment ?? Moment::Pendant)->value, 'prise_le' => $s->date('prise_le', true) ?? Saisie::aujourdhui()->format('Y-m-d'),
            'piece_id' => $piece, 'jalon_id' => $jalon, 'legende' => $s->ligne('legende', self::LEGENDE_MAX)];
    }

    /** @param array<string, mixed> $c */
    private function tracer(array $c, Utilisateur $auteur, string $evenement, ?string $commentaire): void
    {
        $this->journal->ecrire($auteur, GestionChantiers::TYPE, $evenement, ['entite_id' => (int) $c['id'], 'entite_code' => (string) $c['code'], 'commentaire' => $commentaire]);
    }
}
