<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Aide\Service;

use League\CommonMark\GithubFlavoredMarkdownConverter;
use PortailAsso\Modules\Aide\Domain\Article;
use PortailAsso\Modules\Aide\Domain\ErreurAide;

/**
 * Seul point de conversion Markdown → HTML du portail (ADR 0034).
 * Mode sûr : le HTML écrit dans un article est échappé, les liens dangereux
 * (javascript:, data:…) sont neutralisés. Les blocs propres au portail
 * (« ::: astuce », « ::: si-module adherents ») sont découpés avant la conversion :
 * chaque morceau est converti seul et l'enveloppe est posée par le gabarit.
 */
final class ConvertisseurMarkdown
{
    private readonly GithubFlavoredMarkdownConverter $convertisseur;

    public function __construct()
    {
        $this->convertisseur = new GithubFlavoredMarkdownConverter([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
        ]);
    }

    /** HTML sûr d'un texte Markdown, sans les blocs du portail. */
    public function html(string $markdown): string
    {
        return trim($this->convertisseur->convert($markdown)->getContent());
    }

    /**
     * @return array{segments: list<array{encadre: ?string, modules: list<string>, html: string}>, sommaire: list<array{id: string, titre: string}>, liens: list<string>, images: list<string>}
     *
     * @throws ErreurAide
     */
    public function article(string $corps, string $composant): array
    {
        $segments = [];
        $sommaire = [];
        $liens = [];
        $images = [];
        $ids = [];
        foreach (self::decouper($corps) as $morceau) {
            $html = $this->html($morceau['markdown']);
            if ('' === $html) {
                continue;
            }
            if (1 === preg_match('/<h1[\s>]/', $html)) {
                throw new ErreurAide('titre de niveau 1 (« # ») interdit dans le corps : le titre vient de l\'en-tête, commencez à « ## »');
            }
            $html = (string) preg_replace_callback('#<h2>(.*?)</h2>#s', static function (array $m) use (&$sommaire, &$ids): string {
                $titre = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $id = self::slug($titre);
                $base = $id;
                for ($n = 2; isset($ids[$id]); ++$n) {
                    $id = $base.'-'.$n;
                }
                $ids[$id] = true;
                $sommaire[] = ['id' => $id, 'titre' => $titre];

                return '<h2 id="'.$id.'">'.$m[1].'</h2>';
            }, $html);
            preg_match_all('#href="aide:([^"]*)"#', $html, $m);
            foreach ($m[1] as $cle) {
                if (1 !== preg_match('/^[a-z][a-z0-9_]*(\.[a-z0-9][a-z0-9-]*){1,2}$/', $cle)) {
                    throw new ErreurAide(sprintf('lien d\'aide invalide « aide:%s » : clé attendue, comme aide:stock.prets.preter', $cle));
                }
                $liens[] = $cle;
            }
            $html = (string) preg_replace_callback('#<img src="([^"]*)" alt="([^"]*)"#', static function (array $m) use ($composant, &$images): string {
                if (1 !== preg_match('#^images/([a-z0-9][a-z0-9._-]{0,80}\.(?:webp|png|jpe?g))$#', $m[1], $f)) {
                    throw new ErreurAide(sprintf('image « %s » : seules les images du dossier images/ du composant sont acceptées (webp, png, jpg)', $m[1]));
                }
                if ('' === trim($m[2])) {
                    throw new ErreurAide(sprintf('image « %s » sans texte alternatif : écrivez ![description](images/…)', $m[1]));
                }
                $images[] = $f[1];

                return '<img src="/aide/images/'.$composant.'/'.$f[1].'" alt="'.$m[2].'" loading="lazy"';
            }, $html);
            $segments[] = ['encadre' => $morceau['encadre'], 'modules' => $morceau['modules'], 'html' => $html];
        }

        return ['segments' => $segments, 'sommaire' => $sommaire, 'liens' => array_values(array_unique($liens)), 'images' => array_values(array_unique($images))];
    }

    /**
     * Découpe le corps selon les blocs « ::: type … ::: » (hors blocs de code).
     *
     * @return list<array{encadre: ?string, modules: list<string>, markdown: string}>
     *
     * @throws ErreurAide
     */
    public static function decouper(string $corps): array
    {
        $morceaux = [];
        $courant = ['encadre' => null, 'modules' => [], 'lignes' => []];
        $dansBloc = false;
        $dansCode = false;
        foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $corps)) as $numero => $ligne) {
            if (1 === preg_match('/^\s*(```|~~~)/', $ligne)) {
                $dansCode = !$dansCode;
            }
            if (!$dansCode && 1 === preg_match('/^:::\s*(.*)$/', trim($ligne), $m)) {
                $ouverture = trim($m[1]);
                if ('' === $ouverture) {
                    if (!$dansBloc) {
                        throw new ErreurAide(sprintf('ligne %d : « ::: » ferme un bloc qui n\'a pas été ouvert', $numero + 1));
                    }
                    $morceaux[] = $courant;
                    $courant = ['encadre' => null, 'modules' => [], 'lignes' => []];
                    $dansBloc = false;
                    continue;
                }
                if ($dansBloc) {
                    throw new ErreurAide(sprintf('ligne %d : bloc « ::: %s » ouvert dans un autre bloc (non pris en charge)', $numero + 1, $ouverture));
                }
                $morceaux[] = $courant;
                $courant = self::ouvrir($ouverture, $numero + 1);
                $dansBloc = true;
                continue;
            }
            $courant['lignes'][] = $ligne;
        }
        if ($dansBloc) {
            throw new ErreurAide('bloc « ::: » non fermé à la fin du fichier');
        }
        $morceaux[] = $courant;

        $resultat = [];
        foreach ($morceaux as $morceau) {
            $markdown = trim(implode("\n", $morceau['lignes']));
            if ('' !== $markdown) {
                $resultat[] = ['encadre' => $morceau['encadre'], 'modules' => $morceau['modules'], 'markdown' => $markdown];
            }
        }

        return $resultat;
    }

    /**
     * @return array{encadre: ?string, modules: list<string>, lignes: list<string>}
     *
     * @throws ErreurAide
     */
    private static function ouvrir(string $ouverture, int $ligne): array
    {
        $mots = preg_split('/\s+/', $ouverture) ?: [];
        $type = array_shift($mots);
        if ('si-module' === $type) {
            if ([] === $mots) {
                throw new ErreurAide(sprintf('ligne %d : « ::: si-module » attend au moins un module, comme « ::: si-module adherents »', $ligne));
            }

            return ['encadre' => null, 'modules' => $mots, 'lignes' => []];
        }
        if (\in_array($type, Article::ENCADRES, true) && [] === $mots) {
            return ['encadre' => $type, 'modules' => [], 'lignes' => []];
        }

        throw new ErreurAide(sprintf('ligne %d : bloc « ::: %s » inconnu (astuce, attention, gestionnaires ou si-module)', $ligne, $ouverture));
    }

    public static function slug(string $texte): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texte);
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(false === $ascii ? $texte : $ascii)), '-');

        return '' === $slug ? 'section' : $slug;
    }
}
