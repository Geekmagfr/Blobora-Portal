# Schéma des flux du catalogue des versions (aide « Catalogue des versions »).
# Régénérer : python3 docs/schemas/catalogue-flux.py && rsvg-convert -w 1350 docs/schemas/catalogue-flux.svg -o /tmp/c.png, puis conversion en WebP vers src/Core/Aide/fr/images/catalogue-flux.webp.
OR, BL, GR = '#C2560C', '#1D5FB4', '#1F6B45'
W, H = 900, 1210
o = []
def t(x, y, s, size=14, w='400', fill='#1B2A22', anchor='start'):
    s = s.replace('&', '&amp;').replace('<', '&lt;')
    o.append(f'<text x="{x}" y="{y}" font-size="{size}" font-weight="{w}" fill="{fill}" text-anchor="{anchor}">{s}</text>')
def boite(x, y, w, h, couleur, titre, lignes, fond):
    o.append(f'<rect x="{x}" y="{y}" width="{w}" height="{h}" rx="14" fill="{fond}" stroke="{couleur}" stroke-width="2.5"/>')
    t(x + 18, y + 32, titre, 19, '700', couleur)
    for i, l in enumerate(lignes):
        t(x + 18, y + 58 + i * 21, l, 14)
def fleche(x1, y1, x2, y2, couleur, pointille=False):
    d = ' stroke-dasharray="9 6"' if pointille else ''
    m = 'fo' if couleur == OR else 'fb'
    o.append(f'<line x1="{x1}" y1="{y1}" x2="{x2}" y2="{y2}" stroke="{couleur}" stroke-width="3"{d} marker-end="url(#{m})"/>')
def numero(x, y, n, couleur):
    o.append(f'<circle cx="{x}" cy="{y}" r="13" fill="{couleur}"/>')
    t(x, y + 5, str(n), 14, '700', '#FFFFFF', 'middle')

# Acteurs
boite(30, 70, 270, 160, OR, 'Poste du mainteneur', ['votre ordinateur personnel', 'clé privée (ici seulement)', 'signe archives et catalogue'], '#FFF6EE')
boite(600, 70, 270, 160, '#24292F', 'GitHub', ['dépôt Blobora-Portal', 'CI : archives + catalogue.json', 'Releases : copie de secours'], '#F6F8FA')
boite(30, 470, 340, 160, GR, 'Serveur maître', ['blobora.geekmag.fr (votre VPS)', 'catalogue.json', 'catalogue.json.sig', 'fichiers statiques, sans clé privée'], '#EEF7F1')
boite(30, 900, 840, 150, BL, 'Serveur client', ['chaque Blobora installé (par exemple le portail de Léognan)', 'lit le catalogue une fois par jour, par une tâche automatique', 'vérifie la signature avec la clé publique livrée dans noyau.json', 'n’ouvre aucun port entrant : il ne fait que des requêtes sortantes'], '#EEF4FC')
t(450, 38, 'Catalogue des versions : qui parle à qui', 22, '700', '#1B2A22', 'middle')

# Poste <-> GitHub (publication) : trois flèches horizontales, texte au-dessus de chacune
fleche(304, 120, 592, 120, OR); numero(322, 98, 1, OR); t(342, 103, 'requête · HTTPS · port 443', 13)
fleche(596, 168, 308, 168, OR, True); numero(322, 146, 2, OR); t(342, 151, 'téléchargement des fichiers', 13)
fleche(304, 216, 592, 216, OR); numero(322, 194, 4, OR); t(342, 199, 'envoi (upload) · HTTPS · 443', 13)
# Poste -> serveur maître : envoi
fleche(160, 234, 160, 462, OR); numero(186, 330, 3, OR)
t(206, 328, 'envoi (upload)', 14, '700', OR)
t(206, 348, 'SFTP / SSH · port 22', 14)
# Serveur client <-> serveur maître (vérification)
fleche(110, 894, 110, 638, BL); numero(136, 740, 5, BL)
t(156, 736, 'requête GET', 14, '700', BL)
t(156, 756, 'HTTPS · port 443', 14)
fleche(320, 638, 320, 894, BL, True); numero(294, 830, 6, BL)
t(276, 826, 'réponse :', 14, '700', BL, 'end')
t(276, 846, 'téléchargement', 14, '400', '#1B2A22', 'end')
t(276, 866, '(download)', 14, '400', '#1B2A22', 'end')
# Serveur client <-> GitHub (secours)
fleche(650, 894, 650, 238, BL); numero(676, 470, 7, BL)
t(696, 456, 'secours :', 14, '700', BL)
t(696, 476, 'requête GET', 14)
t(696, 496, 'HTTPS · port 443', 14)
fleche(840, 238, 840, 894, BL, True); numero(814, 700, 8, BL)
t(796, 686, 'réponse :', 14, '700', BL, 'end')
t(796, 706, 'téléchargement', 14, '400', '#1B2A22', 'end')
t(796, 726, '(download)', 14, '400', '#1B2A22', 'end')

# Légende
y = 1085
o.append(f'<rect x="30" y="{y}" width="840" height="100" rx="12" fill="#FFFFFF" stroke="#C9D3CD"/>')
o.append(f'<line x1="52" y1="{y+30}" x2="112" y2="{y+30}" stroke="#4A5A51" stroke-width="3" marker-end="url(#fg)"/>')
t(124, y + 35, 'requête : la flèche part de celui qui demande', 14)
o.append(f'<line x1="52" y1="{y+68}" x2="112" y2="{y+68}" stroke="#4A5A51" stroke-width="3" stroke-dasharray="9 6" marker-end="url(#fg)"/>')
t(124, y + 73, 'réponse : les données reviennent vers lui', 14)
o.append(f'<rect x="500" y="{y+20}" width="22" height="14" rx="3" fill="{OR}"/>')
t(532, y + 33, 'publication : par vous (1 à 4)', 14)
o.append(f'<rect x="500" y="{y+58}" width="22" height="14" rx="3" fill="{BL}"/>')
t(532, y + 71, 'vérification : automatique (5 à 8)', 14)

defs = ''.join(f'<marker id="{i}" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="5" markerHeight="5" orient="auto-start-reverse"><path d="M0 0L10 5L0 10Z" fill="{c}"/></marker>' for i, c in (('fo', OR), ('fb', BL), ('fg', '#4A5A51')))
svg = f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W} {H}" width="{W}" height="{H}" font-family="DejaVu Sans, Verdana, sans-serif"><defs>{defs}</defs><rect width="{W}" height="{H}" fill="#FFFFFF"/>' + ''.join(o) + '</svg>'
open('docs/schemas/catalogue-flux.svg', 'w', encoding='utf-8').write(svg)
