#!/usr/bin/env python3
"""
Recette de bout en bout du fournisseur d'identité (phase 24) contre un vrai
Nextcloud avec l'application officielle user_oidc.

Usage : nextcloud_oidc.py <url-portail> <url-nextcloud> <identifiant-admin> <mot-de-passe> <commande-occ>

1. crée l'application « Nextcloud » dans Paramètres → Applications connectées ;
2. déclare le portail dans Nextcloud (occ user_oidc:provider) ;
3. joue le navigateur d'une bénévole : Nextcloud → portail (connexion) → Nextcloud ;
4. vérifie que Nextcloud a créé le compte avec le nom et l'adresse du portail,
   et qu'une lectrice est refusée par le portail.
"""
import html
import json
import re
import shlex
import subprocess
import sys
import urllib.error
import urllib.parse
import urllib.request
from http.cookiejar import CookieJar

PORTAIL, NEXTCLOUD, ADMIN, MDP, OCC = sys.argv[1:6]


class Navigateur:
    def __init__(self):
        self.cookies = CookieJar()
        sans_redirection = type('SansRedirection', (urllib.request.HTTPRedirectHandler,), {'redirect_request': lambda *a, **k: None})
        self.ouvreur = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.cookies), sans_redirection)

    def requete(self, url, donnees=None):
        corps = urllib.parse.urlencode(donnees).encode() if donnees is not None else None
        try:
            r = self.ouvreur.open(urllib.request.Request(url, data=corps), timeout=60)
            return r.status, dict(r.headers), r.read().decode('utf-8', 'replace')
        except urllib.error.HTTPError as e:
            return e.code, dict(e.headers), e.read().decode('utf-8', 'replace')

    def suivre(self, url, donnees=None, etapes=15):
        """Suit les redirections (y compris entre les deux sites) ; rend la dernière réponse et son adresse."""
        for _ in range(etapes):
            statut, entetes, corps = self.requete(url, donnees)
            donnees = None
            lieu = entetes.get('Location') or entetes.get('location')
            if statut in (301, 302, 303, 307) and lieu:
                url = urllib.parse.urljoin(url, lieu)
                continue
            return statut, url, corps
        raise SystemExit('Trop de redirections')


def jeton_csrf(corps):
    m = re.search(r'name="_csrf" value="([a-f0-9]{64})"', corps)
    assert m, 'jeton anti-CSRF introuvable'
    return m.group(1)


def occ(*arguments):
    commande = shlex.split(OCC) + list(arguments)
    return subprocess.run(commande, check=True, capture_output=True, text=True).stdout


def verifier(condition, message):
    if not condition:
        raise SystemExit('✗ ' + message)
    print('✓ ' + message)


# 1. Application connectée créée par l'administrateur du portail.
admin = Navigateur()
_, _, page = admin.suivre(PORTAIL + '/connexion')
admin.suivre(PORTAIL + '/connexion', {'_csrf': jeton_csrf(page), 'identifiant': ADMIN, 'mot_de_passe': MDP})
_, _, page = admin.suivre(PORTAIL + '/admin/applications/nouvelle')
retour = NEXTCLOUD + '/index.php/apps/user_oidc/code'
statut, _, page = admin.suivre(PORTAIL + '/admin/applications', {'_csrf': jeton_csrf(page), 'nom': 'Nextcloud', 'adresses': retour, 'role': 'benevole'})
client_id = re.search(r'client ID\)</dt><dd><code>([a-f0-9]{32})</code>', page)
secret = re.search(r'client secret\)</dt><dd><code>([A-Za-z0-9_-]{43})</code>', page)
verifier(statut == 200 and client_id and secret, 'application créée, secret affiché une fois')

# 2. Fournisseur déclaré dans Nextcloud.
occ('user_oidc:provider', 'portail', '--clientid=' + client_id.group(1), '--clientsecret=' + secret.group(1),
    '--discoveryuri=' + PORTAIL + '/.well-known/openid-configuration', '--mapping-display-name=name', '--mapping-email=email')
fournisseurs = json.loads(occ('user_oidc:provider', '--output=json'))
identifiant = next(p['id'] for p in fournisseurs if p['identifier'] == 'portail')

# 3. Bénévole : bouton « Se connecter avec… » de Nextcloud, connexion au portail, retour connecté.
def connexion_par_le_portail(identifiant_portail):
    membre = Navigateur()
    statut, url, page = membre.suivre(NEXTCLOUD + '/index.php/apps/user_oidc/login/' + str(identifiant))
    verifier(url.startswith(PORTAIL + '/connexion?retour=%2Foidc%2Fautoriser'), 'Nextcloud renvoie vers la connexion du portail')
    retour_portail = html.unescape(re.search(r'name="retour" value="([^"]+)"', page).group(1))
    return membre, membre.suivre(PORTAIL + '/connexion', {'_csrf': jeton_csrf(page), 'identifiant': identifiant_portail, 'mot_de_passe': MDP, 'retour': retour_portail})

membre, (statut, url, page) = connexion_par_le_portail('benevole-oidc')
verifier(statut == 200 and url.startswith(NEXTCLOUD), 'retour dans Nextcloud après la connexion (' + url + ')')
_, _, accueil = membre.suivre(NEXTCLOUD + '/index.php/apps/dashboard/')
verifier('Bénévole OIDC' in accueil or 'B&eacute;n&eacute;vole OIDC' in accueil or 'data-user-displayname="Bénévole OIDC"' in accueil, 'session Nextcloud ouverte au nom du compte du portail')
utilisateurs = json.loads(occ('user:list', '--output=json', '--info'))
compte = next((u for u in utilisateurs.values() if u.get('display_name') == 'Bénévole OIDC'), None)
verifier(compte is not None and compte.get('email') == 'benevole-oidc@example.org', 'compte créé dans Nextcloud avec le nom et l\'adresse du portail')
verifier('benevole-oidc' not in json.dumps(list(utilisateurs.keys())), 'identifiant Nextcloud opaque (ni identifiant ni numéro du portail)')

# 4. Lectrice : refusée par le portail, aucun compte créé dans Nextcloud.
_, (statut, url, page) = connexion_par_le_portail('lectrice-oidc')
verifier(statut == 403 and url.startswith(PORTAIL + '/oidc/autoriser'), 'lectrice refusée par le portail, sans retour vers Nextcloud')
print('Recette Nextcloud réussie.')
