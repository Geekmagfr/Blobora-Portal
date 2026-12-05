# Collaboration Git — humains et assistants IA

## Hébergement recommandé
GitHub, GitLab ou Forgejo/Gitea peuvent héberger ce dépôt. Le contenu reste portable car il est en Markdown et fichiers standards.

## Paramètres conseillés
- Dépôt privé au départ, le temps de vérifier les droits de diffusion des documents.
- Branche `main` protégée.
- Contributions par branches et Pull Requests/Merge Requests.
- Au moins une validation humaine avant fusion.
- Contrôles CI obligatoires.
- `CODEOWNERS` renseigné avec les vrais comptes des référents.
- Secrets API uniquement dans les variables secrètes CI ou dans un fichier local ignoré.
- Sauvegarde du dépôt et du BookStack.

## Branches
- `main` : contenu validé.
- `docs/...` : pages et sources.
- `fix/...` : corrections.
- `automation/...` : scripts et contrôles.

## IA
Chaque assistant reçoit `AGENTS.md` et les sources pertinentes. Les assistants ne poussent pas directement sur `main`. Les contributions générées par IA doivent être identifiées dans la Pull Request et relues par un humain.

## Données sensibles
Ne pas déposer dans Git : jetons API, mots de passe, coordonnées personnelles non nécessaires, numéros de documents administratifs, clés de véhicule, informations privées de l'ancien propriétaire ou pièces confidentielles.
