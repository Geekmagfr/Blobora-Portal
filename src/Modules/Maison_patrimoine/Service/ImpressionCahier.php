<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Service\FichierService;
use Blobora\Modules\Maison_patrimoine\Domain\MiseEnForme;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\CalculAbri;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\MaquetteAbri;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\PagesCahier;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\ParametresAbri;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\PlanchesAbri;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\RenduPdf;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\RenduSvg;

/** Cahier des charges à l'écran (planches SVG, maquette 3D) et sur papier (PDF : rubriques en A4, planches en A3). */
final class ImpressionCahier
{
    /** Plus grand côté d'une photo imprimée, en pixels : net sur 170 mm sans alourdir le fichier. */
    private const PHOTO_COTE = 1400;

    public function __construct(
        private readonly FichierService $fichiers,
        private readonly Traducteur $traducteur,
    ) {
    }

    public function planche(CalculAbri $calcul, int $numero): string
    {
        return RenduSvg::rendre($this->planches($calcul)->planche($numero));
    }

    /**
     * @param array<string, mixed> $c chantier
     * @param list<string> $pieces noms
     * @param list<array<string, mixed>> $rubriques
     * @param list<array<string, mixed>> $galerie photos du chantier, avec `uuid`
     */
    public function pdf(array $c, array $pieces, array $rubriques, array $galerie, ?CalculAbri $calcul): string
    {
        $t = fn (string $cle, array $p = []): string => $this->traducteur->t('maison_patrimoine.'.$cle, $p);
        $date = static fn (mixed $jour): string => (new \DateTimeImmutable((string) $jour))->format('d/m/Y');
        $lignes = [$t('cahier.pdf.etat') => $t('etats.'.$c['etat'])];
        if (null !== $c['type']) {
            $lignes[$t('chantiers.champs.type_id')] = (string) $c['type'];
        }
        if ([] !== $pieces) {
            $lignes[$t('chantiers.champs.pieces')] = implode(', ', $pieces);
        }
        foreach (['debut_prevu', 'fin_prevue'] as $champ) {
            if (null !== $c[$champ]) {
                $lignes[$t('chantiers.champs.'.$champ)] = $date($c[$champ]);
            }
        }
        $lignes[$t('cahier.pdf.edite')] = Saisie::aujourdhui()->format('d/m/Y');

        $pages = new PagesCahier((string) $c['titre']);
        $pages->entete($t('cahier.pdf.titre'), $lignes, null === $c['description'] ? null : (string) $c['description']);
        $photos = array_column($galerie, null, 'id');
        $numero = 0;
        foreach (self::remplies($rubriques) as $r) {
            $photo = null === $r['photo_id'] ? null : ($photos[$r['photo_id']] ?? null);
            $jpeg = null === $photo ? null : $this->jpeg((string) $photo['uuid']);
            $pages->rubrique(++$numero.'. '.$r['titre'], MiseEnForme::blocs(null === $r['contenu'] ? null : (string) $r['contenu']),
                null === $jpeg || null === $photo ? null : ['jpeg' => $jpeg, 'legende' => (string) ($photo['legende'] ?? '')]);
        }
        if (null !== $calcul) {
            $pages->rubrique(++$numero.'. '.$t('cahier.planches.titre'), MiseEnForme::blocs($t('cahier.pdf.planches')."\n".implode("\n", array_map(
                static fn (int $n, string $titre): string => '- '.$t('abri.planche', ['numero' => $n + 1, 'total' => \count(PlanchesAbri::titres($calcul))]).' : '.$t('abri.planches.'.$titre), array_keys(PlanchesAbri::titres($calcul)), PlanchesAbri::titres($calcul)))), null, 85);
        }
        $feuilles = $pages->terminer(static fn (int $page): string => $t('cahier.pdf.page', ['numero' => $page]));

        return RenduPdf::rendre([...$feuilles, ...(null === $calcul ? [] : $this->planches($calcul)->toutes())], $t('cahier.pdf.titre').' : '.$c['titre']);
    }

    /**
     * Une rubrique encore vide n'est pas imprimée.
     *
     * @param list<array<string, mixed>> $rubriques
     *
     * @return list<array<string, mixed>>
     */
    public static function remplies(array $rubriques): array
    {
        return array_values(array_filter($rubriques, static fn (array $r): bool => null !== $r['contenu'] || null !== $r['photo_id']));
    }

    /**
     * Maquette 3D pour la visionneuse du portail.
     *
     * @return array<string, mixed>
     */
    public function maquette(CalculAbri $calcul): array
    {
        return $this->maquetteAbri($calcul)->maquette()->donnees($this->nomCalque(...));
    }

    /** Maquette 3D au format COLLADA, à importer dans SketchUp. */
    public function collada(CalculAbri $calcul): string
    {
        $p = $calcul->parametres;
        $titre = $this->traducteur->t('maison_patrimoine.abri.maquette.titre', [
            'largeur' => ParametresAbri::ecrire($p->n('largeur') / 1000, 2), 'profondeur' => ParametresAbri::ecrire($p->n('profondeur') / 1000, 2),
        ]);

        return $this->maquetteAbri($calcul)->maquette()->collada($titre, $this->nomCalque(...));
    }

    private function maquetteAbri(CalculAbri $calcul): MaquetteAbri
    {
        return new MaquetteAbri($calcul, fn (string $cle, array $p = []): string => $this->traducteur->t('maison_patrimoine.abri.'.$cle, $p));
    }

    private function nomCalque(string $cle): string
    {
        return $this->traducteur->t('maison_patrimoine.abri.maquette.calques.'.$cle);
    }

    private function planches(CalculAbri $calcul): PlanchesAbri
    {
        return new PlanchesAbri($calcul, fn (string $cle, array $p = []): string => $this->traducteur->t('maison_patrimoine.abri.'.$cle, $p));
    }

    /** Photo réduite, à plat sur fond blanc ; null si le fichier manque ou ne se lit pas. */
    private function jpeg(string $uuid): ?string
    {
        $fichier = $this->fichiers->parUuid($uuid);
        $chemin = null === $fichier ? '' : $this->fichiers->cheminAbsolu($fichier);
        $octets = is_file($chemin) ? file_get_contents($chemin) : false;
        $source = false === $octets ? false : @imagecreatefromstring($octets);
        if (false === $source) {
            return null;
        }
        $echelle = min(1, self::PHOTO_COTE / max(imagesx($source), imagesy($source)));
        $largeur = max(1, (int) round(imagesx($source) * $echelle));
        $hauteur = max(1, (int) round(imagesy($source) * $echelle));
        $image = imagecreatetruecolor($largeur, $hauteur);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
        imagecopyresampled($image, $source, 0, 0, 0, 0, $largeur, $hauteur, imagesx($source), imagesy($source));
        ob_start();
        imagejpeg($image, null, 82);

        return ob_get_clean() ?: null;
    }
}
