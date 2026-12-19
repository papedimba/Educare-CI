# Architecture technique — EDUCARE CI

Version 0.1 (Phase 0) — à valider.

## 1. Choix structurants

| Sujet | Décision | Justification |
|---|---|---|
| Style | Monolithe modulaire MVC | Imposé par l'hébergement mutualisé |
| PHP | ≥ 8.2, cible 8.4 | `composer.json` : `config.platform.php = 8.2.0` pour résoudre des dépendances compatibles 8.2 |
| BD | MySQL 8 / MariaDB ≥ 10.6, InnoDB, utf8mb4, `ONLY_FULL_GROUP_BY`, `STRICT_ALL_TABLES` | Transactions, FK |
| Accès BD | PDO, `ERRMODE_EXCEPTION`, `EMULATE_PREPARES=false` | Sécurité |
| Routage | Routeur maison léger (≈150 lignes) sur `public/index.php`, attributs ou fichiers `routes/*.php` | Évite un framework lourd ; dépendances minimales |
| Autoload | Composer PSR-4 `App\` | Standard |
| Config | `.env` hors DocumentRoot lu par un petit chargeur (ou `vlucas/phpdotenv`) | Secrets hors Git |
| Vues | Templates PHP natifs avec helper d'échappement `e()` obligatoire | Pas de moteur à installer |
| Front | Bootstrap 5, JS natif (fetch), Chart.js, fichiers statiques vendorisés dans `public/assets/vendor` | Pas de Node en prod |
| PDF / Excel | `dompdf/dompdf` (3.1.x), `phpoffice/phpspreadsheet` (≥ 5.x selon compat. 8.2, à vérifier à l'installation) | Demandés |
| E-mail | `phpmailer/phpmailer` via SMTP cPanel | Fiable |
| MFA | TOTP (RFC 6238) via `spomky-labs/otphp` ou implémentation interne, codes de secours | Pas de SMS obligatoire |
| Chiffrement champ | libsodium (`sodium_crypto_secretbox`), extension native PHP | Moderne, pas de dépendance |
| Tests | PHPUnit **11.5** (compatible PHP 8.2 ; PHPUnit 12 exige 8.3) | Compatibilité |
| Planification | Cron cPanel → `php bin/console <commande>` | Pas de daemon |
| Files | Table `jobs` (SQL), traitée par `queue:work --max-time=50` lancé chaque minute | Pas de Redis |

Versions de dépendances vérifiées sur Packagist le jour de la rédaction : dompdf v3.1.6, phpspreadsheet 5.13.0, phpunit 11.5.58 / 12.5.x. **Compatibilité exacte PHP 8.2 à confirmer par `composer update` réel en Phase 1** (non fait en Phase 0).

## 2. Arborescence cible

```text
educare-ci/                      (HORS DocumentRoot, ex. /home/user/educare/)
├─ app/
│  ├─ Core/            Router, Request, Response, Container, Session, View, Config, Env, Csrf
│  ├─ Controllers/<Module>/
│  ├─ Models/          entités légères (readonly DTO), pas d'ORM
│  ├─ Repositories/<Module>/   SQL préparé uniquement
│  ├─ Services/<Module>/       logique métier, transactions
│  ├─ Policies/        autorisations (AccessPolicy, ChildAccessPolicy, FinancePolicy…)
│  ├─ Middleware/      Auth, Csrf, Permission, Antenne, RateLimit, SecurityHeaders, ForcePasswordChange
│  ├─ Validators/
│  ├─ Helpers/
│  └─ Exceptions/
├─ bin/console          CLI : migrate, queue:work, schedule:run, backup:run, invoices:generate…
├─ config/              app.php, database.php, mail.php, security.php (valeurs lues depuis .env)
├─ database/
│  ├─ migrations/       NNNN_nom.sql (+ NNNN_nom.down.sql si possible)
│  └─ seeds/            rôles, permissions, plan comptable modèle, données FICTIVES de démo
├─ resources/
│  ├─ views/<module>/
│  ├─ lang/fr/
│  └─ assets-src/       (sources éventuelles)
├─ routes/              web.php, portal.php, api.php (AJAX/JSON interne), webhooks.php
├─ storage/             (non versionné sauf .gitkeep) logs/ documents/ exports/ backups/ sessions/ keys/ cache/
├─ tests/               Unit/ Integration/ Security/ Fixtures/
├─ docs/
├─ composer.json
└─ public/              (= DocumentRoot, ou contenu copié dans public_html/)
   ├─ index.php         point d'entrée unique
   ├─ .htaccess         rewrite, interdictions, en-têtes
   ├─ assets/           css, js, img, vendor
   ├─ manifest.json
   └─ service-worker.js
```

Si l'hébergeur impose `public_html` comme racine : `public/*` y est déployé, et `index.php` pointe par chemin relatif vers `../educare/`. Le guide de déploiement détaille la procédure.

## 3. Cycle d'une requête

1. `public/index.php` → bootstrap (autoload, config, session sécurisée, gestion d'erreurs).
2. Router → résout contrôleur + pile de middleware.
3. Middleware : en-têtes sécurité → session/auth → MFA requis ? → CSRF (POST/PUT/DELETE) → rate limit → permission → périmètre antenne.
4. Contrôleur : valide l'entrée (Validator), appelle un Service, retourne Response (vue/JSON/redirect).
5. Service : appelle `Policy` pour l'autorisation **fine** (accès à l'objet : enfant, facture…), exécute la transaction, écrit l'audit.
6. Réponse : en-têtes `Cache-Control: no-store` sur toute page authentifiée.

**Règle** : un contrôleur ne lit jamais la BD directement ; un repository ne contient aucune règle métier ; une vue ne contient aucun SQL.

## 4. Autorisation (couches)

1. **Authentification** (session valide, MFA satisfaite si requise).
2. **Permission de rôle** : `module.ressource.action` (voir `permissions-matrix.md`).
3. **Périmètre antenne** : `user_antennes` (liste ou « toutes »). Appliqué dans les repositories via un `ScopeFilter` obligatoire (les méthodes de liste exigent un `Scope` en paramètre → impossible d'oublier).
4. **Lien avec l'enfant** : `ChildAccessPolicy::canView($user, $child, $category)` : affectation d'équipe active, ou rôle direction (avec motif et journal renforcé), ou parent avec droit.
5. **Visibilité de l'enregistrement** : niveau T3.
6. **Données sensibles** : permission `*.sensitive` supplémentaire + journal de consultation + (option) saisie d'un motif d'accès.
7. **Accès d'urgence (« bris de glace »)** pour les cas cliniques : accès temporaire motivé, notifié à la direction, entièrement journalisé.

Tests automatisés obligatoires pour chaque couche (isolation antennes, confidentialité parent-enfant, escalade horizontale par modification d'ID).

## 5. Cœur financier

### 5.1 Séparation des couches
- `invoices` / `invoice_lines` : créances. Aucun mouvement d'argent.
- `payments` / `payment_allocations` / `refunds` / `financial_transactions` : trésorerie.
- `journal_entries` / `journal_entry_lines` : comptabilité, générées par `AccountingPostingService` à partir d'événements métier via des **règles de comptabilisation** (`posting_rules`) paramétrables. Les écritures sont créées dans la **même transaction SQL** que l'événement ou via une file avec statut `A_COMPTABILISER` si l'on préfère découpler (décision : même transaction pour la v1 ; plus simple et plus sûr).

### 5.2 Règles d'intégrité
- Montants : `BIGINT` en unité mineure (XOF → 1).
- Numérotation sans trou : table `sequences(scope, year, last_value)` incrémentée avec `SELECT … FOR UPDATE` dans la transaction d'émission.
- Idempotence : `idempotency_key` unique sur `payments`, `refunds`, `webhook_events`, génération de factures récurrentes.
- Verrouillage : l'affectation d'un paiement verrouille les factures concernées (`FOR UPDATE`) dans un ordre déterministe (id croissant) pour éviter les interblocages.
- Validation d'écriture : `Σ debit = Σ credit` vérifié en PHP **et** par contrainte BD de secours (trigger si privilège `TRIGGER` disponible, sinon vérification à la validation + test de cohérence nocturne `accounting:verify`).
- Immutabilité : triggers `BEFORE UPDATE/DELETE` refusant la modification des écritures `VALIDEE` si disponibles ; sinon couche applicative + utilisateur BD sans `DELETE` sur ces tables (si l'hébergeur permet plusieurs utilisateurs/privilèges) — **à vérifier chez Likuid**.
- Contrepassation : crée une écriture inverse liée (`reversal_of_id`), les deux restent visibles.
- Clôture : une période close refuse toute écriture ; test automatique.

### 5.3 Mobile Money
Interface `PaymentProvider` (`initiate`, `verifyWebhook`, `fetchStatus`, `refund`). Aucun fournisseur choisi en Phase 0. Implémentation de départ : `ManualMobileMoneyProvider` (saisie de référence par caissier, statut `SAISIE_MANUELLE`, rapprochement ultérieur). Table `webhook_events` (payload brut, signature, résultat de vérification, traité oui/non) ; endpoint webhook à signature vérifiée, idempotent, limité par IP si le prestataire les publie.

## 6. Documents et fichiers

- Stockage dans `storage/documents/` hors DocumentRoot, nom aléatoire, métadonnées en BD (`documents`), SHA-256, type MIME détecté côté serveur (`finfo`), liste blanche d'extensions (pdf, jpg, png, docx, xlsx), taille max configurable, scan antivirus si ClamAV disponible (sinon documenté comme limite).
- Téléchargement via contrôleur qui applique les policies puis stream (`readfile`) avec `Content-Disposition` et `X-Content-Type-Options: nosniff`.
- Documents cliniques : chiffrement au repos par fichier (secretbox, clé dédiée) — décision proposée, coût CPU acceptable pour PDF/images de quelques Mo.
- Photos d'enfants : même régime privé ; aucune URL publique.

## 7. Chiffrement applicatif et clés

- Clé maître (32 octets) dans `storage/keys/` hors DocumentRoot **et hors Git**, permissions 0400, ou variable d'environnement cPanel ; **jamais** en BD.
- Clés de données par catégorie dérivées (`sodium_crypto_kdf_derive_from_key`) ; en-tête de version de clé dans chaque valeur chiffrée (`v1:nonce:ciphertext`) pour rotation.
- Champs candidats : données médicales, diagnostics déclarés, contenu des comptes rendus cliniques, documents cliniques, secrets TOTP, tokens API prestataires.
- Limite connue : la recherche plein texte sur champs chiffrés est impossible ; on indexe uniquement des champs non sensibles.
- Limite connue : sur hébergement mutualisé, un attaquant ayant accès au compte cPanel accède aussi à la clé. Le chiffrement protège surtout contre fuite de BD/sauvegarde, injection SQL, accès par un autre locataire de la base. Pour réduire ce risque, les sauvegardes sont chiffrées avec une **clé publique** (sealed box) dont la clé privée reste hors serveur.

## 8. Sessions et authentification

- `password_hash(PASSWORD_ARGON2ID)` si disponible, sinon `PASSWORD_BCRYPT` coût ≥ 12 ; `password_needs_rehash`.
- Politique : 12 caractères minimum, vérification contre liste de mots de passe courants, pas d'expiration forcée périodique (recommandation NIST), changement obligatoire au premier login.
- Sessions : fichiers dans `storage/sessions/`, `session.use_strict_mode`, cookie `Secure; HttpOnly; SameSite=Lax`, régénération d'ID à la connexion et à l'élévation de privilège, expiration inactivité 30 min (personnel) / 60 min (parents), durée absolue 12 h.
- Verrouillage : table `login_attempts`, délai progressif par compte + par IP, notification de verrouillage ; réponses génériques (pas d'énumération de comptes).
- MFA obligatoire : super admin, direction, comptabilité/caisse, psychologues/médical (accès sensible) ; recommandée pour parents.
- Réinitialisation : jeton aléatoire haché en BD, usage unique, 60 min.

## 9. PWA

- `manifest.json`, icônes, `display: standalone`, thème.
- Service worker : pré-cache des **seuls** assets statiques versionnés (CSS/JS/polices/icônes) + page `/offline`. **Aucune** réponse HTML authentifiée ni JSON API n'est mise en cache (stratégie réseau seulement ; `Cache-Control: no-store` côté serveur).
- Déconnexion : message au service worker pour purger tout cache dynamique éventuel.
- Mode hors ligne pour données sensibles : **désactivé** ; toute évolution exige une conception sécurité dédiée (chiffrement IndexedDB, effacement à distance, etc.).
- Appel de présence hors-ligne : possible évolution, stockage minimal (ids + statut) à étudier plus tard.

## 10. Journalisation

- `storage/logs/app-AAAA-MM-JJ.log` (erreurs techniques, rotation par cron, **sans** donnée personnelle ni secret).
- `audit_logs` en BD (actions métier) ; `access_logs` pour consultations sensibles ; ces tables sont append-only (pas de DELETE applicatif ; purge selon durée de conservation par commande dédiée et tracée).
- Erreurs : page générique en production, détails uniquement dans les logs ; `display_errors=0`.

## 11. Tâches planifiées (cron)

| Commande | Fréquence | Rôle |
|---|---|---|
| `queue:work --max-time=50` | chaque minute | notifications, e-mails, PDF lourds |
| `invoices:generate` | quotidienne | factures récurrentes (idempotent) |
| `reminders:send` | toutes les 15 min | rappels de rendez-vous, échéances |
| `accounting:verify` | nocturne | équilibre, immutabilité, soldes vs mouvements |
| `backup:run` | nocturne | dump + fichiers, chiffrement, rotation |
| `retention:review` | hebdomadaire | liste des dossiers à archiver/supprimer (validation humaine) |
| `logs:rotate` | quotidienne | rotation |

## 12. Tests

- PHPUnit 11.5 ; base de test MariaDB/MySQL dédiée (les tests financiers/transactionnels **ne doivent pas** tourner sur SQLite : sémantique des verrous différente). L'environnement de développement actuel n'a pas de serveur MySQL : installation d'un MariaDB local à prévoir en Phase 1.
- Suites : Unit, Integration (BD), Security (CSRF, XSS, injection, IDOR, isolation antenne, parent/enfant), Finance (facturation, paiement partiel, remboursement, équilibre, concurrence), Compat (lint `php -l` sous 8.2 ; CI avec 8.2 et 8.4).
- Tests responsives : Playwright (Chromium pré-installé) sur parcours clés en 360 px et 1280 px.

## 13. Évolutivité

- Nouvelle antenne : une ligne en BD + affectations ; aucun code.
- Nouveau canal de notification / prestataire de paiement : implémenter l'interface, enregistrer dans la config.
- Montée en charge : 300 enfants/50 agents est modeste ; goulots probables = PDF et exports → file + cron. Si l'hébergement devient limitant, la migration vers VPS est possible sans refonte (aucun couplage au mutualisé hors cron/chemins).
