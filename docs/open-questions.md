# Questions ouvertes et décisions à valider

Les trois décisions métier (SINGLE_MULTI, finance intégrée, portail complet) sont **actées** et ne sont pas rouvertes ici.

## A. Bloquantes (avant ou pendant la Phase 1)

| ID | Question | Pourquoi bloquant | Proposition par défaut |
|---|---|---|---|
| B1 | **Hébergement et conformité** : Likuid confirme-t-il par écrit la localisation (Canada ?) des serveurs et sauvegardes ? Un avis juridique/ARTCI est-il engagé ? | Conditionne tout passage aux données réelles (R1) | Développer avec données fictives ; décision d'hébergement avant Phase 6 |
| B2 | **Accès à l'hébergement pour l'audit** (PHP, extensions dont `sodium`, privilège TRIGGER, cron, SSH, Composer) : qui peut fournir ces informations ? | Détermine triggers, chiffrement, procédure de déploiement | Audit via un `info.php` temporaire ou captures cPanel |
| B3 | **Statut juridique de l'établissement** (association/ONG, entreprise, établissement privé agréé) et **régime comptable** (SYSCOHADA révisé système normal, SMT, ou système des entités à but non lucratif) ; existence d'un **expert-comptable** pour valider plan comptable et états | Plan comptable, états financiers, TVA | **Phase 4a** : plan comptable *simplifié* en seed (`SYSCOHADA-REV-SIMPLIFIE-A-VALIDER`, paramètre `accounting.referential_validated = 0`) ; la clôture d'une période est refusée tant que le paramètre n'est pas passé à 1 après validation par l'expert-comptable ; plan complet et TVA à intégrer après validation **Précision de l'utilisateur : le plan comptable applicable est celui de la Côte d'Ivoire (référentiel SYSCOHADA révisé).** Le référentiel de base reste le plan simplifié du logiciel ; `accounting.referential_validated` reste à 0 tant qu'un expert-comptable n'a pas validé par écrit l'adaptation (régime, comptes détaillés, 7066/7067/7068). |
| B5 | **Paie** : barèmes et obligations sociales/fiscales applicables (CNPS, ITS, FDFP, taxe d'apprentissage), bulletins réglementaires, régime des vacataires et stagiaires | Calcul automatique de la paie, bulletins | Phase 4c : retenues et charges SAISIES, aucun barème codé ; ne pas utiliser pour une paie réelle sans validation |
| B4 | **Prestataire de paiement Mobile Money** (Orange Money, MTN MoMo, Moov Money, Wave, ou agrégateur) et **SMS/WhatsApp** : choix, coûts, contrats | Paiement en ligne portail, notifications | v1 : saisie manuelle + e-mail ; **Phase 4a** : interface `PaymentProvider` + provider manuel (ne confirme jamais) ; aucun webhook tant que le prestataire n'est pas choisi |
| B5 | **Nom de domaine et sous-domaine** (CESPSY.org : site vitrine existant ? sous-domaine `app.` ?) ; e-mail expéditeur/SMTP | Déploiement, cookies, e-mails | `app.cespsy.org` |

## B. Importantes (avant les phases concernées)

| ID | Question | Phase | Défaut proposé |
|---|---|---|---|
| Q1 | Nombre et noms des antennes initiales ; l'établissement principal est-il aussi une antenne ? | 1 | Siège = antenne `SIEGE` |
| Q2 | Durées de conservation (dossiers cliniques, administratifs, comptables, logs) | 2–3 | À définir par juriste ; aucune purge automatique |
| Q3 | Textes de consentement et base légale par traitement (photo, partage portail, communication) | 2 | Gabarits à faire valider |
| Q4 | Le DG/directeur d'antenne doivent-ils lire les dossiers cliniques ? Motif obligatoire ? | 3 | Lecture avec motif + journal renforcé |
| Q5 | Accès d'urgence « bris de glace » souhaité ? | 3 | Oui, motivé et notifié |
| Q6 | Échelles d'évaluation/modèles utilisés (outils reconnus, grilles internes) | 3 | Modèles configurables vides + 2 exemples fictifs |
| Q7 | Seuil de validation double des remboursements et décaissements | 4 | À fixer par la direction |
| Q8 | TVA applicable aux prestations ? Frais/pénalités de retard ? | 4 | TVA 0 %, pas de pénalité automatique |
| Q9 | Règles de tarification : facturation mensuelle, trimestrielle, prorata d'entrée en cours de mois, séances facturables à l'acte | 4 | Mensuel, prorata journalier |
| Q10 | Paie : hors périmètre ? Gestion des salaires souhaitée ? | 4 | Hors périmètre v1 |
| Q11 | Plan analytique (par antenne, par service/projet bailleur) | 4 | Antenne seule |
| Q12 | Politique de MFA pour parents (e-mail OTP, TOTP, aucune) | 5 | TOTP recommandé, non obligatoire (**implémenté ainsi en Phase 5**) |
| Q19 | **Fournisseur SMTP : Likuid (SMTP de l'hébergeur) — décidé.** Reste à relever hôte, port, expéditeur, quotas d'envoi ; Phase 5 : fournisseur SMTP (hôte, expéditeur, quotas Likuid) ; un fil de messagerie doit-il être filtré par service ? durée de conservation des messages ; que devient le compte d'un parent dont tous les liens sont clos ? | 5–6 | SMTP à fournir avant mise en service ; fils visibles par tout le personnel autorisé de l'antenne ; aucune purge ; compte conservé sans accès enfant |
| Q13 | Langues futures prévues (anglais ? langues locales ?) | 1 | i18n prête, `fr` seul |
| Q14 | Fournisseur de relevés bancaires (format CSV de la banque) | 4 | CSV générique paramétrable |
| Q15 | Données historiques à migrer (Excel/papier) ? | 2 | Aucune migration en v1 |
| Q16 | Responsable de la protection des données / interlocuteur référent côté établissement | 1 | À désigner |
| Q17 | Charte graphique (logo, couleurs) | 1 | **Fournie par l'utilisateur** (logo, maquettes) : appliquée en Phase 8. Reste : photos/illustrations validées, textes définitifs |
| Q18 | Calendrier scolaire et exercice comptable (dates de début/fin) | 1 | Année scolaire sept.–juin ; exercice = année civile |
| Q20 | Qui est « responsable de département », quels départements (orthophonie, psychologie, AESH…) ? Le relecteur doit-il être du même département que l'auteur ? | 5b | **Option B retenue pour l'instant** (décision utilisateur) : rôle `responsable_departement` + périmètre d'antenne, sans table département ; à réexaminer après les premiers essais du circuit |
| Q21 | Ordre et budget des modules du cahier des charges : AESH/formation, internat, soutien, loisirs, interventions scolaires, coaching, site public, SMS/WhatsApp | 6+ | Différés |
| Q22 | Cession ou autorisation d'exploitation du code, réversibilité contractuelle, effacement en fin de contrat | 6 | À contractualiser avec la direction |
| Q23 | Valider le choix PHP natif/MariaDB face à Laravel/Django/PostgreSQL du cahier des charges | 6 | **VALIDÉ par l'utilisateur** : PHP/MySQL-MariaDB conservé |
| Q24 | Responsable et fréquence de la copie hors hébergeur ; objectif de temps de reprise après sinistre | 6 | **Copie hors hébergeur : les administrateurs et le directeur** (fréquence : hebdomadaire minimum, voir runbook). Objectif de temps de reprise : toujours à fixer |
| Q26 | Internat : facturation, présence du personnel, planning d'activités, rapports aux parents, durée de conservation du suivi quotidien | 7a | **Décisions** : facturation forfait mensuel **et** jours de présence ; rapports rédigés par éducateurs, relus par responsables/directeur ; présence du personnel et planning d'activités : oui. **Reste ouvert** : durée de conservation du suivi quotidien |
| Q27 | Formation AESH : règles de réussite (seuil 10/20 à chaque volet : moyenne, stage, soutenance ?), coefficients, rattrapage, composition du jury, modèle officiel d'attestation, frais par tranches | 7b | v1 : seuil 10/20 sur chaque volet, un seul valideur, attestation HTML imprimable |
| Q28 | Soutien scolaire : notes/bulletins propres aux ateliers ? séances récurrentes ? (facturation dédiée) | 7c | **Décision : pas de facturation dédiée pour les ateliers** (aucune catégorie ni compte de produit ajouté ; si besoin ponctuel, passer par le catalogue existant). **Reste ouvert** : notes/bulletins d'atelier, récurrence |
| Q30 | Interventions scolaires : partager un rapport validé avec les parents ou avec l'établissement partenaire (extrait, PDF, accès externe) ? conventions/contrats avec les établissements ? missions récurrentes ? indicateurs de direction ? conservation des rapports ? | 7e | **Décisions : partage aux parents oui (extrait, motivé) ; établissement : non, document remis par la direction ; indicateurs oui.** Restent ouverts : conventions, récurrence, conservation (5 ans proposés, Q16). |
| Q31 | Coaching parental : faut-il facturer les formations parentales (tarif + brouillon de facture comme les loisirs) ? visioconférence (CDC, évolution future) ? durée de conservation des notes de coaching ? liste d'attente ? | 7f | **Décisions (option A) : pas de facturation des formations tant que la direction ne le demande pas (modèle loisirs réutilisable) ; pas d'intégration de visioconférence ; pas de liste d'attente ; conservation des notes proposée à 5 ans après clôture, à confirmer par le référent protection des données (Q16), aucune purge automatique.** **Complément : formations gratuites ou payantes (tarif facultatif, brouillon de facture par inscription) et champ facultatif « lien de connexion » réalisés (7f bis).** **Conservation des notes de coaching confirmée : 5 ans après la clôture du dossier** (aucune purge automatique avant mise en place d'une procédure de purge). |
| Q32 | Site public (Phase 8 : textes d'accueil, coordonnées et chiffres **provisoires** dans `resources/views/site/_identity.php`, repris des maquettes ; à remplacer par les valeurs réelles avant activation) : domaine (site vitrine existant cespsy.org ou pages sous `/site` de l'application ?) ; textes des pages ; antennes à afficher ; durée de conservation des demandes reçues (12 mois proposés, modifiable) ; envoi d'un accusé de réception par e-mail (nécessite le SMTP, Q19) ; photos et images (différées) ; mentions légales et politique de confidentialité à fournir par le référent (Q16) | 7g | **Ouverte.** Le site est désactivé par défaut. |
| Q33 | WhatsApp : compte WhatsApp Business (Meta) et numéro dédié à créer ; deux gabarits à faire approuver par Meta (catégories Utilitaire pour l'alerte, Authentification pour le code) ; coût par conversation ; hébergement des données (Meta est un sous-traitant hors du pays : à valider par le référent, Q16) ; texte exact de l'alerte ; faut-il aussi proposer le canal au personnel ? | 7h | **Ouverte.** Aucun envoi tant que `WHATSAPP_*` n'est pas renseigné dans `.env`. |
| Q29 | Loisirs : facturation des sorties/événements payants (catégorie ACTIVITE, compte 7066) ? inscription directe par les parents depuis le portail ? liste d'attente ? autorisation parentale signée (pièce jointe/signature) plutôt que consignée par le personnel ? | 7d | **Décision : facturation oui, inscription par les parents oui, pas de liste d'attente, pas d'autorisation signée.** Reste ouvert : avoir automatique si un événement facturé est annulé. |
| Q25 | MFA obligatoire pour direction, comptabilité, administrateurs ? | 6 | **Décision : facultatif** (aucune obligation ; recommandé et activable par compte) |

## C. Décisions techniques prises (à confirmer en revue)

| ID | Décision | Alternative écartée |
|---|---|---|
| D1 | Routeur/Container maison léger | Slim/Laravel : plus lourds ou dépendants du mutualisé |
| D2 | Montants en BIGINT (unité mineure) | DECIMAL : risque d'arrondis et incohérence XOF sans décimales |
| D3 | Écritures comptables générées dans la même transaction que l'événement | File asynchrone : plus de cas d'incohérence |
| D4 | Chiffrement libsodium au niveau applicatif, clé hors BD/Git | Chiffrement transparent BD : non disponible sur mutualisé |
| D5 | Sauvegardes chiffrées par clé publique | Clé symétrique sur le serveur : moins sûr |
| D6 | PHPUnit 11.5 (PHP 8.2 compatible) | PHPUnit 12 : exige PHP ≥ 8.3 |
| D7 | Pas de cache PWA de pages authentifiées | Cache hors-ligne : risque sur appareils partagés |
| D8 | Branche de Phase 0 : `claude/happy-franklin-8vg9r1` (imposée par l'environnement de la session) | `docs/phase-0-project-foundation` suggérée par le prompt |

## E. Décisions prises par délégation (l'utilisateur m'a demandé de trancher avec la meilleure option)

Sur demande de l'utilisateur, les propositions ci-dessous sont **retenues comme décisions de conception** (valeurs par défaut du logiciel). Deux limites :

- Ce qui relève d'un **tiers** (confirmation écrite de Likuid, avis du juriste, validation de l'expert-comptable, désignation du référent) **ne peut pas être tranché par l'assistant** : la décision porte alors sur la démarche et sur la valeur par défaut, pas sur la validation elle-même. Le **NO-GO données réelles** reste en vigueur tant que ces validations ne sont pas obtenues.
- Aucune ligne ne modifie le code : les valeurs retenues sont soit déjà celles du logiciel, soit à paramétrer plus tard.

**Statut Q33 (WhatsApp)** : décision utilisateur — le compte WhatsApp sera créé plus tard. Le code est livré mais inactif (aucun envoi sans configuration `WHATSAPP_*` complète, webhook en 404). Aucun impact sur les autres phases.

### E1. Bloquantes pour les données réelles

| ID | Proposition | Qui |
|---|---|---|
| B1 / Q16 | Désigner un référent (direction, pas un technicien). Demander à Likuid une **confirmation écrite** de la localisation des serveurs et sauvegardes, puis faire relire le dossier par un juriste local (loi 2013-450, ARTCI). Tant que ce n'est pas fait : **NO-GO données réelles**. | Direction, référent |
| B2 | Créer un compte de test cPanel ; script `tools/hosting-preflight.php` **prêt et testé** (voir deployment-guide §1 bis) ; reste à l'exécuter sur le compte Likuid et à renvoyer le résultat (cron, SSH, HTTPS à vérifier à la main). | Direction, Likuid |
| Q2 | Grille de départ à faire ajuster par le juriste : dossier clinique 10 ans après la sortie, comptabilité 10 ans, journaux d'audit 5 ans, coaching 5 ans (déjà confirmé). Aucune purge automatique avant validation. | Juriste |
| Q3 | L'assistant rédige des gabarits de consentement (photo, portail, communication) ; le juriste les valide. | Assistant, juriste |

### E2. Finance (expert-comptable)

| ID | Proposition | Qui |
|---|---|---|
| B3 | Mandater un expert-comptable pour une mission unique : valider le régime, le plan comptable et les comptes 7066/7067/7068. La clôture de période reste refusée tant que `accounting.referential_validated` ≠ 1. | Direction, expert-comptable **Précision utilisateur : plan comptable de la Côte d'Ivoire (SYSCOHADA révisé) ; la mission de l'expert se réduit à vérifier la conformité du plan simplifié au référentiel ivoirien et à valider les comptes 7066/7067/7068.** Le indicateur de validation n'est pas modifié sans sa validation écrite. |
| B5 / Q10 | Ne pas utiliser la paie du logiciel pour une paie réelle : préparation et suivi uniquement, barèmes (CNPS, ITS) saisis. Ne coder des barèmes qu'après validation par l'expert-comptable. | Expert-comptable |
| B4 | Reporter le Mobile Money ; encaissements manuels au démarrage ; choisir un prestataire quand les volumes le justifient. | Direction |
| Q7 | **Pas de seuil : la validation par un second acteur reste obligatoire pour tout remboursement, décaissement et dépense**, comme dans le code actuel (contraintes SQL « quatre yeux »). Un seuil affaiblirait le contrôle ; il ne pourra être ajouté que sur demande expresse de la direction. *Correction de ma proposition précédente (100 000 FCFA).* | Décidé |
| Q8 / Q9 | Garder les valeurs par défaut : TVA 0 %, facturation mensuelle, prorata journalier, aucune pénalité automatique. | Direction |

### E3. Exploitation

| ID | Proposition | Qui |
|---|---|---|
| Q19 | Relever sur cPanel hôte, port, expéditeur et quota d'envoi du SMTP Likuid (débloque e-mails, accusé de réception du site et notifications). | Technique |
| Q24 | Objectif de reprise : 24 h ; copie hors hébergeur au minimum chaque semaine ; test de restauration chaque trimestre. | Administrateurs, directeur |
| Q22 | Contractualiser avant la mise en production : cession ou licence, export complet des données, effacement en fin de contrat. L'assistant peut préparer un projet de clauses. | Direction, juriste |
| Q32 | Site public désactivé jusqu'à fourniture des textes et mentions légales ; conservation des demandes 12 mois. | Direction |

### E4. Modules (peuvent attendre les premiers essais)

| ID | Proposition |
|---|---|
| Q26 | **Retenu** : conservation du suivi quotidien 1 an après la sortie, durée à confirmer par le référent (Q16) ; aucune purge automatique avant. |
| Q27 | **Retenu** : règles v1 conservées (seuil 10/20 sur chaque volet) ; ajustement après la première vague. |
| Q28 / Q30 | **Retenu** : ne pas développer notes d'atelier, récurrence ni conventions tant qu'aucun besoin réel n'apparaît. |
| Q20 | **Retenu** : option B jusqu'aux premiers essais du circuit. |

### E5. Ordre d'action retenu

1. Désigner le référent (Q16) et lancer la demande écrite à Likuid (B1).
2. Mandater l'expert-comptable (B3).
3. Relever le SMTP (Q19).
4. Faire valider la grille de conservation (Q2) et les textes de consentement (Q3) par le juriste.
5. Essais pilotes avec des **données fictives** avant toute donnée réelle.

## D. Limites de la Phase 0

- Aucune exécution de MySQL/MariaDB (non installé dans l'environnement actuel) : le modèle de données n'est **pas** validé par migration réelle.
- Versions Packagist consultées, mais **aucun `composer install` n'a été exécuté** ; la compatibilité PHP 8.2 des dépendances est à confirmer en Phase 1.
- L'environnement Likuid n'a pas été inspecté (aucun accès) ; les contraintes listées sont des hypothèses à vérifier (B2).
- Les références réglementaires (loi 2013-450, ARTCI, SYSCOHADA révisé) sont citées d'après le cahier des charges et les connaissances générales ; elles n'ont pas été vérifiées sur les textes officiels dans cette phase.
