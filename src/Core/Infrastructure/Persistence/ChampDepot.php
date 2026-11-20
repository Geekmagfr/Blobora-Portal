<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Persistence;

use PortailAsso\Core\Domain\Champ\DefinitionChamp;
use PortailAsso\Core\Domain\Champ\TypeChamp;

/**
 * Table `champs_definitions`. Service du noyau utilisé par les modules pour
 * connaître les champs d'une fiche (pour()) ; seul GestionChamps y écrit.
 */
final class ChampDepot
{
    private const COLONNES = 'id, cible, famille_id, categorie_id, code, libelle, aide, type, options, obligatoire, filtrable, public, ordre, actif, systeme, nb_valeurs_cache, version';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<DefinitionChamp> champs de la cible, système compris, dans l'ordre */
    public function tous(string $cible): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.' FROM champs_definitions WHERE cible = :cible ORDER BY systeme DESC, ordre, id');
        $requete->execute(['cible' => $cible]);

        return array_map(self::hydrater(...), array_filter($requete->fetchAll(), 'is_array'));
    }

    /**
     * Champs personnalisés actifs qui s'appliquent à une fiche (sans les champs système).
     *
     * @return list<DefinitionChamp>
     */
    public function pour(string $cible, ?int $familleId = null, ?int $categorieId = null): array
    {
        return array_values(array_filter($this->tous($cible), static fn (DefinitionChamp $d): bool => !$d->systeme && $d->actif && $d->sAppliqueA($familleId, $categorieId)));
    }

    /**
     * Champs personnalisés actifs d'une famille, toutes catégories (formulaire où la catégorie se choisit).
     *
     * @return list<DefinitionChamp>
     */
    public function pourFamille(string $cible, ?int $familleId): array
    {
        return array_values(array_filter($this->tous($cible), static fn (DefinitionChamp $d): bool => !$d->systeme && $d->actif && (null === $d->familleId || null === $familleId || $d->familleId === $familleId)));
    }

    /** @return list<DefinitionChamp> champs personnalisés (actifs ou non) dont la cible porte peut-être des valeurs */
    public function personnalises(string $cible): array
    {
        return array_values(array_filter($this->tous($cible), static fn (DefinitionChamp $d): bool => !$d->systeme));
    }

    public function parId(int $id): ?DefinitionChamp
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.' FROM champs_definitions WHERE id = :id');
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? self::hydrater($ligne) : null;
    }

    public function codeExiste(string $cible, string $code): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT 1 FROM champs_definitions WHERE cible = :cible AND code = :code');
        $requete->execute(['cible' => $cible, 'code' => $code]);

        return false !== $requete->fetchColumn();
    }

    /** @param array<string, mixed> $d données validées par ReglesDefinition, code compris */
    public function creer(string $cible, array $d): int
    {
        $pdo = $this->connexion->pdo();
        $ordre = $pdo->prepare('SELECT COALESCE(MAX(ordre), 0) + 10 FROM champs_definitions WHERE cible = :cible');
        $ordre->execute(['cible' => $cible]);
        $pdo->prepare('INSERT INTO champs_definitions (cible, famille_id, categorie_id, code, libelle, aide, type, options, obligatoire, filtrable, public, ordre) '
            .'VALUES (:cible, :famille, :categorie, :code, :libelle, :aide, :type, :options, :obligatoire, :filtrable, :public, :ordre)')
            ->execute(['cible' => $cible, 'code' => $d['code'], 'ordre' => (int) $ordre->fetchColumn()] + self::valeurs($d));

        return (int) $pdo->lastInsertId();
    }

    /** @param array<string, mixed> $d */
    public function modifier(int $id, int $version, array $d): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE champs_definitions SET famille_id = :famille, categorie_id = :categorie, libelle = :libelle, aide = :aide, type = :type, '
            .'options = :options, obligatoire = :obligatoire, filtrable = :filtrable, public = :public, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version] + self::valeurs($d));

        return 1 === $requete->rowCount();
    }

    public function changerPublic(int $id, int $version, bool $public): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE champs_definitions SET public = :public, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version, 'public' => (int) $public]);

        return 1 === $requete->rowCount();
    }

    public function changerActif(int $id, bool $actif): void
    {
        $this->connexion->pdo()->prepare('UPDATE champs_definitions SET actif = :actif, version = version + 1 WHERE id = :id')->execute(['id' => $id, 'actif' => (int) $actif]);
    }

    /** @param list<int> $ids nouvel ordre */
    public function reordonner(array $ids): void
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE champs_definitions SET ordre = :ordre WHERE id = :id');
        foreach ($ids as $rang => $id) {
            $requete->execute(['ordre' => ($rang + 1) * 10, 'id' => $id]);
        }
    }

    public function noterNombreValeurs(int $id, int $nombre): void
    {
        $this->connexion->pdo()->prepare('UPDATE champs_definitions SET nb_valeurs_cache = :nombre WHERE id = :id AND nb_valeurs_cache <> :nombre2')
            ->execute(['id' => $id, 'nombre' => $nombre, 'nombre2' => $nombre]);
    }

    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM champs_definitions WHERE id = :id AND systeme = 0')->execute(['id' => $id]);
    }

    /**
     * @param array<string, mixed> $d
     *
     * @return array<string, mixed>
     */
    private static function valeurs(array $d): array
    {
        $type = $d['type'];
        \assert($type instanceof TypeChamp);
        $valeurs = \is_array($d['valeurs'] ?? null) ? array_values(array_filter($d['valeurs'], 'is_string')) : [];
        $options = DefinitionChamp::optionsJson($valeurs, self::reel($d['min'] ?? null), self::reel($d['max'] ?? null), \is_string($d['unite'] ?? null) ? $d['unite'] : null);

        return [
            'famille' => $d['famille_id'] ?? null,
            'categorie' => $d['categorie_id'] ?? null,
            'libelle' => $d['libelle'],
            'aide' => $d['aide'] ?? null,
            'type' => $type->value,
            'options' => [] === $options ? null : json_encode($options, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'obligatoire' => (int) (bool) ($d['obligatoire'] ?? false),
            'filtrable' => (int) (bool) ($d['filtrable'] ?? false),
            'public' => (int) (bool) ($d['public'] ?? false),
        ];
    }

    private static function reel(mixed $valeur): ?float
    {
        return is_numeric($valeur) ? (float) $valeur : null;
    }

    /** @param array<array-key, mixed> $l */
    private static function hydrater(array $l): DefinitionChamp
    {
        $options = \is_string($l['options'] ?? null) ? json_decode($l['options'], true) : null;
        $options = \is_array($options) ? $options : [];
        $valeurs = \is_array($options['valeurs'] ?? null) ? array_values(array_filter($options['valeurs'], 'is_string')) : [];
        $entier = static fn (string $c): int => (int) (\is_scalar($l[$c] ?? null) ? $l[$c] : 0);
        $nullable = static fn (string $c): ?int => null === ($l[$c] ?? null) ? null : $entier($c);
        $chaine = static fn (string $c): string => \is_scalar($l[$c] ?? null) ? (string) $l[$c] : '';

        return new DefinitionChamp(
            id: $entier('id'),
            cible: $chaine('cible'),
            familleId: $nullable('famille_id'),
            categorieId: $nullable('categorie_id'),
            code: $chaine('code'),
            libelle: $chaine('libelle'),
            aide: null === ($l['aide'] ?? null) ? null : $chaine('aide'),
            type: TypeChamp::from($chaine('type')),
            valeurs: $valeurs,
            min: self::reel($options['min'] ?? null),
            max: self::reel($options['max'] ?? null),
            unite: \is_string($options['unite'] ?? null) ? $options['unite'] : null,
            obligatoire: 1 === $entier('obligatoire'),
            filtrable: 1 === $entier('filtrable'),
            public: 1 === $entier('public'),
            ordre: $entier('ordre'),
            actif: 1 === $entier('actif'),
            systeme: 1 === $entier('systeme'),
            nbValeurs: $entier('nb_valeurs_cache'),
            version: $entier('version'),
        );
    }
}
