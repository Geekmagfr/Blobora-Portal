<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Fichiers;

/**
 * Assainit une icône SVG avant de l'insérer dans une page (docs/specifications/modules.md §3.3).
 * Liste blanche de balises et d'attributs de dessin : aucun script, aucun gestionnaire
 * d'événement, aucun lien externe, aucun style. Le résultat respecte la CSP stricte
 * et neutralise une icône piégée d'un module tiers.
 */
final class AssainisseurSvg
{
    private const BALISES = ['svg', 'g', 'path', 'circle', 'rect', 'ellipse', 'line', 'polyline', 'polygon',
        'defs', 'lineargradient', 'radialgradient', 'stop', 'title'];

    private const ATTRIBUTS = ['viewbox', 'xmlns', 'd', 'cx', 'cy', 'r', 'rx', 'ry', 'x', 'y', 'x1', 'y1', 'x2', 'y2',
        'width', 'height', 'points', 'fill', 'fill-opacity', 'fill-rule', 'clip-rule', 'stroke', 'stroke-width',
        'stroke-linecap', 'stroke-linejoin', 'stroke-opacity', 'stroke-dasharray', 'opacity', 'transform',
        'offset', 'stop-color', 'stop-opacity', 'gradientunits', 'gradienttransform', 'fx', 'fy', 'id'];

    /** Valeurs de couleur ou de remplissage : couleur nommée, hexadécimale, currentColor, none, ou url(#id) interne. */
    private const PEINTURE = '/^(?:#[0-9a-fA-F]{3,8}|[a-zA-Z]+|url\(#[A-Za-z][\w-]*\)|rgba?\([\d\s.,%\/]+\))$/';

    /** @var list<string> éléments ou attributs retirés lors du dernier appel (pour modules:verifier) */
    private array $retires = [];

    /**
     * @return string|null SVG assaini (sans déclaration XML), ou null si le contenu n'est pas un SVG lisible
     */
    public function assainir(string $contenu): ?string
    {
        $this->retires = [];
        if ('' === trim($contenu) || str_contains($contenu, '<!DOCTYPE') || str_contains($contenu, '<!ENTITY')) {
            return null;
        }
        $document = new \DOMDocument();
        $precedent = libxml_use_internal_errors(true);
        // LIBXML_NONET : aucune ressource réseau ; pas de LIBXML_NOENT : les entités ne sont jamais substituées.
        $charge = $document->loadXML($contenu, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($precedent);
        $racine = $document->documentElement;
        if (!$charge || null === $racine || 'svg' !== strtolower($racine->localName ?? '')) {
            return null;
        }
        $this->nettoyer($racine);
        // La taille est fixée par la page qui insère l'icône.
        $racine->removeAttribute('width');
        $racine->removeAttribute('height');

        $svg = $document->saveXML($racine);

        return false === $svg ? null : $svg;
    }

    /** @return list<string> */
    public function retires(): array
    {
        return $this->retires;
    }

    private function nettoyer(\DOMElement $element): void
    {
        foreach (iterator_to_array($element->attributes ?? []) as $attribut) {
            if (!$attribut instanceof \DOMAttr) {
                continue;
            }
            $nom = strtolower($attribut->nodeName);
            $valeur = trim($attribut->value);
            $permis = \in_array($nom, self::ATTRIBUTS, true)
                && !str_contains(strtolower($valeur), 'javascript:')
                && (!\in_array($nom, ['fill', 'stroke', 'stop-color'], true) || 1 === preg_match(self::PEINTURE, $valeur));
            if (!$permis) {
                $this->retires[] = sprintf('attribut %s sur <%s>', $attribut->nodeName, $element->localName);
                $element->removeAttributeNode($attribut);
            }
        }
        foreach (iterator_to_array($element->childNodes) as $enfant) {
            if ($enfant instanceof \DOMElement) {
                if (\in_array(strtolower($enfant->localName ?? ''), self::BALISES, true)) {
                    $this->nettoyer($enfant);
                } else {
                    $this->retires[] = sprintf('balise <%s>', $enfant->localName);
                    $element->removeChild($enfant);
                }
            } elseif ($enfant instanceof \DOMText && '' === trim($enfant->textContent)) {
                $element->removeChild($enfant);
            } elseif (!$enfant instanceof \DOMText || 'title' !== $element->localName) {
                // Texte hors <title>, commentaires, instructions, CDATA : rien à afficher dans une icône.
                if (!$enfant instanceof \DOMComment) {
                    $this->retires[] = 'contenu texte';
                }
                $element->removeChild($enfant);
            }
        }
    }
}
