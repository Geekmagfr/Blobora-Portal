<?php

declare(strict_types=1);

namespace Blobora\Core\Kernel;

/**
 * Vocabulaire adaptable du noyau (SPECIFICATION.md §17 bis, ADR 0039).
 *
 * Le noyau reste neutre : il parle de « contributeur » et de « personne ».
 * Un module actif peut proposer d'autres mots (Adhérents, Stock et Caisse
 * proposent « bénévole » et « membre ») ; l'administrateur a le dernier mot
 * (Paramètres › Vocabulaire). Les textes portent des jetons :
 *
 *     [[contributeur]]          → contributeur | bénévole
 *     [[contributeur:pluriel]]  → contributeurs | bénévoles
 *     [[contributeur:un]]       → un contributeur | un bénévole
 *     [[Contributeur:pluriel]]  → Contributeurs | Bénévoles (majuscule initiale)
 *
 * Un jeton dont le terme est inconnu est laissé tel quel.
 */
final class Vocabulaire
{
    public const FORMES = ['singulier', 'pluriel', 'un'];

    /** Termes neutres du noyau, dans l'ordre d'affichage. */
    public const TERMES = [
        'contributeur' => ['singulier' => 'contributeur', 'pluriel' => 'contributeurs', 'un' => 'un contributeur'],
        'personne' => ['singulier' => 'personne', 'pluriel' => 'personnes', 'un' => 'une personne'],
    ];

    public const PARAMETRE_PREFIXE = 'vocabulaire.';
    public const SOURCE_NOYAU = 'noyau';
    public const SOURCE_PARAMETRE = 'parametre';

    private const LONGUEUR_MAX = 40;
    private const JETON = '/\[\[(\p{L}+)(?::(pluriel|un))?\]\]/u';

    /**
     * @param array<string, array{formes: array{singulier: string, pluriel: string, un: string}, source: string, propositions: array<string, array{singulier: string, pluriel: string, un: string}>}> $termes
     */
    private function __construct(private readonly array $termes)
    {
    }

    public static function parDefaut(): self
    {
        return self::resoudre([], []);
    }

    /**
     * Vocabulaire en vigueur : choix de l'administrateur, sinon proposition du
     * premier module actif (dans l'ordre reçu) qui en fait une, sinon le noyau.
     *
     * @param array<string, array<string, array{singulier: string, pluriel: string, un: string}>> $propositions module => terme => formes
     * @param array<string, array{singulier: string, pluriel: string, un: string}> $choix terme => formes
     */
    public static function resoudre(array $propositions, array $choix): self
    {
        $termes = [];
        foreach (self::TERMES as $terme => $defaut) {
            $proposes = [];
            foreach ($propositions as $module => $vocabulaire) {
                if (isset($vocabulaire[$terme])) {
                    $proposes[$module] = $vocabulaire[$terme];
                }
            }
            if (isset($choix[$terme])) {
                $termes[$terme] = ['formes' => $choix[$terme], 'source' => self::SOURCE_PARAMETRE, 'propositions' => $proposes];
            } elseif ([] !== $proposes) {
                $module = array_key_first($proposes);
                $termes[$terme] = ['formes' => $proposes[$module], 'source' => 'module:'.$module, 'propositions' => $proposes];
            } else {
                $termes[$terme] = ['formes' => $defaut, 'source' => self::SOURCE_NOYAU, 'propositions' => []];
            }
        }

        return new self($termes);
    }

    public function forme(string $terme, string $forme = 'singulier'): string
    {
        return $this->termes[$terme]['formes'][$forme] ?? $terme;
    }

    /** @return array{singulier: string, pluriel: string, un: string} */
    public function formes(string $terme): array
    {
        return $this->termes[$terme]['formes'] ?? self::TERMES['contributeur'];
    }

    /** « noyau », « parametre » ou « module:<id> ». */
    public function source(string $terme): string
    {
        return $this->termes[$terme]['source'] ?? self::SOURCE_NOYAU;
    }

    /** @return array<string, array{singulier: string, pluriel: string, un: string}> module => formes proposées */
    public function propositions(string $terme): array
    {
        return $this->termes[$terme]['propositions'] ?? [];
    }

    /** Remplace les jetons [[terme]], [[terme:pluriel]] et [[terme:un]] du texte. */
    public function appliquer(string $texte): string
    {
        if (!str_contains($texte, '[[')) {
            return $texte;
        }

        return (string) preg_replace_callback(self::JETON, function (array $m): string {
            $terme = mb_strtolower($m[1]);
            if (!isset($this->termes[$terme])) {
                return $m[0];
            }
            $mot = $this->forme($terme, '' !== ($m[2] ?? '') ? $m[2] : 'singulier');

            return $m[1] === $terme ? $mot : mb_strtoupper(mb_substr($mot, 0, 1)).mb_substr($mot, 1);
        }, $texte);
    }

    /**
     * Valide les formes saisies (manifeste ou Paramètres) ; renvoie les erreurs
     * par forme (clé de traduction) et les formes nettoyées.
     *
     * @return array{0: array{singulier: string, pluriel: string, un: string}, 1: array<string, string>}
     */
    public static function validerFormes(mixed $formes): array
    {
        $propres = ['singulier' => '', 'pluriel' => '', 'un' => ''];
        $erreurs = [];
        if (!\is_array($formes) || [] !== array_diff(array_keys($formes), self::FORMES)) {
            return [$propres, ['formes' => 'core.vocabulaire.erreurs.formes']];
        }
        foreach (self::FORMES as $forme) {
            $valeur = $formes[$forme] ?? null;
            $valeur = \is_string($valeur) ? trim(preg_replace('/\s+/u', ' ', $valeur) ?? '') : '';
            $propres[$forme] = $valeur;
            if ('' === $valeur) {
                $erreurs[$forme] = 'core.vocabulaire.erreurs.vide';
            } elseif (mb_strlen($valeur) > self::LONGUEUR_MAX || 1 !== preg_match('/^[\p{L}\p{M}\' ’-]+$/u', $valeur)) {
                $erreurs[$forme] = 'core.vocabulaire.erreurs.caracteres';
            }
        }

        return [$propres, $erreurs];
    }
}
