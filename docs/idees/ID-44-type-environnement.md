# ID-44 — Changement du type d'environnement depuis les paramètres

> **Origine :** Eric, 09/12/2026.  
> **Adaptation :** mise en fiche le 17/12/2026 au format commun des idées ; le texte d'origine est conservé.  
> **Nature :** à qualifier. **Maturité :** non qualifiée. **Priorité :** non arbitrée.  
> **Titre d'origine :** Changement du type d'environnement depuis les paramètres du portail.

---

## 1. Présentation et objectifs

*Permettre à l'administrateur d'identifier et de faire évoluer clairement la nature de l'environnement depuis les paramètres de Blobora Portal. Cette proposition reste en réflexion : elle ne constitue ni une spécification validée ni une autorisation de commencer son développement.*

Permettre à un administrateur autorisé de consulter et de modifier directement dans les options de Blobora Portal le profil de l'installation : développement, intégration/test, préproduction, homologation/recette ou production. Le type courant doit être visible de manière compréhensible dans l'administration afin d'éviter toute confusion entre plusieurs installations.

## 2. Principes et points de vigilance

- Distinguer le profil d'environnement déclaré dans Portal de la configuration technique réelle de l'installation. Changer le profil ne doit pas reconfigurer implicitement les serveurs, bases de données, URL, services externes, comptes, secrets ou autres paramètres d'infrastructure.
- Rendre le changement explicite, réservé aux administrateurs habilités, avec confirmation et avertissements adaptés, en particulier lors d'un passage vers ou depuis la production.
- Étudier les comportements qui pourraient dépendre du profil : affichage d'avertissements, activation des outils de diagnostic, visibilité des fonctions expérimentales, niveau de journalisation, restrictions sur les données fictives ou les opérations dangereuses. Aucun comportement ne doit être activé ou désactivé silencieusement sans règle définie.
- Prévoir une indication persistante et difficile à manquer du profil courant dans l'administration, éventuellement avec une distinction visuelle pour les environnements non productifs.
- Conserver une valeur sûre lors de l'installation initiale et définir le comportement en cas de profil absent, inconnu ou incompatible avec la version du portail.
- Étudier la traçabilité des changements : auteur, date, ancienne et nouvelle valeur, ainsi que les éventuelles confirmations effectuées.
- Clarifier la relation avec les environnements déclarés par les modules dans **ID-34** : le profil de l'installation Portal constitue un contexte global, tandis que les environnements autorisés/déclarés par un module décrivent sa compatibilité ou ses conditions d'exécution. Ces deux notions doivent rester cohérentes sans être confondues.

**Origine :** proposition formulée par Eric le 09/12/2026. **Statut :** idée en réflexion, à arbitrer avant toute spécification ou mise en développement.
