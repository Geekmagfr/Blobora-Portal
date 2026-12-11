<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Noyau;

use Blobora\Core\Service\GestionModules;
use Blobora\Modules\Adherents\Module as ModuleAdherents;
use Blobora\Modules\Caisse\Module as ModuleCaisse;
use Blobora\Modules\Stock\Module as ModuleStock;
use Blobora\Tests\Support\Navigateur;
use Blobora\Tests\Support\PortailInstalle;

/**
 * CORE-62 — qualités des tiers fournies par les modules (ADR 0055, SPECIFICATION.md §8) :
 * le noyau ne propose que des qualités neutres ; chaque module actif ajoute les siennes ;
 * celles d'un module inactif restent sur les fiches qui les portent, sans être proposées.
 */
final class QualitesTiersTest extends PortailInstalle
{
    protected function modulesInstalles(): array
    {
        return [new ModuleStock(), new ModuleCaisse(), new ModuleAdherents()];
    }

    /** @param list<\Blobora\Core\Kernel\Module\ModuleInterface> $modules */
    private function connecter(array $modules, string $ip): Navigateur
    {
        $nav = $this->navigateur($modules, $ip);
        $nav->connecter(self::ADMIN, self::MOT_DE_PASSE);

        return $nav;
    }

    /** @return list<string> libellés des qualités proposées dans le formulaire */
    private static function proposees(string $corps): array
    {
        preg_match_all('#name="qualites\[\]" value="\d+"(?: checked)?> ([^<]+)</label>#u', html_entity_decode($corps), $m);

        return array_map('trim', $m[1]);
    }

    private function qualiteId(string $code): int
    {
        $requete = $this->pdo->prepare("SELECT v.id FROM listes_valeurs v JOIN listes l ON l.id = v.liste_id WHERE l.code = 'core.qualite_tiers' AND v.code = ?");
        $requete->execute([$code]);

        return (int) $requete->fetchColumn();
    }

    public function testLeNoyauSeulNeProposeQueDesQualitesNeutres(): void
    {
        $nav = $this->connecter([], '192.0.2.201');
        self::assertSame(['Partenaire', 'Fournisseur'], self::proposees($nav->get('/tiers/nouveau')->corps()));
        self::assertSame(5, (int) $this->pdo->query('SELECT COUNT(*) FROM listes_valeurs WHERE fournie_par_module = 1')->fetchColumn(), 'les qualités associatives existent, réservées aux modules');
    }

    public function testChaqueModuleActifAjouteSesQualites(): void
    {
        $stock = $this->connecter([new ModuleStock()], '192.0.2.202');
        self::assertSame(['Donateur', 'Emprunteur', 'Acquéreur', 'Partenaire', 'Fournisseur'], self::proposees($stock->get('/tiers/nouveau')->corps()));

        $tous = $this->connecter($this->modulesInstalles(), '192.0.2.203');
        self::assertSame(['Adhérent', 'Bénévole', 'Donateur', 'Emprunteur', 'Acquéreur', 'Partenaire', 'Fournisseur'], self::proposees($tous->get('/tiers/nouveau')->corps()));
    }

    public function testUneQualiteDUnModuleInactifResteSurLaFicheSansEtreProposee(): void
    {
        $this->pdo->exec("INSERT INTO tiers (type, nom, prenom, consentement_le) VALUES ('personne', 'Durand', 'Léa', NOW())");
        $tiers = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare('INSERT INTO tiers_qualites (tiers_id, qualite_id, depuis_le) VALUES (?, ?, CURDATE())')->execute([$tiers, $this->qualiteId('emprunteur')]);

        $nav = $this->connecter([], '192.0.2.204');
        self::assertStringContainsString('Emprunteur', html_entity_decode($nav->get('/tiers/'.$tiers)->corps()), 'affichée sur la fiche');
        $formulaire = $nav->get('/tiers/'.$tiers.'/modifier')->corps();
        self::assertSame(['Emprunteur', 'Partenaire', 'Fournisseur'], self::proposees($formulaire), 'gardée pour ce tiers seulement');
        self::assertStringContainsString('value="'.$this->qualiteId('emprunteur').'" checked', $formulaire);
        self::assertSame(['Partenaire', 'Fournisseur'], self::proposees($nav->get('/tiers/nouveau')->corps()), 'pas proposée à un nouveau tiers');

        // Refusée à la saisie pour un autre tiers, comme toute qualité non proposée.
        $refus = $nav->post('/tiers', ['type' => 'personne', 'nom' => 'Petit', 'prenom' => 'Noé', 'informee' => '1', 'qualites' => [(string) $this->qualiteId('emprunteur')]], true, '/tiers/nouveau');
        self::assertSame(422, $refus->statut());
    }

    public function testUneQualiteDeclareeAbsenteEstCreeeEtLesChoixDeLAdministrateurSontGardes(): void
    {
        $this->pdo->exec("DELETE v FROM listes_valeurs v JOIN listes l ON l.id = v.liste_id WHERE l.code = 'core.qualite_tiers' AND v.code = 'acquereur'");
        $this->pdo->exec("UPDATE listes_valeurs SET libelle = 'Emprunteuse ou emprunteur' WHERE code = 'emprunteur'");
        $this->pdo->exec("UPDATE listes_valeurs SET actif = 0 WHERE code = 'donateur'");

        $nav = $this->connecter([new ModuleStock()], '192.0.2.205');
        self::assertSame(['Emprunteuse ou emprunteur', 'Partenaire', 'Fournisseur', 'Acquéreur'], self::proposees($nav->get('/tiers/nouveau')->corps()),
            'acquéreur recréé à la fin, libellé renommé et désactivation respectés');
        self::assertSame(1, (int) $this->pdo->query("SELECT fournie_par_module FROM listes_valeurs WHERE code = 'acquereur'")->fetchColumn());
    }

    public function testUneQualiteFournieParUnModuleNeSeSupprimePas(): void
    {
        $nav = $this->connecter([new ModuleStock()], '192.0.2.206');
        $id = $this->qualiteId('acquereur');
        $page = html_entity_decode($nav->get('/admin/listes/core.qualite_tiers/valeurs/'.$id)->corps());
        self::assertStringContainsString('Valeur proposée par un module', $page);
        self::assertStringNotContainsString('Supprimer définitivement', $page);
        self::assertStringContainsString('Désactiver', $page, 'désactivable');

        $nav->post('/admin/listes/core.qualite_tiers/valeurs/'.$id.'/supprimer', [], true, '/admin/listes/core.qualite_tiers/valeurs/'.$id);
        self::assertSame($id, $this->qualiteId('acquereur'), 'toujours là');
    }

    public function testActiverUnModuleCreeSesQualitesTouteDeSuite(): void
    {
        $this->pdo->exec("DELETE v FROM listes_valeurs v JOIN listes l ON l.id = v.liste_id WHERE l.code = 'core.qualite_tiers' AND v.code = 'adherent'");
        $this->navigateur()->kernel()->conteneur()->get(GestionModules::class)->definirActifs(['caisse', 'adherents'], null);
        self::assertGreaterThan(0, $this->qualiteId('adherent'));
    }
}
