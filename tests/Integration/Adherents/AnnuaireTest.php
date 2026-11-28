<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Adherents;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Modules\Adherents\Module as ModuleAdherents;
use PortailAsso\Modules\Adherents\Taches\NettoyageAnnuaire;
use PortailAsso\Modules\Caisse\Module as ModuleCaisse;
use PortailAsso\Modules\Stock\Module as ModuleStock;
use PortailAsso\Tests\Integration\Stock\StockInstalle;
use PortailAsso\Tests\Support\Images;
use PortailAsso\Tests\Support\Navigateur;

/**
 * ACCEPTANCE_TESTS phase 34 — annuaire des membres (modules/adherents/SPECIFICATION.md §5) :
 * accord, ce qui est montré, photo sans EXIF servie avec les droits, retrait, anonymisation.
 */
final class AnnuaireTest extends StockInstalle
{
    private string $sources;

    private int $bernardTiers;

    private int $marc;

    protected function modulesInstalles(): array
    {
        return [new ModuleStock(), new ModuleCaisse(), new ModuleAdherents()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->sources = $this->racine->chemin.'/sources';
        mkdir($this->sources);
        $bernard = $this->creerCompte('bernard', Role::Benevole);
        $this->creerCompte('lea', Role::Lecteur);
        $this->pdo->prepare("INSERT INTO tiers (type, nom, prenom, email, telephone, utilisateur_id, consentement_le) VALUES ('personne', 'Martin', 'Bernard', 'bernard@exemple.org', '06 11 22 33 44', ?, UTC_TIMESTAMP())")
            ->execute([$bernard]);
        $this->bernardTiers = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO tiers (type, nom, prenom, email, consentement_le) VALUES ('personne', 'Lemoine', 'Marc', 'marc@exemple.org', UTC_TIMESTAMP())");
        $this->marc = (int) $this->pdo->lastInsertId();
    }

    private function connecte(string $identifiant, string $ip): Navigateur
    {
        $nav = $this->navigateur(ip: $ip);
        $nav->connecter($identifiant, self::MOT_DE_PASSE);
        $nav->get('/');

        return $nav;
    }

    public function testMaFicheAvecPhotoEtRetrait(): void
    {
        $bernard = $this->connecte('bernard', '192.0.2.140');
        self::assertStringContainsString('Figurer dans l\'annuaire', self::texte($bernard->get('/annuaire')->corps()));
        self::assertStringContainsString('J\'accepte d\'apparaître', self::texte($bernard->get('/annuaire/ma-fiche')->corps()));
        // Sans accord : rien n'est enregistré.
        self::assertSame(422, $bernard->post('/annuaire/ma-fiche', ['texte' => 'Atelier vélo'], true, '/annuaire/ma-fiche')->statut());
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM adherents_annuaire'));

        $reponse = $bernard->televerser('/annuaire/ma-fiche', ['accord' => '1', 'texte' => 'Atelier vélo le samedi', 'montrer_groupes' => '1', 'montrer_telephone' => '1'],
            ['photo' => Images::jpegAvecGps($this->sources, 1600, 1200)], '/annuaire/ma-fiche');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        self::assertSame('soi', $this->ligne('SELECT accord_par FROM adherents_annuaire WHERE tiers_id = ?', [$this->bernardTiers])['accord_par']);
        // Visible : il a un compte actif. Le téléphone choisi est montré, l'e-mail non.
        $grille = $bernard->get('/annuaire')->corps();
        self::assertStringContainsString('/annuaire/'.$this->bernardTiers.'/miniature', $grille);
        self::assertStringContainsString('Atelier vélo le samedi', $grille);
        $fiche = $bernard->get('/annuaire/'.$this->bernardTiers)->corps();
        self::assertStringContainsString('tel:0611223344', $fiche);
        self::assertStringNotContainsString('bernard@exemple.org', $fiche);
        // Photo : ré-encodée, sans EXIF ni GPS, servie avec les droits de l'annuaire.
        $photo = $bernard->get('/annuaire/'.$this->bernardTiers.'/photo');
        self::assertSame(200, $photo->statut());
        self::assertSame('image/jpeg', $photo->entete('Content-Type'));
        self::assertStringNotContainsString('TRACE-EXIF', $photo->corps());
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM photos WHERE entite_type = 'adherents.annuaire' AND entite_id = ?", [$this->bernardTiers]));
        $lea = $this->connecte('lea', '192.0.2.141');
        self::assertSame(403, $lea->get('/annuaire')->statut());
        self::assertSame(403, $lea->get('/annuaire/'.$this->bernardTiers.'/photo')->statut());
        self::assertSame(403, $lea->get('/annuaire/ma-fiche')->statut());

        // Nom abrégé ; nouvelle photo : l'ancienne est effacée.
        $version = (string) $this->nombre('SELECT version FROM adherents_annuaire WHERE tiers_id = ?', [$this->bernardTiers]);
        self::assertSame(303, $bernard->televerser('/annuaire/ma-fiche', ['accord' => '1', 'nom_abrege' => '1', 'version' => $version],
            ['photo' => Images::jpeg($this->sources, 800, 800, 'autre.jpg')], '/annuaire/ma-fiche')->statut());
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM photos WHERE entite_type = 'adherents.annuaire'"));
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM fichiers'));
        self::assertStringContainsString('Bernard M.', self::texte($bernard->get('/annuaire')->corps()));
        self::assertStringNotContainsString('Martin', self::texte($bernard->get('/annuaire')->corps()));
        // Ancienne version : conflit.
        self::assertSame(409, $bernard->post('/annuaire/ma-fiche', ['accord' => '1', 'version' => $version], true, '/annuaire/ma-fiche')->statut());

        // Retrait : fiche, photo et fichier disparaissent.
        self::assertSame(303, $bernard->post('/annuaire/ma-fiche/retirer', [], true, '/annuaire/ma-fiche')->statut());
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM adherents_annuaire'));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM photos'));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM fichiers'));
        self::assertSame(404, $bernard->get('/annuaire/'.$this->bernardTiers.'/photo')->statut());
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'adherents.annuaire' AND type_evenement = 'retrait'"));
    }

    public function testFicheRemplieParUnGestionnaireEtAnonymisation(): void
    {
        $gaelle = $this->gestionnaire('/annuaire/personnes/'.$this->marc);
        self::assertSame(422, $gaelle->post('/annuaire/personnes/'.$this->marc, ['accord' => '1', 'accord_le' => date('Y-m-d'), 'accord_moyen' => ''], true, '/annuaire/personnes/'.$this->marc)->statut());
        self::assertSame(303, $gaelle->post('/annuaire/personnes/'.$this->marc, ['accord' => '1', 'accord_le' => date('Y-m-d'), 'accord_moyen' => 'Formulaire papier signé',
            'montrer_email' => '1'], true, '/annuaire/personnes/'.$this->marc)->statut());
        self::assertSame(['gestionnaire', 'Formulaire papier signé'], array_values($this->ligne('SELECT accord_par, accord_moyen FROM adherents_annuaire WHERE tiers_id = ?', [$this->marc])));
        // Ni compte ni adhésion : enregistrée mais pas visible.
        self::assertStringContainsString('n\'apparaît pas', self::texte($gaelle->get('/annuaire/personnes/'.$this->marc)->corps()));
        self::assertStringNotContainsString('Marc Lemoine', self::texte($gaelle->get('/annuaire')->corps()));
        self::assertSame(404, $gaelle->get('/annuaire/'.$this->marc)->statut());
        $tarif = $this->nombre('SELECT id FROM adherents_tarifs LIMIT 1');
        $this->pdo->prepare('INSERT INTO adherents_adhesions (tiers_id, tarif_id, montant_centimes, paye_le, debut, fin, cree_par, cree_le) VALUES (?, ?, 1000, CURDATE(), CURDATE(), CURDATE() + INTERVAL 1 YEAR, ?, UTC_TIMESTAMP())')
            ->execute([$this->marc, $tarif, $this->idDe(self::ADMIN)]);
        self::assertStringContainsString('Marc Lemoine', self::texte($gaelle->get('/annuaire')->corps()));
        self::assertStringContainsString('marc@exemple.org', $gaelle->get('/annuaire/'.$this->marc)->corps());
        // Un bénévole ne remplit pas la fiche d'un autre.
        $bernard = $this->connecte('bernard', '192.0.2.142');
        self::assertSame(403, $bernard->get('/annuaire/personnes/'.$this->marc)->statut());
        self::assertSame(403, $bernard->post('/annuaire/personnes/'.$this->marc.'/retirer', [], true, '/annuaire')->statut());
        self::assertStringContainsString('Marc Lemoine', self::texte($bernard->get('/annuaire')->corps()));

        // Anonymisation : la fiche disparaît aussitôt, puis la tâche l'efface.
        $this->pdo->prepare("UPDATE tiers SET nom = 'Tiers anonymisé', prenom = NULL, email = NULL, anonymise_le = UTC_TIMESTAMP() WHERE id = ?")->execute([$this->marc]);
        self::assertStringNotContainsString('anonymisé', self::texte($bernard->get('/annuaire')->corps()));
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM adherents_annuaire'));
        $tache = $this->navigateur()->kernel()->conteneur()->get(NettoyageAnnuaire::class);
        self::assertSame('1 fiche de personne anonymisée retirée de l\'annuaire.', $tache->executer()->texte);
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM adherents_annuaire'));
    }

    public function testGroupesMontres(): void
    {
        $this->pdo->exec("INSERT INTO groupes (nom, actif, version, cree_le, modifie_le) VALUES ('Atelier', 1, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP())");
        $this->pdo->prepare('INSERT INTO groupes_membres (groupe_id, utilisateur_id, ajoute_le) VALUES (?, ?, UTC_TIMESTAMP())')->execute([(int) $this->pdo->lastInsertId(), $this->idDe('bernard')]);
        $bernard = $this->connecte('bernard', '192.0.2.143');
        self::assertSame(303, $bernard->post('/annuaire/ma-fiche', ['accord' => '1', 'montrer_groupes' => '1'], true, '/annuaire/ma-fiche')->statut());
        self::assertStringContainsString('Atelier', self::texte($bernard->get('/annuaire/'.$this->bernardTiers)->corps()));
        self::assertStringContainsString('<option value="', $bernard->get('/annuaire')->corps());
        $version = (string) $this->nombre('SELECT version FROM adherents_annuaire WHERE tiers_id = ?', [$this->bernardTiers]);
        self::assertSame(303, $bernard->post('/annuaire/ma-fiche', ['accord' => '1', 'version' => $version], true, '/annuaire/ma-fiche')->statut());
        self::assertStringNotContainsString('Atelier', self::texte($bernard->get('/annuaire/'.$this->bernardTiers)->corps()));
    }
}
