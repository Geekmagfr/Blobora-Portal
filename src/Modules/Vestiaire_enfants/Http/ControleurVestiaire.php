<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Http\Controller\ControleurAbstrait;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Vestiaire_enfants\Permissions;
use Blobora\Modules\Vestiaire_enfants\Service\Foyers;
use Blobora\Modules\Vestiaire_enfants\Service\GestionVetements;

/** Outils communs des écrans de la garde-robe : foyer de la personne connectée, sélection, miniatures. */
abstract class ControleurVestiaire extends ControleurAbstrait
{
    public function __construct(
        protected readonly Foyers $foyers,
        protected readonly Policy $policy,
        protected readonly PhotoService $photos,
    ) {
    }

    protected function foyer(Request $requete): ?int
    {
        return $this->foyers->de($this->utilisateur($requete));
    }

    protected function superviseur(Request $requete): bool
    {
        return $this->policy->autorise($this->utilisateur($requete), Permissions::SUPERVISER);
    }

    /** @return array<int, array{nom: string, couleur: string, actif: bool}> foyers pour les gabarits */
    protected function annuaire(): array
    {
        return array_map(static fn (array $f): array => ['nom' => $f['nom'], 'couleur' => $f['couleur'], 'actif' => $f['actif']], $this->foyers->tous());
    }

    /**
     * Codes de vêtements choisis (`v[]`, en requête ou en formulaire).
     *
     * @return list<string>
     */
    protected static function codes(Request $requete): array
    {
        $brut = $requete->query('v', $requete->post('v', []));
        $codes = \is_array($brut) ? $brut : (\is_string($brut) ? [$brut] : []);

        return array_values(array_unique(array_filter($codes, static fn (mixed $c): bool => \is_string($c) && 1 === preg_match('/^[A-Za-z0-9]{10}$/', $c))));
    }

    /**
     * Identifiants entiers d'un champ multiple de formulaire.
     *
     * @return list<int>
     */
    protected static function entiers(Request $requete, string $champ): array
    {
        $brut = $requete->post($champ, []);

        return array_values(array_unique(array_map('intval', array_filter(\is_array($brut) ? $brut : [], static fn (mixed $v): bool => \is_string($v) && ctype_digit($v)))));
    }

    protected static function texte(Request $requete, string $champ, int $max = 500): ?string
    {
        $valeur = $requete->post($champ);

        return \is_string($valeur) && '' !== trim($valeur) ? mb_substr(trim($valeur), 0, $max) : null;
    }

    protected static function date(Request $requete, string $champ): ?string
    {
        $valeur = $requete->post($champ);

        return \is_string($valeur) && 1 === preg_match('/^\d{4}-\d{2}-\d{2}$/', $valeur) ? $valeur : null;
    }

    /**
     * Miniatures principales des vêtements listés.
     *
     * @param list<array<string, mixed>> $vetements
     *
     * @return array<int, string> identifiant => uuid
     */
    protected function miniatures(array $vetements, string $type = GestionVetements::TYPE): array
    {
        return $this->photos->principales($type, array_map(static fn (array $v): int => (int) $v['id'], $vetements));
    }

    protected static function introuvable(): HttpException
    {
        return HttpException::introuvable();
    }
}
