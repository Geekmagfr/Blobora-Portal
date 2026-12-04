<?php

declare(strict_types=1);

namespace Blobora\Modules\Caisse\Paheko;

use Blobora\Core\Domain\Environnement\Effet;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Http\ClientHttpInterface;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Core\Infrastructure\Securite\Chiffreur;
use Blobora\Core\Kernel\Config;
use Blobora\Core\Kernel\Environnement;
use Blobora\Core\Kernel\GardeEnvironnement;
use Blobora\Core\Service\EvenementsDiffuses;
use Blobora\Modules\Caisse\Domain\Ecriture;
use Blobora\Modules\Caisse\Domain\GenerateurEcritures;
use Blobora\Modules\Caisse\Infrastructure\EncaissementDepot;
use Blobora\Modules\Caisse\Infrastructure\EnvoiDepot;
use Blobora\Modules\Caisse\Infrastructure\ReferentielsCaisseDepot;
use Blobora\Modules\Caisse\Infrastructure\RemiseDepot;
use Blobora\Modules\Caisse\Module;
use Blobora\Modules\Caisse\Service\ReglagesCaisse;

/**
 * Passerelle vers Paheko (modules/adherents/SPECIFICATION.md §7, ADR 0029, 0030) :
 * - réglages (adresse, identifiant d'API, secret chiffré, date de début, comptes validés) ;
 * - planification : chaque encaissement, remise ou annulation donne une ligne
 *   `caisse_envois` par écriture et un événement dans la boîte d'envoi, dans la
 *   transaction de l'opération ;
 * - envoi : l'écriture est recalculée depuis la caisse, puis créée dans Paheko
 *   sauf si sa référence y existe déjà.
 */
final class PasserellePaheko
{
    public const TYPE = 'caisse.paheko';

    public const ADRESSE = 'caisse.paheko.adresse';
    public const IDENTIFIANT = 'caisse.paheko.identifiant';
    public const SECRET = 'caisse.paheko.secret';
    public const DEPUIS = 'caisse.paheko.depuis';
    public const COMPTES_VALIDES = 'caisse.paheko.comptes_valides';

    private const USAGE_SECRET = 'caisse.paheko';

    public function __construct(
        private readonly ParametreDepot $parametres,
        private readonly Chiffreur $chiffreur,
        private readonly ClientHttpInterface $http,
        private readonly EnvoiDepot $envois,
        private readonly EncaissementDepot $encaissements,
        private readonly RemiseDepot $remises,
        private readonly ReferentielsCaisseDepot $referentiels,
        private readonly ReglagesCaisse $reglages,
        private readonly EvenementsDiffuses $evenements,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly Config $config,
        private readonly GardeEnvironnement $garde,
    ) {
    }

    /** @return array{adresse: string, identifiant: string, secret_defini: bool, depuis: string, comptes_valides: ?array{par: string, le: string}} */
    public function reglagesActuels(): array
    {
        $valides = $this->parametres->lire(self::COMPTES_VALIDES);

        return [
            'adresse' => (string) $this->parametres->lire(self::ADRESSE, ''),
            'identifiant' => (string) $this->parametres->lire(self::IDENTIFIANT, ''),
            'secret_defini' => '' !== (string) $this->parametres->lire(self::SECRET, ''),
            'depuis' => (string) $this->parametres->lire(self::DEPUIS, ''),
            'comptes_valides' => \is_array($valides) && \is_string($valides['par'] ?? null) && \is_string($valides['le'] ?? null) ? ['par' => $valides['par'], 'le' => $valides['le']] : null,
        ];
    }

    /** Configurée : adresse, identifiant, secret et date de début. */
    public function configuree(): bool
    {
        $r = $this->reglagesActuels();

        return '' !== $r['adresse'] && '' !== $r['identifiant'] && $r['secret_defini'] && '' !== $r['depuis'];
    }

    /** Active : configurée et correspondance des comptes validée (§7.3). */
    public function active(): bool
    {
        return $this->configuree() && null !== $this->reglagesActuels()['comptes_valides'];
    }

    /**
     * @param array<string, mixed> $saisie adresse, identifiant, secret (vide : inchangé), depuis
     *
     * @return array<string, string> erreurs
     */
    public function enregistrer(array $saisie, Utilisateur $auteur): array
    {
        $erreurs = [];
        $adresse = rtrim(\is_string($saisie['adresse'] ?? null) ? trim($saisie['adresse']) : '', '/');
        $schema = strtolower((string) parse_url($adresse, PHP_URL_SCHEME));
        $hote = strtolower((string) parse_url($adresse, PHP_URL_HOST));
        $local = \in_array($hote, ['127.0.0.1', 'localhost'], true) || Environnement::Production !== $this->config->environnement();
        if ('' !== $adresse && (false === filter_var($adresse, FILTER_VALIDATE_URL) || !('https' === $schema || ('http' === $schema && $local)) || str_contains($adresse, '@'))) {
            $erreurs['adresse'] = 'caisse.paheko.erreurs.adresse';
        }
        $identifiant = \is_string($saisie['identifiant'] ?? null) ? trim($saisie['identifiant']) : '';
        if ('' !== $identifiant && 1 !== preg_match('/^[a-z0-9_]{1,100}$/', $identifiant)) {
            $erreurs['identifiant'] = 'caisse.paheko.erreurs.identifiant';
        }
        $secret = \is_string($saisie['secret'] ?? null) ? trim($saisie['secret']) : '';
        if (mb_strlen($secret) > 200 || str_contains($secret, ':')) {
            $erreurs['secret'] = 'caisse.paheko.erreurs.secret';
        }
        $depuis = \is_string($saisie['depuis'] ?? null) ? $saisie['depuis'] : '';
        if ('' !== $depuis && (1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/', $depuis) || false === \DateTimeImmutable::createFromFormat('!Y-m-d', $depuis))) {
            $erreurs['depuis'] = 'caisse.erreurs.date';
        }
        if ([] !== $erreurs) {
            return $erreurs;
        }
        $this->connexion->transaction(function () use ($adresse, $identifiant, $secret, $depuis, $auteur): void {
            $this->parametres->ecrire(self::ADRESSE, $adresse, $auteur);
            $this->parametres->ecrire(self::IDENTIFIANT, $identifiant, $auteur);
            if ('' !== $secret) {
                $this->parametres->ecrire(self::SECRET, $this->chiffreur->chiffrer($secret, self::USAGE_SECRET), $auteur);
            }
            $this->parametres->ecrire(self::DEPUIS, $depuis, $auteur);
            // Le secret n'est jamais journalisé : seulement le fait qu'il a changé.
            $this->journal->ecrire($auteur, self::TYPE, 'reglages', ['contexte' => ['adresse' => $adresse, 'identifiant' => $identifiant, 'depuis' => $depuis, 'secret_change' => '' !== $secret]]);
        });

        return [];
    }

    /** Le trésorier a confirmé la correspondance des comptes (§7.3) : les envois peuvent commencer. */
    public function validerComptes(bool $valides, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($valides, $auteur): void {
            $this->parametres->ecrire(self::COMPTES_VALIDES, $valides ? ['par' => $auteur->nomAffiche, 'le' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z')] : null, $auteur);
            $this->journal->ecrire($auteur, self::TYPE, $valides ? 'comptes_valides' : 'comptes_invalides', ['contexte' => $this->reglages->comptes()]);
        });
        if ($valides) {
            $this->rattraper();
        }
    }

    /** @return array{ok: bool, messages: list<array{cle: string, parametres: array<string, string>}>} */
    public function verifier(): array
    {
        $client = $this->client();
        if (null === $client) {
            return ['ok' => false, 'messages' => [['cle' => 'caisse.paheko.verification.incomplete', 'parametres' => []]]];
        }

        return $client->verifier($this->comptesUtilises());
    }

    /**
     * Planifie l'envoi des écritures d'un encaissement ou d'une remise (création ou
     * annulation) ; à appeler dans la transaction de l'opération.
     */
    public function planifier(string $sourceType, int $sourceId): void
    {
        if (!$this->active()) {
            return;
        }
        $depuis = (string) $this->parametres->lire(self::DEPUIS, '');
        foreach ($this->ecrituresDe($sourceType, $sourceId) as $ecriture) {
            if ($ecriture->date->format('Y-m-d') < $depuis) {
                continue;
            }
            if ($this->envois->planifier($ecriture->piece, $sourceType, $sourceId, $ecriture->date)) {
                $this->evenements->emettre(Module::EVENEMENT_ECRITURE, ['code' => $ecriture->piece]);
            }
        }
    }

    /** Envoi d'une pièce (appelé par la boîte d'envoi). @return ?string null si envoyée, sinon l'erreur */
    public function envoyerPiece(string $piece): ?string
    {
        $envoi = $this->envois->parPiece($piece);
        if (null === $envoi) {
            return 'pièce inconnue';
        }
        if ('envoye' === $envoi['statut']) {
            return null;
        }
        // Hors production (ADR 0043) : jamais d'écriture dans Paheko ; la pièce reste « à envoyer ».
        // La boîte d'envoi du noyau retient déjà l'événement : ceci protège un appel direct.
        if (!$this->garde->autorise(Effet::ServiceExterne)) {
            return 'retenu : environnement '.$this->garde->environnement()->value;
        }
        $client = $this->client();
        if (null === $client || !$this->active()) {
            $this->envois->marquerErreur($piece, 'passerelle non configurée');

            return 'passerelle non configurée';
        }
        $ecriture = null;
        foreach ($this->ecrituresDe($envoi['source_type'], $envoi['source_id']) as $e) {
            if ($e->piece === $piece) {
                $ecriture = $e;
            }
        }
        if (null === $ecriture) {
            $this->envois->marquerErreur($piece, 'écriture introuvable dans la caisse');

            return 'écriture introuvable';
        }
        $resultat = $client->envoyer($ecriture, 'Pièce '.$piece.' du portail');
        if ($resultat['ok']) {
            $this->envois->marquerEnvoye($piece, $resultat['id']);

            return null;
        }
        $this->envois->marquerErreur($piece, (string) $resultat['erreur']);

        return (string) $resultat['erreur'];
    }

    /** « Renvoyer » une pièce en erreur. */
    public function renvoyer(string $piece, Utilisateur $auteur): bool
    {
        if (!$this->active()) {
            return false;
        }

        return $this->connexion->transaction(function () use ($piece, $auteur): bool {
            if (!$this->envois->reemettre($piece)) {
                return false;
            }
            $this->evenements->emettre(Module::EVENEMENT_ECRITURE, ['code' => $piece]);
            $this->journal->ecrire($auteur, self::TYPE, 'renvoi', ['entite_code' => $piece]);

            return true;
        });
    }

    /** Réémet les pièces restées sans réponse (boîte d'envoi abandonnée après 24 h). @return int pièces réémises */
    public function rattraper(): int
    {
        // Hors production, rien ne part : réémettre créerait chaque jour de nouveaux envois retenus.
        if (!$this->active() || !$this->garde->autorise(Effet::ServiceExterne)) {
            return 0;
        }
        $nombre = 0;
        foreach ($this->envois->aReemettre() as $piece) {
            if ($this->envois->reemettre($piece)) {
                $this->evenements->emettre(Module::EVENEMENT_ECRITURE, ['code' => $piece]);
                ++$nombre;
            }
        }

        return $nombre;
    }

    /** @return list<Ecriture> */
    private function ecrituresDe(string $sourceType, int $sourceId): array
    {
        $comptes = $this->reglages->comptes();
        $generateur = new GenerateurEcritures(['cheque' => $comptes['cheque'], 'virement' => $comptes['virement'], 'helloasso' => $comptes['helloasso']], $comptes['banque']);
        if ('encaissement' === $sourceType) {
            $e = $this->encaissements->parId($sourceId);
            if (null === $e) {
                return [];
            }
            $nature = $this->referentiels->nature($e->natureId);
            $caisse = null === $e->caisseId ? null : $this->referentiels->caisse($e->caisseId);

            return $generateur->pourEncaissement($e, $nature?->compte, $caisse?->compte, $e->tiersNom);
        }
        $r = $this->remises->parId($sourceId);
        if (null === $r) {
            return [];
        }

        return $generateur->pourRemise($r, ['especes' => $r->especesCentimes, 'cheque' => $r->chequesCentimes], $this->referentiels->caisse($r->caisseId)?->compte);
    }

    /** @return list<string> */
    private function comptesUtilises(): array
    {
        $comptes = array_values(array_filter($this->reglages->comptes(), static fn (string $c): bool => '' !== $c));
        foreach ($this->referentiels->caisses(true) as $c) {
            if (null !== $c->compte) {
                $comptes[] = $c->compte;
            }
        }
        foreach ($this->referentiels->natures(true) as $n) {
            if (null !== $n->compte) {
                $comptes[] = $n->compte;
            }
        }

        return array_values(array_unique($comptes));
    }

    private function client(): ?ClientPaheko
    {
        $r = $this->reglagesActuels();
        $chiffre = (string) $this->parametres->lire(self::SECRET, '');
        if ('' === $r['adresse'] || '' === $r['identifiant'] || '' === $chiffre) {
            return null;
        }

        return new ClientPaheko($this->http, $r['adresse'], $r['identifiant'], $this->chiffreur->dechiffrer($chiffre, self::USAGE_SECRET));
    }
}
