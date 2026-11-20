<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Stock;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Modules\Stock\Module as ModuleStock;
use PortailAsso\Tests\Support\Navigateur;
use PortailAsso\Tests\Support\PortailInstalle;

/** Portail installé avec le module Stock et un gestionnaire « gaelle ». */
abstract class StockInstalle extends PortailInstalle
{
    protected function modulesInstalles(): array
    {
        return [new ModuleStock()];
    }

    protected function gestionnaire(string $page = '/stock/referentiels'): Navigateur
    {
        if (0 === (int) $this->pdo->query("SELECT COUNT(*) FROM utilisateurs WHERE identifiant = 'gaelle'")->fetchColumn()) {
            $this->creerCompte('gaelle', Role::Gestionnaire);
        }
        $nav = $this->navigateur(ip: '192.0.2.70');
        $nav->connecter('gaelle', self::MOT_DE_PASSE);
        $nav->get($page);

        return $nav;
    }

    protected function valeurId(string $liste, string $code): int
    {
        $requete = $this->pdo->prepare('SELECT v.id FROM listes_valeurs v JOIN listes l ON l.id = v.liste_id WHERE l.code = ? AND v.code = ?');
        $requete->execute([$liste, $code]);

        return (int) $requete->fetchColumn();
    }

    /**
     * @param list<scalar> $parametres
     *
     * @return array<string, mixed>
     */
    protected function ligne(string $sql, array $parametres = []): array
    {
        $requete = $this->pdo->prepare($sql);
        $requete->execute($parametres);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);
        self::assertIsArray($ligne, $sql);

        return $ligne;
    }

    /** @param list<scalar> $parametres */
    protected function nombre(string $sql, array $parametres = []): int
    {
        $requete = $this->pdo->prepare($sql);
        $requete->execute($parametres);

        return (int) $requete->fetchColumn();
    }

    protected static function texte(string $html): string
    {
        return (string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html)));
    }
}
