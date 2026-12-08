<?php

declare(strict_types=1);

namespace Blobora\Modules\Catalogue_blobora\Infrastructure;

use Blobora\Modules\Catalogue_blobora\Service\EchecPublication;

/**
 * Dépôt SFTP par le client OpenSSH du poste (`sftp`), sans dépendance PHP (catalogue-blobora.md §4.4).
 *
 * - **Hôte vérifié** : seule la clé publique enregistrée dans les Paramètres est acceptée
 *   (`StrictHostKeyChecking=yes`, fichier d'hôtes connus propre à l'opération) ; une autre clé arrête tout.
 * - **Clé SSH protégée** : déverrouillée dans un agent SSH éphémère (`ssh-add`, phrase transmise par
 *   `SSH_ASKPASS`, jamais sur une ligne de commande), arrêté à la fin.
 * - **Renommage** : chaque fichier est envoyé sous un nom temporaire puis renommé (renommage atomique
 *   `posix-rename` d'OpenSSH quand le serveur le permet).
 * Les fichiers de travail (clé, hôtes, script) sont en droits 600/700 et supprimés à la fin.
 */
final class TransportSftp implements TransportSftpInterface
{
    public function __construct(private readonly CoffreCles $coffre)
    {
    }

    public function deposer(array $fichiers, array $acces, string $cleSsh, ?string $phrase): void
    {
        self::verifierAcces($acces);
        $commandes = 'cd "'.$acces['dossier']."\"\n";
        foreach ($fichiers as $nom => $local) {
            if (1 !== preg_match('/^[A-Za-z0-9._-]+$/', $nom) || 1 !== preg_match('/^[^"\r\n]+$/', $local)) {
                throw new EchecPublication('catalogue_blobora.erreurs.sftp_reglages');
            }
            $provisoire = $nom.'.envoi-'.bin2hex(random_bytes(4));
            $commandes .= 'put "'.$local.'" "'.$provisoire."\"\n".'rename "'.$provisoire.'" "'.$nom."\"\n";
        }
        $this->lot($commandes, $acces, $cleSsh, $phrase);
    }

    public function tester(array $acces, string $cleSsh, ?string $phrase): array
    {
        self::verifierAcces($acces);
        $sortie = $this->lot('cd "'.$acces['dossier']."\"\nls -1\n", $acces, $cleSsh, $phrase);
        $noms = [];
        foreach (preg_split('/\R/', $sortie) ?: [] as $ligne) {
            $ligne = trim($ligne);
            if ('' !== $ligne && !str_starts_with($ligne, 'sftp>') && 1 === preg_match('/^[A-Za-z0-9._-]+$/', $ligne)) {
                $noms[] = $ligne;
            }
        }

        return $noms;
    }

    /** @param array{hote: string, port: int, utilisateur: string, dossier: string, cle_hote: string} $acces */
    private static function verifierAcces(array $acces): void
    {
        if (1 !== preg_match('/^[A-Za-z0-9._\/-]+$/', $acces['dossier']) || 1 !== preg_match('/^[A-Za-z0-9.-]+$/', $acces['hote'])
            || 1 !== preg_match('/^[A-Za-z0-9._-]+$/', $acces['utilisateur']) || '' === $acces['cle_hote']) {
            throw new EchecPublication('catalogue_blobora.erreurs.sftp_reglages');
        }
    }

    /**
     * Exécute un lot de commandes sftp, avec la seule clé d'hôte acceptée et la clé SSH donnée.
     *
     * @param array{hote: string, port: int, utilisateur: string, dossier: string, cle_hote: string} $acces
     *
     * @return string sortie de sftp
     *
     * @throws EchecPublication
     */
    private function lot(string $commandes, array $acces, string $cleSsh, ?string $phrase): string
    {
        $hote = 22 === $acces['port'] ? $acces['hote'] : '['.$acces['hote'].']:'.$acces['port'];
        $temporaires = [
            'cle' => $this->coffre->fichierTemporaire($cleSsh),
            'hotes' => $this->coffre->fichierTemporaire($hote.' '.$acces['cle_hote']."\n"),
            'lot' => $this->coffre->fichierTemporaire($commandes),
        ];
        $agent = null;
        try {
            $env = ['PATH' => (string) (getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin'), 'HOME' => sys_get_temp_dir()];
            if (null !== $phrase && '' !== $phrase) {
                [$agent, $env] = $this->agent($temporaires, $env, $phrase);
            }
            $commande = ['sftp', '-b', $temporaires['lot'], '-P', (string) $acces['port'],
                '-o', 'StrictHostKeyChecking=yes', '-o', 'UserKnownHostsFile='.$temporaires['hotes'], '-o', 'GlobalKnownHostsFile=/dev/null',
                '-o', 'PasswordAuthentication=no', '-o', 'KbdInteractiveAuthentication=no', '-o', 'ConnectTimeout=15', '-o', 'IdentitiesOnly=yes',
                '-i', $temporaires['cle'], $acces['utilisateur'].'@'.$acces['hote']];
            [$code, $sortie] = self::executer($commande, $env);
            if (0 !== $code) {
                throw new EchecPublication(str_contains($sortie, 'REMOTE HOST IDENTIFICATION') || str_contains($sortie, 'Host key verification failed')
                    ? 'catalogue_blobora.erreurs.sftp_hote' : 'catalogue_blobora.erreurs.sftp', ['detail' => self::resume($sortie)]);
            }

            return $sortie;
        } finally {
            if (null !== $agent) {
                self::executer(['ssh-agent', '-k'], $agent);
            }
            foreach ($temporaires as $fichier) {
                @unlink($fichier);
            }
        }
    }

    /**
     * Démarre un agent SSH et y déverrouille la clé (phrase lue par SSH_ASKPASS dans l'environnement).
     *
     * @param array<string, string> $temporaires
     * @param array<string, string> $env
     *
     * @return array{0: array<string, string>, 1: array<string, string>} environnement de l'agent, environnement de sftp
     *
     * @throws EchecPublication
     */
    private function agent(array &$temporaires, array $env, string $phrase): array
    {
        [$code, $sortie] = self::executer(['ssh-agent', '-s'], $env);
        if (0 !== $code || 1 !== preg_match('/SSH_AUTH_SOCK=([^;]+);/', $sortie, $socket) || 1 !== preg_match('/SSH_AGENT_PID=(\d+);/', $sortie, $pid)) {
            throw new EchecPublication('catalogue_blobora.erreurs.sftp_agent');
        }
        $agent = $env + ['SSH_AUTH_SOCK' => $socket[1], 'SSH_AGENT_PID' => $pid[1]];
        $temporaires['demande'] = $this->coffre->fichierTemporaire("#!/bin/sh\nprintf '%s\\n' \"\$BLOBORA_PHRASE_SSH\"\n");
        chmod($temporaires['demande'], 0o700);
        [$code, $sortie] = self::executer(['ssh-add', $temporaires['cle']], $agent + [
            'SSH_ASKPASS' => $temporaires['demande'], 'SSH_ASKPASS_REQUIRE' => 'force', 'DISPLAY' => ':0', 'BLOBORA_PHRASE_SSH' => $phrase,
        ]);
        if (0 !== $code) {
            self::executer(['ssh-agent', '-k'], $agent);
            throw new EchecPublication('catalogue_blobora.erreurs.sftp_phrase');
        }

        return [$agent, $agent];
    }

    /**
     * @param list<string> $commande
     * @param array<string, string> $env
     *
     * @return array{0: int, 1: string} code de sortie, sorties réunies
     */
    private static function executer(array $commande, array $env): array
    {
        $processus = proc_open($commande, [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tubes, null, $env);
        if (!\is_resource($processus)) {
            return [127, 'commande '.$commande[0].' introuvable'];
        }
        $sortie = (string) stream_get_contents($tubes[1]).(string) stream_get_contents($tubes[2]);
        fclose($tubes[1]);
        fclose($tubes[2]);

        return [proc_close($processus), $sortie];
    }

    /** Dernières lignes utiles de la sortie de sftp, pour l'écran (jamais de secret : sftp n'en affiche pas). */
    private static function resume(string $sortie): string
    {
        $lignes = array_values(array_filter(array_map('trim', preg_split('/\R/', $sortie) ?: []), static fn (string $l): bool => '' !== $l && !str_starts_with($l, 'sftp>')));

        return mb_substr(implode(' ; ', \array_slice($lignes, -3)), 0, 300);
    }
}
