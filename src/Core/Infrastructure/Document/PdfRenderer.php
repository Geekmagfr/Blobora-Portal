<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\Document;

use Blobora\Core\Domain\Document\Document;
use Blobora\Core\Domain\Document\DocumentBlock;
use Blobora\Core\Domain\Document\DocumentBlockType;
use Com\Tecnick\Pdf\PdfConformance;
use Com\Tecnick\Pdf\Tcpdf;

/** Adaptateur PDF du noyau. Seul le modèle documentaire fermé est rendu en HTML. */
final readonly class PdfRenderer
{
    public function __construct(private string $dossierPolices)
    {
    }

    public function rendre(Document $document): string
    {
        if (!is_dir($this->dossierPolices)) {
            throw new \RuntimeException('Les polices PDF ne sont pas installées. Relancez composer install.');
        }
        if (!defined('K_PATH_FONTS')) {
            define('K_PATH_FONTS', $this->dossierPolices);
        }

        $pdf = new Tcpdf(
            unit: \Com\Tecnick\Pdf\Page\Unit::Millimeter,
            isunicode: true,
            subsetfont: false,
            compress: true,
            mode: PdfConformance::Pdfua,
        );
        $pdf->setCreator('Blobora');
        $pdf->setAuthor('Blobora');
        $pdf->setTitle($document->titre);
        $pdf->setLanguage(code: $document->langue);
        $police = $pdf->font->insert($pdf->pon, 'dejavusans', '', 10);
        $pdf->font->insert($pdf->pon, 'dejavusansmono', '', 10);
        $pdf->setHTMLMonospaceFont('dejavusansmono');
        $pdf->addPage();
        $pdf->page->addContent($police['out']);
        $pdf->addHTMLCell(html: $this->html($document), posx: 15, posy: 18, width: 180);

        return $pdf->getOutPDFString();
    }

    private function html(Document $document): string
    {
        $html = '<h1>'.self::echapper($document->titre).'</h1>';
        foreach ($document->sections as $section) {
            $html .= '<h2>'.self::echapper($section->titre).'</h2>';
            foreach ($section->blocs as $bloc) {
                $html .= $this->bloc($bloc);
            }
        }

        return $html;
    }

    private function bloc(DocumentBlock $bloc): string
    {
        return match ($bloc->type) {
            DocumentBlockType::Paragraph => '<p>'.self::echapper($bloc->text).'</p>',
            DocumentBlockType::Heading => '<h3>'.self::echapper($bloc->text).'</h3>',
            DocumentBlockType::BulletList => $this->liste($bloc, 'ul'),
            DocumentBlockType::NumberedList => $this->liste($bloc, 'ol'),
            DocumentBlockType::Table => $this->tableau($bloc),
        };
    }

    private function liste(DocumentBlock $bloc, string $balise): string
    {
        $html = '<'.$balise.'>';
        foreach ($bloc->items as $item) {
            $html .= '<li>'.self::echapper($item).'</li>';
        }

        return $html.'</'.$balise.'>';
    }

    private function tableau(DocumentBlock $bloc): string
    {
        $html = '<table border="1" cellspacing="0" cellpadding="3"><thead><tr>';
        foreach ($bloc->headers as $header) {
            $html .= '<th scope="col">'.self::echapper($header).'</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($bloc->rows as $row) {
            $html .= '<tr>';
            foreach ($row as $cell) {
                $html .= '<td>'.self::echapper($cell).'</td>';
            }
            $html .= '</tr>';
        }

        return $html.'</tbody></table>';
    }

    private static function echapper(string $texte): string
    {
        return htmlspecialchars($texte, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
