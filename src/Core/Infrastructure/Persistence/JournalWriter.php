<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Persistence;

use PortailAsso\Core\Domain\Securite\Utilisateur;

/**
 * Seul point d'écriture du journal (CLAUDE.md §3). Ajout seul : cette classe
 * n'émet que des INSERT. Elle exige une transaction ouverte : l'événement est
 * ainsi enregistré si et seulement si l'opération qu'il décrit l'est aussi.
 *
 * Données personnelles : pour les champs déclarés personnels, le journal note
 * le changement sans conserver les valeurs (un compte anonymisé ne doit pas
 * survivre dans l'historique).
 */
final class JournalWriter
{
    public const VALEUR_MASQUEE = null;

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /**
     * @param array{
     *     entite_id?: ?int, entite_code?: ?string, champ?: ?string,
     *     ancienne?: mixed, nouvelle?: mixed, commentaire?: ?string, contexte?: array<string, mixed>
     * } $details
     */
    public function ecrire(?Utilisateur $auteur, string $entiteType, string $typeEvenement, array $details = []): void
    {
        $pdo = $this->connexion->pdo();
        if (!$pdo->inTransaction()) {
            throw new \LogicException('JournalWriter::ecrire() doit être appelé dans une transaction, avec l\'opération qu\'il décrit.');
        }
        $pdo->prepare(
            'INSERT INTO journal (le, utilisateur_id, entite_type, entite_id, entite_code, type_evenement, champ, ancienne_valeur, nouvelle_valeur, commentaire, contexte, is_demo) '
            .'VALUES (UTC_TIMESTAMP(3), :utilisateur, :type, :id, :code, :evenement, :champ, :ancienne, :nouvelle, :commentaire, :contexte, :demo)',
        )->execute([
            'utilisateur' => $auteur?->id,
            // Ligne écrite par un compte de démonstration : marquée dès l'insertion (le journal n'est jamais modifié).
            'demo' => true === $auteur?->estDemo ? 1 : 0,
            'type' => $entiteType,
            'id' => $details['entite_id'] ?? null,
            'code' => isset($details['entite_code']) ? mb_substr($details['entite_code'], 0, 100) : null,
            'evenement' => $typeEvenement,
            'champ' => $details['champ'] ?? null,
            'ancienne' => self::texte($details['ancienne'] ?? null),
            'nouvelle' => self::texte($details['nouvelle'] ?? null),
            'commentaire' => $details['commentaire'] ?? null,
            'contexte' => isset($details['contexte']) && [] !== $details['contexte'] ? json_encode($details['contexte'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
        ]);
    }

    /**
     * Une ligne par champ modifié. Les champs de $personnels sont journalisés sans leurs valeurs.
     *
     * @param array<string, array{0: mixed, 1: mixed}> $changements champ => [ancienne, nouvelle]
     * @param list<string> $personnels
     */
    public function ecrireModifications(?Utilisateur $auteur, string $entiteType, int $entiteId, ?string $entiteCode, array $changements, array $personnels = []): void
    {
        foreach ($changements as $champ => [$ancienne, $nouvelle]) {
            if ($ancienne === $nouvelle) {
                continue;
            }
            $personnel = \in_array($champ, $personnels, true);
            $this->ecrire($auteur, $entiteType, 'modification', [
                'entite_id' => $entiteId,
                'entite_code' => $entiteCode,
                'champ' => $champ,
                'ancienne' => $personnel ? self::VALEUR_MASQUEE : $ancienne,
                'nouvelle' => $personnel ? self::VALEUR_MASQUEE : $nouvelle,
                'contexte' => $personnel ? ['donnee_personnelle' => true] : [],
            ]);
        }
    }

    private static function texte(mixed $valeur): ?string
    {
        return match (true) {
            null === $valeur => null,
            \is_bool($valeur) => $valeur ? 'oui' : 'non',
            \is_scalar($valeur) => (string) $valeur,
            $valeur instanceof \BackedEnum => (string) $valeur->value,
            default => json_encode($valeur, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        };
    }
}
