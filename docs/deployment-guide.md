# Guide de déploiement cPanel — EDUCARE CI

> Déploiement pilote (données fictives) : liste de contrôle opérationnelle dans `pilot-deployment-checklist.md`.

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

## 1 bis. Pré-vérification automatique de l'hébergement (B2)

Le script `tools/hosting-preflight.php` remplace l'`info.php` temporaire : il ne s'exécute qu'en ligne de commande (refus en HTTP), n'affiche aucun secret et laisse le serveur propre.

```
php tools/hosting-preflight.php                       # PHP et système seulement
PF_DB_HOST=… PF_DB_NAME=… PF_DB_USER=… PF_DB_PASS=… php tools/hosting-preflight.php   # + base de données
```

Il vérifie : version de PHP (8.2 minimum, 8.4 cible), extensions (`pdo_mysql`, `mbstring`, `sodium`, `openssl`, `json`, `fileinfo`), chiffrement libsodium, Argon2id, mémoire, fonctions désactivées, fuseau `Africa/Abidjan`, disque, écriture. Avec les variables `PF_DB_*` : contraintes `CHECK` appliquées, InnoDB, utf8mb4, **privilège TRIGGER** (immuabilité comptable) et tables temporaires, via des tables `pf_*` créées puis supprimées. Facultatif : `PF_SMTP=hote:port`, `PF_HTTPS=hote`. Code retour 1 s'il y a un `[KO]`.
Limites : ne voit ni cron, ni SSH, ni certificat HTTPS, ni DocumentRoot, ni sauvegardes de l'hébergeur, ni localisation des serveurs (à vérifier dans cPanel et par écrit). Supprimer le script du serveur après usage.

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
5. Copier `.env.example` → `.env` ; renseigner BD, SMTP (`MAIL_*`, puis `php bin/console mail:test <adresse>`), `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`.
6. Générer les clés : `php bin/console keys:generate` → `storage/keys/` (0400) ; **sauvegarder la clé hors serveur** (sans elle les données chiffrées sont perdues).
7. `php bin/console migrate` puis `php bin/console seed:base` (rôles, permissions, plan comptable modèle). **Jamais** les seeds de démonstration en production.
8. `php bin/console user:create-superadmin` (mot de passe temporaire, MFA obligatoire à la première connexion).
9. Vérifier permissions : `storage/` inaccessible par le web (hors DocumentRoot) ; test d'accès direct à `/.env`, `/storage/…`, `/vendor/…` → 404/403.
10. Configurer les crons (§4).
11. `php bin/console backup:keygen` (conserver la clé privée hors serveur), puis `php bin/console health:check` (BD, migrations, déclencheurs, clés, extensions, sauvegarde récente, crons récents).

## 4. Crons (cPanel → Cron Jobs)

```text
*/5 * * * *    /usr/local/bin/php /home/<compte>/educare/bin/console notifications:send
30 2 * * *     /usr/local/bin/php /home/<compte>/educare/bin/console backup:run
0 3 * * *      /usr/local/bin/php /home/<compte>/educare/bin/console accounting:verify
0 * * * *      /usr/local/bin/php /home/<compte>/educare/bin/console health:check
```
**Phase 6 : ces quatre tâches sont les seules existantes.** Les commandes `queue:work`, `reminders:send`, `invoices:generate` et `retention:review` envisagées en Phase 0 **n'existent pas** (la facturation d'abonnements est déclenchée depuis l'écran « Transport et cantine »). Détails, surveillance et restauration : `docs/operations-runbook.md`.
**Triggers MySQL/MariaDB** : les migrations `0018_immuabilite_comptable` et `0020_immuabilite_decaissements` créent 12 triggers au total ; sur mutualisé, l'utilisateur de base doit avoir le privilège `TRIGGER`. S'il est refusé, noter l'écart, ne pas modifier la migration, et s'appuyer sur `accounting:verify` (avertissement) en attendant une solution.
**Phase 7h** : ajouter `*/5 * * * * … bin/console whatsapp:send` (file des messages WhatsApp). Renseigner `WHATSAPP_*` dans `.env` seulement après création du compte WhatsApp Business et approbation des deux gabarits (Q33) ; déclarer dans la console Meta le webhook `https://<domaine>/webhooks/whatsapp` avec le même `WHATSAPP_VERIFY_TOKEN` et `WHATSAPP_APP_SECRET` (signature). Le serveur doit pouvoir joindre `graph.facebook.com` en HTTPS sortant. Sans ces valeurs, aucun message n'est envoyé.

**Phase 7g** : ajouter `0 3 * * * … bin/console site:purge` (supprime les demandes du site public plus anciennes que la conservation réglée). Le site public ne s'active qu'après publication d'au moins une page (Site public → Réglages) ; aucun contenu réel avant validation (Q32).

**Phase 5** : ajouter `*/5 * * * * … bin/console notifications:send` (traite la file d'e-mails du portail). **Un mailer SMTP est requis avant toute utilisation réelle** : en production, `LogMailer` refuse d'envoyer ; les invitations échouent proprement (aucune invitation créée) et les notifications passent en échec après 5 tentatives. Renseigner `APP_URL` (liens d'invitation).
Chemin PHP CLI à confirmer (`which php` / MultiPHP). Le PHP CLI doit être de la même version que le web.

## 5. Mise à jour (déploiement contrôlé)

1. Sauvegarde complète (BD + `storage/`) **avant** toute mise à jour ; vérifier qu'elle est lisible.
2. Mode maintenance : `php bin/console maintenance:on` (page 503 pour les visiteurs ; `maintenance:off` pour rouvrir).
3. Récupérer la version étiquetée (tag), `composer install --no-dev`, `php bin/console migrate` (les migrations sont transactionnelles quand MySQL le permet ; DDL MySQL = commit implicite → chaque migration doit être idempotente/réversible par script).
4. `health:check`, tests de fumée manuels, `maintenance:off`.
5. Retour arrière : restaurer la sauvegarde + version précédente du code.

## 6. Sauvegardes

Implémentées en Phase 6 : `backup:keygen` (une fois), `backup:run` (cron), `backup:verify`, `backup:restore`, rotation 7/4/12. Chiffrement par clé publique (la clé privée reste à la direction). **Copie hors hébergeur obligatoire et restauration à tester sur l'hébergement réel** : procédure complète dans `docs/operations-runbook.md` §2.

## 7. Vérifications de production

Connexion HTTPS uniquement, redirection HTTP→HTTPS, en-têtes de sécurité, cookies Secure, `APP_DEBUG=false`, pages d'erreur génériques, MFA actif sur comptes sensibles, crons exécutés (dernier passage dans `health:check`), sauvegarde du jour présente, aucune extension de fichier sensible accessible, `composer audit` propre.

## 8. Développement local

PHP ≥ 8.2, Composer, MariaDB/MySQL locale, `cp .env.example .env`, `composer install`, `php bin/console migrate`, `php -S localhost:8000 -t public`. Seeds de démonstration = **données fictives uniquement**.


## Deux noms de domaine : site public et application

Un même dossier `public/` peut servir deux noms de domaine (ex. `cespsy.hasifa-ai.com` pour le site public, `gw.cespsy.hasifa-ai.com` pour l'application).

1. cPanel → Domaines : créer le sous-domaine de l'application avec la **même racine de document** (`educare/public`) ; vérifier son DNS (enregistrement A vers le même serveur) et attendre AutoSSL.
2. Dans `.env` : `PUBLIC_HOST=cespsy.hasifa-ai.com`, `APP_HOST=gw.cespsy.hasifa-ai.com`, `APP_URL=https://gw.cespsy.hasifa-ai.com` (liens des e-mails et invitations).
3. Comportement (`App\Core\HostPolicy`) : sur le domaine public, « / » affiche le site et toute adresse hors `/site…` est renvoyée vers l'application ; sur le domaine de l'application, `/site…` est renvoyé vers le domaine public. Les cookies de session sont propres à chaque domaine.
4. Variables vides = comportement à domaine unique.

## Données d'exemple (essais, formation) — jamais avec de vraies données

`php bin/console demo:seed <email du super administrateur> --fictif` charge, par les services métier, 12 enfants fictifs (9 inscrits), leurs responsables, équipes de suivi, séances, factures et encaissements, et 9 comptes de personnel en `@example.test` avec mots de passe temporaires aléatoires (affichés une seule fois). Il charge aussi, dans la foulée, les modules d'exemple (`DemoSeederModules`) : emploi du temps, notes et bulletins, appels, évaluations/PPA/comptes rendus relus, rendez-vous, congés, loisirs, soutien scolaire, coaching et formation parentale, écoles partenaires et missions, formation AESH (présences, notes, stages, résultats validés, attestation), internat (suivi, appel du soir, rapport, facturation), abonnements transport/cantine, contrats, paie, dépenses, messagerie et demandes de l'Espace Parents, avec 3 comptes parents et 6 comptes de personnel supplémentaires (surveillant, infirmier, formateur AESH, transport, restauration, directeur d'antenne). Si les données de base sont déjà chargées : `demo:parents` (comptes parents) puis `demo:complete <email> --fictif` (modules, une seule fois). Refusé si des enfants existent déjà. Il n'existe pas de commande de suppression (journaux d'audit et écritures comptables immuables) : pour repartir de zéro, recréer la base.

## Tâches planifiées (cron cPanel, PHP 8.4)

Commande type : `/opt/cpanel/ea-php84/root/usr/bin/php /home/<compte>/educare/bin/console <commande> >/dev/null 2>&1` (éviter le caractère `%`).
`notifications:send` toutes les 5 min ; `backup:run` chaque nuit (02:30) ; `accounting:verify` chaque nuit (03:00) ; `site:purge` chaque semaine ; `health:check` à la demande ou toutes les heures vers un journal.
Clé de sauvegarde : `backup:keygen` une seule fois ; la clé privée affichée est conservée hors serveur par deux personnes, jamais dans le dépôt ni le chat.
