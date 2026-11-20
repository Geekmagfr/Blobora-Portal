<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Qr;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * QR codes en SVG (bacon/bacon-qr-code, sans extension graphique) : étiquettes
 * des fiches et des regroupements (SPECIFICATION.md §13). Le SVG est inséré tel
 * quel dans la page (pas de requête supplémentaire, impression nette à toute taille).
 */
final class CodeQr
{
    /** SVG d'un QR code (correction d'erreur « M », marge de 1 module), sans en-tête XML. */
    public static function svg(string $texte, int $taille = 160, string $titre = ''): string
    {
        $rendu = new ImageRenderer(new RendererStyle(max(48, min(1024, $taille)), 1), new SvgImageBackEnd());
        $svg = (new Writer($rendu))->writeString($texte, Encoder::DEFAULT_BYTE_MODE_ECODING, ErrorCorrectionLevel::M());
        $svg = (string) preg_replace('/^<\?xml[^>]*>\s*/', '', $svg);
        $attributs = '' === $titre ? ' aria-hidden="true" focusable="false"' : ' role="img" aria-label="'.htmlspecialchars($titre, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5).'"';

        return (string) preg_replace('/^<svg\b/', '<svg class="qr"'.$attributs, $svg, 1);
    }
}
