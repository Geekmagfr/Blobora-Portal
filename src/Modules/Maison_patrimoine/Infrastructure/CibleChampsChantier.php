<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Infrastructure;

use Blobora\Core\Domain\Champ\CibleChampsInterface;
use Blobora\Core\Domain\Champ\DefinitionChamp;
use Blobora\Core\Domain\Champ\ReglesDefinition;
use Blobora\Core\Domain\Champ\TypeChamp;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Kernel\Traducteur;

/**
 * Champs personnalisés d'un chantier. Le type « montant » n'est pas proposé : la fiche
 * est visible de tous les membres, les montants seulement avec `finances` (SPECIFICATION §13).
 * Index d'un champ filtrable : colonne virtuelle `cp_<code>` (ADR 0018), dont le nom vient
 * d'un code contrôlé par ReglesDefinition::CODE.
 */
final class CibleChampsChantier implements CibleChampsInterface
{
    public const CODE = 'maison_patrimoine.chantier';

    private const TABLE = 'maison_patrimoine_chantiers';

    /** @var ?list<string> colonnes `cp_*` existantes, le temps d'une requête */
    private ?array $colonnes = null;

    public function __construct(
        private readonly Connexion $connexion,
        private readonly Traducteur $traducteur,
    ) {
    }

    public function code(): string
    {
        return self::CODE;
    }

    public function libelle(): string
    {
        return 'maison_patrimoine.champs.cible';
    }

    public function types(): array
    {
        return array_values(array_filter(TypeChamp::cases(), static fn (TypeChamp $t): bool => TypeChamp::Montant !== $t && TypeChamp::Lieu !== $t));
    }

    public function publiable(): bool
    {
        return false;
    }

    public function portees(): array
    {
        return ['' => ['famille_id' => null, 'categorie_id' => null, 'libelle' => $this->traducteur->t('maison_patrimoine.champs.portee')]];
    }

    public function nombreValeurs(string $code): int
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM '.self::TABLE." WHERE champs_perso IS NOT NULL AND JSON_CONTAINS_PATH(champs_perso, 'one', :chemin)");
        $requete->execute(['chemin' => '$.'.self::verifie($code)]);

        return (int) $requete->fetchColumn();
    }

    public function synchroniserIndex(DefinitionChamp $definition): void
    {
        $colonne = 'cp_'.self::verifie($definition->code);
        $existe = \in_array($colonne, $this->colonnes(), true);
        $voulue = $definition->filtrable && $definition->actif && $definition->type->estFiltrable();
        if ($voulue && !$existe) {
            [$type, $expression] = self::expression($definition->code, $definition->type, '`champs_perso`');
            $this->connexion->pdo()->exec('ALTER TABLE '.self::TABLE." ADD COLUMN `{$colonne}` {$type} GENERATED ALWAYS AS ({$expression}) VIRTUAL, ADD INDEX `ix_mp_chantiers_{$colonne}` (`{$colonne}`)");
            $this->colonnes = null;
        } elseif (!$voulue && $existe) {
            $this->retirerIndex($definition->code);
        }
    }

    public function retirerIndex(string $code): void
    {
        $colonne = 'cp_'.self::verifie($code);
        if (\in_array($colonne, $this->colonnes(), true)) {
            // Supprimer la colonne supprime aussi son index.
            $this->connexion->pdo()->exec('ALTER TABLE '.self::TABLE." DROP COLUMN `{$colonne}`");
            $this->colonnes = null;
        }
    }

    public function libelleLieu(int $id): ?string
    {
        return null;
    }

    public function lieuValide(int $id, bool $actuel): bool
    {
        return false;
    }

    /** Colonne indexée du champ si elle existe, sinon lecture du JSON ; alias SQL « c ». */
    public function expressionFiltre(DefinitionChamp $d): string
    {
        $colonne = 'cp_'.self::verifie($d->code);

        return \in_array($colonne, $this->colonnes(), true) ? 'c.`'.$colonne.'`' : self::expression($d->code, $d->type, 'c.champs_perso')[1];
    }

    /** @return array{0: string, 1: string} type et expression de la colonne */
    private static function expression(string $code, TypeChamp $type, string $json): array
    {
        $valeur = "JSON_UNQUOTE(JSON_EXTRACT({$json}, '\$.".self::verifie($code)."'))";

        return match ($type) {
            TypeChamp::Nombre => ['DECIMAL(18,4)', "CAST({$valeur} AS DECIMAL(18,4))"],
            TypeChamp::Date => ['DATE', "CAST({$valeur} AS DATE)"],
            TypeChamp::Booleen => ['TINYINT', "CAST({$valeur} AS SIGNED)"],
            default => ['VARCHAR(100)', $valeur],
        };
    }

    private static function verifie(string $code): string
    {
        return 1 === preg_match(ReglesDefinition::CODE, $code) ? $code : throw new \InvalidArgumentException('Code de champ invalide : '.$code);
    }

    /** @return list<string> */
    private function colonnes(): array
    {
        if (null === $this->colonnes) {
            $requete = $this->connexion->pdo()->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME LIKE 'cp\\_%'");
            $requete->execute(['table' => self::TABLE]);
            $this->colonnes = array_map('strval', $requete->fetchAll(\PDO::FETCH_COLUMN));
        }

        return $this->colonnes;
    }
}
