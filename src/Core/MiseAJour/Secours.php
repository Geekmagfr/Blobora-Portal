<?php

declare(strict_types=1);

namespace Blobora\Core\MiseAJour;

/**
 * Secours d'une mise à jour (docs/specifications/mises-a-jour.md §8, ADR 0040).
 *
 * CE FICHIER NE DÉPEND DE RIEN : ni Composer, ni Twig, ni conteneur, ni autre classe du portail.
 * Avant de remplacer le code, la mise à jour le copie depuis la version en place (connue pour
 * fonctionner) dans var/mises-a-jour/<opération>/secours.php. Pendant l'opération, la garde placée
 * en tête de public/index.php lui passe la main pour /mise-a-jour/secours : il peut ainsi remettre
 * la base et le code d'avant même si le nouveau code ne démarre plus.
 *
 * Le portail s'en sert aussi directement (mêmes fonctions de fichiers et de restauration) : une
 * seule implémentation du retour arrière.
 *
 * Contrat stable entre versions (à ne jamais casser) : format de etat.json (« format » = 1),
 * emplacement var/mises-a-jour/en-cours.json, chemin /mise-a-jour/secours, cookie « blobora_maj ».
 */
final class Secours
{
    public const FORMAT = 1;
    public const COOKIE_OPERATION = 'blobora_maj';
    public const COOKIE_SECOURS = 'blobora_secours';
    public const CHEMIN = '/mise-a-jour/secours';

    /** Temps de travail par requête, sous les 30 s des hébergements mutualisés. */
    public const BUDGET_SECONDES = 15.0;

    /** Libellés des étapes (la page de secours ne charge pas les traductions du portail). */
    private const ETAPES = [
        'preparer' => 'télécharger et vérifier l\'archive', 'maintenance' => 'mettre le portail en maintenance', 'sauvegarder' => 'sauvegarder la base',
        'remplacer' => 'remplacer le code', 'migrer' => 'mettre à jour la base', 'verifier' => 'vérifier le nouveau portail', 'terminer' => 'terminer',
        'restaurer' => 'remettre la base d\'avant la mise à jour', 'reinserer' => 'réinsérer le journal',
    ];

    /** Première ligne d'une sauvegarde : les tables présentes au moment de la sauvegarde. */
    public const ENTETE_TABLES = '-- tables: ';

    // ------------------------------------------------------------------ Fichiers

    /** @return array<string, mixed>|null */
    public static function lireJson(string $fichier): ?array
    {
        if (!is_file($fichier)) {
            return null;
        }
        $donnees = json_decode((string) file_get_contents($fichier), true);

        return \is_array($donnees) ? $donnees : null;
    }

    /**
     * Écriture atomique (fichier temporaire puis renommage), lisible par le seul compte du serveur web.
     *
     * @param array<string, mixed> $donnees
     */
    public static function ecrireJson(string $fichier, array $donnees): void
    {
        $dossier = \dirname($fichier);
        if (!is_dir($dossier) && !mkdir($dossier, 0o750, true) && !is_dir($dossier)) {
            throw new \RuntimeException('Impossible de créer '.$dossier);
        }
        $temporaire = $fichier.'.'.bin2hex(random_bytes(4)).'.tmp';
        if (false === file_put_contents($temporaire, json_encode($donnees, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR)."\n")) {
            throw new \RuntimeException('Impossible d\'écrire '.$temporaire);
        }
        @chmod($temporaire, 0o600);
        if (!rename($temporaire, $fichier)) {
            @unlink($temporaire);
            throw new \RuntimeException('Impossible d\'écrire '.$fichier);
        }
    }

    /** Supprime un fichier ou un dossier entier, sans jamais suivre un lien symbolique. */
    public static function supprimer(string $chemin): void
    {
        if (is_link($chemin) || is_file($chemin)) {
            @unlink($chemin);

            return;
        }
        if (!is_dir($chemin)) {
            return;
        }
        foreach (scandir($chemin) ?: [] as $nom) {
            if ('.' !== $nom && '..' !== $nom) {
                self::supprimer($chemin.'/'.$nom);
            }
        }
        @rmdir($chemin);
    }

    /** Déplace un fichier ou un dossier : renommage (instantané), sinon copie puis suppression (autre disque). */
    public static function deplacer(string $de, string $vers): void
    {
        $parent = \dirname($vers);
        if (!is_dir($parent) && !mkdir($parent, 0o755, true) && !is_dir($parent)) {
            throw new \RuntimeException('Impossible de créer '.$parent);
        }
        if (file_exists($vers) || is_link($vers)) {
            throw new \RuntimeException('Destination déjà présente : '.$vers);
        }
        if (@rename($de, $vers)) {
            return;
        }
        self::copier($de, $vers);
        self::supprimer($de);
    }

    public static function copier(string $de, string $vers): void
    {
        if (is_link($de)) {
            throw new \RuntimeException('Lien symbolique refusé : '.$de);
        }
        if (is_file($de)) {
            if (!copy($de, $vers)) {
                throw new \RuntimeException('Copie impossible : '.$de);
            }
            @chmod($vers, fileperms($de) & 0o777);

            return;
        }
        if (!is_dir($vers) && !mkdir($vers, 0o755, true) && !is_dir($vers)) {
            throw new \RuntimeException('Impossible de créer '.$vers);
        }
        foreach (scandir($de) ?: [] as $nom) {
            if ('.' !== $nom && '..' !== $nom) {
                self::copier($de.'/'.$nom, $vers.'/'.$nom);
            }
        }
    }

    // ------------------------------------------------------------------ Code

    /**
     * Remet le code d'avant : chaque entrée installée par la mise à jour repart dans le dossier
     * « rejete », chaque entrée mise de côté revient à sa place. Sûr si on le relance (reprise).
     *
     * @param list<array{chemin: string, remplace: bool, installe: bool}> $entrees chemins relatifs à la racine
     */
    public static function restaurerCode(string $racine, string $dossierOperation, array $entrees): void
    {
        $code = self::dossierSauvegarde($racine, $dossierOperation).'/code';
        foreach (array_reverse($entrees) as $entree) {
            $chemin = $entree['chemin'];
            if (1 !== preg_match('#^[A-Za-z0-9_.-]+(?:/[A-Za-z0-9_.-]+){0,2}$#', $chemin) || str_contains($chemin, '..')) {
                continue;
            }
            $actuel = $racine.'/'.$chemin;
            $ancien = $code.'/'.$chemin;
            if ($entree['installe'] && (file_exists($actuel) || is_link($actuel)) && (file_exists($ancien) || !$entree['remplace'])) {
                $rejete = $dossierOperation.'/rejete/'.$chemin;
                self::supprimer($rejete);
                self::deplacer($actuel, $rejete);
            }
            if ($entree['remplace'] && file_exists($ancien) && !file_exists($actuel)) {
                self::deplacer($ancien, $actuel);
            }
        }
        if (\function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    /** var/sauvegardes/<opération> : à côté de var/mises-a-jour/<opération>. */
    public static function dossierSauvegarde(string $racine, string $dossierOperation): string
    {
        return $racine.'/var/sauvegardes/'.basename($dossierOperation);
    }

    // ------------------------------------------------------------------ Base de données

    /**
     * Rejoue une tranche de la sauvegarde (une instruction SQL par ligne, voir SauvegardeBase).
     *
     * @return int|null position où reprendre, ou null quand la restauration est terminée
     */
    public static function restaurerTranche(\PDO $pdo, string $fichier, int $position, float $budget = self::BUDGET_SECONDES): ?int
    {
        $flux = gzopen($fichier, 'rb');
        if (false === $flux) {
            throw new \RuntimeException('Sauvegarde illisible : '.$fichier);
        }
        try {
            if ($position > 0 && 0 !== gzseek($flux, $position)) {
                throw new \RuntimeException('Reprise impossible dans la sauvegarde.');
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            $debut = microtime(true);
            if (0 === $position) {
                // Tables créées après la sauvegarde (nouvelles migrations) : supprimées d'abord.
                $entete = gzgets($flux);
                if (\is_string($entete) && str_starts_with($entete, self::ENTETE_TABLES)) {
                    $gardees = array_filter(explode(',', trim(substr($entete, \strlen(self::ENTETE_TABLES)))));
                    foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(\PDO::FETCH_NUM) as $ligne) {
                        $table = (string) $ligne[0];
                        if (!\in_array($table, $gardees, true) && 1 === preg_match('/^[A-Za-z0-9_]+$/', $table)) {
                            $pdo->exec('DROP TABLE `'.$table.'`');
                        }
                    }
                }
            }
            while (!gzeof($flux)) {
                $ligne = gzgets($flux);
                if (false === $ligne) {
                    break;
                }
                $instruction = rtrim($ligne, "\r\n");
                if ('' !== $instruction && !str_starts_with($instruction, '-- ')) {
                    $pdo->exec(rtrim($instruction, ';'));
                }
                if (microtime(true) - $debut > $budget) {
                    return (int) gztell($flux);
                }
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

            return null;
        } finally {
            gzclose($flux);
        }
    }

    /** Connexion à la base, lue dans var/config.php et les variables PORTAIL_DB_* (comme le portail). */
    public static function connexion(string $racine): \PDO
    {
        $config = is_file($racine.'/var/config.php') ? require $racine.'/var/config.php' : [];
        $db = \is_array($config) && \is_array($config['db'] ?? null) ? $config['db'] : [];
        $dsn = getenv('PORTAIL_DB_DSN') ?: (string) ($db['dsn'] ?? '');
        $utilisateur = getenv('PORTAIL_DB_UTILISATEUR') ?: (string) ($db['utilisateur'] ?? '');
        $motDePasse = getenv('PORTAIL_DB_MOT_DE_PASSE');
        $motDePasse = false !== $motDePasse ? $motDePasse : (string) ($db['mot_de_passe'] ?? '');

        return new \PDO($dsn, $utilisateur, $motDePasse, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_EMULATE_PREPARES => false]);
    }

    // ------------------------------------------------------------------ Fin d'opération

    /** Sort de maintenance et libère l'opération : le portail redevient accessible. */
    public static function liberer(string $racine): void
    {
        foreach (['/var/maintenance.json', '/var/mises-a-jour/en-cours.json', '/var/mises-a-jour/verrou'] as $fichier) {
            @unlink($racine.$fichier);
        }
    }

    /**
     * Avance d'une tranche le retour à l'état d'avant (statut « retour ») : base d'abord, code
     * ensuite (la garde de public/index.php reste ainsi en place jusqu'au bout).
     *
     * @param array<string, mixed> $etat
     *
     * @return array<string, mixed> état mis à jour (statut final quand c'est fini)
     */
    public static function avancerRetour(string $racine, string $dossierOperation, array $etat, ?\PDO $pdo = null): array
    {
        if ('retour' !== ($etat['statut'] ?? null)) {
            return $etat;
        }
        $sauvegarde = self::dossierSauvegarde($racine, $dossierOperation).'/base.sql.gz';
        if (true === ($etat['base_modifiee'] ?? false) && is_file($sauvegarde)) {
            $position = (int) ($etat['restauration'] ?? 0);
            $suite = self::restaurerTranche($pdo ?? self::connexion($racine), $sauvegarde, $position);
            if (null !== $suite) {
                $etat['restauration'] = $suite;
                self::ecrireJson($dossierOperation.'/etat.json', $etat);

                return $etat;
            }
            $etat['base_modifiee'] = false;
            $etat['restauration'] = null;
        }
        /** @var list<array{chemin: string, remplace: bool, installe: bool}> $entrees */
        $entrees = \is_array($etat['entrees'] ?? null) ? $etat['entrees'] : [];
        self::restaurerCode($racine, $dossierOperation, $entrees);
        $etat['entrees'] = [];
        $etat['statut'] = \is_string($etat['statut_final'] ?? null) ? $etat['statut_final'] : 'annulee';
        $etat['termine_le'] = gmdate('Y-m-d\TH:i:s\Z');
        self::ecrireJson($dossierOperation.'/etat.json', $etat);
        self::liberer($racine);
        @file_put_contents($racine.'/var/logs/mises-a-jour.log', sprintf("%s %s %s : retour à l'état d'avant (%s)%s\n",
            gmdate('Y-m-d\TH:i:s\Z'), (string) ($etat['uuid'] ?? '?'), (string) $etat['statut'], self::plan($etat),
            \is_string($etat['erreur'] ?? null) ? ' ('.$etat['erreur'].')' : ''), \FILE_APPEND);

        return $etat;
    }

    // ------------------------------------------------------------------ Page de secours

    /** Appelé par la garde de public/index.php pour /mise-a-jour/secours. */
    public static function executer(string $racine): void
    {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'");
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');

        $enCours = self::lireJson($racine.'/var/mises-a-jour/en-cours.json');
        $uuid = \is_string($enCours['uuid'] ?? null) ? $enCours['uuid'] : '';
        $dossier = $racine.'/var/mises-a-jour/'.$uuid;
        $etat = 1 === preg_match('/^[0-9a-f-]{36}$/', $uuid) ? self::lireJson($dossier.'/etat.json') : null;
        if (null === $etat || self::FORMAT !== ($etat['format'] ?? null)) {
            self::page('Aucune mise à jour en cours', '<p>Il n\'y a rien à faire ici. <a href="/">Retour au portail</a>.</p>');

            return;
        }

        try {
            if (!self::autorise($etat)) {
                $etat = self::connecter($racine, $dossier, $etat);
                if (!self::autorise($etat)) {
                    self::formulaireConnexion($etat, isset($_POST['identifiant']));

                    return;
                }
            }
            if ('POST' === ($_SERVER['REQUEST_METHOD'] ?? 'GET') && 'annuler' === ($_POST['action'] ?? null)
                && hash_equals((string) ($etat['formulaire'] ?? ''), (string) ($_POST['formulaire'] ?? ''))
                && 'en_cours' === ($etat['statut'] ?? null)) {
                $etat['statut'] = 'retour';
                $etat['statut_final'] = 'annulee';
                $etat['erreur'] ??= 'Mise à jour annulée par un administrateur depuis la page de secours.';
                self::ecrireJson($dossier.'/etat.json', $etat);
            }
            if ('retour' === ($etat['statut'] ?? null)) {
                $etat = self::avancerRetour($racine, $dossier, $etat);
                if ('retour' === $etat['statut']) {
                    header('Refresh: 1; url='.self::CHEMIN);
                    self::page('Retour à l\'état d\'avant…', '<p>Restauration de la base en cours. Ne fermez pas cette page : elle se recharge toute seule.</p>'.self::resume($etat));

                    return;
                }
                self::page('Le portail est revenu à l\'état d\'avant', '<p>Tout a été remis comme avant la mise à jour.</p>'
                    .self::resume($etat).'<p><a href="/">Retour au portail</a></p>');

                return;
            }
            $formulaire = '<form method="post" action="'.self::CHEMIN.'"><input type="hidden" name="action" value="annuler">'
                .'<input type="hidden" name="formulaire" value="'.self::h((string) ($etat['formulaire'] ?? '')).'">'
                .'<p><button type="submit">↩ Annuler la mise à jour et revenir à l\'état d\'avant</button></p></form>';
            self::page('Mise à jour interrompue', '<p>Une mise à jour a été lancée mais ne s\'est pas terminée. Le portail reste en maintenance tant qu\'elle n\'est pas reprise ou annulée.</p>'
                .self::resume($etat).'<p>Pour la <strong>reprendre</strong>, rouvrez la page de progression depuis le navigateur qui l\'a lancée. Sinon, annulez-la :</p>'.$formulaire);
        } catch (\Throwable $e) {
            @file_put_contents($racine.'/var/logs/mises-a-jour.log', gmdate('Y-m-d\TH:i:s\Z').' secours : '.$e->getMessage()."\n", \FILE_APPEND);
            http_response_code(500);
            self::page('Le secours a rencontré une erreur', '<p>'.self::h($e->getMessage()).'</p><p>Rechargez la page pour réessayer. Si l\'erreur continue, suivez la restauration à la main décrite dans l\'aide « Mettre à jour le portail » avec le dossier <code>var/sauvegardes/'.self::h((string) ($etat['uuid'] ?? '')).'</code>.</p>');
        }
    }

    /** @param array<string, mixed> $etat */
    private static function autorise(array $etat): bool
    {
        foreach ([self::COOKIE_OPERATION => 'jeton', self::COOKIE_SECOURS => 'jeton_secours'] as $cookie => $champ) {
            $valeur = $_COOKIE[$cookie] ?? null;
            if (\is_string($valeur) && '' !== $valeur && \is_string($etat[$champ] ?? null) && hash_equals($etat[$champ], hash('sha256', $valeur))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Identifiant et mot de passe d'un administrateur actif, vérifiés directement en base.
     *
     * @param array<string, mixed> $etat
     *
     * @return array<string, mixed>
     */
    private static function connecter(string $racine, string $dossier, array $etat): array
    {
        $identifiant = $_POST['identifiant'] ?? null;
        $motDePasse = $_POST['mot_de_passe'] ?? null;
        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? 'GET') || !\is_string($identifiant) || !\is_string($motDePasse)) {
            return $etat;
        }
        $requete = self::connexion($racine)->prepare("SELECT mot_de_passe_hash FROM utilisateurs WHERE identifiant = ? AND role = 'admin' AND actif = 1");
        $requete->execute([mb_substr(trim($identifiant), 0, 50)]);
        $empreinte = $requete->fetchColumn();
        if (!\is_string($empreinte) || !password_verify($motDePasse, $empreinte)) {
            sleep(2); // freine les essais répétés

            return $etat;
        }
        $jeton = bin2hex(random_bytes(32));
        $etat['jeton_secours'] = hash('sha256', $jeton);
        $etat['formulaire'] = bin2hex(random_bytes(16));
        self::ecrireJson($dossier.'/etat.json', $etat);
        setcookie(self::COOKIE_SECOURS, $jeton, ['path' => '/mise-a-jour', 'httponly' => true, 'secure' => 'on' === ($_SERVER['HTTPS'] ?? '') || '443' === (string) ($_SERVER['SERVER_PORT'] ?? ''), 'samesite' => 'Strict']);
        $_COOKIE[self::COOKIE_SECOURS] = $jeton;

        return $etat;
    }

    /** @param array<string, mixed> $etat */
    private static function formulaireConnexion(array $etat, bool $echec): void
    {
        self::page('Mise à jour en cours', ($echec ? '<p role="alert"><strong>Identifiant ou mot de passe incorrect, ou compte qui n\'est pas administrateur.</strong></p>' : '')
            .'<p>Le portail est en maintenance pendant une mise à jour.</p>'.self::resume($etat)
            .'<p>Si vous êtes administrateur et que la mise à jour s\'est interrompue, identifiez-vous pour la suivre ou l\'annuler.</p>'
            .'<form method="post" action="'.self::CHEMIN.'"><p><label>Identifiant<br><input name="identifiant" autocomplete="username" required></label></p>'
            .'<p><label>Mot de passe<br><input type="password" name="mot_de_passe" autocomplete="current-password" required></label></p>'
            .'<p><button type="submit">Continuer</button></p></form>');
    }

    /** @param array<string, mixed> $etat */
    private static function resume(array $etat): string
    {
        return '<ul><li>Opération : <code>'.self::h((string) ($etat['uuid'] ?? '')).'</code></li>'
            .'<li>Composants : '.self::h(self::plan($etat)).'</li>'
            .'<li>Étape : '.self::h(self::ETAPES[(string) ($etat['etape'] ?? '')] ?? (string) ($etat['etape'] ?? '?')).'</li>'
            .(\is_string($etat['erreur'] ?? null) ? '<li>Motif : '.self::h($etat['erreur']).'</li>' : '').'</ul>';
    }

    /** @param array<string, mixed> $etat */
    private static function plan(array $etat): string
    {
        $lignes = [];
        foreach (\is_array($etat['plan'] ?? null) ? $etat['plan'] : [] as $id => $composant) {
            if (\is_array($composant)) {
                $lignes[] = ('core' === $id ? 'portail' : (string) $id).' '.(\is_string($composant['avant'] ?? null) ? $composant['avant'] : 'nouveau').' → '.(string) ($composant['apres'] ?? '?');
            }
        }

        return [] === $lignes ? '?' : implode(', ', $lignes);
    }

    private static function page(string $titre, string $corps): void
    {
        echo '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            .'<meta name="robots" content="noindex"><title>'.self::h($titre).' — Blobora</title>'
            .'<style>body{font-family:system-ui,sans-serif;max-width:40rem;margin:2rem auto;padding:0 1rem;line-height:1.5;color:#1b2a22}'
            .'h1{color:#1f6b45;font-size:1.5rem}button{font:inherit;padding:.6rem 1rem;border-radius:.4rem;border:0;background:#1f6b45;color:#fff;cursor:pointer}'
            .'input{font:inherit;padding:.4rem;width:100%;max-width:20rem}code{background:#eef7f1;padding:0 .2rem}</style></head>'
            .'<body><main><h1>'.self::h($titre).'</h1>'.$corps.'</main></body></html>';
    }

    private static function h(string $texte): string
    {
        return htmlspecialchars($texte, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
    }
}
