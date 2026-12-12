<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Demo;

use Blobora\Core\Domain\Demo\ContexteDemo;
use Blobora\Core\Domain\Demo\JeuDemoInterface;
use Blobora\Core\Domain\Enfant\EnfantsInterface;
use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\ListeDepot;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Coffre_jouets\Infrastructure\CoffreDepot;
use Blobora\Modules\Coffre_jouets\Infrastructure\JouetDepot;
use Blobora\Modules\Coffre_jouets\Service\GestionCoffres;
use Blobora\Modules\Coffre_jouets\Service\GestionJouets;
use Blobora\Modules\Coffre_jouets\Service\GestionPrets;
use Blobora\Modules\Coffre_jouets\Service\Proches;

/**
 * Démonstration du Coffre à jouets (modules/coffre_jouets/SPECIFICATION.md §10) :
 * un coffre par enfant de démonstration (module Famille, par le contrat du noyau),
 * cinq proches, une trentaine de jouets sur deux ans, un transfert, une sortie et
 * deux fiches à compléter. Tout passe par les services, comme une saisie réelle.
 */
final class JeuDemoCoffre implements JeuDemoInterface
{
    /** Proches de démonstration : prénom, nom. */
    private const PROCHES = [['Mamie', 'Duval'], ['Papi', 'Duval'], ['Tata', 'Martin'], ['Parrain', 'Leroy'], ['Marraine', 'Petit']];

    /** Jouets : nom, marque, catégorie, état, image, prix en euros, prix indicatif, occasion, proches (rangs) ou null (achat direct). */
    private const JOUETS = [
        ['Château fort à construire', 'Briquetout', 'Construction', 'Complet', 'briques', '59,90', '79,90', 'Noël', [0, 1]],
        ['Ballon de football', 'Sportif', 'Plein air', 'Très bon état', 'ballon', '12,00', null, 'Sans occasion', null],
        ['Ours en peluche', 'Doudoux', 'Éveil', 'Très bon état', 'peluche', '24,90', null, 'Anniversaire', [2]],
        ['Voiture de course télécommandée', 'Turbo', 'Plein air', 'Complet', 'voiture', '45,00', '49,00', 'Anniversaire', [3]],
        ['Jeu de dames', 'Ludo', 'Société', 'Complet', 'jeu', '15,00', null, 'Noël', [4]],
        ['Garage à étages', 'Turbo', 'Construction', 'Pièces manquantes', 'boite', '8,00', '39,90', 'Sans occasion', null],
        ['Lapin musical', 'Doudoux', 'Éveil', 'Neuf', 'peluche', '19,90', null, 'Pâques', [0]],
        ['Fusée à construire', 'Briquetout', 'Construction', 'Complet', 'briques', '34,90', '34,90', 'Récompense', null],
        ['Jeu de l\'oie', 'Ludo', 'Société', 'Très bon état', 'jeu', '9,90', null, 'Sans occasion', [1]],
        ['Camion de pompiers', 'Turbo', 'Figurines', 'À réparer', 'voiture', '22,00', null, 'Noël', [2, 3]],
        ['Ballon sauteur', 'Sportif', 'Plein air', 'Très bon état', 'ballon', '14,50', null, 'Anniversaire', [4]],
        ['Ferme et ses animaux', 'Briquetout', 'Figurines', 'Complet', 'boite', '42,00', '54,90', 'Noël', [0, 1, 2]],
        ['Puzzle 100 pièces', 'Ludo', 'Société', 'Pièces manquantes', 'jeu', '6,00', null, 'Sans occasion', null],
        ['Girafe d\'éveil', 'Doudoux', 'Éveil', 'Très bon état', 'peluche', '12,90', null, 'Anniversaire', [3]],
        ['Pont-levis à construire', 'Briquetout', 'Construction', 'Complet', 'briques', '27,50', '29,90', 'Récompense', null],
        ['Dînette en bois', 'Ludo', 'Autre', 'Très bon état', 'boite', '35,00', null, 'Noël', [4]],
        ['Tracteur à pédales', 'Turbo', 'Plein air', 'Très bon état', 'voiture', '60,00', '119,00', 'Anniversaire', [0, 1]],
        ['Mémo des animaux', 'Ludo', 'Société', 'Complet', 'jeu', '11,00', null, 'Pâques', [2]],
        ['Chevalier et son cheval', 'Briquetout', 'Figurines', 'Complet', 'briques', '9,90', null, 'Récompense', null],
        ['Ballon de basket', 'Sportif', 'Plein air', 'Très bon état', 'ballon', '18,00', null, 'Sans occasion', null],
        ['Doudou chat', 'Doudoux', 'Éveil', 'Très bon état', 'peluche', '16,00', null, 'Anniversaire', [3]],
        ['Circuit de billes', 'Briquetout', 'Construction', 'Pièces manquantes', 'briques', '25,00', '44,90', 'Noël', [4]],
        ['Jeu des petits chevaux', 'Ludo', 'Société', 'Très bon état', 'jeu', '13,90', null, 'Noël', [0]],
        ['Ambulance', 'Turbo', 'Figurines', 'Complet', 'voiture', '17,00', null, 'Sans occasion', null],
        ['Cerf-volant', 'Sportif', 'Plein air', 'Neuf', 'boite', '21,00', null, 'Anniversaire', [1, 2]],
        ['Marionnette loup', 'Doudoux', 'Autre', 'Très bon état', 'peluche', '14,00', null, 'Récompense', null],
        ['Bateau pirate', 'Briquetout', 'Construction', 'Complet', 'briques', '49,00', '69,90', 'Noël', [3, 4]],
        ['Toupie lumineuse', 'Ludo', 'Autre', 'Très bon état', 'boite', '7,50', null, 'Sans occasion', null],
    ];

    public function __construct(
        private readonly GestionJouets $jouets,
        private readonly GestionCoffres $coffres,
        private readonly CoffreDepot $depotCoffres,
        private readonly JouetDepot $depotJouets,
        private readonly Proches $proches,
        private readonly EnfantsInterface $enfants,
        private readonly ListeDepot $listes,
        private readonly PhotoService $photos,
        private readonly Connexion $connexion,
        private readonly GestionPrets $prets,
    ) {
    }

    public function charger(ContexteDemo $c): void
    {
        $parent = $c->compte(Role::Contributeur);
        $gestionnaire = $c->compte(Role::Gestionnaire);
        $pdo = $this->connexion->pdo();

        // Coffres : un par enfant de démonstration (si Famille est actif), plus le coffre commun existant.
        $coffres = [];
        if ($this->enfants->disponible()) {
            foreach ($this->enfants->visibles($gestionnaire) as $enfant) {
                if (!$enfant->actif || null !== $this->depotCoffres->actifDeLEnfant($enfant->id)) {
                    continue;
                }
                $erreurs = $this->coffres->creer(['enfant_id' => (string) $enfant->id, 'couleur' => $enfant->couleur], $gestionnaire);
                if ([] !== $erreurs) {
                    throw new \LogicException('Coffre de démo refusé : '.json_encode($erreurs));
                }
                $id = (int) $this->depotCoffres->actifDeLEnfant($enfant->id);
                $pdo->prepare('UPDATE coffre_jouets_coffres SET is_demo = 1 WHERE id = :id')->execute(['id' => $id]);
                $coffres[] = $id;
            }
        }
        $coffres[] = $this->depotCoffres->commun();

        // Proches, créés comme par un parent (la démo marque d'elle-même les tiers de ses comptes).
        $proches = [];
        foreach (self::PROCHES as [$prenom, $nom]) {
            [$tiers, $erreurs] = $this->proches->creerRapide(['proche_prenom' => $prenom, 'proche_nom' => $nom, 'proche_informee' => '1', 'proche_confirmer_doublon' => '1'], $parent);
            if (null === $tiers) {
                throw new \LogicException('Proche de démo refusé : '.json_encode($erreurs));
            }
            $proches[] = $tiers;
        }

        $valeur = fn (string $liste, string $libelle): string => (string) ($this->idValeur($liste, $libelle) ?? '');
        $codes = [];
        foreach (self::JOUETS as $n => [$nom, $marque, $categorie, $etat, $image, $prix, $indicatif, $occasion, $offertPar]) {
            $saisie = [
                'nom' => $nom, 'marque' => $marque, 'coffre_id' => (string) $coffres[$n % \count($coffres)],
                'categorie_id' => $valeur('coffre_jouets.categorie', $categorie), 'etat_id' => $valeur('coffre_jouets.etat', $etat),
                'occasion_id' => $valeur('coffre_jouets.occasion', $occasion), 'mode_acquisition' => null === $indicatif && null === $offertPar ? 'occasion' : 'neuf',
                'prix_acquisition' => $prix, 'prix_indicatif' => $indicatif ?? '',
                'obtention' => $c->jour('-'.(700 - $n * 24).' days'),
            ];
            // Deux fiches à compléter : ni catégorie, ni prix, ni origine, ni photo.
            $incomplet = \in_array($n, [12, 27], true);
            if ($incomplet) {
                $saisie = ['nom' => $nom, 'coffre_id' => $saisie['coffre_id']];
            } elseif (null === $offertPar) {
                $saisie['achat_direct'] = '1';
            } else {
                $saisie['proches'] = array_map(static fn (int $rang): string => (string) $proches[$rang], $offertPar);
            }
            [$code, $erreurs] = $this->jouets->creer($saisie, $parent);
            if (null === $code) {
                throw new \LogicException('Jouet de démo refusé : '.json_encode($erreurs));
            }
            $codes[$n] = $code;
            if (!$incomplet) {
                $this->photo((string) $code, $image, $parent);
            }
        }

        // Un transfert (le jouet passe au coffre suivant) et une sortie (donné).
        if (\count($coffres) > 1) {
            $jouet = $this->depotJouets->parCode($codes[0]);
            if (null !== $jouet) {
                $destination = $coffres[1] === (int) $jouet['coffre_id'] ? $coffres[0] : $coffres[1];
                $this->jouets->transferer([$jouet], $destination, 'Le grand frère n\'y joue plus.', $parent);
            }
        }
        $sorti = $this->depotJouets->parCode($codes[5]);
        if (null !== $sorti) {
            $this->jouets->sortir((int) $sorti['id'], ['type' => 'donne', 'motif_id' => (string) ($this->idValeur('coffre_jouets.motif_sortie', 'Trop petit') ?? ''),
                'commentaire' => 'Donné à la ludothèque.'], $parent);
        }

        // Un prêt en retard (JOU-05) : visible dans « Prêts », sur l'accueil et dans « À faire ».
        $prete = $this->depotJouets->parCode($codes[8]);
        if (null !== $prete) {
            $aujourdhui = GestionJouets::aujourdhui();
            $this->prets->preter([$prete], ['tiers_id' => (string) $proches[0], 'date_debut' => $aujourdhui->modify('-40 days')->format('Y-m-d'),
                'retour_prevu' => $aujourdhui->modify('-10 days')->format('Y-m-d'), 'commentaire' => 'Pour les vacances.'], $parent, false);
        }
    }

    public function donneesReelles(): array
    {
        return ['coffre_jouets.demo.reelles.jouets' => (int) $this->connexion->pdo()->query('SELECT COUNT(*) FROM coffre_jouets_jouets WHERE is_demo = 0')->fetchColumn()];
    }

    public function marquer(array $comptes): void
    {
        $in = [] === $comptes ? '0' : implode(', ', array_map('intval', $comptes));
        $pdo = $this->connexion->pdo();
        $pdo->exec("UPDATE coffre_jouets_jouets SET is_demo = 1 WHERE is_demo = 0 AND cree_par IN ({$in})");
        $pdo->exec('UPDATE coffre_jouets_mouvements m JOIN coffre_jouets_jouets j ON j.id = m.jouet_id SET m.is_demo = 1 WHERE j.is_demo = 1');
        $ids = array_map('intval', $pdo->query('SELECT id FROM coffre_jouets_jouets WHERE is_demo = 1')->fetchAll(\PDO::FETCH_COLUMN));
        foreach (GestionJouets::NATURES as $type) {
            $this->photos->marquerDemo($type, $ids);
        }
    }

    public function liens(array $tiersDemo): array
    {
        $in = [] === $tiersDemo ? '0' : implode(', ', array_map('intval', $tiersDemo));
        $pdo = $this->connexion->pdo();

        return [
            // Un jouet réel dans un coffre de démo, ou offert par un proche de démo : supprimer la démo modifierait une fiche réelle.
            ['cle' => 'coffre_jouets.demo.liens.jouets', 'nombre' => (int) $pdo->query("SELECT COUNT(DISTINCT j.id) FROM coffre_jouets_jouets j
                LEFT JOIN coffre_jouets_coffres c ON c.id IN (j.coffre_id, j.coffre_initial_id) AND c.is_demo = 1
                LEFT JOIN coffre_jouets_proches p ON p.jouet_id = j.id AND p.tiers_id IN ({$in})
                WHERE j.is_demo = 0 AND (c.id IS NOT NULL OR p.jouet_id IS NOT NULL OR j.sortie_tiers_id IN ({$in}))")->fetchColumn()],
        ];
    }

    public function supprimer(): void
    {
        $pdo = $this->connexion->pdo();
        foreach (['coffre_jouets_prets', 'coffre_jouets_mouvements', 'coffre_jouets_proches'] as $table) {
            $pdo->exec("DELETE x FROM `{$table}` x JOIN coffre_jouets_jouets j ON j.id = x.jouet_id WHERE j.is_demo = 1");
        }
        $pdo->exec('DELETE FROM coffre_jouets_jouets WHERE is_demo = 1');
        $pdo->exec('DELETE FROM coffre_jouets_coffres WHERE is_demo = 1 AND commun = 0');
    }

    public function apresSuppression(): void
    {
    }

    private function idValeur(string $liste, string $libelle): ?int
    {
        foreach ($this->listes->valeursActives($liste) as $v) {
            if ($v->libelle === $libelle) {
                return $v->id;
            }
        }

        return null;
    }

    private function photo(string $code, string $image, \Blobora\Core\Domain\Securite\Utilisateur $auteur): void
    {
        $jouet = $this->depotJouets->parCode($code);
        if (null === $jouet) {
            return;
        }
        $teintes = ['#be185d', '#0e7490', '#9a4d00', '#2f6f5e', '#6d28d9', '#b42318'];
        $chemin = ImagesJouets::png($image, $teintes[crc32($code) % \count($teintes)]);
        try {
            $this->jouets->ajouterMedias($jouet, 'photo', [['tmp_name' => $chemin, 'name' => $image.'.png', 'error' => UPLOAD_ERR_OK, 'size' => (int) filesize($chemin)]], $auteur, false);
        } finally {
            @unlink($chemin);
        }
    }
}
