# Politique de sécurité, conformité et risques — EDUCARE CI

Version 0.1 (Phase 0). Ce document est une **analyse technique et un registre de risques**, pas un avis juridique. Aucune mesure technique ne suffit à garantir la conformité légale : les points marqués ⚖ doivent être validés par un juriste ou un conseil spécialisé en protection des données en Côte d'Ivoire.

## 1. Classification des données

| Classe | Exemples | Traitement |
|---|---|---|
| C4 — Sensible santé/mineur | diagnostics, évaluations, comptes rendus de séance, observations ABC, données médicales, allergies | Chiffrement applicatif, permission `sensitive`, journal de consultation, jamais en cache navigateur/PWA, jamais dans une notification |
| C3 — Personnel mineur/famille | identité enfant, photo, adresses, contacts, pièces d'identité | Accès par périmètre + lien enfant, stockage privé |
| C2 — Administratif/financier | factures, paiements, contrats du personnel | Accès par rôle, audit |
| C1 — Interne non personnel | paramètres, plannings anonymisés | Accès authentifié |

## 2. Contrôles techniques (exigences)

| Domaine | Exigence | Vérification |
|---|---|---|
| Authentification | Argon2id/bcrypt, ≥12 caractères, verrouillage progressif, réponses génériques, MFA TOTP pour profils sensibles | Tests d'authentification |
| Sessions | Cookie `Secure/HttpOnly/SameSite`, régénération d'ID, expiration inactivité/absolue, stockage hors webroot | Tests + revue config |
| CSRF | Jeton par session sur toute requête modifiante, `SameSite=Lax` en défense en profondeur | Tests de sécurité |
| XSS | Échappement systématique en sortie (`e()`), CSP stricte sans `unsafe-inline` (scripts avec nonce), validation d'entrée | Tests + revue |
| Injection SQL | PDO préparé, `EMULATE_PREPARES=false`, listes blanches pour tri/colonnes dynamiques | Revue de code, tests |
| IDOR | Policy objet à chaque accès ; UUID en URL ; tests d'énumération | Tests d'isolation |
| Uploads | Liste blanche, `finfo`, renommage aléatoire, stockage hors webroot, taille limitée, pas d'exécution | Tests |
| En-têtes | HSTS, `X-Content-Type-Options`, `Referrer-Policy: same-origin`, `Permissions-Policy`, `frame-ancestors 'none'`, `Cache-Control: no-store` pages authentifiées | Test automatisé d'en-têtes |
| HTTPS | Redirection forcée, cookies Secure, HSTS | Vérification de production |
| Journalisation | `audit_logs`, `access_logs` append-only ; logs techniques sans donnée perso | Revue |
| Sauvegardes | Quotidiennes, chiffrées par clé publique (clé privée hors serveur), copie hors hébergeur, **test de restauration trimestriel** | Procédure + preuve |
| Dépendances | `composer audit` à chaque mise à jour, versions figées par `composer.lock` | CI |
| Secrets | `.env` et clés hors Git et hors webroot, droits 0400/0600 | Revue + `.gitignore` |
| Finance | Idempotence, transactions, verrouillage, immutabilité des écritures, contrôle `accounting:verify` | Tests finance |
| Webhooks | Signature vérifiée, anti-rejeu, idempotence, journalisation du brut | Tests |

## 3. Protection des mineurs et droits des personnes

- **Consentements** : table `consents` append-only (type, version du texte, responsable, date, preuve, retrait). Les partages vers le portail et les usages (photo, communication) exigent un consentement actif correspondant. ⚖ Base légale exacte (consentement vs obligation/mission) à déterminer par traitement.
- **Droits des responsables** : par enfant, historisés, avec restriction possible (décision judiciaire, séparation).
- **Traçabilité des accès** : tout accès à une donnée C4 est journalisé (qui, quand, quel enfant, motif).
- **Demandes d'accès/rectification/suppression/opposition** : registre `data_requests`, échéance suivie, export du dossier par procédure contrôlée.
- **Conservation/archivage** : table `retention_rules`; durées **non fixées** (⚖ à définir) ; commande `retention:review` produit une liste soumise à validation humaine ; aucune suppression automatique de données cliniques ou comptables.
- **Minimisation** : le service restauration reçoit « allergie : X », pas le dossier ; les notifications ne contiennent pas de données de santé ; les statistiques masquent les petits effectifs.

## 4. Conformité Côte d'Ivoire ⚖

- **Loi n° 2013-450 du 19 juin 2013** relative à la protection des données à caractère personnel : autorité de contrôle = **ARTCI**. Points à instruire (sans en préjuger le contenu exact, à confirmer sur les textes en vigueur) : formalités préalables (déclaration/autorisation) pour le traitement, traitement des **données de santé** (régime renforcé), **transfert hors du pays** (conditions d'autorisation/pays offrant une protection adéquate), obligations de sécurité et de confidentialité, droits des personnes, désignation éventuelle d'un correspondant/DPO.
- **Hébergement Likuid** : le stockage semble se situer au **Canada** (information fournie à valider par écrit auprès de l'hébergeur : localisation exacte du serveur, sauvegardes, sous-traitants). Un transfert international de données de santé de mineurs est un **risque réglementaire majeur** (R1).
- **Règle projet** : *aucune donnée réelle* sur cet hébergement avant validation (voir §6). Tests et démonstrations avec données fictives uniquement ; script de génération de données fictives dans `database/seeds/`.
- Vérifier également : obligations sectorielles (secret professionnel des psychologues/médecins/infirmiers), durée légale de conservation des pièces comptables, exigences OHADA sur la conservation des documents comptables.
- Hypothèse de travail : si une autorisation ARTCI ou un hébergement local/africain est requis, l'architecture (monolithe PHP/MySQL sans service tiers obligatoire) permet de migrer vers un autre hébergeur sans refonte.

## 5. Registre des risques

| ID | Risque | Gravité | Probabilité | Mitigation | Statut |
|---|---|---|---|---|---|
| R1 | Transfert international (Canada) de données de santé de mineurs sans base légale/autorisation | Critique | Élevée | Données fictives seulement ; avis juridique ; autorisation ARTCI ; ou hébergement alternatif | **Ouvert — bloquant production** |
| R2 | Fuite de données cliniques (injection, IDOR, compte compromis) | Critique | Moyenne | Policies multicouches, chiffrement, MFA, audit, tests de sécurité | Mitigé par conception |
| R3 | Clé de chiffrement accessible sur hébergement mutualisé | Élevée | Moyenne | Clé hors webroot/Git, sauvegardes chiffrées à clé publique, limites documentées ; envisager VPS/HSM si exigé | Risque résiduel accepté à valider |
| R4 | Incohérence financière (double paiement, écriture déséquilibrée) | Élevée | Moyenne | Transactions, idempotence, verrous, contrôles `accounting:verify`, tests | Mitigé par conception |
| R5 | Plan comptable/états financiers non conformes SYSCOHADA | Élevée | Moyenne | Validation par expert-comptable avant clôture réelle | Ouvert |
| R6 | Mobile Money simulé/faux positif de paiement | Élevée | Faible | Statut `CONFIRME` uniquement par prestataire vérifié | Mitigé par conception |
| R7 | Hébergeur mutualisé : pas de triggers, crons limités, ressources (PDF/exports), pas de SSH | Moyenne | Moyenne | Audit environnement avant Phase 1 ; fallback applicatif ; files + cron | Ouvert (à vérifier) |
| R8 | Perte de données / sauvegarde non restaurable | Élevée | Faible | Sauvegardes chiffrées hors site, test de restauration | À mettre en œuvre |
| R9 | Mauvais usage : partage involontaire aux parents | Élevée | Moyenne | Défaut privé, confirmation explicite, aperçu « ce que voit le parent », journal | Mitigé par conception |
| R10 | Cache PWA exposant des données sur appareil partagé | Élevée | Faible | Aucun cache de données authentifiées | Mitigé par conception |
| R11 | Perte du savoir/continuité (équipe réduite) | Moyenne | Moyenne | Documentation, tests, conventions | En cours |
| R12 | Adoption faible (utilisateurs non informaticiens, connexions instables) | Moyenne | Moyenne | UI simple, mobile-first, formation | Phase 6 |
| R13 | Compte parent partagé entre deux responsables en conflit | Moyenne | Moyenne | Un compte par responsable, restrictions historisées | Mitigé par conception |
| R14 | Dépendances vulnérables | Moyenne | Moyenne | `composer audit`, mises à jour planifiées | CI |

## 6. Conditions de passage à des données réelles

1. Avis juridique écrit sur le transfert et l'hébergement ; formalités ARTCI accomplies si requises.
2. Contrat/DPA avec l'hébergeur (localisation, sous-traitants, sauvegardes, notification d'incident).
3. Politique de conservation validée ; textes de consentement validés.
4. Audit de sécurité (Phase 6) sans écart critique ; restauration de sauvegarde testée.
5. Nomination d'un responsable de la protection des données côté établissement.
6. Validation écrite de la direction.

## 7. Gestion d'incident (squelette)

Procédure détaillée : `docs/incident-response.md`. Résumé : détection (logs, alertes) → confinement (désactivation de comptes, rotation de clés) → évaluation → notification (direction, ARTCI/familles si exigé ⚖) → correction → retour d'expérience. Procédure détaillée à rédiger en Phase 6.

## 11. Phase 4c — rappels de sécurité implémentés

- **Salaires** : lecture réservée à `hr.view` et aux permissions de paie, dans le périmètre d'antenne ; aucun salaire ni montant individuel dans le journal d'audit (identifiants, périodes et types seulement). Le personnel non RH, le caissier et les responsables transport/restauration n'ont aucun accès.
- **Paie** : préparée, validée et payée par des droits distincts ; on ne valide jamais la paie qu'on a préparée (application + contrainte SQL) ; paie validée gelée ; aucun solde négatif au paiement.
- **Abonnements** : les enfants ne sont vus que par matricule et nom ; chaque responsable ne voit et ne gère que sa catégorie ; aucune donnée clinique ; les factures générées restent des brouillons.

## 14. Phase 7a — internat : rappels de sécurité

- **Cloisonnement** : permission + périmètre d'antenne à chaque requête ; la **santé** exige `boarding.health` (infirmier), n'est jamais montrée à la direction par défaut, et chaque lecture est écrite dans `access_logs`. Contrainte SQL : une entrée de santé ne peut pas devenir visible des parents.
- **Parents** : seules les entrées explicitement partagées (repas/sommeil/activité par leur auteur à la saisie ; incident ou transmission par partage motivé de la direction, retirable) et les présences de nuit ; droit `portal.boarding.view` par responsable.
- **Intégrité** : entrées immuables (rectification par nouvelle entrée), antidate limitée à 7 jours, pas de date future, plus de saisie après la sortie ; contenus chiffrés ; notifications d'incident génériques (aucun détail).
- **Cohérence** : un enfant ne peut pas être transféré d'antenne pendant une admission d'internat active.

- **Phase 7a bis** : la relecture d'un rapport par un autre que l'auteur est imposée par le service **et** par une contrainte SQL ; un rapport n'est visible des parents qu'une fois validé **et** publié par un acte motivé (retrait possible, journalisé) ; le contenu est chiffré ; les notifications sont génériques. Le planning d'activités ne contient aucune donnée d'enfant. La facturation de l'internat ne crée que des brouillons (jamais émis automatiquement) ; les jours de présence ne se facturent qu'après la fin du mois.

## 13. Phase 6 — exploitation : rappels

- **Sauvegardes** chiffrées par clé publique (clé privée hors serveur) ; fichier illisible sans elle ; intégrité SHA-256 ; refus de restaurer sur une base non vide ; fichier en 0600 hors DocumentRoot ; `.ecbk` refusé par `.htaccess` par précaution.
- **Audit automatisé** (`SecurityAuditTest`) exécuté à chaque lot de tests : toute nouvelle route doit être protégée ou ajoutée explicitement à la liste publique.
- **Maintenance** : `maintenance:on` coupe l'accès web (503) avant tout traitement.
- Rapport et risques résiduels : `docs/security-audit-phase6.md` ; passage aux données réelles : `docs/go-no-go.md` (actuellement NO-GO).

## 12. Phase 5b — circuit de relecture et échanges parents : rappels de sécurité

- **Relecture** : un compte rendu de séance ne peut pas être validé par son auteur (règle applicative + contrainte SQL) ; un écrit SOUMIS n'est visible que de l'auteur et des détenteurs de `clinical.review` dans le périmètre ; le renvoi exige un motif ; chaque étape est journalisée (`clinical_review_log`, audit).
- **Parents** : seuls les écrits PARENT + VALIDE + non médicaux sont lisibles ; chaque parent ne voit que ses propres réponses (chiffrées) ; répondre exige `portal.followups.reply` ; la lecture est confirmée explicitement.
- **Notifications** : contenu générique (ni nom d'enfant ni donnée de santé) ; l'e-mail peut être désactivé par l'utilisateur.
- **Synthèse et tableau de bord** : faits agrégés uniquement, aucun diagnostic automatique ; accès aux synthèses journalisé ; finances masquées sans `reports.finance`.

## 11. Phase 5 — portail parents : rappels de sécurité implémentés

- **Isolation** : un parent n'atteint un enfant que par un lien actif de SON responsable ; l'enfant d'un autre parent ou un lien clos répond 404 (existence non révélée). Droits revérifiés à chaque requête, y compris à la livraison d'un téléchargement.
- **Visibilité** : seuls sont montrés les écrits explicitement partagés (visibilité PARENT, validés, jamais MEDICAL — contrainte SQL), les documents `GUARDIAN_SHARED`, les bulletins validés ET publiés, les RDV réunion/bilan. Notes privées, synthèses d'équipe, observations internes : jamais.
- **Comptes** : invitation par le secrétariat uniquement (jeton haché, usage unique, 72 h, l'e-mail doit exister et ne pas être déjà utilisé) ; aucune auto-inscription ; MFA TOTP recommandée (bandeau), non obligatoire ; session parent 60 min d'inactivité.
- **Téléchargements** : lien signé HMAC (clé dérivée dédiée), 5 minutes, lié à l'utilisateur et au document, droit revérifié, document livré en pièce jointe `nosniff`, accès journalisé (`access_logs`).
- **Messagerie/demandes** : corps chiffrés au repos, échappement systématique, CSRF, pas de pièce jointe (différé) ; réponses du personnel limitées au périmètre d'antenne ; pas de notification de contenu.
- **Notifications** : e-mails génériques (ni nom d'enfant ni donnée de santé), file SQL avec reprises (5 tentatives) ; seuls les responsables avec le droit « notifications » (et le droit de lecture concerné) sont notifiés.
- **PWA** : manifeste + service worker **sans aucun cache** ; aucune donnée d'enfant stockée par l'application dans le navigateur.
- **Limite connue** : tout le personnel ayant `portal.messages.staff` d'une antenne voit tous les fils de cette antenne, quel que soit le service destinataire (filtrage par service à décider).

## 10. Phase 4b — rappels de sécurité implémentés

- **Séparation des tâches** : le comptable saisit et décaisse mais n'approuve pas ; la direction approuve mais ne saisit ni ne décaisse ; nul n'approuve sa propre dépense (application + contrainte SQL).
- **Trésorerie** : jamais de solde négatif (décaissement, transfert) ; transferts limités à une même antenne du périmètre ; verrous posés dans l'ordre des identifiants.
- **Clôture de caisse** : comptage à l'aveugle (le solde théorique n'est communiqué ni avant ni dans les messages d'erreur) ; écart expliqué ; enregistrement immuable ; aucun écart n'est comptabilisé automatiquement. Limite connue : un caissier peut retenter un autre montant avant de clôturer.
- **Exports CSV** : permission `reports.finance`, filtrage par antenne, cellules commençant par `=`, `+`, `-`, `@` neutralisées, chaque export journalisé (identifiants et période, aucun contenu).

## 9. Phase 4a — rappels de sécurité implémentés

- **Aucune donnée clinique côté finance** : les rôles financiers n'ont ni `children.view` ni droit clinique ; la facturation n'affiche que le matricule et le nom (recherche d'identité minimale).
- **Mobile Money / paiement en ligne** : jamais `CONFIRME` sans verdict du prestataire (`PaymentProvider::verify`), imposé par l'application **et** par une contrainte SQL. Le provider manuel ne confirme jamais : le paiement reste `EN_ATTENTE`.
- **Remboursement** : demandeur ≠ approbateur (application et contrainte SQL), approbation réservée à `payments.refund.approve` dans le périmètre de l'antenne, solde de caisse jamais négatif, uniquement sur la part non affectée.
- **Comptabilité** : écritures immuables (application + triggers), débit = crédit, correction par contrepassation (manuelles) ou avoir/remboursement (automatiques), périodes clôturables seulement par `acct.close` et **jamais tant que le référentiel n'est pas validé par un expert-comptable**.
- **Idempotence** : clé aléatoire par formulaire ; un double envoi ne crée ni second paiement, ni seconde facture, ni second remboursement.
- **Périmètre** : toute lecture/écriture financière est filtrée par antenne côté serveur ; hors périmètre = 404. Les écritures sans antenne ne sont visibles que du périmètre « toutes antennes ».
- **Audit** : identifiants, numéros et montants ; jamais d'identité de l'enfant ni de contenu clinique.

## 8. Phase 3b — rappels de sécurité implémentés

- **Usages de chiffrement applicatif** (sous-clés distinctes, clés versionnées) : `mfa`, `guardian_id`, `document`, `clinical`, **`school`** (commentaires, appréciations) et **`appointment`** (notes de rendez-vous). `crypto:rotate` ne couvre aujourd'hui que `clinical` ; l'extension aux autres usages reste à faire avant toute exploitation.
- **Bulletins** : jamais visibles des parents par défaut ; la publication est un acte explicite, motivé, journalisé, réservé à `school.report.publish`, et impossible tant que le bulletin n'est pas validé (contrainte SQL). Aucun accès parent n'existe avant la Phase 5.
- **Congés** : aucun motif de santé du personnel n'est collecté ; on ne décide jamais sa propre demande ; la décision est limitée au personnel du périmètre.
- **Journal d'audit** : identifiants et métadonnées seulement, jamais les notes, appréciations, notes de rendez-vous ni contenus d'évaluation.
- **Frise et échéances** : aucune donnée médicale ni note privée d'autrui ; les rappels portant sur un type d'écrit ne sont montrés qu'à qui peut lire ce type.

## 15. Phase 7b — formation AESH
- Données de personnes adultes (nom, téléphone, e-mail, naissance) : périmètre d'antenne et permission à chaque requête ; notes de sélection chiffrées ; aucune donnée d'enfant.
- Résultat final : proposé par un acteur, validé par un autre (service + contrainte SQL) ; toute modification de note ou de stage invalide une proposition non validée ; un résultat validé verrouille notes et stages.
- Attestation : exige un résultat « réussi » validé ; numérotation continue ; révocation motivée et journalisée, jamais de suppression.
- Facturation : brouillon de facture uniquement, via le catalogue ; paiements suivis par la comptabilité existante (aucune écriture spécifique).
- Supports : liens `https://` sans identifiants uniquement, ouverts avec `rel="noopener noreferrer"`.

## 16. Phase 7c — soutien scolaire
- Moindre privilège : sans `support.manage`, l'accès est limité aux ateliers où l'on est intervenant (service, pas seulement l'interface).
- Objectifs individuels chiffrés, jamais visibles des parents par défaut ; partage motivé, journalisé, retirable (contrainte SQL) ; notification générique.
- Aucun motif libre d'absence (il pourrait révéler une donnée de santé) ; thème de séance sans nom d'enfant.
- Un atelier clos fait sortir tous ses enfants ; plus aucune écriture.

## 17. Phase 7d — loisirs
- Moindre privilège : sans `leisure.manage`, accès limité aux événements où l'on est encadrant (service, pas seulement l'interface).
- Autorisation parentale consignée uniquement par `leisure.manage`, auprès d'un responsable **actif avec autorité parentale** de l'enfant (service + clé étrangère) ; sans autorisation « obtenue », un enfant ne peut pas être déclaré présent à un événement qui l'exige.
- Aucun motif libre d'absence ni texte sur l'enfant (description d'événement sans nom d'enfant ni donnée de santé) ; vue parent limitée aux inscriptions de son enfant ; consultation journalisée (`access_logs`).
- Annulation d'un événement : notification générique aux responsables concernés ; un événement dont l'appel est fait ne s'annule pas.
- Inscription par le parent (`portal.leisure.register`) : autorité parentale vérifiée côté serveur, événement de l'antenne de l'enfant uniquement, capacité verrouillée en transaction ; elle est consignée comme autorisation au nom du responsable. Annulation en ligne refusée si événement passé, appel fait ou facture existante.
- Facturation : brouillon uniquement, par `billing.manage`, une facture par inscription (verrou transactionnel), annulation d'une inscription facturée refusée (avoir requis) ; le comptable n'a qu'un accès en lecture aux événements.

## 18. Phase 7e — interventions scolaires
- Moindre privilège : hors gestionnaires et relecteurs, accès limité aux missions où l'on est affecté ; un gestionnaire non affecté ne rédige ni ne clôture (service, pas seulement l'interface).
- Rapport chiffré ; brouillon visible de son seul auteur (liste comprise) ; soumis puis validé par une AUTRE personne (service + contrainte SQL) ; renvoi motivé ; plus de modification après soumission.
- Champs libres courts (objectif, intitulé) sans nom d'enfant ni donnée de santé ; notifications génériques ; contacts d'établissement limités au strict nécessaire.
- Pas de portail pour les établissements partenaires ni de partage aux parents tant que Q30 n'est pas tranchée.
- Partage aux parents (7e bis) : rapport validé uniquement, au moins un enfant concerné, motif obligatoire, retirable, contrainte SQL ; extrait sans observations ; notification générique ; consultation journalisée. Aucun accès externe pour les établissements.

## 19. Phase 7f — coaching parental
- Notes et objectifs chiffrés (finalité `coaching`) ; dossier visible du seul coach responsable et de la gestion de l'antenne (404 sinon) ; seul le coach responsable écrit ; consultation journalisée (`access_logs`).
- Aucune note visible des parents par défaut : partage explicite, motivé, journalisé, retirable, contrainte SQL ; notification générique ; isolation entre familles.
- Inscription aux formations par le portail : autorité parentale + droit `portal.coaching.register` + même antenne ; un parent n'annule que sa propre inscription ; capacité contrôlée sous verrou de ligne ; appel interdit avant la date.
- Formations payantes (7f bis) : brouillon de facture seulement, jamais d'émission automatique ; lien de connexion (https uniquement, validé) visible du seul personnel autorisé et des responsables inscrits, absent de la liste des formations ouvertes ; ouverture en `noopener noreferrer`.

## 20. Phase 7g — site public
- Surface publique minimale : lecture de texte publié (échappé, aucun HTML ni image), formulaires protégés par CSRF, champ piège, jeton signé à délai minimal (4 s) et maximal (2 h), limite par adresse (5 par heure, 15 par jour, robots inclus), détection de doublons ; les robots reçoivent la même réponse qu'un visiteur, sans rien stocker.
- Aucune donnée d'enfant publiée : confirmation obligatoire à la publication, publication à deux personnes ; antennes affichées seulement sur choix.
- Demandes : coordonnées et message chiffrés ; adresse IP jamais stockée en clair (HMAC) ; aucune écriture dans les dossiers enfants ; consultation journalisée ; suppression automatique après la conservation (`site:purge`, 12 mois par défaut) ; consentement obligatoire ; avertissement « aucune information de santé ».
- Site désactivé par défaut (404) ; aucun cookie de suivi, aucun service tiers (polices, statistiques, captcha).

## 21. Phase 7h — WhatsApp
- Consentement explicite et prouvé : code à 6 chiffres envoyé sur le numéro (haché avec l'identifiant du consentement, 10 minutes, 5 essais, 3 codes par heure) ; retrait immédiat par le portail, par STOP ou par la direction ; un retrait annule les messages en file.
- Minimisation : un gabarit unique **sans variable**, ni nom d'enfant, ni lien, ni information de santé ; plafond de 5 messages par jour ; le détail reste dans le portail après connexion.
- Honnêteté du statut : « acceptée » (SENT) n'est jamais présentée comme « remise » ; DELIVERED/READ ne s'écrivent que sur webhook signé, sans retour en arrière, et sont protégés par contraintes SQL. Aucune confirmation inventée.
- Secrets : jetons et secret de webhook dans `.env` uniquement, jamais dans les erreurs, journaux ou la base ; numéros chiffrés, empreinte salée, masqués à l'écran.
- Réseau : appels sortants HTTPS vers l'API du prestataire uniquement, avec délai maximal ; les tests utilisent un transport qui refuse tout envoi.
- Point d'attention : Meta est un sous-traitant hors du pays pour le numéro de téléphone : à faire valider (Q16, Q33) avant toute activation.
