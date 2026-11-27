<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Paiement;

use PortailAsso\Core\Domain\Securite\Utilisateur;

/**
 * Encaisser depuis un autre module (vente d'un objet du Stock…) sans connaître
 * le module qui tient la caisse (modules/adherents/SPECIFICATION.md §3.5).
 * Le noyau fournit une implémentation vide ; le module Caisse la remplace.
 */
interface EncaissementsInterface
{
    /** Un module de caisse est-il actif ? */
    public function disponible(): bool;

    /**
     * Choix proposés dans un formulaire qui encaisse en même temps.
     *
     * @return array{moyens: list<array{valeur: string, libelle: string}>, caisses: list<array{valeur: string, libelle: string}>, moyen_defaut: string, caisse_defaut: string, moyens_avec_caisse: list<string>}
     */
    public function options(): array;

    /**
     * Vérifie le moyen et la caisse saisis (clés `moyen`, `caisse`, `cheque_numero`, `cheque_banque`).
     *
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs par champ (mêmes clés)
     */
    public function valider(array $saisie): array;

    /**
     * Enregistre l'encaissement ; à appeler dans la transaction de l'opération
     * qui le déclenche.
     *
     * @return string numéro de pièce (ENC-2026-0042)
     */
    public function encaisser(DemandeEncaissement $demande, Utilisateur $auteur): string;

    /**
     * Encaissement non annulé rattaché à une fiche d'un module.
     *
     * @return array{numero: string, montant_centimes: int, date: string, url: string}|null
     */
    public function pourEntite(string $entiteType, int $entiteId): ?array;

    /** Adresse du formulaire d'encaissement prérempli pour une fiche, ou null sans caisse. */
    public function adresseEncaisser(DemandeEncaissement $demande): ?string;
}
