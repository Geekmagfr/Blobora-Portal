# ID-39 — Expérience multilingue, de l'installation à toute l'interface

> **Origine :** Eric, au cours d'un échange avec l'assistant, 09/12/2026 ; compléments d'architecture co-construits pendant la discussion.  
> **Adaptation :** mise en fiche le 17/12/2026 au format commun des idées ; le texte d'origine est conservé.  
> **Nature :** à qualifier. **Maturité :** non qualifiée. **Priorité :** non arbitrée.  
> **Titre d'origine :** Expérience multilingue cohérente, de l'installation à toute l'interface.  
> **Idées liées :** [ID-39](ID-39-multilingue.md), [ID-40](ID-40-installation-fichier-declencheur.md), [ID-41](ID-41-installation-archive-complete.md) et [ID-42](ID-42-packs-distributions.md) forment un même ensemble. Les principes communs aux voies d'installation sont dans la fiche ID-42.

---

## 1. Présentation et objectifs

*Simplifier radicalement la première installation tout en conservant une voie autonome hors ligne et en permettant à la communauté de fabriquer ses propres distributions. Ces propositions restent en réflexion : elles ne constituent ni une spécification validée ni une autorisation de commencer leur développement.*

Lors de la toute première ouverture de l'installateur, présenter un écran de sélection de langue, dans l'esprit de WordPress. La langue choisie doit être utilisée immédiatement pour l'ensemble du parcours d'installation. Après installation, proposer dans les paramètres du portail un moyen simple et facilement accessible de changer la langue d'affichage. Le changement doit s'appliquer de façon cohérente à toute l'interface, au noyau comme à l'ensemble des modules, sans réglages manuels module par module. Prévoir, si le modèle de comptes et de préférences le permet, une préférence linguistique par utilisateur, avec une langue par défaut définie pour le portail et un comportement compréhensible pour les visiteurs non connectés. Chaque module doit pouvoir embarquer/déclarer ses ressources de traduction et les rendre disponibles automatiquement dans le sélecteur global lorsqu'il est installé.

## 2. Compléments de réflexion pour l'internationalisation

- Prévoir une stratégie de repli explicite lorsqu'une traduction est absente : langue choisie, puis langue de repli du portail, puis langue source du module, sans afficher de clés techniques à l'utilisateur.
- Centraliser les conventions de traduction et les outils communs (format des fichiers, extraction des chaînes, validation et génération des catalogues) afin que les développeurs de modules n'aient pas à réinventer leur méthode.
- Gérer correctement les pluriels, variables, dates, heures, nombres, devises et formats régionaux ; langue et paramètres régionaux (locale) sont liés mais ne doivent pas être confondus.
- Éviter la concaténation de fragments de phrases dans le code : chaque message doit pouvoir être traduit naturellement.
- Étudier la prise en charge de langues s'écrivant de droite à gauche et l'adaptation des composants d'interface concernés.
- Documenter le processus de contribution, de mise à jour et de contrôle qualité des traductions, y compris pour les modules tiers et les distributions communautaires.
- Le changement de langue ne doit pas modifier les données métier ni les valeurs stockées ; seules leur présentation et leur mise en forme localisée changent, sauf cas explicitement documenté.

Ces compléments sont des pistes à étudier, pas des choix de bibliothèque, de format ou d'architecture déjà arrêtés.
