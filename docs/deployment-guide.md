# Guide de déploiement cPanel — EDUCARE CI

Version 0.1 (Phase 0) — **procédure cible, non encore exécutée**. À affiner en Phase 6 après audit de l'environnement réel.

> Pas de données réelles sur l'hébergement avant validation juridique (voir `security-policy.md` §6).

## 1. Audit préalable de l'environnement (à faire avant Phase 1)

Créer un fichier temporaire `info.php` (supprimé aussitôt) ou utiliser « MultiPHP Manager » / Terminal et relever :

| Point | Attendu | Pourquoi |
|---|---|---|
| Version PHP | ≥ 8.2 (8.4 si possible) | Code ≥ 8.2 |
| Extensions | pdo_mysql, mbstring, intl, sodium, gd, zip, fileinfo, openssl, curl, xml, dom | Chiffrement, PDF/Excel |
| `memory_limit`, `max_execution_time`, `upload_max_filesize` | ≥ 256 Mo, ≥ 60 s, ≥ 20 Mo | Dompdf/PhpSpreadsheet |
| MySQL/MariaDB | version exacte, privilège `TRIGGER`, `CREATE VIEW`, `LOCK TABLES` | Triggers/vues |
| Cron | fréquence minimale (1 min ?) | Files d'attente |
| SSH/Terminal | disponible ? | Composer, migrations CLI |
| Composer | disponible sur le serveur ? sinon `vendor/` construit en local | |
| `.htaccess`/AllowOverride | actif | Réécriture |
| Localisation serveur | confirmée par écrit | Conformité |
| SMTP | hôte, quotas d'envoi | Notifications |
| Sauvegardes hébergeur | fréquence, rétention, localisation | |

## 2. Structure sur le serveur

```text
/home/<compte>/
├─ educare/                 ← code applicatif (HORS DocumentRoot)
│  ├─ app/ config/ database/ resources/ routes/ vendor/ bin/
│  ├─ storage/              ← 0750 ; logs, documents, exports, backups, sessions, keys
│  └─ .env                  ← 0600, non versionné
└─ public_html/             ← DocumentRoot (ou sous-domaine dédié, ex. app.<domaine>)
   ├─ index.php             ← charge ../educare/app/bootstrap.php
   ├─ .htaccess
   ├─ assets/ manifest.json service-worker.js
```

Préférer un **sous-domaine** (ex. `app.cespsy.org`) dont le DocumentRoot pointe sur un dossier `public/` dédié, pour ne pas mélanger avec un éventuel site vitrine.

## 3. Première installation (procédure)

1. cPanel → MySQL Databases : créer base + utilisateur dédié (mot de passe fort), privilèges limités à cette base.
2. Activer PHP 8.2+/8.4 pour le domaine (MultiPHP Manager), activer les extensions.
3. Activer **AutoSSL** ; forcer HTTPS (`.htaccess` + HSTS une fois HTTPS validé).
4. Déployer le code : `git clone`/pull depuis le dépôt privé (clé de déploiement lecture seule, ou « Git Version Control » de cPanel) **ou** archive construite en local (`composer install --no-dev --optimize-autoloader`) transférée en SFTP.
5. Copier `.env.example` → `.env` ; renseigner BD, SMTP, `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`.
6. Générer les clés : `php bin/console keys:generate` → `storage/keys/` (0400) ; **sauvegarder la clé hors serveur** (sans elle les données chiffrées sont perdues).
7. `php bin/console migrate` puis `php bin/console seed:base` (rôles, permissions, plan comptable modèle). **Jamais** les seeds de démonstration en production.
8. `php bin/console user:create-superadmin` (mot de passe temporaire, MFA obligatoire à la première connexion).
9. Vérifier permissions : `storage/` inaccessible par le web (hors DocumentRoot) ; test d'accès direct à `/.env`, `/storage/…`, `/vendor/…` → 404/403.
10. Configurer les crons (§4).
11. Lancer `php bin/console health:check` (BD, droits, clés, extensions, HTTPS, en-têtes).

## 4. Crons (cPanel → Cron Jobs)

```text
* * * * *      /usr/local/bin/php /home/<compte>/educare/bin/console queue:work --max-time=50
*/15 * * * *   /usr/local/bin/php /home/<compte>/educare/bin/console reminders:send
15 1 * * *     /usr/local/bin/php /home/<compte>/educare/bin/console invoices:generate
30 2 * * *     /usr/local/bin/php /home/<compte>/educare/bin/console backup:run
0 3 * * *      /usr/local/bin/php /home/<compte>/educare/bin/console accounting:verify
0 4 * * 1      /usr/local/bin/php /home/<compte>/educare/bin/console retention:review
```
**Phase 4a** : `accounting:verify` est disponible dès maintenant (code retour ≠ 0 en cas d'incohérence, avertissement si les triggers d'immuabilité sont absents). `invoices:generate`, `queue:work`, `reminders:send`, `backup:run`, `retention:review` restent à venir.
**Triggers MySQL/MariaDB** : les migrations `0018_immuabilite_comptable` et `0020_immuabilite_decaissements` créent 12 triggers au total ; sur mutualisé, l'utilisateur de base doit avoir le privilège `TRIGGER`. S'il est refusé, noter l'écart, ne pas modifier la migration, et s'appuyer sur `accounting:verify` (avertissement) en attendant une solution.
**Phase 5** : ajouter `*/5 * * * * … bin/console notifications:send` (traite la file d'e-mails du portail). **Un mailer SMTP est requis avant toute utilisation réelle** : en production, `LogMailer` refuse d'envoyer ; les invitations échouent proprement (aucune invitation créée) et les notifications passent en échec après 5 tentatives. Renseigner `APP_URL` (liens d'invitation).
Chemin PHP CLI à confirmer (`which php` / MultiPHP). Le PHP CLI doit être de la même version que le web.

## 5. Mise à jour (déploiement contrôlé)

1. Sauvegarde complète (BD + `storage/`) **avant** toute mise à jour ; vérifier qu'elle est lisible.
2. Mode maintenance : `php bin/console maintenance:on`.
3. Récupérer la version étiquetée (tag), `composer install --no-dev`, `php bin/console migrate` (les migrations sont transactionnelles quand MySQL le permet ; DDL MySQL = commit implicite → chaque migration doit être idempotente/réversible par script).
4. `health:check`, tests de fumée manuels, `maintenance:off`.
5. Retour arrière : restaurer la sauvegarde + version précédente du code.

## 6. Sauvegardes

- `backup:run` : dump SQL + archive de `storage/documents`, chiffrés avec la **clé publique** de sauvegarde, rotation (7 quotidiennes, 4 hebdomadaires, 12 mensuelles — à valider).
- Copie **hors hébergeur** (poste direction chiffré, stockage tiers conforme) ; la clé privée de déchiffrement n'est **pas** sur le serveur.
- Restauration documentée et **testée** (Phase 6) sur une instance de test avec données fictives.

## 7. Vérifications de production

Connexion HTTPS uniquement, redirection HTTP→HTTPS, en-têtes de sécurité, cookies Secure, `APP_DEBUG=false`, pages d'erreur génériques, MFA actif sur comptes sensibles, crons exécutés (dernier passage dans `health:check`), sauvegarde du jour présente, aucune extension de fichier sensible accessible, `composer audit` propre.

## 8. Développement local

PHP ≥ 8.2, Composer, MariaDB/MySQL locale, `cp .env.example .env`, `composer install`, `php bin/console migrate`, `php -S localhost:8000 -t public`. Seeds de démonstration = **données fictives uniquement**.
