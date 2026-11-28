<?php

declare(strict_types=1);

namespace Blobora\Modules\Aide\Service;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Kernel\Vocabulaire;
use Blobora\Modules\Aide\Domain\Article;
use Blobora\Modules\Aide\Domain\Catalogue;
use Blobora\Modules\Aide\Domain\EnTete;
use Blobora\Modules\Aide\Domain\ErreurAide;

/**
 * Lit les dossiers d'aide (Aide/<langue>/) de chaque composant et produit le
 * catalogue (modules/aide/SPECIFICATION.md §4.4, §5).
 *
 *     Aide/fr/_composant.md        titre, résumé, icône, ordre du composant
 *     Aide/fr/bienvenue.md         article « <composant>.bienvenue »
 *     Aide/fr/prets/_rubrique.md   titre, résumé, ordre de la rubrique
 *     Aide/fr/prets/preter.md      article « <composant>.prets.preter »
 *     Aide/fr/images/…             images citées par ![texte](images/…)
 */
final class Compilateur
{
    private const PROPRIETES_ARTICLE = ['titre', 'resume', 'type', 'ordre', 'role_min', 'routes', 'requiert', 'mots_cles', 'voir_aussi', 'brouillon', 'maj_le', 'version'];

    private const NOM = '[a-z0-9][a-z0-9-]{0,59}';

    /** Vocabulaire appliqué aux articles pendant la compilation (jetons [[contributeur]]…, SPECIFICATION.md §17 bis). */
    private Vocabulaire $vocabulaire;

    public function __construct(private readonly ConvertisseurMarkdown $markdown)
    {
        $this->vocabulaire = Vocabulaire::parDefaut();
    }

    /**
     * Empreinte des fichiers : le catalogue n'est recompilé que si elle change
     * (mise à jour du portail, article modifié).
     *
     * @param array<string, string> $dossiers composant => dossier Aide
     */
    public static function signature(array $dossiers, string $langue, ?Vocabulaire $vocabulaire = null): string
    {
        $vocabulaire ??= Vocabulaire::parDefaut();
        $empreintes = [$langue, (string) json_encode(array_map($vocabulaire->formes(...), array_keys(Vocabulaire::TERMES)))];
        ksort($dossiers);
        foreach ($dossiers as $composant => $dossier) {
            $empreintes[] = $composant.'='.$dossier;
            foreach (self::fichiers(self::dossierLangue($dossier, $langue)) as $fichier) {
                $empreintes[] = $fichier.':'.(string) @filemtime($fichier).':'.(string) @filesize($fichier);
            }
        }

        return hash('sha256', implode("\n", $empreintes));
    }

    /** @param array<string, string> $dossiers composant => dossier Aide */
    public function compiler(array $dossiers, string $langue, ?Vocabulaire $vocabulaire = null): Catalogue
    {
        $this->vocabulaire = $vocabulaire ?? Vocabulaire::parDefaut();
        $composants = [];
        $rubriques = [];
        $articles = [];
        $erreurs = [];
        ksort($dossiers);
        foreach ($dossiers as $composant => $dossier) {
            $racine = self::dossierLangue($dossier, $langue);
            if (!is_dir($racine)) {
                continue;
            }
            $composants[$composant] = $this->composant($racine, $composant, $erreurs);
            foreach (scandir($racine) ?: [] as $nom) {
                $chemin = $racine.'/'.$nom;
                if (str_starts_with($nom, '.') || str_starts_with($nom, '_') || 'images' === $nom) {
                    continue;
                }
                if (is_dir($chemin)) {
                    if (1 !== preg_match('/^'.self::NOM.'$/', $nom)) {
                        $erreurs[] = self::relatif($chemin).' : nom de rubrique invalide (minuscules, chiffres, tirets)';
                        continue;
                    }
                    $rubriques[$composant][$nom] = $this->rubrique($chemin, $erreurs);
                    foreach (scandir($chemin) ?: [] as $sousNom) {
                        if (str_starts_with($sousNom, '.') || str_starts_with($sousNom, '_')) {
                            continue;
                        }
                        if (is_dir($chemin.'/'.$sousNom)) {
                            $erreurs[] = self::relatif($chemin.'/'.$sousNom).' : un seul niveau de rubrique est accepté';
                            continue;
                        }
                        $this->ajouter($articles, $erreurs, $chemin.'/'.$sousNom, $composant, $nom);
                    }
                    continue;
                }
                $this->ajouter($articles, $erreurs, $chemin, $composant, null);
            }
        }

        return new Catalogue(self::signature($dossiers, $langue, $this->vocabulaire), $composants, $rubriques, $articles, $erreurs);
    }

    /**
     * @param array<string, Article> $articles
     * @param list<string> $erreurs
     */
    private function ajouter(array &$articles, array &$erreurs, string $fichier, string $composant, ?string $rubrique): void
    {
        if (!str_ends_with($fichier, '.md')) {
            $erreurs[] = self::relatif($fichier).' : fichier ignoré (seuls les .md sont des articles)';

            return;
        }
        $slug = basename($fichier, '.md');
        if (1 !== preg_match('/^'.self::NOM.'$/', $slug)) {
            $erreurs[] = self::relatif($fichier).' : nom de fichier invalide (minuscules, chiffres, tirets)';

            return;
        }
        try {
            $article = $this->article($fichier, $composant, $rubrique, $slug);
        } catch (ErreurAide $e) {
            $erreurs[] = self::relatif($fichier).' : '.$e->getMessage();

            return;
        }
        if (isset($articles[$article->cle])) {
            $erreurs[] = self::relatif($fichier).' : clé « '.$article->cle.' » déjà utilisée';

            return;
        }
        $articles[$article->cle] = $article;
    }

    /** @throws ErreurAide */
    private function article(string $fichier, string $composant, ?string $rubrique, string $slug): Article
    {
        [$p, $corps] = EnTete::lire($this->vocabulaire->appliquer((string) file_get_contents($fichier)));
        $inconnues = array_diff(array_keys($p), self::PROPRIETES_ARTICLE);
        if ([] !== $inconnues) {
            throw new ErreurAide('propriété(s) inconnue(s) : '.implode(', ', $inconnues));
        }
        $titre = self::texteObligatoire($p, 'titre');
        $resume = self::texteObligatoire($p, 'resume');
        $type = $p['type'] ?? 'guide';
        if (!\is_string($type) || !\in_array($type, Article::TYPES, true)) {
            throw new ErreurAide('type inconnu (guide ou reference)');
        }
        $ordre = $p['ordre'] ?? 100;
        if (!\is_int($ordre)) {
            throw new ErreurAide('ordre : nombre entier attendu');
        }
        // « benevole » : ancien nom du rôle contributeur (avant la phase 45), accepté pour les modules tiers.
        $role = \is_string($p['role_min'] ?? null) ? Role::tryFrom('benevole' === $p['role_min'] ? Role::Contributeur->value : $p['role_min']) : (isset($p['role_min']) ? null : Role::Lecteur);
        if (null === $role) {
            throw new ErreurAide('role_min inconnu (lecteur, contributeur, gestionnaire ou admin)');
        }
        $routes = self::liste($p, 'routes');
        foreach ($routes as $motif) {
            if (1 !== preg_match('/^[a-z][a-z0-9_]*(\.[a-z0-9_]+)*(\.\*)?$/', $motif)) {
                throw new ErreurAide(sprintf('route « %s » invalide : nom de route, ou préfixe terminé par « .* »', $motif));
            }
        }
        $brouillon = $p['brouillon'] ?? false;
        if (!\is_bool($brouillon)) {
            throw new ErreurAide('brouillon : oui ou non');
        }
        $contenu = $this->markdown->article($corps, $composant);
        $racine = null === $rubrique ? \dirname($fichier) : \dirname($fichier, 2);
        foreach ($contenu['images'] as $image) {
            if (!is_file($racine.'/images/'.$image)) {
                throw new ErreurAide(sprintf('image « images/%s » introuvable', $image));
            }
        }

        return new Article(
            $composant.(null === $rubrique ? '' : '.'.$rubrique).'.'.$slug, $composant, $rubrique, $slug,
            $titre, $resume, $type, $ordre, $role, $routes, self::liste($p, 'requiert'), self::liste($p, 'mots_cles'),
            self::liste($p, 'voir_aussi'), $brouillon, $contenu['segments'], $contenu['sommaire'], $contenu['liens'], $contenu['images'],
            self::relatif($fichier),
        );
    }

    /**
     * @param list<string> $erreurs
     *
     * @return array{titre: string, resume: string, icone: string, ordre: int}
     */
    private function composant(string $racine, string $composant, array &$erreurs): array
    {
        $p = $this->descriptif($racine.'/_composant.md', ['titre', 'resume', 'icone', 'ordre'], $erreurs);

        return [
            'titre' => \is_string($p['titre'] ?? null) ? $p['titre'] : $composant,
            'resume' => \is_string($p['resume'] ?? null) ? $p['resume'] : '',
            'icone' => \is_string($p['icone'] ?? null) ? $p['icone'] : '',
            'ordre' => \is_int($p['ordre'] ?? null) ? $p['ordre'] : 100,
        ];
    }

    /**
     * @param list<string> $erreurs
     *
     * @return array{titre: string, resume: string, ordre: int}
     */
    private function rubrique(string $dossier, array &$erreurs): array
    {
        $p = $this->descriptif($dossier.'/_rubrique.md', ['titre', 'resume', 'ordre'], $erreurs);

        return [
            'titre' => \is_string($p['titre'] ?? null) ? $p['titre'] : basename($dossier),
            'resume' => \is_string($p['resume'] ?? null) ? $p['resume'] : '',
            'ordre' => \is_int($p['ordre'] ?? null) ? $p['ordre'] : 100,
        ];
    }

    /**
     * @param list<string> $permises
     * @param list<string> $erreurs
     *
     * @return array<string, string|int|bool|list<string>>
     */
    private function descriptif(string $fichier, array $permises, array &$erreurs): array
    {
        if (!is_file($fichier)) {
            $erreurs[] = self::relatif($fichier).' : fichier manquant (titre et ordre du dossier)';

            return [];
        }
        try {
            [$p] = EnTete::lire($this->vocabulaire->appliquer((string) file_get_contents($fichier)));
            $inconnues = array_diff(array_keys($p), $permises);
            if ([] !== $inconnues) {
                throw new ErreurAide('propriété(s) inconnue(s) : '.implode(', ', $inconnues));
            }
            self::texteObligatoire($p, 'titre');

            return $p;
        } catch (ErreurAide $e) {
            $erreurs[] = self::relatif($fichier).' : '.$e->getMessage();

            return [];
        }
    }

    /**
     * @param array<string, string|int|bool|list<string>> $p
     *
     * @throws ErreurAide
     */
    private static function texteObligatoire(array $p, string $cle): string
    {
        $valeur = $p[$cle] ?? null;
        if (!\is_string($valeur) || '' === trim($valeur)) {
            throw new ErreurAide($cle.' obligatoire');
        }

        return trim($valeur);
    }

    /**
     * @param array<string, string|int|bool|list<string>> $p
     *
     * @return list<string>
     *
     * @throws ErreurAide
     */
    private static function liste(array $p, string $cle): array
    {
        $valeur = $p[$cle] ?? [];
        if (!\is_array($valeur)) {
            throw new ErreurAide($cle.' : liste attendue, comme ['.$cle.'_1, '.$cle.'_2]');
        }

        return array_values(array_filter($valeur, static fn (string $v): bool => '' !== $v));
    }

    private static function dossierLangue(string $dossier, string $langue): string
    {
        return is_dir($dossier.'/'.$langue) ? $dossier.'/'.$langue : $dossier.'/fr';
    }

    /** @return list<string> fichiers du dossier, récursivement, triés */
    private static function fichiers(string $dossier): array
    {
        if (!is_dir($dossier)) {
            return [];
        }
        $fichiers = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dossier, \FilesystemIterator::SKIP_DOTS)) as $fichier) {
            /** @var \SplFileInfo $fichier */
            $fichiers[] = $fichier->getPathname();
        }
        sort($fichiers);

        return $fichiers;
    }

    /** Chemin lisible dans les messages : à partir de src/. */
    private static function relatif(string $chemin): string
    {
        $position = strrpos($chemin, '/src/');

        return false === $position ? $chemin : substr($chemin, $position + 1);
    }
}
