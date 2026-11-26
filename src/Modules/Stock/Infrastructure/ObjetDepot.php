<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Infrastructure;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Service\ChampsPersonnalises;
use PortailAsso\Modules\Stock\Domain\Disponibilite;
use PortailAsso\Modules\Stock\Domain\EtapeConfie;
use PortailAsso\Modules\Stock\Domain\Objet;
use PortailAsso\Modules\Stock\Domain\SaisieObjet;

/** Table `stock_objets` : lecture, écriture, recherche et filtres. */
final class ObjetDepot
{
    public const PAR_PAGE = 50;

    /** Filtres reconnus par rechercher(), tous facultatifs. */
    /** `vue` : vide = en stock (sortis masqués), « archives » = sortis seulement, « tous ». `type_sortie` : archives. */
    public const FILTRES = ['q', 'famille', 'categorie', 'etat', 'destination', 'lieu', 'du', 'au', 'vue', 'type_sortie', 'a_completer'];

    private const COLONNES = 'id, code, famille_id, categorie_id, designation, marque, modele, couleur, numero_serie, numero_marquage, taille, '
        .'etat_id, destination_id, detention, lieu_id, date_entree, mode_entree_id, prix_vente_envisage, commentaire, disponibilite_cache, version, supprime_le, provenance_id, proprietaire_id, confie_etape, don_propose_le, don_propose_par, sortie_id, champs_perso, a_completer';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function parCode(string $code): ?Objet
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.' FROM stock_objets WHERE code = :code');
        $requete->execute(['code' => $code]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? self::hydrater($ligne) : null;
    }

    /**
     * Verrouille les objets jusqu'à la fin de la transaction (prêt : vérification
     * de disponibilité puis écriture sans qu'un autre prêt s'intercale).
     *
     * @param list<int> $ids
     */
    public function verrouiller(array $ids): void
    {
        if ([] === $ids) {
            return;
        }
        $marques = implode(', ', array_fill(0, \count($ids), '?'));
        $this->connexion->pdo()->prepare("SELECT id FROM stock_objets WHERE id IN ({$marques}) ORDER BY id FOR UPDATE")->execute(array_values($ids));
    }

    /** État physique constaté (retour de prêt) ; la version change, comme pour une correction. */
    public function changerEtat(int $id, int $etatId): void
    {
        $this->connexion->pdo()->prepare('UPDATE stock_objets SET etat_id = :etat, version = version + 1 WHERE id = :id')->execute(['id' => $id, 'etat' => $etatId]);
    }

    /**
     * Objets de familles prêtables, disponibles, pour la liste de choix du formulaire de prêt.
     *
     * @return list<array{code: string, designation: string}>
     */
    public function pretables(int $limite = 500): array
    {
        $requete = $this->connexion->pdo()->query('SELECT o.code, o.designation FROM stock_objets o JOIN stock_familles f ON f.id = o.famille_id '
            ."WHERE f.pretable = 1 AND o.disponibilite_cache = 'disponible' AND o.a_completer = 0 AND o.supprime_le IS NULL ORDER BY o.code LIMIT ".$limite);

        return array_map(static fn (array $l): array => ['code' => (string) $l['code'], 'designation' => (string) $l['designation']], $requete ? $requete->fetchAll(\PDO::FETCH_ASSOC) : []);
    }

    /**
     * Tous les objets, par lots (contrôles de maintenance sur de gros volumes).
     *
     * @return \Generator<int, Objet>
     */
    public function tous(int $lot = 1000): \Generator
    {
        $dernier = 0;
        do {
            $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.' FROM stock_objets WHERE id > :dernier ORDER BY id LIMIT '.max(1, $lot));
            $requete->execute(['dernier' => $dernier]);
            $lignes = array_values(array_filter($requete->fetchAll(), 'is_array'));
            foreach ($lignes as $ligne) {
                $objet = self::hydrater($ligne);
                $dernier = $objet->id;
                yield $objet->id => $objet;
            }
        } while (\count($lignes) === $lot);
    }

    /** Lieu du dernier objet enregistré par ce compte (lieu proposé à l'ajout rapide), ou null. */
    public function dernierLieuDe(int $utilisateurId): ?int
    {
        $requete = $this->connexion->pdo()->prepare('SELECT lieu_id FROM stock_objets WHERE cree_par = :auteur AND supprime_le IS NULL ORDER BY id DESC LIMIT 1');
        $requete->execute(['auteur' => $utilisateurId]);
        $lieu = $requete->fetchColumn();

        return false === $lieu ? null : (int) $lieu;
    }

    /** Marque ou démarque une fiche « à compléter » (ADR 0027). */
    public function definirACompleter(int $id, bool $aCompleter): void
    {
        $this->connexion->pdo()->prepare('UPDATE stock_objets SET a_completer = :valeur WHERE id = :id')->execute(['id' => $id, 'valeur' => $aCompleter ? 1 : 0]);
    }

    /** Objets en stock (ni sortis ni à la corbeille) encore « à compléter ». */
    public function nombreACompleter(): int
    {
        return (int) $this->connexion->pdo()->query("SELECT COUNT(*) FROM stock_objets WHERE a_completer = 1 AND supprime_le IS NULL AND disponibilite_cache <> 'sorti'")->fetchColumn();
    }

    public function parId(int $id): ?Objet
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.' FROM stock_objets WHERE id = :id');
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? self::hydrater($ligne) : null;
    }

    public function creer(string $code, int $familleId, SaisieObjet $s, int $auteurId, Disponibilite $disponibilite): int
    {
        $pdo = $this->connexion->pdo();
        $pdo->prepare('INSERT INTO stock_objets (code, famille_id, categorie_id, designation, marque, modele, couleur, numero_serie, numero_marquage, taille, '
            .'etat_id, destination_id, lieu_id, date_entree, mode_entree_id, prix_vente_envisage, commentaire, provenance_id, proprietaire_id, detention, confie_etape, '
            .'champs_perso, recherche_texte, disponibilite_cache, cree_par) '
            .'VALUES (:code, :famille, :categorie, :designation, :marque, :modele, :couleur, :serie, :marquage, :taille, '
            .':etat, :destination, :lieu, :date_entree, :mode_entree, :prix, :commentaire, :provenance, :proprietaire, :detention, :etape, :champs, :recherche, :disponibilite, :auteur)')
            ->execute(['code' => $code, 'famille' => $familleId, 'auteur' => $auteurId, 'disponibilite' => $disponibilite->value,
                'detention' => null === $s->proprietaireId ? 'association' : 'confie', 'etape' => null === $s->proprietaireId ? null : EtapeConfie::Depose->value] + self::valeurs($code, $s));

        return (int) $pdo->lastInsertId();
    }

    /** @return bool false si la version a changé entre-temps */
    public function modifier(Objet $objet, int $version, SaisieObjet $s): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE stock_objets SET categorie_id = :categorie, designation = :designation, marque = :marque, modele = :modele, '
            .'couleur = :couleur, numero_serie = :serie, numero_marquage = :marquage, taille = :taille, etat_id = :etat, destination_id = :destination, '
            .'lieu_id = :lieu, date_entree = :date_entree, mode_entree_id = :mode_entree, prix_vente_envisage = :prix, commentaire = :commentaire, provenance_id = :provenance, proprietaire_id = :proprietaire, '
            .'champs_perso = :champs, recherche_texte = :recherche, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $objet->id, 'version' => $version] + self::valeurs($objet->code, $s));

        return 1 === $requete->rowCount();
    }

    /** @return bool false si la version a changé entre-temps */
    public function changerLieu(Objet $objet, int $version, int $lieuId): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE stock_objets SET lieu_id = :lieu, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $objet->id, 'version' => $version, 'lieu' => $lieuId]);

        return 1 === $requete->rowCount();
    }

    /**
     * Fait avancer un objet confié dans son cycle ; un nouveau dépôt peut changer de lieu.
     *
     * @return bool false si la version a changé entre-temps
     */
    public function changerEtape(Objet $objet, int $version, EtapeConfie $etape, Disponibilite $disponibilite, ?int $lieuId = null): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE stock_objets SET confie_etape = :etape, disponibilite_cache = :disponibilite, lieu_id = :lieu, '
            .'don_propose_le = IF(:rendu = 1, NULL, don_propose_le), don_propose_par = IF(:rendu2 = 1, NULL, don_propose_par), version = version + 1 '
            .'WHERE id = :id AND version = :version AND detention = \'confie\'');
        $rendu = EtapeConfie::Rendu === $etape ? 1 : 0;
        $requete->execute(['id' => $objet->id, 'version' => $version, 'etape' => $etape->value, 'disponibilite' => $disponibilite->value,
            'lieu' => $lieuId ?? $objet->lieuId, 'rendu' => $rendu, 'rendu2' => $rendu]);

        return 1 === $requete->rowCount();
    }

    /** Proposition de don (bénévole) ou son retrait (null). @return bool false si la version a changé */
    public function proposerDon(Objet $objet, int $version, ?int $auteurId): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE stock_objets SET don_propose_le = IF(:auteur IS NULL, NULL, UTC_TIMESTAMP()), don_propose_par = :auteur2, version = version + 1 '
            .'WHERE id = :id AND version = :version AND detention = \'confie\'');
        $requete->execute(['id' => $objet->id, 'version' => $version, 'auteur' => $auteurId, 'auteur2' => $auteurId]);

        return 1 === $requete->rowCount();
    }

    /**
     * Le propriétaire donne l'objet : il devient propriété de l'association, l'ancien
     * propriétaire en devient la provenance, entrée « Don » à la date du don.
     *
     * @return bool false si la version a changé entre-temps
     */
    public function devenirDon(Objet $objet, int $version, int $modeDonId, \DateTimeImmutable $date, Disponibilite $disponibilite): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE stock_objets SET detention = \'association\', provenance_id = proprietaire_id, proprietaire_id = NULL, confie_etape = NULL, '
            .'don_propose_le = NULL, don_propose_par = NULL, mode_entree_id = :mode, date_entree = :date, disponibilite_cache = :disponibilite, version = version + 1 '
            .'WHERE id = :id AND version = :version AND detention = \'confie\'');
        $requete->execute(['id' => $objet->id, 'version' => $version, 'mode' => $modeDonId, 'date' => $date->format('Y-m-d'), 'disponibilite' => $disponibilite->value]);

        return 1 === $requete->rowCount();
    }

    /** Sortie définitive (ou son annulation, `null`) ; false si la version a changé. */
    public function marquerSortie(Objet $objet, int $version, ?int $mouvementId, Disponibilite $disponibilite): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE stock_objets SET sortie_id = :sortie, disponibilite_cache = :disponibilite, version = version + 1 '
            .'WHERE id = :id AND version = :version AND detention = \'association\'');
        $requete->execute(['id' => $objet->id, 'version' => $version, 'sortie' => $mouvementId, 'disponibilite' => $disponibilite->value]);

        return 1 === $requete->rowCount();
    }

    /**
     * Identifiants de tous les objets non supprimés définitivement (vérification des disponibilités).
     *
     * @return \Generator<int, int>
     */
    public function tousLesIds(): \Generator
    {
        $requete = $this->connexion->pdo()->query('SELECT id FROM stock_objets ORDER BY id');
        while ($requete && false !== ($id = $requete->fetchColumn())) {
            yield (int) $id;
        }
    }

    public function enregistrerDisponibilite(int $id, Disponibilite $disponibilite): void
    {
        $this->connexion->pdo()->prepare('UPDATE stock_objets SET disponibilite_cache = :d WHERE id = :id')->execute(['id' => $id, 'd' => $disponibilite->value]);
    }

    /**
     * Liste filtrée et paginée des objets hors corbeille, entrées les plus récentes d'abord.
     * La recherche porte sur tous les mots saisis (ET), dans le code, la désignation, la marque, le
     * modèle, la couleur, les numéros de série et de marquage, la taille et le commentaire ; la
     * collation utf8mb4_unicode_ci la rend insensible à la casse et aux accents.
     *
     * @param array<string, string> $filtres
     * @param array{0: list<string>, 1: array<string, int|string|float>} $champs conditions sur les champs personnalisés (FiltresChamps)
     *
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    public function rechercher(array $filtres, int $page, array $champs = [[], []]): array
    {
        [$depuis, $parametres] = self::filtrer($filtres, $champs);

        $compte = $this->connexion->pdo()->prepare('SELECT COUNT(*)'.$depuis);
        $compte->execute($parametres);
        $total = (int) $compte->fetchColumn();

        $ordre = 'archives' === ($filtres['vue'] ?? '') ? 'COALESCE(ms.date_effet, o.modifie_le) DESC, o.id DESC' : 'o.date_entree DESC, o.id DESC';
        $requete = $this->connexion->pdo()->prepare('SELECT o.id, o.code, o.designation, o.marque, o.modele, o.date_entree, o.disponibilite_cache, o.a_completer, '
            .'f.libelle AS famille, c.libelle AS categorie, l.nom AS lieu, e.libelle AS etat, e.couleur AS etat_couleur, d.libelle AS destination, '
            .'ms.date_effet AS date_sortie, ms.prix AS prix_sortie, ts.libelle AS type_sortie'
            .$depuis.' ORDER BY '.$ordre.' LIMIT '.self::PAR_PAGE.' OFFSET '.(max(1, $page) - 1) * self::PAR_PAGE);
        $requete->execute($parametres);

        return [array_values(array_filter($requete->fetchAll(), 'is_array')), $total];
    }

    /**
     * Ventes des objets filtrés (archives) : nombre et somme des prix réels.
     *
     * @param array<string, string> $filtres
     * @param array{0: list<string>, 1: array<string, int|string|float>} $champs
     *
     * @return array{nombre: int, total: string}
     */
    public function ventes(array $filtres, array $champs = [[], []]): array
    {
        [$depuis, $parametres] = self::filtrer($filtres, $champs);
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*), COALESCE(SUM(ms.prix), 0)'.$depuis.' AND ts.code = \'vendu\'');
        $requete->execute($parametres);
        $l = $requete->fetch(\PDO::FETCH_NUM) ?: [0, 0];

        return ['nombre' => (int) $l[0], 'total' => number_format((float) $l[1], 2, '.', '')];
    }

    /**
     * Toutes les colonnes du noyau, libellés résolus, pour l'export CSV de la liste filtrée.
     * Les lignes sont lues une à une (pas de tableau en mémoire pour un gros stock).
     *
     * @param array<string, string> $filtres
     * @param array{0: list<string>, 1: array<string, int|string|float>} $champs
     *
     * @return \Generator<int, array<string, mixed>>
     */
    public function pourExport(array $filtres, array $champs = [[], []]): \Generator
    {
        [$depuis, $parametres] = self::filtrer($filtres, $champs);
        $requete = $this->connexion->pdo()->prepare('SELECT o.code, f.libelle AS famille, c.libelle AS categorie, o.designation, o.marque, o.modele, o.couleur, o.taille, '
            .'o.numero_serie, o.numero_marquage, e.libelle AS etat, d.libelle AS destination, o.disponibilite_cache, o.detention, l.nom AS lieu, o.date_entree, '
            .'me.libelle AS mode_entree, o.prix_vente_envisage, o.commentaire, o.cree_le, o.modifie_le, ts.libelle AS type_sortie, ms.date_effet AS date_sortie, ms.prix AS prix_sortie, o.champs_perso'
            .str_replace(' WHERE ', ' JOIN listes_valeurs me ON me.id = o.mode_entree_id WHERE ', $depuis)
            .' ORDER BY o.date_entree DESC, o.id DESC');
        $requete->execute($parametres);
        while (\is_array($ligne = $requete->fetch())) {
            yield $ligne;
        }
    }

    /**
     * Clause FROM … WHERE commune à la liste et à l'export.
     *
     * @param array<string, string> $filtres
     * @param array{0: list<string>, 1: array<string, int|string|float>} $champs
     *
     * @return array{0: string, 1: array<string, int|string|float>}
     */
    private static function filtrer(array $filtres, array $champs = [[], []]): array
    {
        $conditions = ['o.supprime_le IS NULL', ...$champs[0]];
        $parametres = $champs[1];
        $mots = preg_split('/\s+/u', trim($filtres['q'] ?? ''), -1, \PREG_SPLIT_NO_EMPTY) ?: [];
        foreach (\array_slice($mots, 0, 8) as $i => $mot) {
            $conditions[] = "o.recherche_texte LIKE :mot{$i}";
            $parametres['mot'.$i] = '%'.addcslashes($mot, '%_\\').'%';
        }
        foreach (['categorie' => 'o.categorie_id', 'etat' => 'o.etat_id', 'destination' => 'o.destination_id', 'lieu' => 'o.lieu_id'] as $filtre => $colonne) {
            if (ctype_digit($filtres[$filtre] ?? '')) {
                $conditions[] = "{$colonne} = :{$filtre}";
                $parametres[$filtre] = (int) $filtres[$filtre];
            }
        }
        if ('1' === ($filtres['a_completer'] ?? '')) {
            $conditions[] = 'o.a_completer = 1';
        }
        if ('' !== ($filtres['famille'] ?? '')) {
            $conditions[] = 'f.code = :famille';
            $parametres['famille'] = $filtres['famille'];
        }
        // Archives (décision du 20/11/2026) : la liste masque les objets sortis, sauf avec la vue « archives » ou « tous ».
        $vue = $filtres['vue'] ?? '';
        if ('archives' === $vue) {
            $conditions[] = 'o.disponibilite_cache = \'sorti\'';
        } elseif ('tous' !== $vue) {
            $conditions[] = 'o.disponibilite_cache <> \'sorti\'';
        }
        if (ctype_digit($filtres['type_sortie'] ?? '')) {
            $conditions[] = 'ms.type_sortie_id = :type_sortie';
            $parametres['type_sortie'] = (int) $filtres['type_sortie'];
        }
        // En archives, la période porte sur la date de sortie ; sinon sur la date d'entrée.
        $colonneDate = 'archives' === $vue ? 'ms.date_effet' : 'o.date_entree';
        foreach (['du' => '>=', 'au' => '<='] as $filtre => $operateur) {
            if (1 === preg_match('/^\d{4}-\d{2}-\d{2}$/', $filtres[$filtre] ?? '')) {
                $conditions[] = "{$colonneDate} {$operateur} :{$filtre}";
                $parametres[$filtre] = $filtres[$filtre];
            }
        }
        $depuis = ' FROM stock_objets o JOIN stock_familles f ON f.id = o.famille_id JOIN stock_categories c ON c.id = o.categorie_id '
            .'JOIN stock_lieux l ON l.id = o.lieu_id JOIN listes_valeurs e ON e.id = o.etat_id JOIN listes_valeurs d ON d.id = o.destination_id '
            .'LEFT JOIN stock_mouvements_objets ms ON ms.id = o.sortie_id LEFT JOIN listes_valeurs ts ON ts.id = ms.type_sortie_id '
            .'WHERE '.implode(' AND ', $conditions);

        return [$depuis, $parametres];
    }

    /** @return array<string, mixed> */
    private static function valeurs(string $code, SaisieObjet $s): array
    {
        return [
            'categorie' => $s->categorieId,
            'designation' => $s->designation,
            'marque' => $s->marque,
            'modele' => $s->modele,
            'couleur' => $s->couleur,
            'serie' => $s->numeroSerie,
            'marquage' => $s->numeroMarquage,
            'taille' => $s->taille,
            'etat' => $s->etatId,
            'destination' => $s->destinationId,
            'lieu' => $s->lieuId,
            'date_entree' => $s->dateEntree->format('Y-m-d'),
            'mode_entree' => $s->modeEntreeId,
            'prix' => $s->prixVenteEnvisage,
            'commentaire' => $s->commentaire,
            'provenance' => $s->provenanceId,
            'proprietaire' => $s->proprietaireId,
            'champs' => ChampsPersonnalises::encoder($s->champsPerso),
            'recherche' => $s->texteRecherche($code),
        ];
    }

    /** @param array<string, mixed> $l */
    private static function hydrater(array $l): Objet
    {
        $texte = static fn (string $c): ?string => null === $l[$c] ? null : (string) $l[$c];

        return new Objet(
            (int) $l['id'],
            (string) $l['code'],
            (int) $l['famille_id'],
            (int) $l['categorie_id'],
            (string) $l['designation'],
            $texte('marque'),
            $texte('modele'),
            $texte('couleur'),
            $texte('numero_serie'),
            $texte('numero_marquage'),
            $texte('taille'),
            (int) $l['etat_id'],
            (int) $l['destination_id'],
            (string) $l['detention'],
            (int) $l['lieu_id'],
            new \DateTimeImmutable((string) $l['date_entree']),
            (int) $l['mode_entree_id'],
            $texte('prix_vente_envisage'),
            $texte('commentaire'),
            Disponibilite::from((string) $l['disponibilite_cache']),
            (int) $l['version'],
            null !== $l['supprime_le'],
            null === $l['provenance_id'] ? null : (int) $l['provenance_id'],
            null === $l['proprietaire_id'] ? null : (int) $l['proprietaire_id'],
            null === $l['confie_etape'] ? null : EtapeConfie::from((string) $l['confie_etape']),
            null === $l['don_propose_le'] ? null : new \DateTimeImmutable((string) $l['don_propose_le'], new \DateTimeZone('UTC')),
            null === $l['don_propose_par'] ? null : (int) $l['don_propose_par'],
            null === $l['sortie_id'] ? null : (int) $l['sortie_id'],
            ChampsPersonnalises::decoder($l['champs_perso'] ?? null),
            1 === (int) ($l['a_completer'] ?? 0),
        );
    }
}
