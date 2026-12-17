<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Demo;

use Blobora\Core\Domain\Demo\ContexteDemo;
use Blobora\Core\Domain\Demo\JeuDemoInterface;
use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Service\GestionTiers;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Maison_patrimoine\Domain\ModeleChantier;
use Blobora\Modules\Maison_patrimoine\Domain\NatureLigne;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\JalonDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\PieceDepot;
use Blobora\Modules\Maison_patrimoine\Service\GestionChantiers;
use Blobora\Modules\Maison_patrimoine\Service\GestionCouts;
use Blobora\Modules\Maison_patrimoine\Service\GestionJalons;
use Blobora\Modules\Maison_patrimoine\Service\GestionPhotos;
use Blobora\Modules\Maison_patrimoine\Service\GestionPieces;

/**
 * Démonstration (SPECIFICATION §17) : huit pièces, un chantier par modèle dans des états
 * variés, un jalon en retard, des lignes de chaque nature, deux comparaisons. Tout passe
 * par les services, comme une saisie réelle.
 */
final class JeuDemoMaison implements JeuDemoInterface
{
    private const PIECES = ['salon', 'cuisine', 'entree', 'chambre', 'salle_de_bain', 'combles', 'toiture', 'jardin'];

    public function __construct(
        private readonly GestionPieces $gestionPieces,
        private readonly GestionChantiers $gestion,
        private readonly GestionJalons $gestionJalons,
        private readonly GestionCouts $couts,
        private readonly GestionPhotos $gestionPhotos,
        private readonly GestionTiers $tiers,
        private readonly PieceDepot $pieces,
        private readonly ChantierDepot $chantiers,
        private readonly JalonDepot $jalons,
        private readonly PhotoService $photos,
        private readonly Connexion $connexion,
    ) {
    }

    public function charger(ContexteDemo $c): void
    {
        $g = $c->compte(Role::Gestionnaire);
        $this->gestionPieces->creerCourantes(self::PIECES, $g);
        $pieces = array_map(static fn (array $p): string => (string) $p['id'], $this->pieces->toutes());
        $chauffagiste = $this->organisme('Chauffage des Coteaux', 'artisan', $g);
        $isolation = $this->organisme('Isolation du Val', 'artisan', $g);
        $piece = static fn (string $cle): string => $pieces[(int) array_search($cle, self::PIECES, true)] ?? '';

        // Terminé, sous le budget, aide perçue.
        $combles = $this->chantier(ModeleChantier::Combles, 'Isolation des combles perdus', [$piece('combles')], '5000', $c->jour('-400 days'), $c->jour('-330 days'), $g);
        $this->avancerJalons($combles, 4, $c, -400, 20, $g);
        $this->etat($combles, ['etat' => 'en_cours', 'debut_reel' => $c->jour('-400 days')], $g);
        $this->etat($combles, ['etat' => 'termine', 'fin_reelle' => $c->jour('-335 days')], $g);
        $this->ligne($combles, NatureLigne::Devis, ['libelle' => 'Soufflage de ouate, 30 cm', 'montant' => '4200', 'etat' => 'retenu', 'date_ligne' => $c->jour('-395 days'), 'tiers_id' => (string) $isolation, 'reference' => 'D-114', 'solde' => '1'], $g);
        $devis = (string) ($this->couts->devisRetenus($combles)[0]['valeur'] ?? '');
        $this->ligne($combles, NatureLigne::Facture, ['libelle' => 'Facture des travaux', 'montant' => '4350', 'date_ligne' => $c->jour('-338 days'), 'tiers_id' => (string) $isolation, 'reference' => 'F-208', 'devis_id' => $devis], $g);
        $this->ligne($combles, NatureLigne::Avoir, ['libelle' => 'Reprise de matériau non utilisé', 'montant' => '150', 'date_ligne' => $c->jour('-336 days'), 'tiers_id' => (string) $isolation, 'devis_id' => $devis], $g);
        $this->ligne($combles, NatureLigne::Paiement, ['libelle' => 'Règlement', 'montant' => '4200', 'date_ligne' => $c->jour('-334 days'), 'tiers_id' => (string) $isolation, 'devis_id' => $devis], $g);
        $this->ligne($combles, NatureLigne::Aide, ['libelle' => 'Prime énergie', 'montant' => '900', 'etat' => 'percue', 'date_ligne' => $c->jour('-300 days')], $g);
        $this->comparaison($combles, 'combles', $piece('combles'), $c, -401, -334, $g);

        // En cours, un jalon en retard, aide encore attendue.
        $pac = $this->chantier(ModeleChantier::PompeAChaleur, 'Remplacement de la chaudière par une pompe à chaleur', [$piece('jardin'), $piece('salon')], '13000', $c->jour('-60 days'), $c->jour('+30 days'), $g);
        $this->etat($pac, ['etat' => 'en_cours', 'debut_reel' => $c->jour('-60 days')], $g);
        $this->avancerJalons($pac, 3, $c, -60, 15, $g);
        $this->dater($pac, [3 => '-4 days', 4 => '+5 days', 5 => '+25 days'], $c, $g);
        $this->ligne($pac, NatureLigne::Devis, ['libelle' => 'Pompe à chaleur air-eau, pose comprise', 'montant' => '13800', 'etat' => 'retenu', 'date_ligne' => $c->jour('-50 days'), 'tiers_id' => (string) $chauffagiste, 'reference' => 'D-2051'], $g);
        $this->ligne($pac, NatureLigne::Devis, ['libelle' => 'Variante avec ballon séparé', 'montant' => '15200', 'etat' => 'refuse', 'date_ligne' => $c->jour('-52 days'), 'tiers_id' => (string) $chauffagiste], $g);
        $devis = (string) ($this->couts->devisRetenus($pac)[0]['valeur'] ?? '');
        $this->ligne($pac, NatureLigne::Facture, ['libelle' => 'Facture d\'acompte', 'montant' => '4140', 'date_ligne' => $c->jour('-30 days'), 'tiers_id' => (string) $chauffagiste, 'reference' => 'F-3302', 'devis_id' => $devis], $g);
        $this->ligne($pac, NatureLigne::Paiement, ['libelle' => 'Acompte', 'montant' => '4140', 'date_ligne' => $c->jour('-28 days'), 'tiers_id' => (string) $chauffagiste, 'devis_id' => $devis], $g);
        $this->ligne($pac, NatureLigne::Aide, ['libelle' => 'Aide à la rénovation', 'montant' => '4000', 'etat' => 'accordee', 'date_ligne' => $c->jour('-40 days')], $g);
        $this->comparaison($pac, 'facade', $piece('jardin'), $c, -61, -5, $g);

        // En cours sans coût, envisagé avec budget, abandonné.
        $domotique = $this->chantier(ModeleChantier::Domotique, 'Volets et éclairage connectés', [$piece('salon'), $piece('cuisine'), $piece('entree')], '1500', $c->jour('-20 days'), $c->jour('+60 days'), $g);
        $this->etat($domotique, ['etat' => 'en_cours', 'debut_reel' => $c->jour('-20 days')], $g);
        $this->avancerJalons($domotique, 1, $c, -20, 5, $g);
        $this->dater($domotique, [1 => '+12 days'], $c, $g);
        $solaire = $this->chantier(ModeleChantier::Photovoltaique, 'Panneaux solaires sur le toit sud', [$piece('toiture')], '9000', $c->jour('+120 days'), $c->jour('+200 days'), $g);
        $this->ligne($solaire, NatureLigne::Devis, ['libelle' => 'Installation de 3 kWc', 'montant' => '8700', 'etat' => 'recu', 'date_ligne' => $c->jour('-10 days')], $g);
        $eau = $this->chantier(ModeleChantier::EauDePluie, 'Cuve enterrée pour le jardin', [$piece('jardin')], '', $c->jour('-200 days'), '', $g);
        $this->photo($eau, 'jardin', false, ['moment' => 'avant', 'prise_le' => $c->jour('-201 days'), 'piece_id' => $piece('jardin'), 'legende' => 'Emplacement prévu pour la cuve'], $g);
        $this->etat($eau, ['etat' => 'abandonne', 'motif_abandon' => 'Le terrain est trop rocheux pour enterrer la cuve.'], $g);
    }

    public function donneesReelles(): array
    {
        $pdo = $this->connexion->pdo();

        return [
            'maison_patrimoine.demo.reelles.chantiers' => (int) $pdo->query('SELECT COUNT(*) FROM maison_patrimoine_chantiers WHERE is_demo = 0')->fetchColumn(),
            'maison_patrimoine.demo.reelles.pieces' => (int) $pdo->query('SELECT COUNT(*) FROM maison_patrimoine_pieces WHERE is_demo = 0')->fetchColumn(),
        ];
    }

    public function marquer(array $comptes): void
    {
        $in = [] === $comptes ? '0' : implode(', ', array_map('intval', $comptes));
        $pdo = $this->connexion->pdo();
        foreach (['maison_patrimoine_pieces', 'maison_patrimoine_chantiers'] as $table) {
            $pdo->exec("UPDATE `{$table}` SET is_demo = 1 WHERE is_demo = 0 AND cree_par IN ({$in})");
        }
        foreach (['jalons', 'lignes', 'photos', 'comparaisons'] as $table) {
            $pdo->exec("UPDATE `maison_patrimoine_{$table}` x JOIN maison_patrimoine_chantiers c ON c.id = x.chantier_id SET x.is_demo = 1 WHERE c.is_demo = 1");
        }
        $this->photos->marquerDemo(GestionChantiers::TYPE, array_map('intval', $pdo->query('SELECT id FROM maison_patrimoine_chantiers WHERE is_demo = 1')->fetchAll(\PDO::FETCH_COLUMN)));
    }

    public function liens(array $tiersDemo): array
    {
        $in = [] === $tiersDemo ? '0' : implode(', ', array_map('intval', $tiersDemo));

        return [
            // Un chantier réel qui utilise une pièce ou un tiers de démo : supprimer la démo modifierait une fiche réelle.
            ['cle' => 'maison_patrimoine.demo.liens.chantiers', 'nombre' => (int) $this->connexion->pdo()->query("SELECT COUNT(*) FROM maison_patrimoine_chantiers c WHERE c.is_demo = 0 AND (
                EXISTS (SELECT 1 FROM maison_patrimoine_chantiers_pieces cp JOIN maison_patrimoine_pieces p ON p.id = cp.piece_id WHERE cp.chantier_id = c.id AND p.is_demo = 1)
                OR EXISTS (SELECT 1 FROM maison_patrimoine_photos ph JOIN maison_patrimoine_pieces p ON p.id = ph.piece_id WHERE ph.chantier_id = c.id AND p.is_demo = 1)
                OR EXISTS (SELECT 1 FROM maison_patrimoine_lignes l WHERE l.chantier_id = c.id AND l.tiers_id IN ({$in})))")->fetchColumn()],
        ];
    }

    public function supprimer(): void
    {
        $pdo = $this->connexion->pdo();
        // Jalons, lignes, photos et comparaisons suivent leur chantier (ON DELETE CASCADE).
        $pdo->exec('DELETE FROM maison_patrimoine_chantiers WHERE is_demo = 1');
        $pdo->exec('DELETE FROM maison_patrimoine_pieces WHERE is_demo = 1');
    }

    public function apresSuppression(): void
    {
    }

    private function organisme(string $nom, string $qualite, Utilisateur $auteur): int
    {
        $qualites = [];
        foreach ($this->tiers->qualitesProposees() as $v) {
            if ($v->code === $qualite) {
                $qualites[] = (string) $v->id;
            }
        }
        [$tiers, $erreurs] = $this->tiers->creer(['type' => 'organisation', 'nom' => $nom, 'prenom' => '', 'email' => '', 'informee' => '1', 'confirmer_doublon' => '1', 'qualites' => $qualites], $auteur);

        return $tiers->id ?? throw new \LogicException('Tiers de démo refusé : '.json_encode($erreurs));
    }

    /** @param list<string> $pieces */
    private function chantier(ModeleChantier $modele, string $titre, array $pieces, string $budget, string $debut, string $fin, Utilisateur $auteur): int
    {
        [$code, $erreurs] = $this->gestion->creer(['titre' => $titre, 'modele' => $modele->value, 'pieces' => $pieces, 'budget' => $budget, 'debut_prevu' => $debut, 'fin_prevue' => $fin], $auteur, true);
        $c = null === $code ? null : $this->chantiers->parCode($code);

        return null === $c ? throw new \LogicException('Chantier de démo refusé : '.json_encode($erreurs)) : (int) $c['id'];
    }

    /** @return array<string, mixed> fiche relue : sa version change à chaque écriture */
    private function fiche(int $id): array
    {
        return $this->chantiers->parId($id) ?? throw new \LogicException('Chantier de démo introuvable.');
    }

    /** @param array<string, string> $saisie */
    private function etat(int $id, array $saisie, Utilisateur $auteur): void
    {
        $c = $this->fiche($id);
        self::sansErreur($this->gestion->changerEtat($c, $saisie + ['version' => (string) $c['version']], $auteur));
    }

    /** Termine les premiers jalons, l'un après l'autre. */
    private function avancerJalons(int $id, int $nombre, ContexteDemo $c, int $depart, int $pas, Utilisateur $auteur): void
    {
        foreach (\array_slice($this->jalons->duChantier($id), 0, $nombre) as $n => $j) {
            $debut = $c->jour(($depart + $n * $pas).' days');
            $fin = $c->jour(($depart + $n * $pas + $pas - 1).' days');
            self::sansErreur($this->gestionJalons->modifier($this->fiche($id), $j, ['libelle' => (string) $j['libelle'], 'date_prevue' => $fin, 'debut_reel' => $debut, 'fin_reelle' => $fin, 'version' => (string) $j['version']], $auteur));
        }
    }

    /** @param array<int, string> $dates rang du jalon => décalage de sa date prévue */
    private function dater(int $id, array $dates, ContexteDemo $c, Utilisateur $auteur): void
    {
        $jalons = $this->jalons->duChantier($id);
        foreach ($dates as $rang => $decalage) {
            $j = $jalons[$rang];
            self::sansErreur($this->gestionJalons->modifier($this->fiche($id), $j, ['libelle' => (string) $j['libelle'], 'date_prevue' => $c->jour($decalage), 'version' => (string) $j['version']], $auteur));
        }
    }

    /** @param array<string, string> $saisie */
    private function ligne(int $id, NatureLigne $nature, array $saisie, Utilisateur $auteur): void
    {
        self::sansErreur($this->couts->creer($this->fiche($id), $nature, $saisie, $auteur));
    }

    private function comparaison(int $id, string $scene, string $piece, ContexteDemo $c, int $avant, int $apres, Utilisateur $auteur): void
    {
        $this->photo($id, $scene, false, ['moment' => 'avant', 'prise_le' => $c->jour($avant.' days'), 'piece_id' => $piece, 'legende' => 'Avant les travaux'], $auteur);
        $this->photo($id, $scene, true, ['moment' => 'apres', 'prise_le' => $c->jour($apres.' days'), 'piece_id' => $piece, 'legende' => 'Après la pose'], $auteur);
        self::sansErreur($this->gestionPhotos->comparer($this->fiche($id), null, GestionPhotos::proposer($this->gestionPhotos->galerie($id)) + ['titre' => 'Avant et après les travaux'], $auteur));
    }

    /** @param array<string, string> $saisie */
    private function photo(int $id, string $scene, bool $fini, array $saisie, Utilisateur $auteur): void
    {
        $chemin = ImagesMaison::png($scene, $fini);
        try {
            [, $erreurs, $refus] = $this->gestionPhotos->ajouter($this->fiche($id), [['tmp_name' => $chemin, 'name' => $scene.'.png', 'error' => UPLOAD_ERR_OK, 'size' => (int) filesize($chemin)]], $saisie, $auteur, false);
            self::sansErreur($erreurs + (null === $refus ? [] : ['photos' => $refus->cleMessage]));
        } finally {
            @unlink($chemin);
        }
    }

    /** @param array<string, string> $erreurs */
    private static function sansErreur(array $erreurs): void
    {
        if ([] !== $erreurs) {
            throw new \LogicException('Saisie de démo refusée : '.json_encode($erreurs));
        }
    }
}
