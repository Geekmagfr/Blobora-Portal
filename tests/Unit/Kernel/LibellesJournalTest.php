<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Kernel;

use Blobora\Core\Kernel\LibellesJournal;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Kernel\Vocabulaire;
use PHPUnit\Framework\TestCase;

/**
 * Chaque composant nomme ses opérations du journal (`<composant>.journal.types.*`) ;
 * le noyau ne garde que les siennes, et aucune opération écrite n'apparaît en clé brute.
 */
final class LibellesJournalTest extends TestCase
{
    private const COMPOSANTS = ['stock', 'caisse', 'adherents', 'messagerie', 'aide', 'catalogue_blobora', 'wiki', 'coffre_jouets', 'vestiaire_enfants', 'maison_patrimoine', 'sco'];

    private function libelles(): LibellesJournal
    {
        return new LibellesJournal(new Traducteur(\dirname(__DIR__, 3).'/translations', 'fr', Traducteur::dossiersModules(\dirname(__DIR__, 3).'/src/Modules')), static fn (): array => self::COMPOSANTS);
    }

    public function testOrdreDeRechercheModuleNoyauPuisAutres(): void
    {
        $l = $this->libelles();
        self::assertSame('Prêt', $l->operation('pret', 'stock.pret'));
        self::assertSame('Création', $l->operation('creation', 'caisse.encaissement'), 'le vocabulaire commun reste au noyau');
        self::assertSame('Caisse ajoutée', $l->operation('ajout_caisse', 'caisse.reglages'));
        self::assertSame('Prêt', $l->operation('pret'), 'filtre sans fiche : cherché dans les modules');
        self::assertSame('Prêt', $l->operation('pret', 'tiers'), 'opération d\'un module sur une fiche du noyau');
        self::assertSame('Operation inconnue', $l->operation('operation_inconnue'), 'jamais de clé brute');
    }

    public function testLeNoyauNeNommePasLesOperationsDesModules(): void
    {
        $core = require \dirname(__DIR__, 3).'/translations/fr/core.php';
        foreach (['pret', 'entree', 'sortie', 'intervention_ouverte', 'don_accepte', 'diffusion'] as $type) {
            self::assertArrayNotHasKey($type, $core['journal']['types'], $type.' appartient à un module');
        }
    }

    /**
     * Chaque opération écrite par le code (`$this->journal->ecrire(…, …, '<type>'`) a un libellé,
     * dans son composant ou au noyau, et chaque type de fiche journalisée a son nom.
     */
    public function testChaqueOperationEcriteAUnLibelle(): void
    {
        $traducteur = new Traducteur(\dirname(__DIR__, 3).'/translations', 'fr', Traducteur::dossiersModules(\dirname(__DIR__, 3).'/src/Modules'));
        $manquants = [];
        $src = \dirname(__DIR__, 3).'/src';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS)) as $fichier) {
            /** @var \SplFileInfo $fichier */
            if ('php' !== $fichier->getExtension()) {
                continue;
            }
            $chemin = $fichier->getPathname();
            $composant = 1 === preg_match('#/src/Modules/([^/]+)/#', $chemin, $m) ? strtolower($m[1]) : 'core';
            $code = (string) file_get_contents($chemin);
            foreach (self::typesEcrits($code) as $type) {
                if (!$traducteur->existe($composant.'.journal.types.'.$type) && !$traducteur->existe('core.journal.types.'.$type)) {
                    $manquants[] = $composant.' : opération « '.$type.' » ('.basename($chemin).')';
                }
            }
            if (str_contains($code, 'journal->ecrire') && 1 === preg_match("/const TYPE = '([a-z_.]+)'/", $code, $t)) {
                $cle = str_contains($t[1], '.') ? strstr($t[1], '.', true).'.journal.entites.'.substr((string) strstr($t[1], '.'), 1) : 'core.journal.entites.'.$t[1];
                if (!$traducteur->existe($cle)) {
                    $manquants[] = $composant.' : fiche « '.$t[1].' » ('.basename($chemin).')';
                }
            }
        }
        // Opérations choisies par une variable (match, enum) : listées ici.
        $variables = ['stock' => ['restitution', 'depot_confie', 'changement_etape', 'reservation_annulee', 'consommation_retiree',
            ...array_map(static fn (\Blobora\Modules\Stock\Domain\Article\TypeMouvementArticle $t): string => $t->value, \Blobora\Modules\Stock\Domain\Article\TypeMouvementArticle::cases())],
            'adherents' => ['retrait', 'retrait_anonymisation'],
            'vestiaire_enfants' => [...array_map(static fn (\Blobora\Modules\Vestiaire_enfants\Domain\TypeRegroupement $t): string => $t->operationAjout(), \Blobora\Modules\Vestiaire_enfants\Domain\TypeRegroupement::cases()),
                ...array_map(static fn (\Blobora\Modules\Vestiaire_enfants\Domain\TypeRegroupement $t): string => $t->operationRetrait(), \Blobora\Modules\Vestiaire_enfants\Domain\TypeRegroupement::cases())]];
        foreach ($variables as $composant => $liste) {
            foreach ($liste as $type) {
                if (!$traducteur->existe($composant.'.journal.types.'.$type)) {
                    $manquants[] = $composant.' : opération « '.$type.' »';
                }
            }
        }
        self::assertSame([], $manquants);
    }

    /** Chaque paramètre enregistré par le code (`…parametres->ecrire(<clé>, …)`) a un nom dans le journal. */
    public function testChaqueParametreEcritAUnLibelle(): void
    {
        $libelles = $this->libelles();
        $src = \dirname(__DIR__, 3).'/src';
        $constantes = [];
        $appels = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS)) as $fichier) {
            /** @var \SplFileInfo $fichier */
            if ('php' !== $fichier->getExtension()) {
                continue;
            }
            $code = (string) file_get_contents($fichier->getPathname());
            $classe = $fichier->getBasename('.php');
            preg_match_all("/const ([A-Z_]+) = '([a-z_.]+)'/", $code, $c, PREG_SET_ORDER);
            foreach ($c as [, $nom, $valeur]) {
                $constantes[$classe.'::'.$nom] = $valeur;
            }
            preg_match_all("/parametres?->ecrire\\(\\s*('[a-z_.]+'|[A-Za-z]+::[A-Z_]+)/", $code, $a);
            foreach ($a[1] as $argument) {
                $appels[] = [$classe, $argument];
            }
        }
        self::assertGreaterThan(25, \count($appels));
        $manquants = [];
        foreach ($appels as [$classe, $argument]) {
            $cle = str_starts_with($argument, "'") ? trim($argument, "'") : ($constantes[str_replace('self::', $classe.'::', $argument)] ?? null);
            self::assertIsString($cle, 'constante introuvable : '.$argument.' dans '.$classe);
            // Préfixe (« vocabulaire. ») : une clé par terme du vocabulaire.
            foreach (str_ends_with($cle, '.') ? array_map(static fn (string $terme): string => $cle.$terme, array_keys(Vocabulaire::TERMES)) : [$cle] as $complete) {
                if ($libelles->champ($complete, 'parametre') === $complete) {
                    $manquants[] = $complete.' ('.$classe.')';
                }
            }
        }
        self::assertSame([], $manquants);
        self::assertSame('adresse de Paheko', $libelles->champ('caisse.paheko.adresse', 'parametre'));
        self::assertSame('nom du portail', $libelles->champ('portail.nom', 'parametre'));
        self::assertSame('quantité', $libelles->champ('quantite', 'stock.article'));
    }

    public function testLesSecretsDesParametresNeSontJamaisRecopies(): void
    {
        foreach (['caisse.paheko.secret', 'messagerie.robot_secret', 'cron.jeton_hash'] as $cle) {
            self::assertTrue(\Blobora\Core\Infrastructure\Persistence\ParametreDepot::masquee($cle), $cle);
        }
        self::assertFalse(\Blobora\Core\Infrastructure\Persistence\ParametreDepot::masquee('caisse.paheko.adresse'));
        self::assertFalse(\Blobora\Core\Infrastructure\Persistence\ParametreDepot::masquee('public.secretariat'));
    }

    /** @return list<string> chaînes littérales du 3ᵉ argument de chaque appel `…journal…->ecrire(` */
    private static function typesEcrits(string $code): array
    {
        $jetons = token_get_all($code);
        $types = [];
        $n = \count($jetons);
        for ($i = 0; $i < $n; ++$i) {
            if (!\is_array($jetons[$i]) || T_STRING !== $jetons[$i][0] || 'ecrire' !== $jetons[$i][1]) {
                continue;
            }
            $avant = \is_array($jetons[$i - 2] ?? null) ? $jetons[$i - 2][1] : '';
            if (!str_contains(strtolower($avant), 'journal') || '(' !== ($jetons[$i + 1] ?? null)) {
                continue;
            }
            $profondeur = 0;
            $argument = 0;
            for ($j = $i + 1; $j < $n; ++$j) {
                $jeton = $jetons[$j];
                if (\in_array($jeton, ['(', '['], true)) {
                    ++$profondeur;
                } elseif (\in_array($jeton, [')', ']'], true)) {
                    if (0 === --$profondeur) {
                        break;
                    }
                } elseif (',' === $jeton && 1 === $profondeur) {
                    ++$argument;
                } elseif (2 === $argument && \is_array($jeton) && T_CONSTANT_ENCAPSED_STRING === $jeton[0]) {
                    $types[] = trim($jeton[1], '\'"');
                }
            }
        }

        return array_values(array_unique($types));
    }
}
