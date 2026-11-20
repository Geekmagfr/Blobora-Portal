<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Infrastructure;

use PortailAsso\Core\Domain\Champ\CibleChampsInterface;
use PortailAsso\Core\Domain\Champ\DefinitionChamp;
use PortailAsso\Core\Domain\Champ\ReglesDefinition;
use PortailAsso\Core\Domain\Champ\TypeChamp;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Kernel\Traducteur;

/**
 * Cibles des champs personnalisés du module Stock (SPECIFICATION.md §7.1) :
 * « stock.objet » (portée : famille, catégorie facultative ; champs publiables)
 * et « stock.article » (tous les articles). Valeurs dans `champs_perso`.
 *
 * Index d'un champ filtrable : colonne virtuelle `cp_<code>` calculée depuis le
 * JSON et indexée (MariaDB ne connaît pas l'index sur expression ; ARCHITECTURE.md
 * §7, ADR 0018). Les noms sont construits depuis un code contrôlé par
 * ReglesDefinition::CODE, jamais depuis une saisie brute.
 */
final class CibleChampsStock implements CibleChampsInterface
{
    public const OBJET = 'stock.objet';

    public const ARTICLE = 'stock.article';

    /** @var ?array<string, string> colonnes `cp_*` existantes et leur type, le temps d'une requête */
    private ?array $colonnes = null;

    private function __construct(
        private readonly string $code,
        private readonly string $table,
        private readonly Connexion $connexion,
        private readonly Traducteur $traducteur,
        private readonly ?FamilleDepot $familles = null,
        private readonly ?CategorieDepot $categories = null,
        private readonly ?LieuDepot $lieux = null,
    ) {
    }

    public static function objets(Connexion $connexion, Traducteur $traducteur, FamilleDepot $familles, CategorieDepot $categories, LieuDepot $lieux): self
    {
        return new self(self::OBJET, 'stock_objets', $connexion, $traducteur, $familles, $categories, $lieux);
    }

    public static function articles(Connexion $connexion, Traducteur $traducteur, LieuDepot $lieux): self
    {
        return new self(self::ARTICLE, 'stock_articles', $connexion, $traducteur, null, null, $lieux);
    }

    public function code(): string
    {
        return $this->code;
    }

    public function libelle(): string
    {
        return self::OBJET === $this->code ? 'stock.champs.cibles.objet' : 'stock.champs.cibles.article';
    }

    public function types(): array
    {
        return TypeChamp::cases();
    }

    public function publiable(): bool
    {
        return self::OBJET === $this->code;
    }

    public function portees(): array
    {
        if (null === $this->familles || null === $this->categories) {
            return ['' => ['famille_id' => null, 'categorie_id' => null, 'libelle' => $this->traducteur->t('stock.champs.portees.articles')]];
        }
        $portees = ['' => ['famille_id' => null, 'categorie_id' => null, 'libelle' => $this->traducteur->t('stock.champs.portees.objets')]];
        foreach ($this->familles->toutes() as $famille) {
            $portees['f'.$famille->id] = ['famille_id' => $famille->id, 'categorie_id' => null, 'libelle' => $famille->libelle];
            foreach ($this->categories->deLaFamille($famille->id) as $categorie) {
                $portees['c'.$categorie->id] = ['famille_id' => $famille->id, 'categorie_id' => $categorie->id, 'libelle' => $famille->libelle.' › '.$categorie->libelle];
            }
        }

        return $portees;
    }

    public function nombreValeurs(string $code): int
    {
        $requete = $this->connexion->pdo()->prepare("SELECT COUNT(*) FROM {$this->table} WHERE champs_perso IS NOT NULL AND JSON_CONTAINS_PATH(champs_perso, 'one', :chemin)");
        $requete->execute(['chemin' => self::chemin($code)]);

        return (int) $requete->fetchColumn();
    }

    public function synchroniserIndex(DefinitionChamp $definition): void
    {
        $colonne = self::colonne($definition->code);
        $existe = \array_key_exists($colonne, $this->colonnes());
        $voulue = $definition->filtrable && $definition->actif && $definition->type->estFiltrable();
        if ($voulue && !$existe) {
            [$type, $expression] = self::expression($definition->code, $definition->type);
            $this->connexion->pdo()->exec("ALTER TABLE {$this->table} ADD COLUMN `{$colonne}` {$type} GENERATED ALWAYS AS ({$expression}) VIRTUAL, ADD INDEX `{$this->index($colonne)}` (`{$colonne}`)");
            $this->colonnes = null;
        } elseif (!$voulue && $existe) {
            $this->retirerIndex($definition->code);
        }
    }

    public function retirerIndex(string $code): void
    {
        $colonne = self::colonne($code);
        if (\array_key_exists($colonne, $this->colonnes())) {
            // Supprimer la colonne supprime aussi son index.
            $this->connexion->pdo()->exec("ALTER TABLE {$this->table} DROP COLUMN `{$colonne}`");
            $this->colonnes = null;
        }
    }

    /** La colonne virtuelle d'un champ existe-t-elle (sinon, le filtre lit le JSON) ? */
    public function estIndexe(string $code): bool
    {
        return \array_key_exists(self::colonne($code), $this->colonnes());
    }

    public function libelleLieu(int $id): ?string
    {
        return $this->lieux?->parId($id)?->nom;
    }

    public function lieuValide(int $id, bool $actuel): bool
    {
        $lieu = $this->lieux?->parId($id);

        return null !== $lieu && ($lieu->actif || $actuel);
    }

    /**
     * Expression SQL d'un champ filtrable : la colonne indexée si elle existe, sinon le JSON.
     *
     * @param string $alias alias SQL de la table (« o », « a »)
     */
    public function expressionFiltre(DefinitionChamp $d, string $alias): string
    {
        if ($this->estIndexe($d->code)) {
            return $alias.'.`'.self::colonne($d->code).'`';
        }

        return self::expression($d->code, $d->type, $alias.'.champs_perso')[1];
    }

    /**
     * Type et expression de la colonne virtuelle.
     *
     * @return array{0: string, 1: string}
     */
    public static function expression(string $code, TypeChamp $type, string $json = '`champs_perso`'): array
    {
        self::verifierCode($code);
        $valeur = "JSON_UNQUOTE(JSON_EXTRACT({$json}, '\$.{$code}'))";

        return match ($type) {
            TypeChamp::Nombre, TypeChamp::Montant => ['DECIMAL(18,4)', "CAST({$valeur} AS DECIMAL(18,4))"],
            TypeChamp::Date => ['DATE', "CAST({$valeur} AS DATE)"],
            TypeChamp::Booleen => ['TINYINT', "CAST({$valeur} AS SIGNED)"],
            default => ['VARCHAR(100)', $valeur],
        };
    }

    public static function colonne(string $code): string
    {
        self::verifierCode($code);

        return 'cp_'.$code;
    }

    private function index(string $colonne): string
    {
        return 'ix_'.$this->table.'_'.$colonne;
    }

    private static function chemin(string $code): string
    {
        self::verifierCode($code);

        return '$.'.$code;
    }

    private static function verifierCode(string $code): void
    {
        if (1 !== preg_match(ReglesDefinition::CODE, $code)) {
            throw new \InvalidArgumentException('Code de champ invalide : '.$code);
        }
    }

    /** @return array<string, string> */
    private function colonnes(): array
    {
        if (null === $this->colonnes) {
            $requete = $this->connexion->pdo()->prepare("SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME LIKE 'cp\\_%'");
            $requete->execute(['table' => $this->table]);
            $this->colonnes = [];
            foreach ($requete->fetchAll(\PDO::FETCH_NUM) as [$nom, $type]) {
                $this->colonnes[(string) $nom] = (string) $type;
            }
        }

        return $this->colonnes;
    }
}
