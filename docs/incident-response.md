# Procédure de gestion d'incident — EDUCARE CI

À imprimer et à conserver hors ligne (avec les coordonnées de la direction, de l'hébergeur et du référent protection des données — **Q16, à désigner**).

## 1. Principes
Les enfants d'abord : toute suspicion d'accès non autorisé à un dossier est traitée comme une violation de données de santé d'un mineur. On **contient d'abord, on enquête ensuite**, et on **conserve les journaux** (`audit_logs` est append-only ; ne rien supprimer).

## 2. Niveaux
| Niveau | Exemples | Délai de réaction |
|---|---|---|
| **Critique** | Fuite ou accès non autorisé à des dossiers d'enfants ; compte de direction/administrateur compromis ; sauvegarde ou clé perdue/volée ; ransomware | immédiat |
| **Majeur** | Compte du personnel compromis ; erreur d'envoi d'un document à un mauvais parent ; indisponibilité > 4 h | < 2 h |
| **Mineur** | Tentatives de connexion répétées sans succès ; panne brève | jour ouvré |

## 3. Étapes
1. **Détecter et qualifier** : qui a signalé, quoi, quand. Ouvrir un registre d'incident (date, niveau, personnes alertées, décisions).
2. **Contenir** :
   - compte suspect : désactiver l'utilisateur (`/admin/users`) et réinitialiser son MFA ; les sessions existantes sont invalidées par le changement d'état ;
   - suspicion large : `php bin/console maintenance:on` (coupe tout accès web) ;
   - clé d'application compromise : nouvelle `APP_KEY` en gardant l'ancienne, `crypto:rotate` (voir runbook §5) ; clé privée de sauvegarde compromise : `backup:keygen --force` ;
   - envoi erroné à un parent : retirer le partage (acte journalisé) et bloquer le lien du document (les liens signés expirent en 5 minutes).
3. **Évaluer** : consulter `/admin/audit` et les accès aux dossiers (`access_logs` : qui, quel enfant, quelle ressource, quand, motif). Déterminer les enfants et catégories de données concernés (identité, santé, finance) et la période.
4. **Notifier** (⚖ à confirmer par l'avis juridique, loi 2013-450 et ARTCI) : direction générale immédiatement ; hébergeur si en cause ; ARTCI et familles concernées dans les délais légaux ; ne jamais minimiser ni attendre la fin de l'enquête pour informer la direction.
5. **Corriger** : cause racine (droit mal attribué, mot de passe réutilisé, faille applicative), correctif testé (`vendor/bin/phpunit` + `SecurityAuditTest`), `health:check`.
6. **Rétablir** : `maintenance:off` après contrôle ; restauration depuis sauvegarde si intégrité en doute (runbook §2).
7. **Retour d'expérience** sous 10 jours : chronologie, cause, ce qui a marché, actions avec responsable et échéance ; mise à jour de ce document et de `security-policy.md`.

## 4. Scénarios courts
- **Mot de passe d'un agent divulgué** : désactiver, réinitialiser, vérifier ses accès (`access_logs`), informer l'agent.
- **Téléphone/ordinateur perdu** : désactiver le compte, révoquer la session, aucun cache de données n'est conservé par la PWA.
- **Clé privée de sauvegarde perdue** : l'application continue de fonctionner mais les sauvegardes existantes sont inexploitables → nouvelle clé (`--force`) et sauvegarde immédiate ; incident **majeur**.
- **Panne de l'hébergeur** : restaurer sur un autre hébergement (`backup:restore`) avec la clé privée, `APP_KEY` et le code ; temps cible à valider avec la direction (objectif de reprise, Q à ouvrir).
- **Écriture comptable suspecte** : ne rien modifier (immuable) ; contrepasser avec motif, exécuter `accounting:verify`.
