# Exploitation — EDUCARE CI (Phase 6)

Public : administrateur technique et direction. Toutes les commandes se lancent depuis `educare/` (hors DocumentRoot) avec le PHP CLI de la même version que le web. **Aucune donnée réelle tant que le go/no-go (`docs/go-no-go.md`) n'est pas signé.**

## 1. Tâches planifiées (cPanel → Tâches cron)

| Fréquence | Commande | Rôle | Code retour ≠ 0 si |
|---|---|---|---|
| toutes les 5 min | `php bin/console whatsapp:send` | messages WhatsApp en file (sans effet tant que le prestataire n'est pas configuré) | — |
| chaque nuit | `php bin/console site:purge` | supprime les demandes du site public plus anciennes que la conservation réglée | — |
| toutes les 5 min | `php bin/console notifications:send` | e-mails de la file SQL (portail, relecture) | — (les échecs sont comptés) |
| tous les jours 02:30 | `php bin/console backup:run` | sauvegarde chiffrée + rotation | clé publique absente, disque plein… |
| tous les jours 03:00 | `php bin/console accounting:verify` | cohérence comptable (D = C, immuabilité, rapprochements 401/421/431) | incohérence |
| toutes les heures | `php bin/console health:check` | santé (BD, migrations, clés, sauvegarde < 26 h, crons récents) | contrôle critique en échec |

cPanel peut envoyer la sortie par e-mail à l'administrateur : activer « Email » des tâches cron et ne garder que les `[KO]`/`[AVERT]` à surveiller. Une tâche qui n'a jamais tourné apparaît en `[AVERT] cron … jamais exécuté`.

## 2. Sauvegardes chiffrées

**Principe** : `backup:run` écrit `storage/backups/educare-AAAAMMJJ-HHMMSS.ecbk` (base de données complète avec déclencheurs + dossier de documents). Le fichier est chiffré avec une **clé publique** ; la **clé privée n'est jamais sur le serveur**. Une sauvegarde volée est donc illisible. Aucun `mysqldump` ni shell requis.

**Initialisation (une fois)** :
1. `php bin/console backup:keygen` — affiche la clé privée **une seule fois**.
2. La direction la conserve **hors serveur** : gestionnaire de mots de passe + copie papier sous scellé dans un coffre, par au moins deux personnes habilitées (Q16). Sans elle, aucune restauration n'est possible, et la perdre = perdre toutes les sauvegardes.
3. Ne **pas** confondre avec `APP_KEY` : celle-ci chiffre les données (dossiers, documents) et doit elle aussi être sauvegardée hors serveur, séparément (sans `APP_KEY`, un dump restauré contient des données chiffrées illisibles).

**Rotation** (à valider, Q3) : 7 quotidiennes, 4 hebdomadaires (dimanche), 12 mensuelles (le 1er).

**Copie hors hébergeur** — obligatoire : l'hébergeur ne doit pas être le seul détenteur. Les responsables sont **les administrateurs et le directeur** (décision Q24). Chaque semaine au minimum, l'un d'eux télécharge le dernier `.ecbk` (SFTP/cPanel) vers un support chiffré de la direction ou un stockage tiers conforme (localisation à valider avec l'avis juridique). Le fichier étant déjà chiffré, la copie peut transiter sans risque supplémentaire pour la confidentialité.

**Vérifier une sauvegarde** (sans toucher à la production) :
`php bin/console backup:verify storage/backups/<fichier>.ecbk <fichier-clé-privée>` → contrôle de déchiffrement, d'intégrité (SHA-256) et affiche tables/fichiers. À faire **chaque mois**, depuis un poste de confiance.

**Restaurer** (test trimestriel et en cas de sinistre) :
1. Créer une base **vide** (cPanel → MySQL) distincte de la base de production et y donner les droits à l'utilisateur applicatif.
2. `php bin/console backup:restore <fichier>.ecbk <clé-privée> <base-vide> <dossier-documents-cible>`.
3. Contrôler : `DB_NAME=<base-restaurée> php bin/console accounting:verify` et `health:check`, comparer les effectifs (enfants, utilisateurs, écritures).
4. En sinistre : pointer `.env` (`DB_NAME`, `DOCUMENTS_DIR`) sur la base et le dossier restaurés, restaurer `APP_KEY`, relancer `health:check`.
La commande **refuse** toute base non vide et la base courante : on ne peut pas écraser la production par erreur.

**Journal d'essais de restauration** (à compléter à chaque test) :

| Date | Fichier | Environnement | Résultat | Responsable |
|---|---|---|---|---|
| 2026-12-20 | `educare-20261220-032605.ecbk` (dev, données fictives) | base vide locale | OK : 85 tables, mêmes effectifs, 12 déclencheurs, `accounting:verify` OK, 2e restauration sur base non vide refusée | Claude (Phase 6) |
| *à faire sur l'hébergement réel* | | | | |

## 3. Mise à jour contrôlée

1. `php bin/console backup:run` puis `backup:verify` (un déploiement sans sauvegarde lisible est interdit).
2. `php bin/console maintenance:on` → les visiteurs reçoivent une page 503.
3. Déployer la version étiquetée, `composer install --no-dev --optimize-autoloader` (ou archive construite en local), `php bin/console migrate`.
4. `php bin/console health:check` ; parcours de fumée (connexion, un enfant fictif, un compte rendu, le portail).
5. `php bin/console maintenance:off`.
6. Retour arrière : `maintenance:on`, restaurer code précédent + sauvegarde de l'étape 1 (voir §2), `maintenance:off`. Les migrations ne sont jamais défaites à la main.

## 4. Surveillance quotidienne (5 minutes)

- E-mail des crons : aucun `[KO]`.
- `/admin/audit` : connexions échouées inhabituelles, accès exceptionnels (« bris de glace ») → revue par la direction (`/care/breakglass`).
- File d'e-mails : `health:check` signale les notifications en échec définitif.
- Espace disque (`storage/backups`, `storage/documents`).

## 5. Comptes et clés

- Départ d'un agent : désactiver le compte le jour même (les droits sont historisés, rien n'est supprimé).
- Rotation de `APP_KEY` : ajouter la nouvelle clé en conservant les anciennes, puis `crypto:rotate` (limites : voir `open-questions.md`).
- Perte/compromission d'une clé privée de sauvegarde : `backup:keygen --force`, nouvelle clé privée à conserver, puis nouvelle sauvegarde ; supprimer les anciennes copies hors serveur une fois les nouvelles confirmées.
