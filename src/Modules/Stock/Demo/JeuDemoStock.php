<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Demo;

use PortailAsso\Core\Domain\Demo\ContexteDemo;
use PortailAsso\Core\Domain\Demo\JeuDemoInterface;
use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Demo\ImagesDemo;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\ListeDepot;
use PortailAsso\Core\Service\PhotoService;
use PortailAsso\Modules\Stock\Domain\ActionConfie;
use PortailAsso\Modules\Stock\Domain\Article\TypeMouvementArticle;
use PortailAsso\Modules\Stock\Domain\Objet;
use PortailAsso\Modules\Stock\Domain\Regroupement\TypeRegroupement;
use PortailAsso\Modules\Stock\Infrastructure\ArticleDepot;
use PortailAsso\Modules\Stock\Infrastructure\CategorieDepot;
use PortailAsso\Modules\Stock\Infrastructure\FamilleDepot;
use PortailAsso\Modules\Stock\Infrastructure\InterventionDepot;
use PortailAsso\Modules\Stock\Infrastructure\ObjetDepot;
use PortailAsso\Modules\Stock\Infrastructure\PretDepot;
use PortailAsso\Modules\Stock\Service\GestionArticles;
use PortailAsso\Modules\Stock\Service\GestionConfies;
use PortailAsso\Modules\Stock\Service\GestionInterventions;
use PortailAsso\Modules\Stock\Service\GestionObjets;
use PortailAsso\Modules\Stock\Service\GestionPrets;
use PortailAsso\Modules\Stock\Service\GestionReferentiels;
use PortailAsso\Modules\Stock\Service\GestionRegroupements;
use PortailAsso\Modules\Stock\Service\GestionSorties;

/**
 * Jeu de démonstration du Stock (SPECIFICATION.md §22.5) : 6 lieux, 35 objets
 * (disponibles, prêtés, en retard, réservés, en intervention, confiés, vendus,
 * donnés, détruits), 16 pièces, prêts, interventions, un kit et un lot, des
 * photos dessinées. Tout passe par les services du module, au nom des comptes
 * de démo : les règles (disponibilité, quantités, journal) sont celles du
 * portail. Les dates sont ensuite étalées dans le passé pour un historique crédible.
 */
final class JeuDemoStock implements JeuDemoInterface
{
    private const LIEUX = [
        'atelier' => ['Atelier du Bourg (démo)', 'atelier'],
        'local' => ['Local associatif (démo)', 'local'],
        'garage' => ['Garage des Sources (démo)', 'garage'],
        'conteneur' => ['Conteneur du parc (démo)', 'conteneur'],
        'camionnette' => ['Camionnette de l\'association (démo)', 'vehicule'],
        'paul' => ['Chez Paul, bénévole (démo)', 'chez_benevole'],
    ];

    /**
     * clé => [famille, catégorie, désignation, marque, couleur, taille, état, destination, lieu, mode d'entrée,
     *         provenance ou propriétaire (clé de tiers), prix, image, couleur de l'image, champs personnalisés].
     */
    private const OBJETS = [
        'ville_bleu' => ['velo', 'ville', 'Vélo de ville Peugeot bleu', 'Peugeot', 'bleu', 'M', 'bon', 'vente', 'atelier', 'don', 'julie', '90', 'velo', '#2e6db4', ['taille_roues' => '28" / 700C', 'nb_vitesses' => '7', 'freins' => 'Patins']],
        'ville_rouge' => ['velo', 'ville', 'Vélo de ville Gitane rouge', 'Gitane', 'rouge', 'M', 'tres_bon', 'vente', 'local', 'don', 'mairie', '110', 'velo', '#c0392b', ['taille_roues' => '28" / 700C', 'transmission' => 'Moyeu à vitesses intégrées']],
        'ville_elops' => ['velo', 'ville', 'Vélo de ville Elops révisé', 'Btwin', 'vert', 'L', 'bon', 'vente', 'atelier', 'recuperation', 'recyclerie', '80', 'velo', '#16a085', ['taille_roues' => '28" / 700C']],
        'vtt_vert' => ['velo', 'vtt', 'VTT Rockrider vert', 'Rockrider', 'vert', 'L', 'bon', 'vente', 'local', 'recuperation', 'recyclerie', '75', 'velo', '#27ae60', ['taille_roues' => '27,5"', 'nb_vitesses' => '21', 'freins' => 'Disque mécanique']],
        'vtt_gris' => ['velo', 'vtt', 'VTT Btwin gris', 'Btwin', 'gris', 'S', 'moyen', 'pret', 'garage', 'don', 'julie', null, 'velo', '#7f8c8d', ['taille_roues' => '26"']],
        'enfant_rouge' => ['velo', 'enfant', 'Vélo enfant 16 pouces rouge', 'Btwin', 'rouge', '16"', 'bon', 'vente', 'conteneur', 'don', 'recyclerie', '25', 'enfant', '#e74c3c', ['taille_roues' => '16"']],
        'enfant_bleu' => ['velo', 'enfant', 'Vélo enfant 16 pouces bleu', 'Btwin', 'bleu', '16"', 'bon', 'vente', 'conteneur', 'don', 'recyclerie', '25', 'enfant', '#2980b9', ['taille_roues' => '16"']],
        'enfant_jaune' => ['velo', 'enfant', 'Vélo enfant 20 pouces jaune', 'Gitane', 'jaune', '20"', 'tres_bon', 'vente', 'conteneur', 'don', 'mairie', '35', 'enfant', '#f1c40f', ['taille_roues' => '20"']],
        'enfant_violet' => ['velo', 'enfant', 'Vélo enfant 20 pouces violet', 'Btwin', 'violet', '20"', 'bon', 'vente', 'conteneur', 'don', 'julie', '30', 'enfant', '#8e44ad', ['taille_roues' => '20"']],
        'enfant_vert' => ['velo', 'enfant', 'Vélo enfant 24 pouces vert', 'Rockrider', 'vert', '24"', 'moyen', 'vente', 'conteneur', 'don', 'julie', '30', 'enfant', '#27ae60', ['taille_roues' => '24"']],
        'cargo' => ['velo', 'cargo', 'Biporteur familial', 'Douze', 'orange', '', 'tres_bon', 'pret', 'atelier', 'achat', 'cycles', null, 'cargo', '#e67e22', ['taille_roues' => '20"', 'freins' => 'Disque hydraulique']],
        'vae_samedi' => ['velo', 'vae', 'VAE de ville Moustache', 'Moustache', 'gris', 'M', 'tres_bon', 'pret', 'local', 'don', 'mairie', null, 'velo', '#34495e', ['motorisation' => 'Moteur au pédalier', 'batterie_capacite' => '500', 'batterie_etat' => 'Bon', 'chargeur_fourni' => '1']],
        'vae_o2' => ['velo', 'vae', 'VAE O2feel blanc', 'O2feel', 'blanc', 'L', 'bon', 'pret', 'local', 'achat', 'cycles', null, 'velo', '#95a5a6', ['motorisation' => 'Moteur dans la roue arrière', 'batterie_etat' => 'Moyen']],
        'pliant' => ['velo', 'pliant', 'Vélo pliant Brompton', 'Brompton', 'noir', '', 'tres_bon', 'pret', 'local', 'don', 'mairie', null, 'velo', '#2c3e50', ['taille_roues' => '16"']],
        'route' => ['velo', 'route', 'Vélo de route Lapierre', 'Lapierre', 'blanc', 'M', 'a_reparer', 'vente', 'atelier', 'don', 'julie', '150', 'velo', '#bdc3c7', ['taille_roues' => '28" / 700C', 'nb_vitesses' => '16']],
        'randonneuse' => ['velo', 'randonnee', 'Randonneuse Motobécane', 'Motobécane', 'bordeaux', 'L', 'a_reparer', 'pret', 'atelier', 'recuperation', 'recyclerie', null, 'velo', '#7b241c', []],
        'tandem' => ['velo', 'tandem', 'Tandem Gitane pour pièces', 'Gitane', 'bleu', '', 'pour_pieces', 'pieces', 'garage', 'decheterie', null, null, null, '', []],
        'draisienne' => ['velo', 'draisienne', 'Draisienne en bois', '', 'naturel', '', 'bon', 'vente', 'local', 'don', 'julie', '15', 'enfant', '#a0522d', []],
        'vintage' => ['velo', 'ville', 'Vélo de ville Motobécane vintage', 'Motobécane', 'vert', 'M', 'bon', 'vente', 'atelier', 'don', 'mairie', '60', 'velo', '#1e8449', []],
        'vtt_ado' => ['velo', 'vtt', 'VTT ado 24 pouces', 'Rockrider', 'noir', '24"', 'bon', 'vente', 'local', 'recuperation', 'recyclerie', '40', null, '', []],
        'hollandais' => ['velo', 'ville', 'Vélo hollandais noir', 'Gazelle', 'noir', 'L', 'moyen', 'don', 'garage', 'don', 'julie', null, null, '', []],
        'cadre_fissure' => ['velo', 'route', 'Cadre fissuré Peugeot', 'Peugeot', 'rouge', '', 'hors_service', 'pieces', 'garage', 'decheterie', null, null, null, '', []],
        'velo_lucas' => ['velo', 'ville', 'Vélo de ville de Lucas', 'Decathlon', 'bleu', 'M', 'a_reparer', 'indeterminee', 'atelier', 'confie', 'lucas', null, null, '', []],
        'vtt_sophie' => ['velo', 'vtt', 'VTT de Sophie', 'Scott', 'rouge', 'S', 'a_reparer', 'indeterminee', 'atelier', 'confie', 'sophie', null, null, '', []],
        'velo_ahmed' => ['velo', 'ville', 'Vélo d\'Ahmed', 'Peugeot', 'gris', 'L', 'bon', 'indeterminee', 'atelier', 'confie', 'ahmed', null, null, '', []],
        'casque_rouge' => ['accessoire', 'casque', 'Casque adulte rouge', 'Abus', 'rouge', 'L', 'tres_bon', 'pret', 'atelier', 'achat', 'cycles', null, 'casque', '#c0392b', []],
        'casque_enfant' => ['accessoire', 'casque', 'Casque enfant bleu', 'Btwin', 'bleu', 'S', 'tres_bon', 'pret', 'atelier', 'achat', 'cycles', null, 'casque', '#3498db', []],
        'antivol' => ['accessoire', 'antivol', 'Antivol en U', 'Kryptonite', 'noir', '', 'bon', 'pret', 'atelier', 'achat', 'cycles', null, 'accessoire', '#2c3e50', ['dimensions' => '24 × 10 cm']],
        'remorque' => ['accessoire', 'remorque', 'Remorque enfant deux places', 'Hamax', 'vert', '', 'bon', 'pret', 'garage', 'don', 'mairie', null, 'accessoire', '#27ae60', ['compatibilite' => 'Vélos adultes 26" à 29"']],
        'siege' => ['accessoire', 'siege_enfant', 'Siège enfant arrière', 'Thule', 'gris', '', 'bon', 'pret', 'local', 'don', 'julie', null, 'accessoire', '#7f8c8d', []],
        'eclairage' => ['accessoire', 'eclairage', 'Kit d\'éclairage à piles', 'Btwin', 'noir', '', 'neuf', 'vente', 'local', 'achat', 'cycles', '12', 'accessoire', '#f39c12', []],
        'sacoche' => ['accessoire', 'sacoche', 'Sacoche de porte-bagages', 'Ortlieb', 'jaune', '', 'bon', 'vente', 'local', 'don', 'julie', '15', 'accessoire', '#f1c40f', []],
        'pompe' => ['accessoire', 'materiel_d_atelier', 'Pompe à pied d\'atelier', 'Topeak', 'noir', '', 'bon', 'indeterminee', 'atelier', 'achat', 'cycles', null, null, '', []],
        'porte_bagages' => ['accessoire', 'porte_bagages', 'Porte-bagages arrière', '', 'noir', '', 'bon', 'vente', 'camionnette', 'recuperation', 'recyclerie', '8', null, '', []],
        'selle' => ['accessoire', 'selle', 'Selle confort', 'Selle Royal', 'noir', '', 'bon', 'vente', 'paul', 'don', 'julie', '10', null, '', []],
    ];

    /** clé => [désignation, catégorie, unité, prix unitaire, seuil d'alerte, [lieu => quantité initiale]]. */
    private const ARTICLES = [
        'chambre_26' => ['Chambre à air 26"', 'chambres_a_air', 'piece', '4.50', '5', ['atelier' => 12, 'local' => 4]],
        'chambre_700' => ['Chambre à air 700 × 35', 'chambres_a_air', 'piece', '4.90', '5', ['atelier' => 8]],
        'chambre_20' => ['Chambre à air 20"', 'chambres_a_air', 'piece', '4.20', '3', ['atelier' => 2]],
        'pneu_26' => ['Pneu 26 × 1,95', 'pneus', 'piece', '14.00', '2', ['atelier' => 5]],
        'pneu_700' => ['Pneu 700 × 35', 'pneus', 'piece', '16.00', '2', ['atelier' => 4, 'garage' => 2]],
        'patins' => ['Patins de frein V-brake (paire)', 'freinage', 'piece', '3.50', '6', ['atelier' => 15]],
        'plaquettes' => ['Plaquettes de frein à disque', 'freinage', 'piece', '7.90', '2', ['atelier' => 3]],
        'cable_frein' => ['Câble de frein', 'freinage', 'piece', '1.80', '10', ['atelier' => 25]],
        'gaine' => ['Gaine de frein', 'freinage', 'metre', '1.20', '5', ['atelier' => 20]],
        'chaine' => ['Chaîne 8 vitesses', 'transmission', 'piece', '12.00', '2', ['atelier' => 6]],
        'cassette' => ['Cassette 8 vitesses 11-32', 'transmission', 'piece', '18.00', '1', ['atelier' => 2]],
        'huile' => ['Huile pour chaîne', 'lubrifiants', 'litre', '9.00', '1', ['atelier' => 2]],
        'degraissant' => ['Dégraissant biodégradable', 'lubrifiants', 'litre', '7.50', '1', ['atelier' => 3]],
        'rustines' => ['Boîte de rustines', 'consommables_atelier', 'piece', '3.00', '3', ['atelier' => 6, 'paul' => 2]],
        'vis_m5' => ['Vis M5 × 10 inox', 'visserie', 'piece', '0.15', '50', ['atelier' => 200]],
        'catadioptres' => ['Catadioptres de roue (paire)', 'autre', 'piece', '2.00', '4', ['atelier' => 3]],
    ];

    /** @var array<string, int> */
    private array $lieux = [];

    /** @var array<string, int> */
    private array $valeurs = [];

    /** @var array<string, Objet> */
    private array $objets = [];

    /** @var array<string, int> */
    private array $articles = [];

    private ContexteDemo $contexte;

    public function __construct(
        private readonly Connexion $connexion,
        private readonly ListeDepot $listes,
        private readonly FamilleDepot $familles,
        private readonly CategorieDepot $categories,
        private readonly ObjetDepot $depotObjets,
        private readonly PretDepot $depotPrets,
        private readonly InterventionDepot $depotInterventions,
        private readonly ArticleDepot $depotArticles,
        private readonly GestionReferentiels $referentiels,
        private readonly GestionObjets $gestionObjets,
        private readonly GestionPrets $prets,
        private readonly GestionInterventions $interventions,
        private readonly GestionArticles $gestionArticles,
        private readonly GestionRegroupements $regroupements,
        private readonly GestionSorties $sorties,
        private readonly GestionConfies $confies,
        private readonly PhotoService $photos,
    ) {
    }

    public function charger(ContexteDemo $c): void
    {
        $this->contexte = $c;
        $benevole = $c->compte(Role::Benevole);
        $gestionnaire = $c->compte(Role::Gestionnaire);
        $this->creerLieux($gestionnaire);
        $this->creerObjets($c, $benevole);
        $this->creerArticles($c, $gestionnaire);
        $this->creerRegroupements($gestionnaire);
        $this->creerPrets($c, $benevole);
        $this->creerInterventions($c, $benevole);
        $this->creerSorties($c, $gestionnaire);
        $this->avancerConfies($benevole);
        $this->etalerDates($c);
    }

    public function donneesReelles(): array
    {
        $reelles = [];
        foreach ([
            'stock.demo.reelles.objets' => 'stock_objets',
            'stock.demo.reelles.articles' => 'stock_articles',
            'stock.demo.reelles.prets' => 'stock_prets',
            'stock.demo.reelles.interventions' => 'stock_interventions',
            'stock.demo.reelles.regroupements' => 'stock_regroupements',
            'stock.demo.reelles.inventaires' => 'stock_inventaires',
        ] as $cle => $table) {
            $reelles[$cle] = (int) $this->connexion->pdo()->query("SELECT COUNT(*) FROM `{$table}` WHERE is_demo = 0")->fetchColumn();
        }

        return $reelles;
    }

    public function marquer(array $comptes): void
    {
        $pdo = $this->connexion->pdo();
        $in = implode(', ', array_map('intval', $comptes));
        $pdo->exec("UPDATE stock_objets SET is_demo = 1 WHERE is_demo = 0 AND cree_par IN ({$in})");
        $pdo->exec("UPDATE stock_mouvements_objets m JOIN stock_objets o ON o.id = m.objet_id SET m.is_demo = 1 WHERE m.is_demo = 0 AND (m.cree_par IN ({$in}) OR o.is_demo = 1)");
        $pdo->exec("UPDATE stock_interventions i JOIN stock_objets o ON o.id = i.objet_id SET i.is_demo = 1 WHERE i.is_demo = 0 AND (i.cree_par IN ({$in}) OR o.is_demo = 1)");
        // Prêt : créé par un compte de démo, ou ne portant que sur des objets de démo.
        $pdo->exec("UPDATE stock_prets p SET p.is_demo = 1 WHERE p.is_demo = 0 AND (p.cree_par IN ({$in})
            OR (EXISTS (SELECT 1 FROM stock_prets_lignes l WHERE l.pret_id = p.id)
                AND NOT EXISTS (SELECT 1 FROM stock_prets_lignes l JOIN stock_objets o ON o.id = l.objet_id WHERE l.pret_id = p.id AND o.is_demo = 0)))");
        $pdo->exec("UPDATE stock_articles SET is_demo = 1 WHERE is_demo = 0 AND cree_par IN ({$in})");
        $pdo->exec("UPDATE stock_mouvements_articles m JOIN stock_articles a ON a.id = m.article_id SET m.is_demo = 1 WHERE m.is_demo = 0 AND (m.cree_par IN ({$in}) OR a.is_demo = 1)");
        $pdo->exec("UPDATE stock_regroupements SET is_demo = 1 WHERE is_demo = 0 AND cree_par IN ({$in})");
        $pdo->exec("UPDATE stock_inventaires i JOIN stock_lieux l ON l.id = i.lieu_id SET i.is_demo = 1 WHERE i.is_demo = 0 AND (i.ouvert_par IN ({$in}) OR l.is_demo = 1)");
        foreach ([
            'stock.objet' => 'stock_objets', 'stock.article' => 'stock_articles',
            'stock.intervention' => 'stock_interventions', 'stock.regroupement' => 'stock_regroupements',
        ] as $type => $table) {
            $this->photos->marquerDemo($type, array_map('intval', $pdo->query("SELECT id FROM `{$table}` WHERE is_demo = 1")->fetchAll(\PDO::FETCH_COLUMN)));
        }
    }

    public function liens(array $tiersDemo): array
    {
        $tiers = [] === $tiersDemo ? '0' : implode(', ', array_map('intval', $tiersDemo));
        $requetes = [
            // Fiches réelles qui pointent vers une fiche de démo (elle disparaîtrait sous elles).
            'stock.demo.liens.objets_lieux' => 'SELECT COUNT(*) FROM stock_objets o JOIN stock_lieux l ON l.id = o.lieu_id WHERE o.is_demo = 0 AND l.is_demo = 1',
            'stock.demo.liens.objets_tiers' => "SELECT COUNT(*) FROM stock_objets WHERE is_demo = 0 AND (provenance_id IN ({$tiers}) OR proprietaire_id IN ({$tiers}))",
            'stock.demo.liens.mouvements_objets' => "SELECT COUNT(*) FROM stock_mouvements_objets WHERE is_demo = 0 AND tiers_id IN ({$tiers})",
            'stock.demo.liens.interventions' => "SELECT COUNT(*) FROM stock_interventions WHERE is_demo = 0 AND demandeur_id IN ({$tiers})",
            'stock.demo.liens.prets_tiers' => "SELECT COUNT(*) FROM stock_prets WHERE is_demo = 0 AND tiers_id IN ({$tiers})",
            'stock.demo.liens.prets_objets' => 'SELECT COUNT(*) FROM stock_prets_lignes l JOIN stock_prets p ON p.id = l.pret_id JOIN stock_objets o ON o.id = l.objet_id WHERE p.is_demo <> o.is_demo',
            'stock.demo.liens.prets_regroupements' => 'SELECT COUNT(*) FROM stock_prets p JOIN stock_regroupements r ON r.id = p.regroupement_id WHERE p.is_demo <> r.is_demo',
            'stock.demo.liens.regroupements' => 'SELECT COUNT(*) FROM stock_regroupements_objets x JOIN stock_regroupements r ON r.id = x.regroupement_id JOIN stock_objets o ON o.id = x.objet_id WHERE r.is_demo <> o.is_demo',
            'stock.demo.liens.articles_lieux' => 'SELECT COUNT(*) FROM stock_articles_quantites q JOIN stock_articles a ON a.id = q.article_id JOIN stock_lieux l ON l.id = q.lieu_id WHERE a.is_demo = 0 AND l.is_demo = 1 AND q.quantite <> 0',
            'stock.demo.liens.mouvements_articles' => "SELECT COUNT(*) FROM stock_mouvements_articles m JOIN stock_articles a ON a.id = m.article_id
                LEFT JOIN stock_interventions i ON i.id = m.intervention_id LEFT JOIN stock_objets o ON o.id = m.objet_source_id
                WHERE m.is_demo <> a.is_demo OR (m.is_demo = 0 AND (i.is_demo = 1 OR o.is_demo = 1 OR m.tiers_id IN ({$tiers})))",
            'stock.demo.liens.consommations' => 'SELECT COUNT(*) FROM stock_interventions_articles x JOIN stock_interventions i ON i.id = x.intervention_id JOIN stock_articles a ON a.id = x.article_id WHERE i.is_demo <> a.is_demo',
            'stock.demo.liens.inventaires' => 'SELECT (SELECT COUNT(*) FROM stock_inventaires_objets x JOIN stock_inventaires i ON i.id = x.inventaire_id JOIN stock_objets o ON o.id = x.objet_id WHERE i.is_demo <> o.is_demo)
                + (SELECT COUNT(*) FROM stock_inventaires_articles x JOIN stock_inventaires i ON i.id = x.inventaire_id JOIN stock_articles a ON a.id = x.article_id WHERE i.is_demo <> a.is_demo)',
            'stock.demo.liens.lieux_tiers' => "SELECT COUNT(*) FROM stock_lieux WHERE is_demo = 0 AND tiers_id IN ({$tiers})",
            // Fiches de démo (créées par un compte de démo) sur une fiche réelle : la supprimer la modifierait.
            'stock.demo.liens.interventions_reelles' => 'SELECT COUNT(*) FROM stock_interventions i JOIN stock_objets o ON o.id = i.objet_id WHERE i.is_demo = 1 AND o.is_demo = 0',
            'stock.demo.liens.mouvements_reels' => 'SELECT COUNT(*) FROM stock_mouvements_objets m JOIN stock_objets o ON o.id = m.objet_id WHERE m.is_demo = 1 AND o.is_demo = 0',
        ];
        $liens = [];
        foreach ($requetes as $cle => $sql) {
            $liens[] = ['cle' => $cle, 'nombre' => (int) $this->connexion->pdo()->query($sql)->fetchColumn()];
        }

        return $liens;
    }

    public function supprimer(): void
    {
        $pdo = $this->connexion->pdo();
        foreach ([
            'DELETE x FROM stock_interventions_articles x JOIN stock_interventions i ON i.id = x.intervention_id WHERE i.is_demo = 1',
            'DELETE x FROM stock_inventaires_objets x JOIN stock_inventaires i ON i.id = x.inventaire_id WHERE i.is_demo = 1',
            'DELETE x FROM stock_inventaires_articles x JOIN stock_inventaires i ON i.id = x.inventaire_id WHERE i.is_demo = 1',
            'DELETE FROM stock_inventaires WHERE is_demo = 1',
            'DELETE x FROM stock_prets_lignes x JOIN stock_prets p ON p.id = x.pret_id WHERE p.is_demo = 1',
            'DELETE FROM stock_prets WHERE is_demo = 1',
            'DELETE x FROM stock_regroupements_objets x JOIN stock_regroupements r ON r.id = x.regroupement_id WHERE r.is_demo = 1',
            'DELETE FROM stock_regroupements WHERE is_demo = 1',
            'DELETE FROM stock_mouvements_articles WHERE is_demo = 1',
            'DELETE x FROM stock_articles_quantites x JOIN stock_articles a ON a.id = x.article_id WHERE a.is_demo = 1',
            'DELETE FROM stock_articles WHERE is_demo = 1',
            'DELETE FROM stock_interventions WHERE is_demo = 1',
            // Sortie d'un objet et mouvement de sortie se référencent : on coupe le lien d'abord.
            'UPDATE stock_objets SET sortie_id = NULL WHERE is_demo = 1',
            'DELETE FROM stock_mouvements_objets WHERE is_demo = 1',
            'DELETE FROM stock_objets WHERE is_demo = 1',
        ] as $sql) {
            $pdo->exec($sql);
        }
        // Un lieu de démo encore cité par l'historique d'une fiche réelle (mouvements, quantité
        // nulle d'une pièce) est conservé, désactivé, et devient un lieu réel : l'historique reste juste.
        $cites = 'EXISTS (SELECT 1 FROM stock_mouvements_objets m WHERE m.lieu_avant_id = l.id OR m.lieu_apres_id = l.id)
            OR EXISTS (SELECT 1 FROM stock_mouvements_articles m WHERE m.lieu_id = l.id OR m.lieu_destination_id = l.id)
            OR EXISTS (SELECT 1 FROM stock_articles_quantites q WHERE q.lieu_id = l.id)
            OR EXISTS (SELECT 1 FROM stock_interventions_articles x WHERE x.lieu_id = l.id)
            OR EXISTS (SELECT 1 FROM stock_inventaires_objets x WHERE x.lieu_destination_id = l.id)';
        $pdo->exec("UPDATE stock_lieux l SET l.is_demo = 0, l.actif = 0 WHERE l.is_demo = 1 AND ({$cites})");
        $pdo->exec('DELETE FROM stock_lieux WHERE is_demo = 1');
    }

    public function apresSuppression(): void
    {
        // La numérotation reprend après le dernier objet réel de chaque famille.
        $this->connexion->pdo()->exec("UPDATE stock_familles f SET f.prochain_numero = 1 + COALESCE((SELECT MAX(CAST(SUBSTRING_INDEX(o.code, '-', -1) AS UNSIGNED))
            FROM stock_objets o WHERE o.famille_id = f.id), 0)");
    }

    private function creerLieux(Utilisateur $auteur): void
    {
        foreach (self::LIEUX as $cle => [$nom, $type]) {
            [$id, $erreurs] = $this->referentiels->creerLieu(['nom' => $nom, 'type' => (string) $this->valeur('stock.type_lieu', $type)], $auteur);
            if (null === $id) {
                throw new \LogicException('Lieu de démo refusé : '.$cle.' '.json_encode($erreurs));
            }
            $this->lieux[$cle] = (int) $id;
        }
        // Les lieux n'ont pas d'auteur : on les marque dès leur création.
        $this->connexion->pdo()->exec('UPDATE stock_lieux SET is_demo = 1 WHERE id IN ('.implode(', ', $this->lieux).')');
    }

    private function creerObjets(ContexteDemo $c, Utilisateur $auteur): void
    {
        foreach (self::OBJETS as $cle => [$famille, $categorie, $designation, $marque, $couleur, $taille, $etat, $destination, $lieu, $mode, $tiers, $prix, $image, $teinte, $champs]) {
            $f = $this->familles->parCode($famille) ?? throw new \LogicException('Famille absente : '.$famille);
            $categorieId = 0;
            foreach ($this->categories->deLaFamille($f->id) as $cat) {
                if ($cat->code === $categorie) {
                    $categorieId = $cat->id;
                }
            }
            $confie = 'confie' === $mode;
            [$objet, $erreurs] = $this->gestionObjets->creer($f, [
                'categorie' => (string) $categorieId, 'designation' => $designation, 'marque' => $marque, 'modele' => '', 'couleur' => $couleur,
                'taille' => $taille, 'etat' => (string) $this->valeur('stock.etat', $etat), 'destination' => (string) $this->valeur('stock.destination', $destination),
                'lieu' => (string) $this->lieux[$lieu], 'date_entree' => $c->jour(), 'mode_entree' => (string) $this->valeur('stock.mode_entree', $mode),
                'provenance' => null !== $tiers && !$confie ? (string) $c->tiers($tiers) : '', 'proprietaire' => $confie && null !== $tiers ? (string) $c->tiers($tiers) : '',
                'prix_vente_envisage' => $prix ?? '', 'commentaire' => 'Fiche de démonstration.', 'cp' => $champs,
            ], $auteur);
            if (null === $objet) {
                throw new \LogicException('Objet de démo refusé : '.$cle.' '.json_encode($erreurs));
            }
            $this->objets[$cle] = $objet;
            if (null !== $image) {
                $chemin = ImagesDemo::png($image, $teinte);
                try {
                    $this->photos->ajouter('stock.objet', $objet->id, $objet->code, ['tmp_name' => $chemin, 'name' => $cle.'.png', 'error' => UPLOAD_ERR_OK, 'size' => (int) filesize($chemin)], $auteur, false);
                } finally {
                    @unlink($chemin);
                }
            }
        }
    }

    private function creerArticles(ContexteDemo $c, Utilisateur $auteur): void
    {
        foreach (self::ARTICLES as $cle => [$designation, $categorie, $unite, $prix, $seuil, $quantites]) {
            $premier = array_key_first($quantites);
            [$id, $erreurs] = $this->gestionArticles->creer([
                'designation' => $designation, 'categorie' => (string) $this->valeur('stock.categorie_article', $categorie),
                'unite' => (string) $this->valeur('stock.unite', $unite), 'etat' => 'neuf', 'prix_unitaire' => $prix, 'seuil_alerte' => $seuil,
                'quantite_initiale' => (string) $quantites[$premier], 'lieu_initial' => (string) $this->lieux[$premier],
            ], $auteur);
            if (null === $id) {
                throw new \LogicException('Pièce de démo refusée : '.$cle.' '.json_encode($erreurs));
            }
            $this->articles[$cle] = (int) $id;
            foreach (\array_slice($quantites, 1, null, true) as $lieu => $quantite) {
                $this->mouvementArticle($cle, TypeMouvementArticle::Entree, ['lieu' => (string) $this->lieux[$lieu], 'quantite' => (string) $quantite, 'tiers' => (string) $c->tiers('cycles')], $auteur);
            }
        }
        // Une livraison du fournisseur, une vente et un don de pièces.
        $this->mouvementArticle('chambre_26', TypeMouvementArticle::Entree, ['lieu' => (string) $this->lieux['atelier'], 'quantite' => '10', 'tiers' => (string) $c->tiers('cycles'), 'prix_total' => '42,00'], $auteur);
        $this->mouvementArticle('pneu_26', TypeMouvementArticle::Sortie, ['lieu' => (string) $this->lieux['atelier'], 'quantite' => '1', 'type_sortie' => (string) $this->valeur('stock.type_sortie', 'vendu'), 'tiers' => (string) $c->tiers('claire')], $auteur);
        $this->mouvementArticle('rustines', TypeMouvementArticle::Sortie, ['lieu' => (string) $this->lieux['atelier'], 'quantite' => '2', 'type_sortie' => (string) $this->valeur('stock.type_sortie', 'donne'), 'tiers' => (string) $c->tiers('recyclerie')], $auteur);
    }

    /** @param array<string, string> $saisie */
    private function mouvementArticle(string $cle, TypeMouvementArticle $type, array $saisie, Utilisateur $auteur): void
    {
        $article = $this->depotArticles->parId($this->articles[$cle]) ?? throw new \LogicException('Pièce absente : '.$cle);
        $erreurs = $this->gestionArticles->mouvement($article, $type, $saisie + ['version' => (string) $article->version], $auteur);
        if ([] !== $erreurs) {
            throw new \LogicException('Mouvement de démo refusé : '.$cle.' '.json_encode($erreurs));
        }
    }

    private function creerRegroupements(Utilisateur $auteur): void
    {
        foreach ([
            [TypeRegroupement::Ensemble, 'Kit cargo famille', 'Biporteur, deux casques et un antivol, prêtés ensemble.', ['cargo', 'casque_rouge', 'casque_enfant', 'antivol']],
            [TypeRegroupement::Lot, 'Bourse aux vélos de printemps', 'Vélos enfants révisés pour la bourse aux vélos.', ['enfant_rouge', 'enfant_bleu', 'enfant_jaune', 'enfant_violet', 'enfant_vert']],
        ] as [$type, $nom, $description, $cles]) {
            [$regroupement, $erreurs] = $this->regroupements->creer($type, ['nom' => $nom, 'description' => $description], $auteur);
            if (null === $regroupement) {
                throw new \LogicException('Regroupement de démo refusé : '.$nom.' '.json_encode($erreurs));
            }
            $this->regroupements->ajouterObjets($regroupement, implode(' ', array_map(fn (string $k): string => $this->objets[$k]->code, $cles)), $auteur);
        }
    }

    private function creerPrets(ContexteDemo $c, Utilisateur $auteur): void
    {
        $quinzaine = $c->jour('+14 days');
        $this->pret(['vae_samedi', 'siege'], 'marc', $c->jour(), $quinzaine, $auteur, ['caution_montant' => '150', 'caution_mode' => (string) $this->valeur('stock.mode_caution', 'cheque')]);
        $this->pret(['vae_o2'], 'sophie', $c->jour(), $quinzaine, $auteur);
        $this->pret(['pliant'], 'ahmed', $c->jour('+3 days'), $c->jour('+10 days'), $auteur);
        $kit = $this->connexion->pdo()->query("SELECT code FROM stock_regroupements WHERE nom = 'Kit cargo famille' ORDER BY id DESC LIMIT 1")->fetchColumn();
        $this->pret(['cargo', 'casque_rouge', 'casque_enfant', 'antivol'], 'lucas', $c->jour(), $c->jour('+5 days'), $auteur, ['ensemble' => (string) $kit]);
        // Un prêt terminé, pour l'historique.
        $fini = $this->pret(['vtt_gris'], 'ahmed', $c->jour(), $quinzaine, $auteur);
        $pret = $this->depotPrets->parId($fini) ?? throw new \LogicException('Prêt absent.');
        $lignes = array_map(static fn (array $l): string => (string) $l['id'], $this->depotPrets->lignes($fini));
        [$erreurs] = $this->prets->retourner($pret, ['version' => (string) $pret->version, 'lignes' => $lignes,
            'etat' => array_fill_keys($lignes, (string) $this->valeur('stock.etat', 'bon'))], $auteur);
        if ([] !== $erreurs) {
            throw new \LogicException('Retour de démo refusé : '.json_encode($erreurs));
        }
    }

    /**
     * @param list<string> $cles
     * @param array<string, string> $autres
     */
    private function pret(array $cles, string $tiers, string $debut, string $retour, Utilisateur $auteur, array $autres = []): int
    {
        [$id, $erreurs] = $this->prets->creer($autres + [
            'objets' => array_map(fn (string $k): string => $this->objets[$k]->code, $cles),
            'emprunteur' => (string) $this->contexte->tiers($tiers), 'date_debut' => $debut, 'date_retour_prevue' => $retour,
        ], $auteur);
        if (null === $id) {
            throw new \LogicException('Prêt de démo refusé : '.json_encode($erreurs));
        }

        return (int) $id;
    }

    private function creerInterventions(ContexteDemo $c, Utilisateur $auteur): void
    {
        $route = $this->signaler('route', 'Freins inefficaces, câbles à changer.', 'reparation', 'urgent', true, $auteur);
        $intervention = $this->intervention($route);
        $this->interventions->prendre($intervention, ['version' => (string) $intervention->version], $auteur);
        $this->signaler('randonneuse', 'Éclairage à refaire et révision générale.', 'revision', 'a_prevoir', true, $auteur);

        // Révision terminée, avec les pièces consommées.
        $revision = $this->signaler('ville_elops', 'Révision complète avant la vente.', 'revision', 'important', true, $auteur);
        $intervention = $this->intervention($revision);
        $this->interventions->prendre($intervention, ['version' => (string) $intervention->version], $auteur);
        foreach (['chambre_700' => '2', 'patins' => '2', 'cable_frein' => '1'] as $article => $quantite) {
            $erreurs = $this->gestionArticles->consommer($this->intervention($revision), [
                'piece' => $this->articles[$article].':'.$this->lieux['atelier'], 'quantite' => $quantite,
            ], $auteur);
            if ([] !== $erreurs) {
                throw new \LogicException('Consommation de démo refusée : '.json_encode($erreurs));
            }
        }
        $intervention = $this->intervention($revision);
        $erreurs = $this->interventions->cloturer($intervention, [
            'version' => (string) $intervention->version, 'temps_passe' => '1h30', 'commentaire_cloture' => 'Chambres à air, patins et câble changés.',
            'etat_apres' => (string) $this->valeur('stock.etat', 'bon'),
        ], $auteur);
        if ([] !== $erreurs) {
            throw new \LogicException('Clôture de démo refusée : '.json_encode($erreurs));
        }
    }

    private function signaler(string $cle, string $description, string $type, string $priorite, bool $bloquante, Utilisateur $auteur): int
    {
        $objet = $this->depotObjets->parId($this->objets[$cle]->id) ?? throw new \LogicException('Objet absent : '.$cle);
        [$id, $erreurs] = $this->interventions->signaler($objet, [
            'description' => $description, 'type' => (string) $this->valeur('stock.type_intervention', $type),
            'priorite' => (string) $this->valeur('stock.priorite', $priorite), 'bloquante' => $bloquante ? '1' : '',
        ], $auteur);
        if (null === $id) {
            throw new \LogicException('Intervention de démo refusée : '.$cle.' '.json_encode($erreurs));
        }

        return (int) $id;
    }

    private function creerSorties(ContexteDemo $c, Utilisateur $auteur): void
    {
        foreach ([
            ['vintage', 'vendu', 'claire', '60', '-12 days'],
            ['vtt_ado', 'vendu', 'claire', '40', '-30 days'],
            ['hollandais', 'donne', 'emma', '', '-20 days'],
            ['cadre_fissure', 'detruit', null, '', '-45 days'],
        ] as [$cle, $type, $tiers, $prix, $quand]) {
            $objet = $this->depotObjets->parId($this->objets[$cle]->id) ?? throw new \LogicException('Objet absent : '.$cle);
            $erreurs = $this->sorties->sortir($objet, [
                'type_sortie' => (string) $this->valeur('stock.type_sortie', $type), 'tiers' => null === $tiers ? '' : (string) $c->tiers($tiers),
                'prix' => $prix, 'date' => $c->jour($quand), 'motif' => 'detruit' === $type ? 'Cadre fissuré, irréparable.' : '', 'version' => (string) $objet->version,
            ], $auteur);
            if ([] !== $erreurs) {
                throw new \LogicException('Sortie de démo refusée : '.$cle.' '.json_encode($erreurs));
            }
        }
    }

    private function avancerConfies(Utilisateur $auteur): void
    {
        foreach (['vtt_sophie' => [ActionConfie::Commencer], 'velo_ahmed' => [ActionConfie::Commencer, ActionConfie::Terminer]] as $cle => $actions) {
            foreach ($actions as $action) {
                $objet = $this->depotObjets->parId($this->objets[$cle]->id) ?? throw new \LogicException('Objet absent : '.$cle);
                $erreurs = $this->confies->avancer($objet, $action, ['version' => (string) $objet->version], $auteur);
                if ([] !== $erreurs) {
                    throw new \LogicException('Atelier participatif de démo refusé : '.$cle.' '.json_encode($erreurs));
                }
            }
        }
    }

    /** Étale les dates dans le passé : entrées sur six mois, prêts en cours et en retard. */
    private function etalerDates(ContexteDemo $c): void
    {
        $pdo = $this->connexion->pdo();
        $rang = 0;
        foreach ($this->objets as $objet) {
            $jours = 12 + (($rang++ * 37) % 170);
            $pdo->prepare('UPDATE stock_objets SET date_entree = :jour, cree_le = :quand WHERE id = :id')
                ->execute(['jour' => $c->jour('-'.$jours.' days'), 'quand' => $c->jour('-'.$jours.' days').' 10:00:00', 'id' => $objet->id]);
        }
        foreach ([['vae_samedi', '-6 days', '+8 days'], ['vae_o2', '-20 days', '-5 days'], ['cargo', '-2 days', '+5 days'], ['vtt_gris', '-40 days', '-30 days']] as [$cle, $debut, $retour]) {
            $pdo->prepare('UPDATE stock_prets p JOIN stock_prets_lignes l ON l.pret_id = p.id SET p.date_debut = :debut, p.date_retour_prevue = :retour,
                    p.remis_le = IF(p.remis_le IS NULL, NULL, :remis), p.cree_le = :cree WHERE l.objet_id = :objet')
                ->execute(['debut' => $c->jour($debut), 'retour' => $c->jour($retour), 'remis' => $c->jour($debut).' 14:00:00', 'cree' => $c->jour($debut).' 14:00:00', 'objet' => $this->objets[$cle]->id]);
        }
        $pdo->prepare('UPDATE stock_prets_lignes SET date_retour_effective = :jour WHERE objet_id = :objet AND date_retour_effective IS NOT NULL')
            ->execute(['jour' => $c->jour('-31 days'), 'objet' => $this->objets['vtt_gris']->id]);
    }

    private function intervention(int $id): \PortailAsso\Modules\Stock\Domain\Intervention\Intervention
    {
        return $this->depotInterventions->parId($id) ?? throw new \LogicException('Intervention absente : '.$id);
    }

    private function valeur(string $liste, string $code): int
    {
        if (!isset($this->valeurs[$liste.':'.$code])) {
            foreach ($this->listes->valeursActives($liste) as $v) {
                $this->valeurs[$liste.':'.$v->code] = $v->id;
            }
        }

        return $this->valeurs[$liste.':'.$code] ?? throw new \LogicException('Valeur absente : '.$liste.' '.$code);
    }
}
