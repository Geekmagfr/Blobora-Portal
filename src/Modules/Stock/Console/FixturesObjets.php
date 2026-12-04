<?php

declare(strict_types=1);

namespace Blobora\Modules\Stock\Console;

use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Kernel\Console\CommandeInterface;
use Blobora\Core\Kernel\GardeEnvironnement;
use Blobora\Core\Kernel\Kernel;

/**
 * `bin/console stock:fixtures-objets 5000` : génère un jeu d'objets de test pour
 * mesurer les performances (ACCEPTANCE_TESTS 7.5). Les objets portent la
 * désignation « Objet de test n » et ne sont pas marqués démo. Refusée en
 * production sans `--forcer` : elle ajouterait de faux objets au vrai stock.
 * Insertion par lots, codes réservés sous verrou ; pas de ligne de journal par objet.
 */
final class FixturesObjets implements CommandeInterface
{
    private const LOT = 500;

    public function __construct(
        private readonly Connexion $connexion,
        private readonly Kernel $kernel,
    ) {
    }

    public function nom(): string
    {
        return 'stock:fixtures-objets';
    }

    public function description(): string
    {
        return '<nombre> [--forcer]  Génère des objets de test (performances ; refusé en production sans --forcer)';
    }

    public function executer(array $arguments, \Closure $ecrire): int
    {
        $nombre = (int) ($arguments[0] ?? 0);
        if ($nombre < 1 || $nombre > 100000) {
            $ecrire('Indiquez un nombre d\'objets entre 1 et 100000 : bin/console stock:fixtures-objets 5000');

            return 2;
        }
        // Le portail réel (environnement production, ADR 0043), pas le mode d'exécution : une recette
        // tourne en mode « prod » et doit pouvoir recevoir des objets de test.
        if ($this->kernel->conteneur()->get(GardeEnvironnement::class)->environnement()->estProduction() && !\in_array('--forcer', $arguments, true)) {
            $ecrire('Refusé en production : ces objets de test se mêleraient au vrai stock. Ajoutez --forcer si c\'est voulu.');

            return 1;
        }
        $pdo = $this->connexion->pdo();
        $ids = static fn (string $sql): array => array_map('intval', $pdo->query($sql)->fetchAll(\PDO::FETCH_COLUMN));
        $valeurs = static fn (string $liste): array => $ids("SELECT v.id FROM listes_valeurs v JOIN listes l ON l.id = v.liste_id WHERE l.code = '{$liste}' AND v.actif = 1 AND v.code <> 'confie'");
        $etats = $valeurs('stock.etat');
        $destinations = $valeurs('stock.destination');
        $modes = $valeurs('stock.mode_entree');
        $lieux = $ids('SELECT id FROM stock_lieux WHERE actif = 1');
        if ([] === $lieux) {
            $pdo->prepare("INSERT INTO stock_lieux (nom, type_id) SELECT 'Lieu de test', v.id FROM listes_valeurs v JOIN listes l ON l.id = v.liste_id WHERE l.code = 'stock.type_lieu' LIMIT 1")->execute();
            $lieux = [(int) $pdo->lastInsertId()];
        }
        $categories = $pdo->query('SELECT c.id, c.famille_id, f.prefixe_code FROM stock_categories c JOIN stock_familles f ON f.id = c.famille_id WHERE c.actif = 1 AND f.actif = 1')->fetchAll(\PDO::FETCH_ASSOC);
        if ([] === $categories || [] === $etats || [] === $destinations || [] === $modes) {
            $ecrire('Référentiels incomplets : activez le module Stock et appliquez ses migrations.');

            return 1;
        }
        $marques = ['Peugeot', 'Btwin', 'Gitane', 'Lapierre', 'Riese & Müller', 'Décathlon', 'MBK', 'Motobécane'];
        $debut = microtime(true);
        for ($fait = 0; $fait < $nombre; $fait += self::LOT) {
            $taille = min(self::LOT, $nombre - $fait);
            $this->connexion->transaction(function (\PDO $pdo) use ($taille, $fait, $categories, $etats, $destinations, $modes, $lieux, $marques): void {
                $lignes = [];
                $parametres = [];
                for ($i = 0; $i < $taille; ++$i) {
                    $categorie = $categories[array_rand($categories)];
                    $verrou = $pdo->prepare('SELECT prochain_numero FROM stock_familles WHERE id = ? FOR UPDATE');
                    $verrou->execute([$categorie['famille_id']]);
                    $numero = (int) $verrou->fetchColumn();
                    $pdo->prepare('UPDATE stock_familles SET prochain_numero = prochain_numero + 1 WHERE id = ?')->execute([$categorie['famille_id']]);
                    $code = sprintf('%s-%06d', $categorie['prefixe_code'], $numero);
                    $designation = 'Objet de test '.($fait + $i + 1);
                    $marque = $marques[array_rand($marques)];
                    $serie = strtoupper(bin2hex(random_bytes(4)));
                    $lignes[] = '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
                    array_push($parametres, $code, $categorie['famille_id'], $categorie['id'], $designation, $marque, $serie,
                        $etats[array_rand($etats)], $destinations[array_rand($destinations)], $lieux[array_rand($lieux)],
                        (new \DateTimeImmutable('-'.random_int(0, 1000).' days'))->format('Y-m-d'), $modes[array_rand($modes)],
                        implode(' ', [$code, $designation, $marque, $serie]), 'disponible');
                }
                $pdo->prepare('INSERT INTO stock_objets (code, famille_id, categorie_id, designation, marque, numero_serie, etat_id, destination_id, lieu_id, date_entree, mode_entree_id, recherche_texte, disponibilite_cache) VALUES '.implode(', ', $lignes))
                    ->execute($parametres);
            });
        }
        $ecrire(sprintf('%d objet(s) de test créés en %.1f s.', $nombre, microtime(true) - $debut));

        return 0;
    }
}
