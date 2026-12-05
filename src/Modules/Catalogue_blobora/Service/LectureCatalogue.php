<?php

declare(strict_types=1);

namespace Blobora\Modules\Catalogue_blobora\Service;

use Blobora\Core\Infrastructure\Catalogue\SignatureCatalogue;
use Blobora\Core\Infrastructure\Http\ClientHttpInterface;
use Blobora\Core\Service\VerificationVersions;
use Blobora\Modules\Catalogue_blobora\Domain\EtatCatalogue;

/**
 * Lit le catalogue publié à chacune des adresses du noyau (blobora.geekmag.fr, puis GitHub), comme le
 * ferait un portail, et vérifie sa signature avec la clé du projet (catalogue-blobora.md §4.3).
 * Simple lecture : ce n'est pas un effet, la garde n'est pas consultée.
 */
final class LectureCatalogue
{
    public function __construct(
        private readonly ClientHttpInterface $http,
        private readonly VerificationVersions $verification,
        private readonly string $fichierEtat,
    ) {
    }

    /**
     * Lit les adresses et mémorise le résultat (fichier de var/, jamais la base) pour l'« À faire »
     * de l'accueil, qui ne doit pas interroger le réseau à chaque affichage.
     *
     * @return list<EtatCatalogue>
     */
    public function actualiser(\DateTimeImmutable $maintenant): array
    {
        $etats = $this->lire();
        $lisibles = array_values(array_filter($etats, static fn (EtatCatalogue $e): bool => $e->lisible() && null !== $e->expireLe));
        // L'échéance qui compte est la plus proche : une copie en retard expire avant l'autre.
        usort($lisibles, static fn (EtatCatalogue $a, EtatCatalogue $b): int => $a->expireLe <=> $b->expireLe);
        $memoire = [
            'lu_le' => $maintenant->format(\DATE_ATOM),
            'expire_le' => [] === $lisibles ? null : $lisibles[0]->expireLe?->format(\DATE_ATOM),
            'sequence' => [] === $lisibles ? null : $lisibles[0]->sequence,
            'coherent' => EtatCatalogue::coherents($etats),
            'lisible' => [] !== $lisibles,
            'adresses' => array_map(static fn (EtatCatalogue $e): array => ['adresse' => $e->adresse, 'lecture' => $e->lecture, 'sequence' => $e->sequence,
                'publie_le' => $e->publieLe?->format(\DATE_ATOM), 'expire_le' => $e->expireLe?->format(\DATE_ATOM), 'empreinte' => $e->empreinte], $etats),
            'composants' => [] === $lisibles ? [] : $lisibles[0]->composants,
        ];
        $dossier = \dirname($this->fichierEtat);
        if (is_dir($dossier) || @mkdir($dossier, 0o750, true)) {
            file_put_contents($this->fichierEtat, json_encode($memoire, JSON_THROW_ON_ERROR));
        }

        return $etats;
    }

    /**
     * @return array{lu_le: string, expire_le: ?string, sequence: ?int, coherent: bool, lisible: bool,
     *     adresses: list<array{adresse: string, lecture: string, sequence: ?int, publie_le: ?string, expire_le: ?string, empreinte: ?string}>,
     *     composants: array<string, string>}|null dernière lecture mémorisée
     */
    public function derniereLecture(): ?array
    {
        $donnees = json_decode((string) @file_get_contents($this->fichierEtat), true);
        if (!\is_array($donnees) || !\is_string($donnees['lu_le'] ?? null)) {
            return null;
        }

        return [
            'lu_le' => $donnees['lu_le'],
            'expire_le' => \is_string($donnees['expire_le'] ?? null) ? $donnees['expire_le'] : null,
            'sequence' => \is_int($donnees['sequence'] ?? null) ? $donnees['sequence'] : null,
            'coherent' => true === ($donnees['coherent'] ?? false),
            'lisible' => true === ($donnees['lisible'] ?? false),
            'adresses' => array_values(array_filter(\is_array($donnees['adresses'] ?? null) ? $donnees['adresses'] : [], 'is_array')),
            'composants' => \is_array($donnees['composants'] ?? null) ? array_map('strval', $donnees['composants']) : [],
        ];
    }

    /** @return list<string> adresses lues, dans l'ordre du noyau */
    public function adresses(): array
    {
        return $this->verification->adresses();
    }

    public function clePublique(): ?string
    {
        return $this->verification->clePublique();
    }

    /** @return list<EtatCatalogue> */
    public function lire(): array
    {
        return array_map($this->lireAdresse(...), $this->adresses());
    }

    public function lireAdresse(string $adresse): EtatCatalogue
    {
        $catalogue = $this->http->telecharger($adresse);
        $signature = 200 === $catalogue['statut'] ? $this->http->telecharger($adresse.'.sig', 4096) : ['statut' => 0, 'corps' => ''];
        if (200 !== $catalogue['statut'] || 200 !== $signature['statut']) {
            return new EtatCatalogue($adresse, 'injoignable');
        }
        $cle = $this->clePublique();
        if (null === $cle || !SignatureCatalogue::verifier($catalogue['corps'], trim($signature['corps']), $cle)) {
            return new EtatCatalogue($adresse, 'signature');
        }

        return EtatCatalogue::depuisContenu($adresse, $catalogue['corps']);
    }
}
