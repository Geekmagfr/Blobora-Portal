<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\EnfantDepot;

/** Enfants : prénom, date de naissance (jamais publique), foyers liés, actif ou archivé. */
final class GestionEnfants
{
    public const TYPE = 'vestiaire_enfants.enfant';

    public function __construct(
        private readonly EnfantDepot $enfants,
        private readonly Foyers $foyers,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * @param array<string, mixed> $saisie prenom, date_naissance, foyers[], actif, version
     *
     * @return array<string, string> erreurs
     */
    public function enregistrer(?int $id, array $saisie, Utilisateur $auteur): array
    {
        $prenom = trim(preg_replace('/\s+/u', ' ', \is_string($saisie['prenom'] ?? null) ? $saisie['prenom'] : '') ?? '');
        $naissance = \is_string($saisie['date_naissance'] ?? null) ? trim($saisie['date_naissance']) : '';
        $foyers = array_values(array_unique(array_map('intval', array_filter(\is_array($saisie['foyers'] ?? null) ? $saisie['foyers'] : [], 'is_scalar'))));
        $erreurs = [];
        if ('' === $prenom || mb_strlen($prenom) > 50) {
            $erreurs['prenom'] = 'vestiaire_enfants.enfants.erreurs.prenom';
        }
        if ('' !== $naissance) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $naissance);
            if (false === $date || $date->format('Y-m-d') !== $naissance || $naissance > (new \DateTimeImmutable('today'))->format('Y-m-d') || $naissance < '1990-01-01') {
                $erreurs['date_naissance'] = 'vestiaire_enfants.enfants.erreurs.naissance';
            }
        }
        foreach ($foyers as $f) {
            if (!isset($this->foyers->tous()[$f])) {
                $erreurs['foyers'] = 'vestiaire_enfants.enfants.erreurs.foyers';
            }
        }
        if ([] !== $erreurs) {
            return $erreurs;
        }
        $naissance = '' === $naissance ? null : $naissance;
        $this->connexion->transaction(function () use ($id, $prenom, $naissance, $foyers, $saisie, $auteur): void {
            if (null === $id) {
                $id = $this->enfants->creer($prenom, $naissance);
                $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id]);
            } else {
                $avant = $this->enfants->parId($id) ?? throw new OperationRefusee('vestiaire_enfants.enfants.erreurs.introuvable');
                $actif = '1' === ($saisie['actif'] ?? null);
                if (!$this->enfants->modifier($id, (int) ($saisie['version'] ?? 0), $prenom, $naissance, $actif)) {
                    throw new OperationRefusee('vestiaire_enfants.erreurs.conflit');
                }
                // Prénom et date de naissance : données personnelles, journalisées sans leur valeur.
                $this->journal->ecrireModifications($auteur, self::TYPE, $id, null, ['prenom' => [$avant['prenom'], $prenom], 'date_naissance' => [$avant['date_naissance'], $naissance],
                    'actif' => [$avant['actif'], $actif]], ['prenom', 'date_naissance']);
            }
            $this->enfants->definirFoyers($id, $foyers);
        });

        return [];
    }
}
