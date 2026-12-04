<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Courriel;

/**
 * Réglages d'envoi des courriels (ADR 0042) : serveur SMTP, ou fonction mail()
 * de l'hébergement. Le mot de passe n'est jamais dans cet objet tant qu'il est
 * affiché : seul le transport le reçoit, déchiffré au moment d'envoyer.
 */
final readonly class ReglagesEnvoi
{
    public const MODES = ['smtp', 'php'];

    public const SECURITES = ['tls', 'ssl', 'aucune'];

    /** Port SMTP proposé par défaut (demande d'Eric du 04/12/2026). */
    public const PORT_DEFAUT = 25;

    public function __construct(
        public bool $actif,
        public string $mode,
        public string $hote,
        public int $port,
        public string $securite,
        public string $identifiant,
        public string $expediteur,
        public string $expediteurNom,
    ) {
    }

    public static function inactif(): self
    {
        return new self(false, 'smtp', '', self::PORT_DEFAUT, 'tls', '', '', '');
    }

    /**
     * Valide une saisie du formulaire (ou de la configuration).
     *
     * @param array<string, mixed> $saisie
     *
     * @return array{0: ?self, 1: array<string, string>} réglages, erreurs (champ => clé de traduction)
     */
    public static function depuisSaisie(array $saisie): array
    {
        $texte = static fn (string $cle): string => \is_scalar($saisie[$cle] ?? null) ? trim((string) $saisie[$cle]) : '';
        $actif = \in_array($saisie['actif'] ?? null, [true, 1, '1', 'oui', 'true'], true);
        $mode = $texte('mode');
        $hote = $texte('hote');
        $portTexte = $texte('port');
        $securite = $texte('securite');
        $identifiant = $texte('identifiant');
        $expediteur = $texte('expediteur');
        $nom = trim(preg_replace('/[\r\n\t]+/u', ' ', $texte('expediteur_nom')) ?? '');
        $erreurs = [];

        if ('' === $mode) {
            $mode = 'smtp';
        }
        if (!\in_array($mode, self::MODES, true)) {
            $erreurs['mode'] = 'core.courriels.erreurs.mode';
            $mode = 'smtp';
        }
        if ('' === $securite) {
            $securite = 'tls';
        }
        if (!\in_array($securite, self::SECURITES, true)) {
            $erreurs['securite'] = 'core.courriels.erreurs.securite';
        }
        $port = 1 === preg_match('/^\d{1,5}$/', $portTexte) ? (int) $portTexte : 0;
        if ('' === $portTexte) {
            $port = self::PORT_DEFAUT;
        } elseif ($port < 1 || $port > 65535) {
            $erreurs['port'] = 'core.courriels.erreurs.port';
        }
        $hoteValide = 1 === preg_match('/^[A-Za-z0-9]([A-Za-z0-9.-]{0,251}[A-Za-z0-9])?$/', $hote);
        if (('' !== $hote || ('smtp' === $mode && $actif)) && !$hoteValide) {
            $erreurs['hote'] = 'core.courriels.erreurs.hote';
        }
        if (mb_strlen($identifiant) > 190 || 1 === preg_match('/[\r\n]/', $identifiant)) {
            $erreurs['identifiant'] = 'core.courriels.erreurs.identifiant';
        }
        if (($actif || '' !== $expediteur) && !Courriel::adresseValide($expediteur)) {
            $erreurs['expediteur'] = 'core.courriels.erreurs.expediteur';
        }
        if (mb_strlen($nom) > 100) {
            $erreurs['expediteur_nom'] = 'core.courriels.erreurs.expediteur_nom';
        }

        return [[] === $erreurs ? new self($actif, $mode, $hote, $port, $securite, $identifiant, $expediteur, $nom) : null, $erreurs];
    }

    /** @return array<string, string|bool|int> pour la table `parametres` (sans le mot de passe) */
    public function enTableau(): array
    {
        return ['actif' => $this->actif, 'mode' => $this->mode, 'hote' => $this->hote, 'port' => $this->port, 'securite' => $this->securite,
            'identifiant' => $this->identifiant, 'expediteur' => $this->expediteur, 'expediteur_nom' => $this->expediteurNom];
    }
}
