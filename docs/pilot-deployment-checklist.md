# Déploiement pilote sur Likuid — liste de contrôle (données FICTIVES uniquement)

Objectif : installer l'application sur l'hébergeur réel pour lever les points 5, 7, 8, 9 et 14 du `go-no-go.md`.
**Aucune donnée réelle d'enfant, de famille ou de personnel** avant les points 1 à 9 et 15 du go/no-go. Le site public reste
désactivé (`site.enabled`) tant que ses textes, photos et mentions légales ne sont pas validés (points 18 et 18 bis).

Procédure détaillée : `deployment-guide.md` §1 à §4. Exploitation : `operations-runbook.md`.

## 0. À réunir avant de commencer (par la direction)
- [ ] Accès cPanel (compte Likuid), accès SSH/Terminal si disponible, nom de domaine ou sous-domaine choisi (ex. `app.<domaine>`).
- [ ] Un compte e-mail dédié à l'envoi (ex. `no-reply@<domaine>`) créé dans cPanel, avec ses paramètres SMTP (cPanel → Comptes e-mail → Configuration).
- [ ] Deux personnes habilitées pour conserver les clés hors serveur (directeur + un administrateur) — point 8.
- [ ] Confirmation écrite de la localisation des serveurs (point 1/2) : à demander à Likuid en parallèle, elle ne bloque pas le pilote fictif.

## 1. Préparation de l'archive (poste de l'administrateur technique)
- [ ] `composer install --no-dev --optimize-autoloader` (le dossier `vendor/` n'est pas dans Git).
- [ ] Archive sans `.git`, `tests/`, `.env`, `storage/` ; vérifier qu'aucun secret ni sauvegarde n'est inclus.
- [ ] Déposer le dossier de l'application hors `public_html`, et seul `public/` comme DocumentRoot (deployment-guide §2).

## 2. Installation (deployment-guide §3)
- [ ] `php tools/hosting-preflight.php` (PHP ≥ 8.2, extensions, sodium, Argon2id) ; supprimer le script ensuite.
- [ ] Base + utilisateur dédiés ; vérifier le privilège `TRIGGER` (immuabilité comptable).
- [ ] `.env` (0600) : `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` en https, base, `MAIL_*` (voir ci-dessous).
- [ ] `php bin/console keys:generate` → **sauvegarder `APP_KEY` et les clés hors serveur (point 8)**.
- [ ] `php bin/console migrate` puis `seed:base` (jamais les données de démonstration), puis `user:create-superadmin`.
- [ ] Contrôles d'accès direct : `/.env`, `/storage/…`, `/vendor/…`, `/app/…` doivent répondre 403/404.

## 3. E-mail (point 7)
`.env` : `MAIL_HOST`, `MAIL_PORT` (465 ou 587), `MAIL_ENCRYPTION` (`ssl` pour 465, `tls` pour 587), `MAIL_USER`, `MAIL_PASS`, `MAIL_FROM`, `MAIL_FROM_NAME`.
- [ ] `php bin/console mail:test <votre adresse>` → `[OK]` puis **réception réelle constatée** (et hors courrier indésirable).
- [ ] `php bin/console health:check` : la ligne « SMTP configuré » est `[OK]`.
- [ ] Inviter un parent FICTIF depuis l'application et vérifier que le lien reçu fonctionne.

## 4. Tâches planifiées et sauvegardes (points 5, 9, 14)
- [ ] Crons (deployment-guide §4) : `notifications:send`, `backup:run`, `accounting:verify`, `health:check`, et `site:purge` si le site est activé.
- [ ] `php bin/console backup:keygen` ; **clé privée hors serveur**.
- [ ] `php bin/console backup:run` puis `backup:verify` ; **restauration complète testée** (`operations-runbook.md` §2) dans une base d'essai.
- [ ] Copie hebdomadaire hors hébergeur en place (point 9) ; première copie vérifiée.
- [ ] `health:check` sans `[KO]` pendant 7 jours consécutifs (point 14).

## 5. Recette sur données fictives (points 12 et 13)
- [ ] Un profil pilote par rôle exécute son parcours (guides : `user-guides.md`) ; procès-verbal de recette.
- [ ] Vérifier sur l'hébergeur : HTTPS forcé, en-têtes de sécurité, cookies `Secure`, pages d'erreur génériques.

## Ce que ce pilote ne couvre pas
Avis juridique/ARTCI, contrat et DPA Likuid, audit externe, responsable de la protection des données, validation du plan comptable,
paie réelle (aucun barème), Mobile Money (aucun prestataire), WhatsApp (compte non créé). Le NO-GO pour les données réelles demeure.
