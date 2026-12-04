<?php

declare(strict_types=1);

namespace Blobora\Core\Kernel;

use Blobora\Core\Domain\Aide\FournisseurAideInterface;
use Blobora\Core\Domain\Environnement\Effet;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Http\ContexteSession;
use Blobora\Core\Http\Middleware\CsrfMiddleware;
use Blobora\Core\Infrastructure\Qr\CodeQr;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Http\Route;
use Blobora\Core\Kernel\Http\RouteCollection;
use Blobora\Core\Service\GestionVues;
use Blobora\Core\Service\IconesModules;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

/**
 * Rendu des vues Twig. Auto-échappement actif (SECURITY.md §4) ; les modules
 * ajoutent leurs gabarits sous l'espace de noms "@<module>".
 */
final class Vues
{
    private readonly Environment $twig;

    private readonly FilesystemLoader $loader;

    /** @var array<string, mixed> */
    private array $globales = [];

    /** @var ?\Closure(?Utilisateur, Request): array<string, mixed> navigation par espaces (ADR 0026) */
    private ?\Closure $navigation = null;

    /** @var (\Closure(Utilisateur, string): bool)|null */
    private ?\Closure $autorisation = null;

    public function __construct(
        string $dossierTemplates,
        ?string $dossierCache,
        private readonly Environnement $environnement,
        private readonly Traducteur $traducteur,
        private readonly RouteCollection $routes,
        private readonly string $version,
    ) {
        $this->loader = new FilesystemLoader([$dossierTemplates.'/core'], $dossierTemplates);
        $this->loader->addPath($dossierTemplates.'/core', 'core');

        $this->twig = new Environment($this->loader, [
            'cache' => $dossierCache ?? false,
            'debug' => $environnement->afficheTraces(),
            'strict_variables' => Environnement::Production !== $environnement,
            'autoescape' => 'html',
        ]);

        $this->twig->addFunction(new TwigFunction('t', $this->traducteur->t(...)));
        // ressource('/assets/css/portail.css') → « …portail.css?v=1a2b3c4d » : l'adresse change dès que le
        // fichier change, et le navigateur ne garde plus une ancienne feuille de style après une mise à jour
        // (1.2.1 : menu blanc sur blanc dans Edge, qui gardait la feuille de la 1.1).
        $public = \dirname($dossierTemplates).'/public';
        $this->twig->addFunction(new TwigFunction('ressource', static function (string $chemin) use ($public, $version): string {
            $fichier = $public.$chemin;
            $empreinte = is_file($fichier) ? (string) filemtime($fichier).'-'.(string) filesize($fichier) : '';

            return $chemin.'?v='.substr(hash('sha256', $version.'|'.$empreinte), 0, 10);
        }));
        $this->twig->addFunction(new TwigFunction('url', $this->routes->url(...)));
        $this->twig->addFunction(new TwigFunction('route_existe', $this->routes->aNom(...)));
        // peut('stock.objet.modifier') : pour afficher ou masquer un bouton. Jamais une protection :
        // la permission est vérifiée côté serveur par la route.
        $this->twig->addFunction(new TwigFunction('peut', function (array $contexte, string $permission): bool {
            $utilisateur = $contexte['utilisateur'] ?? null;

            return null !== $this->autorisation && $utilisateur instanceof Utilisateur && ($this->autorisation)($utilisateur, $permission);
        }, ['needs_context' => true]));
        // qr('https://…/objets/VELO-000001', 120, 'QR code de VELO-000001') : SVG généré, sûr à insérer.
        $this->twig->addFunction(new TwigFunction('qr', CodeQr::svg(...), ['is_safe' => ['html']]));
        // vues_enregistrees('stock.objets') : vues de la liste visibles par l'utilisateur connecté.
        $this->twig->addFunction(new TwigFunction('vues_enregistrees', function (array $contexte, string $cible): array {
            $utilisateur = $contexte['utilisateur'] ?? null;

            return null !== $this->vuesEnregistrees && $utilisateur instanceof Utilisateur ? ($this->vuesEnregistrees)($utilisateur, $cible) : [];
        }, ['needs_context' => true]));
        // Aide en ligne (ADR 0035) : rien si le module Aide est décoché.
        // aide_contexte() → {url, panneau, titre} de l'aide de l'écran courant, ou null.
        $this->twig->addFunction(new TwigFunction('aide_contexte', function (array $contexte): ?array {
            $utilisateur = $contexte['utilisateur'] ?? null;
            $requete = \is_array($contexte['requete'] ?? null) ? $contexte['requete'] : [];
            if (null === $this->aide || !$utilisateur instanceof Utilisateur) {
                return null;
            }

            return ($this->aide)()->contexte($utilisateur, \is_string($requete['route'] ?? null) ? $requete['route'] : null, \is_string($requete['composant'] ?? null) ? $requete['composant'] : null);
        }, ['needs_context' => true]));
        // aide_centre() → adresse du centre d'aide pour le menu, ou null.
        $this->twig->addFunction(new TwigFunction('aide_centre', function (array $contexte): ?string {
            $utilisateur = $contexte['utilisateur'] ?? null;

            return null !== $this->aide && $utilisateur instanceof Utilisateur ? ($this->aide)()->centre($utilisateur) : null;
        }, ['needs_context' => true]));
        // aide_url('stock.prets.preter') → adresse de l'article, ou null s'il n'est pas visible.
        $this->twig->addFunction(new TwigFunction('aide_url', function (array $contexte, string $cle): ?string {
            $utilisateur = $contexte['utilisateur'] ?? null;

            return null !== $this->aide && $utilisateur instanceof Utilisateur ? ($this->aide)()->url($utilisateur, $cle) : null;
        }, ['needs_context' => true]));
        // operation_journal('pret', 'stock.pret') → « Prêt » : libellé fourni par le composant (LibellesJournal).
        $this->twig->addFunction(new TwigFunction('operation_journal', function (string $type, ?string $entiteType = null): string {
            return null !== $this->libellesJournal ? ($this->libellesJournal)()->operation($type, $entiteType) : $this->traducteur->t('core.journal.types.'.$type);
        }));
        // champ_journal('caisse.paheko.adresse', 'parametre') → « adresse de Paheko ».
        $this->twig->addFunction(new TwigFunction('champ_journal', function (string $champ, ?string $entiteType = null): string {
            return null !== $this->libellesJournal ? ($this->libellesJournal)()->champ($champ, $entiteType) : $champ;
        }));
        // icone_module('stock', 24) → <svg> assaini de l'icône du module ; sans icône, le texte de repli (émoji) échappé.
        $this->twig->addFunction(new TwigFunction('icone_module', function (?string $id, int $taille = 20, string $classe = '', string $repli = ''): string {
            $svg = null !== $this->icones && null !== $id && '' !== $id ? ($this->icones)()->balise($id, $taille, $classe) : '';

            return '' !== $svg ? $svg : htmlspecialchars($repli, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }, ['is_safe' => ['html']]));
        // environnement() → bandeau et préfixe hors production (environnements.md §7) ; null avant le démarrage.
        $this->twig->addFunction(new TwigFunction('environnement', function (): ?array {
            if (null === $this->environnementPortail) {
                return null;
            }
            try {
                return ($this->environnementPortail)();
            } catch (\Throwable) {
                return null;
            }
        }));
        // effet_autorise('document_officiel') → faux hors production : un gabarit marque alors « SPÉCIMEN » (ADR 0043).
        $this->twig->addFunction(new TwigFunction('effet_autorise', function (string $effet): bool {
            return null === $this->garde || ($this->garde)()->autorise(Effet::from($effet));
        }));
        $this->twig->addGlobal('app', [
            'version' => $this->version,
            'env' => $this->environnement->value,
            'langue' => $this->traducteur->langue(),
        ]);
    }

    public function ajouterEspaceDeNoms(string $espace, string $dossier): void
    {
        if (is_dir($dossier)) {
            $this->loader->addPath($dossier, $espace);
        }
    }

    /** @var ?\Closure(): array{nom: ?string, logo: ?string, demo: bool} */
    private ?\Closure $portail = null;

    /** @var ?\Closure(): array<string, mixed> */
    private ?\Closure $environnementPortail = null;

    /** @param \Closure(): array<string, mixed> $environnement bandeau et préfixes (ADR 0043) */
    public function definirEnvironnement(\Closure $environnement): void
    {
        $this->environnementPortail = $environnement;
    }

    /** @var ?\Closure(): GardeEnvironnement */
    private ?\Closure $garde = null;

    /** @param \Closure(): GardeEnvironnement $garde garde des effets, pour effet_autorise() */
    public function definirGarde(\Closure $garde): void
    {
        $this->garde = $garde;
    }

    /** @param \Closure(): array{nom: ?string, logo: ?string, demo: bool} $portail */
    public function definirPortail(\Closure $portail): void
    {
        $this->portail = $portail;
    }

    /** @var ?\Closure(Utilisateur, string): array<int, array<string, mixed>> */
    private ?\Closure $vuesEnregistrees = null;

    /** @param \Closure(): LibellesJournal $libelles */
    public function definirLibellesJournal(\Closure $libelles): void
    {
        $this->libellesJournal = $libelles;
    }

    public function definirVuesEnregistrees(\Closure $vues): void
    {
        $this->vuesEnregistrees = $vues;
    }

    /** @var ?\Closure(): FournisseurAideInterface */
    private ?\Closure $aide = null;

    /** @var (\Closure(): LibellesJournal)|null */
    private ?\Closure $libellesJournal = null;

    /** @var (\Closure(): IconesModules)|null */
    private ?\Closure $icones = null;

    /** @param \Closure(): IconesModules $icones */
    public function definirIcones(\Closure $icones): void
    {
        $this->icones = $icones;
    }

    /** @param \Closure(): FournisseurAideInterface $aide */
    public function definirAide(\Closure $aide): void
    {
        $this->aide = $aide;
    }

    /** @param \Closure(Utilisateur, string): bool $autorisation */
    public function definirAutorisation(\Closure $autorisation): void
    {
        $this->autorisation = $autorisation;
    }

    /** @param \Closure(?Utilisateur, Request): array<string, mixed> $navigation */
    public function definirNavigation(\Closure $navigation): void
    {
        $this->navigation = $navigation;
    }

    public function globale(string $nom, mixed $valeur): void
    {
        $this->globales[$nom] = $valeur;
    }

    /** @param array<string, mixed> $contexte */
    public function rendre(string $gabarit, array $contexte = [], ?Request $requete = null): string
    {
        $contexte += $this->globales;
        if (null !== $requete) {
            $contexte += [
                'requete' => [
                    'chemin' => $requete->chemin(),
                    'filtres' => GestionVues::filtres(http_build_query($requete->toutQuery())),
                    'htmx' => $requete->estHtmx(),
                    'route' => ($route = $requete->attribut('_route')) instanceof Route ? $route->nom() : null,
                    'composant' => $route instanceof Route ? $route->composant() : null,
                ],
                'csp_nonce' => (string) $requete->attribut('csp_nonce', ''),
            ];
            $session = $requete->attribut(ContexteSession::ATTRIBUT);
            if ($session instanceof ContexteSession) {
                $contexte += [
                    'utilisateur' => $session->utilisateur(),
                    'csrf' => ['champ' => CsrfMiddleware::CHAMP, 'jeton' => $session->jetonCsrf()],
                    'messages' => $session->messagesAAfficher(),
                    'navigation' => null === $this->navigation ? [] : ($this->navigation)($session->utilisateur(), $requete),
                ];
            }
        }
        $contexte += ['utilisateur' => null, 'csrf' => null, 'messages' => [], 'navigation' => []];
        $contexte += ['instance' => null === $this->portail ? ['nom' => null, 'logo' => null, 'demo' => false] : ($this->portail)()];

        return $this->twig->render($gabarit, $contexte);
    }

    /** @param array<string, mixed> $contexte */
    public function reponse(string $gabarit, array $contexte = [], ?Request $requete = null, int $statut = 200): Response
    {
        return Response::html($this->rendre($gabarit, $contexte, $requete), $statut);
    }

    public function twig(): Environment
    {
        return $this->twig;
    }
}
