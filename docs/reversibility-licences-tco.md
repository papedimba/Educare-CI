# Réversibilité, licences, coût de possession et choix techniques (cahier des charges §9–§10)

## 1. Réversibilité et propriété des données
- **Les données restent à l'établissement** : base MariaDB/MySQL standard (schéma documenté dans `database-design.md`, migrations SQL lisibles dans `database/migrations/`), documents dans un dossier. Aucun format propriétaire.
- **Sauvegarde = export complet** : le fichier `.ecbk` contient un dump SQL (tables, données, déclencheurs) et les documents ; le déchiffrer demande la clé privée de la direction (`backup:verify` / `backup:restore`). Ce mécanisme permet de **restituer l'intégralité des données à un nouveau prestataire** ou de reprendre l'hébergement.
- **Clés** : les données sensibles sont chiffrées avec `APP_KEY` (dossiers cliniques, documents, messages, MFA…). La remise de la réversibilité doit donc inclure `APP_KEY` et ses anciennes versions, en main propre à la direction.
- **Exports métier** : rapports financiers en CSV sécurisé (Phase 4b). **Non fait** : export dossier-par-dossier d'un enfant (portabilité individuelle) et exports SYSCOHADA — à planifier si la loi ou la direction l'exige.
- **Code source** : dépôt privé ; la **cession ou l'autorisation d'exploitation** (§9 du cahier des charges) est un point **contractuel à fixer avec la direction** — aucun texte n'a été rédigé ici. Q22 ci-dessous.
- **Suppression en fin de contrat** : procédure à contractualiser (effacement base + `storage/` + sauvegardes hors site, attestation).

## 2. Inventaire des composants tiers et licences
| Composant | Rôle | Version | Licence | Coût |
|---|---|---|---|---|
| PHP | langage serveur | 8.2 min., cible 8.4 | PHP License | 0 |
| MariaDB / MySQL | base de données | 10.x / 8.x | GPLv2 (serveur fourni par l'hébergeur) | 0 (inclus) |
| Bootstrap | interface | 5.3.9 (fichiers locaux) | MIT | 0 |
| libsodium (extension PHP) | chiffrement | inclus à PHP | ISC | 0 |
| Dépendances Composer d'exécution | — | **aucune** | — | 0 |
| PHPUnit et ses dépendances | tests (développement seulement, absent de la production) | 11.5 | BSD-3-Clause / MIT | 0 |
| Playwright (outil de recette, hors dépôt) | tests navigateur | — | Apache-2.0 | 0 |

Aucune licence payante ni restrictive. Chart.js n'est pas embarqué à ce jour (pas de graphique).

## 3. Coût total de possession sur 5 ans — **trame à compléter**
Les montants dépendent de décisions et de devis qui ne sont pas encore connus ; aucun prix n'est inventé ici.

| Poste | Hypothèse / origine | Récurrent ? | Montant (XOF) |
|---|---|---|---|
| Conception et développement | déjà réalisé (phases 0 à 6) ; recette et corrections à chiffrer | non | *à renseigner* |
| Hébergement mutualisé cPanel (Likuid) | offre à confirmer + audit de l'environnement (`deployment-guide.md` §1) | annuel | *devis hébergeur* |
| Nom de domaine `cespsy.com` | déjà détenu ? | annuel | *à renseigner* |
| Certificat TLS | AutoSSL inclus | — | 0 |
| Messagerie transactionnelle (SMTP) | fournisseur à choisir (Q19), volumes à estimer | annuel | *devis* |
| Stockage de sauvegardes hors hébergeur | quelques Go chiffrés ; fournisseur conforme à choisir | annuel | *devis* |
| Maintenance corrective et évolutive | % du développement ou forfait | annuel | *à négocier* |
| Sécurité : audit externe initial, puis périodique | avant go-live, puis tous les 12–24 mois | ponctuel | *devis* |
| Formation et accompagnement | profils : direction, secrétariat, spécialistes, comptable, parents | ponctuel | *à renseigner* |
| SMS / WhatsApp, passerelle Mobile Money (si retenus) | B4 | selon usage | *à renseigner* |
| Licences logicielles | aucune (voir §2) | — | 0 |

Total sur 5 ans = Σ(ponctuels) + 5 × Σ(annuels). À remplir après réception des devis.

## 4. Justification du choix PHP natif / MariaDB (le cahier des charges suggérait « Laravel / Django / PostgreSQL, à étudier »)
- **Contrainte d'hébergement** : l'établissement vise un hébergement mutualisé cPanel (Likuid) : PHP et MariaDB y sont natifs ; pas de Docker, de Node permanent, de workers ni de Redis. Django exige un hébergement d'application Python (rare sur mutualisé) ; PostgreSQL n'est en général pas proposé. Laravel serait possible mais ajoute des dizaines de dépendances et un cycle de mises à jour.
- **Surface d'attaque et pérennité** : **zéro dépendance d'exécution** = pas de chaîne d'approvisionnement à surveiller ni de CVE de bibliothèque à corriger ; le code est lisible et auditable en entier.
- **Coût** : aucune licence ; compétences PHP/MySQL abondantes localement.
- **Contrepartie assumée** : on maintient soi-même le noyau (routeur, sessions, CSRF, migrateur). Il est couvert par les tests (229 tests, audit automatisé de chaque route). Si l'établissement change d'hébergement (VPS), une migration vers un framework reste possible : le schéma SQL et la logique métier sont séparés de l'interface.
- **Recommandation** : conserver ce choix pour l'hébergement mutualisé ; le réexaminer si l'établissement passe à un VPS/cloud (Q23).

## 5. Décisions à prendre
- **Q22** : modalités de cession/autorisation d'exploitation du code et de réversibilité contractuelle.
- **Q23** : maintien du choix PHP/MariaDB (validation de la direction ou du comité technique).
