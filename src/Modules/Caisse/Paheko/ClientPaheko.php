<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Paheko;

use PortailAsso\Core\Infrastructure\Http\ClientHttpInterface;
use PortailAsso\Modules\Caisse\Domain\Ecriture;
use PortailAsso\Modules\Caisse\Domain\Montant;

/**
 * API de Paheko (https://paheko.cloud/api), authentification HTTP basique :
 * exercices (`accounting/years`), écritures simplifiées (`accounting/transaction`),
 * lecture SQL (`sql`) pour retrouver une référence et vérifier les comptes.
 * Sens vérifié contre Paheko 1.3.19 : recette = débit du compte de trésorerie
 * (530, 5112, 512), crédit du compte de produit (756, 754…).
 */
final class ClientPaheko implements ComptabiliteExterneInterface
{
    /** Références et comptes : seuls ces caractères entrent dans une requête SQL. */
    private const REFERENCE = '/^(ENC|REM)-\d{4}-\d{4,9}(-ESP|-CHQ)?(-ANNUL)?$/';
    private const COMPTE = '/^[0-9][0-9A-Z]{0,19}$/';

    public function __construct(
        private readonly ClientHttpInterface $http,
        private readonly string $adresse,
        private readonly string $identifiant,
        private readonly string $secret,
    ) {
    }

    public function envoyer(Ecriture $ecriture, string $notes): array
    {
        if (1 !== preg_match(self::REFERENCE, $ecriture->piece)) {
            return self::erreur('référence invalide');
        }
        foreach ([$ecriture->debit, $ecriture->credit] as $compte) {
            if (1 !== preg_match(self::COMPTE, $compte)) {
                return self::erreur(sprintf('compte manquant (%s) : réglez la correspondance des comptes', $compte));
            }
        }
        [$annee, $erreur] = $this->exercice($ecriture->date);
        if (null === $annee) {
            return self::erreur($erreur ?? 'exercice introuvable');
        }
        // Jamais de doublon : la référence est cherchée avant toute création.
        [$existante, $erreur] = $this->trouver($ecriture->piece, $annee);
        if (null !== $erreur) {
            return self::erreur($erreur);
        }
        if (null !== $existante) {
            return ['ok' => true, 'id' => $existante, 'erreur' => null];
        }
        $champs = [
            'id_year' => (string) $annee,
            'type' => $ecriture->type,
            'date' => $ecriture->date->format('Y-m-d'),
            'label' => mb_substr($ecriture->libelle, 0, 200),
            'amount' => str_replace('.', ',', Montant::decimal($ecriture->montantCentimes)),
            'debit' => $ecriture->debit,
            'credit' => $ecriture->credit,
            'reference' => $ecriture->piece,
            'notes' => $notes,
        ];
        if (null !== $ecriture->referencePaiement && '' !== $ecriture->referencePaiement) {
            $champs['payment_reference'] = mb_substr($ecriture->referencePaiement, 0, 100);
        }
        $reponse = $this->appeler('POST', 'accounting/transaction', $champs);
        if (200 === $reponse['statut'] && \is_int($reponse['json']['id'] ?? null)) {
            return ['ok' => true, 'id' => $reponse['json']['id'], 'erreur' => null];
        }

        return self::erreur($this->message($reponse));
    }

    public function verifier(array $comptes): array
    {
        $messages = [];
        $reponse = $this->appeler('GET', 'accounting/years');
        if (0 === $reponse['statut']) {
            return ['ok' => false, 'messages' => [['cle' => 'caisse.paheko.verification.injoignable', 'parametres' => ['adresse' => $this->adresse]]]];
        }
        if (401 === $reponse['statut'] || 403 === $reponse['statut']) {
            return ['ok' => false, 'messages' => [['cle' => 'caisse.paheko.verification.identifiant', 'parametres' => []]]];
        }
        if (200 !== $reponse['statut'] || !\is_array($reponse['json'])) {
            return ['ok' => false, 'messages' => [['cle' => 'caisse.paheko.verification.reponse', 'parametres' => ['statut' => (string) $reponse['statut']]]]];
        }
        $ouverts = array_values(array_filter($reponse['json'], static fn (mixed $a): bool => \is_array($a) && 0 === ($a['status'] ?? null)));
        if ([] === $ouverts) {
            return ['ok' => false, 'messages' => [['cle' => 'caisse.paheko.verification.exercice', 'parametres' => []]]];
        }
        $messages[] = ['cle' => 'caisse.paheko.verification.ok', 'parametres' => ['exercices' => implode(', ', array_map(static fn (array $a): string => (string) ($a['label'] ?? ''), $ouverts))]];
        $comptes = array_values(array_unique(array_filter($comptes, static fn (string $c): bool => 1 === preg_match(self::COMPTE, $c))));
        $plans = array_values(array_unique(array_map(static fn (array $a): int => (int) ($a['id_chart'] ?? 0), $ouverts)));
        $ok = true;
        if ([] !== $comptes) {
            $sql = 'SELECT DISTINCT code FROM acc_accounts WHERE id_chart IN ('.implode(',', $plans).") AND code IN ('".implode("','", $comptes)."')";
            $trouves = $this->sql($sql);
            if (null === $trouves) {
                return ['ok' => false, 'messages' => [...$messages, ['cle' => 'caisse.paheko.verification.sql', 'parametres' => []]]];
            }
            $manquants = array_values(array_diff($comptes, array_map(static fn (array $l): string => (string) ($l['code'] ?? ''), $trouves)));
            if ([] !== $manquants) {
                $ok = false;
                $messages[] = ['cle' => 'caisse.paheko.verification.comptes_manquants', 'parametres' => ['comptes' => implode(', ', $manquants)]];
            } else {
                $messages[] = ['cle' => 'caisse.paheko.verification.comptes_ok', 'parametres' => ['nombre' => (string) \count($comptes)]];
            }
        }

        return ['ok' => $ok, 'messages' => $messages];
    }

    /** @return array{0: ?int, 1: ?string} exercice ouvert qui contient la date */
    private function exercice(\DateTimeImmutable $date): array
    {
        $reponse = $this->appeler('GET', 'accounting/years');
        if (200 !== $reponse['statut'] || !\is_array($reponse['json'])) {
            return [null, $this->message($reponse)];
        }
        $jour = $date->format('Y-m-d');
        foreach ($reponse['json'] as $annee) {
            if (\is_array($annee) && 0 === ($annee['status'] ?? null) && ($annee['start_date'] ?? '') <= $jour && ($annee['end_date'] ?? '') >= $jour && \is_int($annee['id'] ?? null)) {
                return [$annee['id'], null];
            }
        }

        return [null, sprintf('aucun exercice ouvert dans Paheko au %s : ouvrez l\'exercice %s', $date->format('d/m/Y'), $date->format('Y'))];
    }

    /** @return array{0: ?int, 1: ?string} id de l'écriture qui porte déjà cette référence */
    private function trouver(string $reference, int $annee): array
    {
        $lignes = $this->sql(sprintf("SELECT id FROM acc_transactions WHERE reference = '%s' AND id_year = %d LIMIT 1", $reference, $annee));
        if (null === $lignes) {
            return [null, 'lecture impossible dans Paheko (droit de lecture de l\'identifiant d\'API ?)'];
        }

        return [isset($lignes[0]['id']) ? (int) $lignes[0]['id'] : null, null];
    }

    /** @return list<array<string, mixed>>|null */
    private function sql(string $requete): ?array
    {
        $reponse = $this->appeler('POST', 'sql', ['sql' => $requete]);
        if (200 !== $reponse['statut'] || !\is_array($reponse['json']) || !\is_array($reponse['json']['results'] ?? null)) {
            return null;
        }

        return array_values(array_filter($reponse['json']['results'], 'is_array'));
    }

    /**
     * @param array<string, string> $champs
     *
     * @return array{statut: int, json: mixed}
     */
    private function appeler(string $methode, string $chemin, array $champs = []): array
    {
        $reponse = $this->http->requete($methode, rtrim($this->adresse, '/').'/api/'.$chemin, $champs,
            ['Authorization' => 'Basic '.base64_encode($this->identifiant.':'.$this->secret)]);

        return ['statut' => $reponse['statut'], 'json' => json_decode($reponse['corps'], true)];
    }

    /** @param array{statut: int, json: mixed} $reponse */
    private function message(array $reponse): string
    {
        if (0 === $reponse['statut']) {
            return 'Paheko injoignable';
        }
        if (\is_array($reponse['json']) && \is_string($reponse['json']['error'] ?? null)) {
            return mb_substr($reponse['json']['error'], 0, 200);
        }

        return 'réponse inattendue de Paheko (HTTP '.$reponse['statut'].')';
    }

    /** @return array{ok: bool, id: ?int, erreur: ?string} */
    private static function erreur(string $message): array
    {
        return ['ok' => false, 'id' => null, 'erreur' => $message];
    }
}
