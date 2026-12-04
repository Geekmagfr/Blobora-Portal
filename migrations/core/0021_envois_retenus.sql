-- core/0021 — Envois retenus hors production (phase 58, docs/specifications/environnements.md §6, ADR 0043).
-- Hors production, un courriel sans adresse de contrôle et un événement vers une application
-- tierce (Talk, Paheko) passent à l'état « retenu » au lieu de partir. Un envoi retenu n'est
-- jamais envoyé depuis cet environnement ; un administrateur peut l'abandonner (Maintenance).
-- Purgés après 30 jours comme les autres lignes terminées.

ALTER TABLE `courriels_sortants`
    MODIFY `statut` ENUM('attente','envoye','abandonne','retenu') NOT NULL DEFAULT 'attente';

ALTER TABLE `evenements_sortants`
    MODIFY `statut` ENUM('attente','envoye','abandonne','retenu') NOT NULL DEFAULT 'attente';
