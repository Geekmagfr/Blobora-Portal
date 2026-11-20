<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Tiers;

/**
 * Validation d'un tiers, sans accès aux données. Minimisation (§21) : seuls nom,
 * prénom, e-mail, téléphone, adresse, identifiant externe et notes sont saisis.
 * Une personne nouvellement enregistrée doit avoir été informée de l'usage de
 * ses données (case obligatoire, décision du 20/11/2026) ; une organisation non.
 */
final class ReglesTiers
{
    /**
     * @param array<string, mixed> $saisie
     * @param bool $dejaInformee la date d'information est déjà enregistrée (modification)
     *
     * @return array{0: ?SaisieTiers, 1: array<string, string>}
     */
    public static function valider(array $saisie, bool $dejaInformee = false): array
    {
        $erreurs = [];
        $type = TypeTiers::tryFrom(\is_string($saisie['type'] ?? null) ? $saisie['type'] : '');
        if (null === $type) {
            $erreurs['type'] = 'core.tiers.erreurs.type';
        }
        $nom = self::ligne($saisie['nom'] ?? null);
        if ('' === $nom || mb_strlen($nom) > 150) {
            $erreurs['nom'] = 'core.tiers.erreurs.nom';
        }
        $prenom = TypeTiers::Personne === $type ? self::ligne($saisie['prenom'] ?? null) : '';
        if (mb_strlen($prenom) > 100) {
            $erreurs['prenom'] = 'core.tiers.erreurs.trop_long';
        }
        $email = mb_strtolower(self::ligne($saisie['email'] ?? null));
        if ('' !== $email && (mb_strlen($email) > 255 || false === filter_var($email, \FILTER_VALIDATE_EMAIL))) {
            $erreurs['email'] = 'core.tiers.erreurs.email';
        }
        $telephone = self::ligne($saisie['telephone'] ?? null);
        if ('' !== $telephone && 1 !== preg_match('/^\+?[0-9 .\-()]{6,30}$/', $telephone)) {
            $erreurs['telephone'] = 'core.tiers.erreurs.telephone';
        }
        $adresse = self::texte($saisie['adresse'] ?? null);
        if (mb_strlen($adresse) > 500) {
            $erreurs['adresse'] = 'core.tiers.erreurs.trop_long';
        }
        $externe = self::ligne($saisie['identifiant_externe'] ?? null);
        if (mb_strlen($externe) > 100) {
            $erreurs['identifiant_externe'] = 'core.tiers.erreurs.trop_long';
        }
        $notes = self::texte($saisie['notes'] ?? null);
        if (mb_strlen($notes) > 5000) {
            $erreurs['notes'] = 'core.tiers.erreurs.trop_long';
        }
        $qualites = [];
        foreach (\is_array($saisie['qualites'] ?? null) ? $saisie['qualites'] : [] as $qualite) {
            if (\is_string($qualite) && 1 === preg_match('/^[1-9]\d{0,18}$/', $qualite)) {
                $qualites[] = (int) $qualite;
            }
        }
        $informee = \in_array($saisie['informee'] ?? null, ['1', 'on'], true);
        if (TypeTiers::Personne === $type && !$informee && !$dejaInformee) {
            $erreurs['informee'] = 'core.tiers.erreurs.informee';
        }

        if ([] !== $erreurs || null === $type) {
            return [null, $erreurs];
        }

        return [new SaisieTiers(
            $type,
            $nom,
            '' === $prenom ? null : $prenom,
            '' === $email ? null : $email,
            '' === $telephone ? null : $telephone,
            '' === $adresse ? null : $adresse,
            '' === $externe ? null : $externe,
            '' === $notes ? null : $notes,
            array_values(array_unique($qualites)),
            $informee,
        ), []];
    }

    private static function ligne(mixed $saisie): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', \is_string($saisie) ? $saisie : ''));
    }

    private static function texte(mixed $saisie): string
    {
        return \is_string($saisie) ? trim(str_replace("\r\n", "\n", $saisie)) : '';
    }
}
