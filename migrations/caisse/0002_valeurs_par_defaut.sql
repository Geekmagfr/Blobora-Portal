-- caisse/0002 — Natures et caisse par défaut (phase 32). Comptes proposés d'après
-- le plan comptable associatif, à confirmer par le trésorier (SPECIFICATION §7.3).

INSERT INTO `caisse_natures` (`code`, `libelle`, `compte`, `libre`, `nom_obligatoire`, `systeme`, `ordre`) VALUES
    ('don', 'Don', '754', 1, 0, 1, 10),
    ('participation', 'Participation à l''atelier (prix libre)', '706', 1, 0, 1, 20),
    ('vente', 'Vente', '707', 1, 1, 1, 30),
    ('cotisation', 'Cotisation', '756', 0, 1, 1, 40),
    ('autre', 'Autre', NULL, 1, 0, 1, 90);

INSERT INTO `caisse_caisses` (`libelle`, `compte`, `par_defaut`, `modifie_le`) VALUES
    ('Caisse atelier', '530', 1, UTC_TIMESTAMP());
