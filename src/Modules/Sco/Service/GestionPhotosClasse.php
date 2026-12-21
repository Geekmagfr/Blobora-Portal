<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Service;

use Blobora\Core\Domain\Enfant\Enfant;
use Blobora\Core\Domain\Fichier\FichierRefuse;
use Blobora\Core\Domain\Fichier\Photo;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\TiersDepot;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Sco\Domain\CodePublic;
use Blobora\Modules\Sco\Domain\IdentificationPhoto;
use Blobora\Modules\Sco\Domain\RoleAdulte;
use Blobora\Modules\Sco\Domain\TypeRepere;
use Blobora\Modules\Sco\Infrastructure\InscriptionDepot;
use Blobora\Modules\Sco\Infrastructure\PhotoClasseDepot;

/**
 * Photos de classe et identification (SPECIFICATION §8). Une photo porte une ou plusieurs inscriptions d'une même année ;
 * elle est visible d'un compte qui voit au moins un de ces enfants. L'image est dans la table `photos` du noyau,
 * servie par le module. Les noms saisis en texte (camarades, adultes) suivent le réglage « Prénom et initiale du nom »,
 * partout, recherche comprise. Le journal ne garde aucun nom de camarade.
 */
final class GestionPhotosClasse
{
    public const TYPE = 'sco.photo_classe';

    /** Valeur du formulaire qui garde l'enfant d'un repère sans donner son identifiant au compte qui ne le voit pas. */
    public const ENFANT_CONSERVE = 'conserver';

    public function __construct(
        private readonly PhotoClasseDepot $photos,
        private readonly InscriptionDepot $inscriptions,
        private readonly EnfantsSco $enfants,
        private readonly TiersDepot $tiers,
        private readonly PhotoService $images,
        private readonly ReglagesSco $reglages,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * Photos visibles du compte, filtrées.
     *
     * @param array{enfant?: ?int, annee?: ?int, etablissement?: ?int, personne?: ?string, a_identifier?: bool} $filtres
     *
     * @return list<array<string, mixed>>
     */
    public function photos(Utilisateur $compte, array $filtres = []): array
    {
        $enfants = $this->enfants->visibles($compte);
        $liste = [];
        foreach ($this->completer($enfants, $this->photos->desEnfants(array_keys($enfants))) as $p) {
            if (self::retenue($p, $filtres)) {
                $liste[] = $p;
            }
        }

        return $liste;
    }

    /** @return array<string, mixed>|null photo visible du compte */
    public function photo(Utilisateur $compte, string $code): ?array
    {
        $p = $this->photos->parCode($code);
        if (null === $p) {
            return null;
        }
        $enfants = $this->enfants->visibles($compte);
        $p = $this->completer($enfants, [$p])[0];

        return [] === $p['enfants'] ? null : $p;
    }

    /**
     * Inscriptions proposées : celles des enfants visibles, par année, de la plus récente à la plus ancienne.
     *
     * @return array<int, array{libelle: string, inscriptions: array<string, string>}> année => [code => « Prénom — niveau classe »]
     */
    public function choixInscriptions(Utilisateur $compte): array
    {
        $enfants = $this->enfants->visibles($compte);
        $choix = [];
        foreach ($this->inscriptions->desEnfants(array_keys($enfants)) as $i) {
            $choix[(int) $i['annee_id']]['libelle'] = (string) $i['annee'];
            $choix[(int) $i['annee_id']]['inscriptions'][(string) $i['code']] = $enfants[(int) $i['enfant_id']]->prenom.' — '.trim($i['niveau'].' '.($i['classe'] ?? ''));
        }

        return $choix;
    }

    /**
     * @param array<string, mixed> $saisie
     * @param array<string, mixed>|null $image téléversement de la photo
     *
     * @return array{0: array<string, string>, 1: ?string} erreurs, code de la photo créée
     */
    public function creer(Utilisateur $compte, array $saisie, ?array $image, Utilisateur $auteur, bool $verifierOrigine = true): array
    {
        $s = new Saisie($saisie);
        $d = $this->valider($s);
        [$anneeId, $inscriptions] = $this->inscriptionsChoisies($s, $compte, []);
        if (null === $image) {
            $s->erreurs['image'] = 'sco.photos_classe.erreurs.image';
        }
        if ([] !== $s->erreurs || null === $image) {
            return [$s->erreurs, null];
        }
        $code = CodePublic::generer();
        try {
            $this->connexion->transaction(function () use ($code, $anneeId, $inscriptions, $d, $image, $auteur, $verifierOrigine): void {
                $id = $this->photos->creer($code, (int) $anneeId, $d, $auteur->id);
                $this->photos->lier($id, $inscriptions);
                $this->images->ajouter(self::TYPE, $id, $code, $image, $auteur, $verifierOrigine);
                $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => $code, 'commentaire' => $d['titre']]);
            });
        } catch (FichierRefuse $refus) {
            return [['image' => $refus->cleMessage], null];
        }

        return [[], $code];
    }

    /**
     * Titre, date et inscriptions. Les inscriptions d'enfants que le compte ne voit pas sont conservées.
     *
     * @param array<string, mixed> $photo
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws ConflitDeVersion
     */
    public function modifier(Utilisateur $compte, array $photo, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = $this->valider($s);
        $enfants = $this->enfants->visibles($compte);
        $cachees = [];
        foreach ($this->photos->idsInscriptions((int) $photo['id']) as $id) {
            $i = $this->inscriptions->parId($id);
            if (null !== $i && !isset($enfants[(int) $i['enfant_id']])) {
                $cachees[] = $i;
            }
        }
        [$anneeId, $inscriptions] = $this->inscriptionsChoisies($s, $compte, $cachees);
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $avant = $this->photos->idsInscriptions((int) $photo['id']);
        $this->connexion->transaction(function () use ($photo, $s, $d, $anneeId, $inscriptions, $avant, $auteur): void {
            if (!$this->photos->modifier((int) $photo['id'], $s->version(), (int) $anneeId, $d)) {
                throw new ConflitDeVersion();
            }
            sort($inscriptions);
            if ($inscriptions !== $avant) {
                $this->photos->lier((int) $photo['id'], $inscriptions, 1 === (int) $photo['is_demo']);
            }
            $this->journal->ecrireModifications($auteur, self::TYPE, (int) $photo['id'], (string) $photo['code'], [
                'titre' => [(string) $photo['titre'], $d['titre']],
                'jour' => [null === $photo['jour'] ? null : (string) $photo['jour'], $d['jour']],
                'inscriptions' => [implode(', ', $avant), implode(', ', $inscriptions)],
            ]);
        });

        return [];
    }

    /** @param array<string, mixed> $photo */
    public function corbeille(array $photo, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($photo, $auteur): void {
            $this->photos->definirCorbeille((int) $photo['id'], true);
            $this->journal->ecrire($auteur, self::TYPE, 'corbeille', ['entite_id' => (int) $photo['id'], 'entite_code' => (string) $photo['code']]);
        });
    }

    /**
     * @param array<string, mixed> $photo
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     */
    public function ajouterRepere(Utilisateur $compte, array $photo, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = $this->repere($s, $compte);
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $this->connexion->transaction(function () use ($photo, $d, $auteur): void {
            $this->photos->ajouterRepere((int) $photo['id'], $d, 1 === (int) $photo['is_demo']);
            $this->journal->ecrire($auteur, self::TYPE, 'repere_ajoute', ['entite_id' => (int) $photo['id'], 'entite_code' => (string) $photo['code'], 'commentaire' => $d['type'] ?? '—']);
        });

        return [];
    }

    /**
     * @param array<string, mixed> $photo
     * @param array<string, mixed> $repere
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws ConflitDeVersion
     */
    public function modifierRepere(Utilisateur $compte, array $photo, array $repere, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = $this->repere($s, $compte, $repere);
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $this->connexion->transaction(function () use ($photo, $repere, $d, $s, $auteur): void {
            if (!$this->photos->modifierRepere((int) $repere['id'], $s->version(), $d)) {
                throw new ConflitDeVersion();
            }
            $this->journal->ecrire($auteur, self::TYPE, 'repere_modifie', ['entite_id' => (int) $photo['id'], 'entite_code' => (string) $photo['code'], 'commentaire' => $d['type'] ?? '—']);
        });

        return [];
    }

    /**
     * @param array<string, mixed> $photo
     * @param array<string, mixed> $repere
     */
    public function retirerRepere(array $photo, array $repere, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($photo, $repere, $auteur): void {
            $this->photos->retirerRepere((int) $repere['id']);
            $this->journal->ecrire($auteur, self::TYPE, 'repere_retire', ['entite_id' => (int) $photo['id'], 'entite_code' => (string) $photo['code']]);
        });
    }

    /**
     * Photos visibles à identifier, pour « À faire ».
     *
     * @return list<array<string, mixed>>
     */
    public function aIdentifier(Utilisateur $compte): array
    {
        return $this->photos($compte, ['a_identifier' => true]);
    }

    /**
     * Recherche dans les titres et les noms affichés (après masquage) des photos visibles.
     *
     * @return list<array<string, mixed>>
     */
    public function rechercher(Utilisateur $compte, string $texte): array
    {
        $texte = mb_strtolower(trim($texte));
        if ('' === $texte) {
            return [];
        }
        $trouvees = [];
        foreach ($this->photos($compte) as $p) {
            $noms = array_map(static fn (array $r): string => (string) $r['libelle'], $p['reperes']);
            foreach ([(string) $p['titre'], ...$noms] as $t) {
                if (str_contains(mb_strtolower($t), $texte)) {
                    $trouvees[] = $p + ['trouve' => $t];
                    break;
                }
            }
        }

        return $trouvees;
    }

    /**
     * Suppression définitive : détache l'image des photos, dans la transaction de l'appelant.
     * Passer le résultat à effacerOrphelins() une fois la transaction validée.
     *
     * @param list<int> $photos
     *
     * @return list<string> UUID des fichiers détachés
     */
    public function detacherImages(array $photos): array
    {
        $uuids = [];
        foreach ($photos as $id) {
            array_push($uuids, ...$this->images->detacherTout(self::TYPE, $id));
        }

        return $uuids;
    }

    /** @param list<string> $uuids */
    public function effacerOrphelins(array $uuids): void
    {
        $this->images->effacerOrphelins($uuids);
    }

    /** @param array<string, mixed> $photo */
    public function image(array $photo): ?Photo
    {
        return $this->images->photos(self::TYPE, (int) $photo['id'])[0] ?? null;
    }

    /**
     * @param array<int, Enfant> $enfants enfants visibles du compte
     * @param list<array<string, mixed>> $lignes
     *
     * @return list<array<string, mixed>>
     */
    private function completer(array $enfants, array $lignes): array
    {
        $ids = array_map(static fn (array $p): int => (int) $p['id'], $lignes);
        $inscriptions = $this->photos->inscriptions($ids);
        $reperes = $this->photos->reperes($ids);
        $images = $this->images->principales(self::TYPE, $ids);
        $initiale = $this->reglages->initialeCamarades();
        $aujourdhui = Saisie::aujourdhui();
        $tiers = [];
        $liste = [];
        foreach ($lignes as $p) {
            $id = (int) $p['id'];
            $prenoms = [];
            $classes = [];
            $etablissements = [];
            foreach ($inscriptions[$id] ?? [] as $i) {
                if (isset($enfants[(int) $i['enfant_id']])) {
                    $prenoms[(int) $i['enfant_id']] = $enfants[(int) $i['enfant_id']]->prenom;
                    $classes[] = trim($i['niveau'].' '.($i['classe'] ?? ''));
                    if (null !== $i['etablissement_id']) {
                        $etablissements[(int) $i['etablissement_id']] = $tiers[(int) $i['etablissement_id']] ??= (string) $this->tiers->nomDe((int) $i['etablissement_id']);
                    }
                }
            }
            $liste[] = $p + [
                'enfants' => $prenoms,
                'classes' => array_values(array_unique($classes)),
                'etablissements' => $etablissements,
                'inscriptions_codes' => array_map(static fn (array $i): string => (string) $i['code'], array_filter($inscriptions[$id] ?? [], static fn (array $i): bool => isset($enfants[(int) $i['enfant_id']]))),
                'reperes' => array_map(fn (array $r): array => $r + ['libelle' => $this->libelle($r, $enfants, $initiale, $tiers),
                    'enfant_masque' => TypeRepere::Enfant->value === $r['type'] && !isset($enfants[(int) $r['enfant_id']])], $reperes[$id] ?? []),
                // UUID du fichier : sert au contrôleur, jamais affiché (l'image passe par la route du module).
                'image' => $images[$id] ?? null,
                'a_identifier' => IdentificationPhoto::aIdentifier(array_map(static fn (array $r): ?string => null === $r['type'] ? null : (string) $r['type'], $reperes[$id] ?? []),
                    new \DateTimeImmutable((string) $p['cree_le']), $aujourdhui),
            ];
        }

        return $liste;
    }

    /**
     * Nom affiché d'un repère ; vide s'il n'est pas encore nommé. Un enfant de la famille que le compte ne voit pas n'est pas nommé.
     *
     * @param array<string, mixed> $r
     * @param array<int, Enfant> $enfants
     * @param array<int, string> $tiers cache des noms de tiers
     */
    private function libelle(array $r, array $enfants, bool $initiale, array &$tiers): string
    {
        return match (null === $r['type'] ? null : TypeRepere::tryFrom((string) $r['type'])) {
            TypeRepere::Enfant => $enfants[(int) $r['enfant_id']]->prenom ?? '',
            TypeRepere::Enseignant => null === $r['tiers_id'] ? '' : ($tiers[(int) $r['tiers_id']] ??= (string) $this->tiers->nomDe((int) $r['tiers_id'])),
            TypeRepere::Camarade, TypeRepere::Adulte => IdentificationPhoto::nom(null === $r['prenom'] ? null : (string) $r['prenom'], null === $r['nom'] ? null : (string) $r['nom'], $initiale),
            null => '',
        };
    }

    /**
     * @param array<string, mixed> $p
     * @param array{enfant?: ?int, annee?: ?int, etablissement?: ?int, personne?: ?string, a_identifier?: bool} $f
     */
    private static function retenue(array $p, array $f): bool
    {
        if (null !== ($f['enfant'] ?? null) && !isset($p['enfants'][$f['enfant']])) {
            return false;
        }
        if (null !== ($f['annee'] ?? null) && (int) $p['annee_id'] !== $f['annee']) {
            return false;
        }
        if (null !== ($f['etablissement'] ?? null) && !isset($p['etablissements'][$f['etablissement']])) {
            return false;
        }
        if (true === ($f['a_identifier'] ?? false) && true !== $p['a_identifier']) {
            return false;
        }
        $personne = mb_strtolower(trim((string) ($f['personne'] ?? '')));
        if ('' !== $personne) {
            foreach ($p['reperes'] as $r) {
                if (str_contains(mb_strtolower((string) $r['libelle']), $personne)) {
                    return true;
                }
            }

            return false;
        }

        return true;
    }

    /** @return array{titre: string, jour: ?string} */
    private function valider(Saisie $s): array
    {
        return ['titre' => (string) $s->ligne('titre', 100, true), 'jour' => $s->date('jour')];
    }

    /**
     * Inscriptions cochées, toutes d'enfants visibles et d'une même année, plus celles conservées.
     *
     * @param list<array<string, mixed>> $conservees inscriptions d'enfants que le compte ne voit pas
     *
     * @return array{0: ?int, 1: list<int>} année, inscriptions
     */
    private function inscriptionsChoisies(Saisie $s, Utilisateur $compte, array $conservees): array
    {
        $enfants = $this->enfants->visibles($compte);
        $codes = $s->brutListe('inscriptions');
        $annees = array_map(static fn (array $i): int => (int) $i['annee_id'], $conservees);
        $ids = array_map(static fn (array $i): int => (int) $i['id'], $conservees);
        foreach ($codes as $code) {
            $i = $this->inscriptions->parCode($code);
            if (null === $i || !isset($enfants[(int) $i['enfant_id']])) {
                $s->erreurs['inscriptions'] = 'sco.photos_classe.erreurs.inscription';

                return [null, []];
            }
            $annees[] = (int) $i['annee_id'];
            $ids[] = (int) $i['id'];
        }
        if ([] === $ids) {
            $s->erreurs['inscriptions'] = 'sco.photos_classe.erreurs.inscriptions';

            return [null, []];
        }
        if (1 !== \count(array_unique($annees))) {
            $s->erreurs['inscriptions'] = 'sco.photos_classe.erreurs.annees';

            return [null, []];
        }
        $ids = array_values(array_unique($ids));
        sort($ids);

        return [$annees[0], $ids];
    }

    /**
     * @param array<string, mixed>|null $avant repère modifié : un enfant qu'un compte ne voit pas reste en place
     *
     * @return array{x: float, y: float, type: ?string, enfant_id: ?int, tiers_id: ?int, prenom: ?string, nom: ?string, role: ?string}
     */
    private function repere(Saisie $s, Utilisateur $compte, ?array $avant = null): array
    {
        $x = IdentificationPhoto::position($s->brut('x'));
        $y = IdentificationPhoto::position($s->brut('y'));
        if (null === $x) {
            $s->erreurs['x'] = 'sco.photos_classe.erreurs.position';
        }
        if (null === $y) {
            $s->erreurs['y'] = 'sco.photos_classe.erreurs.position';
        }
        $type = '' === $s->brut('type') ? null : TypeRepere::tryFrom($s->brut('type'));
        if ('' !== $s->brut('type') && null === $type) {
            $s->erreurs['type'] = 'sco.erreurs.choix';
        }
        $d = ['x' => $x ?? 0.0, 'y' => $y ?? 0.0, 'type' => $type?->value, 'enfant_id' => null, 'tiers_id' => null, 'prenom' => null, 'nom' => null, 'role' => null];
        switch ($type) {
            case TypeRepere::Enfant:
                if (self::ENFANT_CONSERVE === $s->brut('enfant_id') && true === ($avant['enfant_masque'] ?? false)) {
                    $d['enfant_id'] = (int) $avant['enfant_id'];
                    break;
                }
                $enfant = $s->id('enfant_id');
                if (null === $enfant || null === $this->enfants->enfant($compte, $enfant)) {
                    $s->erreurs['enfant_id'] = 'sco.erreurs.choix';
                }
                $d['enfant_id'] = $enfant;
                break;
            case TypeRepere::Enseignant:
                $tiers = $s->id('tiers_id');
                if (null === $tiers || null === $this->tiers->parId($tiers)) {
                    $s->erreurs['tiers_id'] = 'sco.erreurs.tiers';
                }
                $d['tiers_id'] = $tiers;
                break;
            case TypeRepere::Camarade:
            case TypeRepere::Adulte:
                $d['prenom'] = $s->ligne('prenom', 60, true);
                $d['nom'] = $s->ligne('nom', 60);
                if (TypeRepere::Adulte === $type) {
                    $role = RoleAdulte::tryFrom($s->brut('role'));
                    if (null === $role) {
                        $s->erreurs['role'] = 'sco.erreurs.choix';
                    }
                    $d['role'] = $role?->value;
                }
                break;
            case null:
                break;
        }

        return $d;
    }
}
