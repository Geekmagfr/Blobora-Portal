<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Core\Domain\Corbeille\CorbeilleInterface;
use Blobora\Core\Domain\Corbeille\ElementCorbeille;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Maison_patrimoine\Infrastructure\CreditDepot;

/**
 * Crédits dans la corbeille du noyau (SPECIFICATION §9). La suppression définitive
 * retire les échéanciers ; le journal reste. Aucun montant n'est montré dans la corbeille.
 */
final class CorbeilleCredits implements CorbeilleInterface
{
    public function __construct(
        private readonly CreditDepot $credits,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    public function type(): string
    {
        return GestionCredits::TYPE;
    }

    public function libelle(): string
    {
        return 'maison_patrimoine.corbeille.credits';
    }

    public function elements(): array
    {
        return array_map(static fn (array $c): ElementCorbeille => new ElementCorbeille(GestionCredits::TYPE, (int) $c['id'], (string) $c['code'], (string) $c['libelle'],
            new \DateTimeImmutable((string) $c['supprime_le'], new \DateTimeZone('UTC')), null), $this->credits->dansLaCorbeille());
    }

    public function expirees(\DateTimeImmutable $avant): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id FROM maison_patrimoine_credits WHERE supprime_le IS NOT NULL AND supprime_le < :avant');
        $requete->execute(['avant' => $avant->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);

        return array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function restaurer(int $id, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $auteur): void {
            $c = $this->trouver($id);
            $this->credits->definirCorbeille($id, false);
            $this->journal->ecrire($auteur, GestionCredits::TYPE, 'restauration', ['entite_id' => $id, 'entite_code' => (string) $c['code']]);
        });
    }

    public function supprimerDefinitivement(int $id, ?Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $auteur): void {
            $c = $this->trouver($id);
            $this->credits->supprimer($id);
            $this->journal->ecrire($auteur, GestionCredits::TYPE, 'suppression_definitive', ['entite_id' => $id, 'entite_code' => (string) $c['code']]
                + (null === $auteur ? ['contexte' => ['purge_automatique' => true]] : []));
        });
    }

    /** @return array<string, mixed> */
    private function trouver(int $id): array
    {
        $c = $this->credits->parId($id, true, true);

        return null !== $c && null !== $c['supprime_le'] ? $c : throw new OperationRefusee('core.corbeille.erreurs.introuvable');
    }
}
