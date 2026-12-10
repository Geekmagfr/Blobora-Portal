<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Domain\Courriel\Courriel;
use Blobora\Core\Domain\Environnement\Effet;
use Blobora\Core\Domain\Environnement\ModeEffet;
use Blobora\Core\Infrastructure\Courriel\TransportInterface;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Kernel\GardeEnvironnement;
use Blobora\Core\Kernel\Traducteur;
use Psr\Log\LoggerInterface;

/**
 * Courriels du portail par une boîte d'envoi (ADR 0042), sur le modèle des
 * événements diffusés (ADR 0024) :
 *
 * - `programmer()` écrit le courriel **dans la transaction de l'écriture
 *   métier** : rien ne part si elle est annulée ; rien n'est programmé quand
 *   l'envoi est désactivé, ni pour une donnée de démonstration ;
 * - le noyau tente l'envoi juste après la réponse (`Kernel::terminer()`), puis
 *   la tâche planifiée réessaie avec un intervalle croissant pendant 24 h ;
 * - les lignes envoyées ou abandonnées sont effacées après 30 jours.
 */
final class Courriels
{
    public const DUREE_ESSAIS_HEURES = 24;

    public const PURGE_JOURS = 30;

    /**
     * Origines dont le courriel porte un lien à usage unique (ADR 0044) : le lien est effacé
     * du texte conservé dès que le courriel est envoyé, abandonné ou retenu.
     */
    public const ORIGINES_A_LIEN_UNIQUE = ['core.mot_de_passe.lien', 'core.compte.invitation'];

    public const LIEN_RETIRE = '[lien retiré après envoi]';

    private bool $aEnvoyer = false;

    public function __construct(
        private readonly Connexion $connexion,
        private readonly ReglagesCourriels $reglages,
        private readonly TransportInterface $transport,
        private readonly LoggerInterface $logger,
        private readonly GardeEnvironnement $garde,
        private readonly Traducteur $traducteur,
    ) {
    }

    /** L'envoi de courriels est-il activé et configuré ? Les modules s'en servent pour adapter leurs écrans. */
    public function actif(): bool
    {
        return $this->reglages->reglages()->actif;
    }

    /**
     * @param string $origine code préfixé par le composant (« vestiaire_enfants.pret.retard »)
     *
     * @return bool vrai si le courriel est programmé
     */
    public function programmer(string $origine, Courriel $courriel, bool $demo = false): bool
    {
        if (1 !== preg_match('/^[a-z][a-z0-9_]{0,29}(\.[a-z0-9_]+)+$/', $origine) || \strlen($origine) > 100) {
            throw new \InvalidArgumentException('Origine de courriel invalide : '.$origine);
        }
        if ($demo || !$this->actif()) {
            return false;
        }
        $this->connexion->pdo()->prepare(
            'INSERT INTO courriels_sortants (origine, destinataire, sujet, corps, statut, prochain_essai, cree_le) '
            .'VALUES (:origine, :destinataire, :sujet, :corps, \'attente\', UTC_TIMESTAMP(), UTC_TIMESTAMP())',
        )->execute(['origine' => $origine, 'destinataire' => $courriel->destinataire, 'sujet' => $courriel->sujet, 'corps' => $courriel->texte]);
        $this->aEnvoyer = true;

        return true;
    }

    /**
     * Lien à usage unique retiré du texte conservé (mot-de-passe-oublie.md §3.3, §6) : la boîte
     * d'envoi garde les messages 30 jours, un lien de connexion n'y reste pas lisible.
     *
     * @param array<string, mixed> $ligne
     */
    private function effacerLienUnique(int $id, array $ligne): void
    {
        if (!\in_array($ligne['origine'] ?? null, self::ORIGINES_A_LIEN_UNIQUE, true)) {
            return;
        }
        $this->connexion->pdo()->prepare('UPDATE courriels_sortants SET corps = :corps WHERE id = :id')
            ->execute(['id' => $id, 'corps' => self::sansLienUnique((string) $ligne['corps'])]);
    }

    /** Texte d'un courriel sans ses liens « /mot-de-passe/nouveau/{jeton} ». */
    public static function sansLienUnique(string $texte): string
    {
        return (string) preg_replace('#\S*/mot-de-passe/nouveau/\S+#u', self::LIEN_RETIRE, $texte);
    }

    /** Des courriels ont été programmés pendant cette requête (envoi après la réponse). */
    public function aEnvoyer(): bool
    {
        return $this->aEnvoyer;
    }

    /**
     * Courriel redirigé vers l'adresse de contrôle (environnements.md §6) : objet préfixé
     * (« [Recette] … »), destinataire d'origine en tête du texte. Le vrai destinataire n'est jamais contacté.
     */
    private function redirige(Courriel $courriel, string $controle): Courriel
    {
        $prefixe = $this->garde->prefixe($this->traducteur->t($this->garde->environnement()->libelle()));
        $entete = $this->traducteur->t('core.environnement.courriel_redirige', ['destinataire' => $courriel->destinataire])."\n\n";

        return new Courriel($controle, $prefixe.$courriel->sujet, mb_substr($entete.$courriel->texte, 0, Courriel::CORPS_MAX));
    }

    /** @return array{envoyes: int, echecs: int, abandons: int, retenus: int} */
    public function envoyerEnAttente(int $limite = 20): array
    {
        $this->aEnvoyer = false;
        $bilan = ['envoyes' => 0, 'echecs' => 0, 'abandons' => 0, 'retenus' => 0];
        $reglages = $this->reglages->reglages();
        if (!$reglages->actif) {
            return $bilan;
        }
        $selection = $this->connexion->pdo()->prepare(
            "SELECT id, origine, destinataire, sujet, corps, tentatives, cree_le < UTC_TIMESTAMP() - INTERVAL :heures HOUR AS perime FROM courriels_sortants WHERE statut = 'attente' AND prochain_essai <= UTC_TIMESTAMP() ORDER BY id LIMIT ".max(1, $limite),
        );
        $selection->execute(['heures' => self::DUREE_ESSAIS_HEURES]);
        $lignes = $selection->fetchAll();
        if ([] === $lignes) {
            return $bilan;
        }
        $motDePasse = $this->reglages->motDePasse();
        // Hors production (ADR 0043) : redirigé vers l'adresse de contrôle, ou retenu sans elle.
        $mode = $this->garde->mode(Effet::Courriel);
        $controle = $this->garde->courrielControle();
        foreach ($lignes as $ligne) {
            $id = (int) $ligne['id'];
            // Réservation : deux exécutions simultanées n'envoient pas deux fois.
            $reserve = $this->connexion->pdo()->prepare("UPDATE courriels_sortants SET prochain_essai = UTC_TIMESTAMP() + INTERVAL 5 MINUTE WHERE id = :id AND statut = 'attente' AND prochain_essai <= UTC_TIMESTAMP()");
            $reserve->execute(['id' => $id]);
            if (1 !== $reserve->rowCount()) {
                continue;
            }
            if (ModeEffet::Bloque === $mode || (ModeEffet::Simule === $mode && null === $controle)) {
                $this->connexion->pdo()->prepare("UPDATE courriels_sortants SET statut = 'retenu', derniere_erreur = :raison WHERE id = :id")
                    ->execute(['id' => $id, 'raison' => 'retenu : environnement '.$this->garde->environnement()->value.(ModeEffet::Simule === $mode ? ' sans adresse de contrôle' : '')]);
                $this->effacerLienUnique($id, $ligne);
                ++$bilan['retenus'];
                $this->logger->info('Courriel n° {id} ({origine}) retenu : environnement {environnement}.', ['id' => $id, 'origine' => $ligne['origine'], 'environnement' => $this->garde->environnement()->value]);
                continue;
            }
            $courriel = new Courriel((string) $ligne['destinataire'], (string) $ligne['sujet'], (string) $ligne['corps']);
            if (ModeEffet::Simule === $mode && null !== $controle) {
                $courriel = $this->redirige($courriel, $controle);
            }
            try {
                $erreur = $this->transport->envoyer($courriel, $reglages, $motDePasse);
            } catch (\Throwable $e) {
                $erreur = mb_substr('erreur : '.$e->getMessage(), 0, 255);
            }
            if (null === $erreur) {
                $this->connexion->pdo()->prepare("UPDATE courriels_sortants SET statut = 'envoye', tentatives = tentatives + 1, envoye_le = UTC_TIMESTAMP(), derniere_erreur = NULL WHERE id = :id")->execute(['id' => $id]);
                $this->effacerLienUnique($id, $ligne);
                ++$bilan['envoyes'];
                continue;
            }
            $abandon = 1 === (int) $ligne['perime'];
            $attente = min(21600, 60 * (2 ** min(10, (int) $ligne['tentatives'])));
            $this->connexion->pdo()->prepare(
                'UPDATE courriels_sortants SET tentatives = tentatives + 1, derniere_erreur = :erreur, statut = :statut, prochain_essai = UTC_TIMESTAMP() + INTERVAL :attente SECOND WHERE id = :id',
            )->execute(['id' => $id, 'erreur' => mb_substr($erreur, 0, 255), 'statut' => $abandon ? 'abandonne' : 'attente', 'attente' => $attente]);
            if ($abandon) {
                $this->effacerLienUnique($id, $ligne);
            }
            ++$bilan[$abandon ? 'abandons' : 'echecs'];
            // Jamais l'adresse ni le texte dans les journaux techniques : l'origine et l'identifiant suffisent.
            $this->logger->warning('Courriel n° {id} ({origine}) : {erreur}{abandon}', ['id' => $id, 'origine' => $ligne['origine'], 'erreur' => $erreur, 'abandon' => $abandon ? ' — abandonné' : '']);
        }

        return $bilan;
    }

    /**
     * Courriel de test, envoyé tout de suite (Paramètres → Courriels).
     *
     * @return string|null null si envoyé, sinon l'erreur
     */
    public function envoyerTest(Courriel $courriel): ?string
    {
        $reglages = $this->reglages->reglages();
        if (!$reglages->actif) {
            return 'inactif';
        }
        try {
            return $this->transport->envoyer($courriel, $reglages, $this->reglages->motDePasse());
        } catch (\Throwable $e) {
            return mb_substr('erreur : '.$e->getMessage(), 0, 255);
        }
    }

    /** Remet un envoi abandonné ou en échec dans la file. */
    public function renvoyer(int $id): bool
    {
        $requete = $this->connexion->pdo()->prepare("UPDATE courriels_sortants SET statut = 'attente', tentatives = 0, prochain_essai = UTC_TIMESTAMP(), cree_le = UTC_TIMESTAMP(), derniere_erreur = NULL WHERE id = :id AND statut <> 'envoye'");
        $requete->execute(['id' => $id]);
        $this->aEnvoyer = $this->aEnvoyer || 1 === $requete->rowCount();

        return 1 === $requete->rowCount();
    }

    /**
     * Derniers envois (écran Paramètres → Courriels) ; l'adresse est masquée en partie.
     *
     * @return list<array{id: int, origine: string, destinataire: string, sujet: string, statut: string, tentatives: int, derniere_erreur: ?string, cree_le: \DateTimeImmutable, envoye_le: ?\DateTimeImmutable}>
     */
    public function recents(int $limite = 20): array
    {
        $requete = $this->connexion->pdo()->query('SELECT id, origine, destinataire, sujet, statut, tentatives, derniere_erreur, cree_le, envoye_le FROM courriels_sortants ORDER BY id DESC LIMIT '.max(1, $limite));
        $utc = new \DateTimeZone('UTC');
        $lignes = [];
        foreach ($requete->fetchAll() as $l) {
            $lignes[] = [
                'id' => (int) $l['id'],
                'origine' => (string) $l['origine'],
                'destinataire' => self::masquer((string) $l['destinataire']),
                'sujet' => (string) $l['sujet'],
                'statut' => (string) $l['statut'],
                'tentatives' => (int) $l['tentatives'],
                'derniere_erreur' => null !== $l['derniere_erreur'] ? (string) $l['derniere_erreur'] : null,
                'cree_le' => new \DateTimeImmutable((string) $l['cree_le'], $utc),
                'envoye_le' => null !== $l['envoye_le'] ? new \DateTimeImmutable((string) $l['envoye_le'], $utc) : null,
            ];
        }

        return $lignes;
    }

    /** @return int lignes supprimées (envoyées ou abandonnées depuis plus de 30 jours) */
    public function purger(): int
    {
        return (int) $this->connexion->pdo()->exec("DELETE FROM courriels_sortants WHERE statut <> 'attente' AND cree_le < UTC_TIMESTAMP() - INTERVAL ".self::PURGE_JOURS.' DAY');
    }

    /** « marie@exemple.fr » → « m***@exemple.fr ». */
    public static function masquer(string $adresse): string
    {
        $arobase = strrpos($adresse, '@');

        return false === $arobase || 0 === $arobase ? '***' : mb_substr($adresse, 0, 1).'***'.substr($adresse, $arobase);
    }
}
