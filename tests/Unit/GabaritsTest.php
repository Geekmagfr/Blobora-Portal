<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * ACCEPTANCE_TESTS 3.11 — aucun texte d'interface écrit en dur dans les
 * gabarits : tout passe par translations/ (internationalisation future).
 */
final class GabaritsTest extends TestCase
{
    public function testAucunTexteEnDurDansLesGabarits(): void
    {
        $fautifs = [];
        $fichiers = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 2).'/templates', \FilesystemIterator::SKIP_DOTS));
        foreach ($fichiers as $fichier) {
            /** @var \SplFileInfo $fichier */
            if (!str_ends_with($fichier->getFilename(), '.twig')) {
                continue;
            }
            $source = (string) file_get_contents($fichier->getPathname());
            $texte = preg_replace([
                '/\{#.*?#\}/s',                      // commentaires Twig
                '/\{\{.*?\}\}/s',                    // expressions
                '/\{%.*?%\}/s',                      // instructions
                '/<(script|style)\b.*?<\/\1>/si',    // scripts et styles
                '/<[^>]+>/s',                        // balises (attributs compris)
                '/&[a-z#0-9]+;/i',                   // entités
            ], ' ', $source) ?? '';
            foreach (preg_split('/\R/', $texte) ?: [] as $ligne) {
                $ligne = trim($ligne);
                if (1 === preg_match('/\p{L}{2,}/u', $ligne)) {
                    $fautifs[] = basename($fichier->getPathname()).' : « '.$ligne.' »';
                }
            }
        }

        self::assertSame([], $fautifs);
    }
}
