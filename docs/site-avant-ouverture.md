# Site public — ce qu'il faut remplacer ou valider avant l'ouverture

Le site est **désactivé par défaut** (`site.enabled`). Il s'ouvre depuis `/site-admin` → Réglages, **une fois cette liste cochée**.
Rien ci-dessous ne concerne de données d'enfants : le site n'en contient aucune et ne doit jamais en contenir.

## A. Coordonnées et chiffres affichés partout (entête, pied de page, accueil)
Fichier : `resources/views/site/_identity.php` (modifié par le développeur ; **redéploiement nécessaire**). Valeurs actuelles = **maquette, fausses**.

| Élément | Valeur actuelle (provisoire) | À fournir |
|---|---|---|
| Adresse | « Abidjan, Côte d'Ivoire » | adresse complète du siège |
| Téléphone | +225 27 22 34 56 78 | numéro réel |
| E-mail public | contact@cespsy.ci | adresse réelle, **qui existe et est lue** |
| Chiffres de l'accueil | « 300+ enfants », « 50+ professionnels », « Plusieurs départements », « Multi-antennes » | chiffres exacts et à jour, ou supprimer la ligne |
| Bandeau d'icônes | Éducation, Suivi psychologique, Orthophonie, Psychomotricité, Ergothérapie, Accompagnement des familles | confirmer que chaque discipline est réellement proposée |
| Cartes de services | Scolarisation, Interventions thérapeutiques, Suivi psychologique, Internat, Transport, Formation AESH, Loisirs | confirmer la liste et les intitulés |
| Phrases d'introduction des bandeaux | rédigées par le développeur | relire le ton et les promesses |
| Slogan du pied de page (`layout_public.php`) | « Accompagner chaque enfant vers son plein potentiel. » | valider |
| Nom complet | « Cellule d'Éducation et de Suivi Psychologique » | valider l'intitulé officiel |

## B. Textes des pages (saisis dans l'application, pas dans le code)
Projet rédigé : `docs/site-textes-a-valider.md`. **Aucun repère `[À CONFIRMER : …]` ne doit rester dans un texte publié.** Faits à fournir :

1. **Présentation** : statut juridique, année de création, agréments éventuels.
2. **Antennes** : lesquelles présenter. Dans Administration → Antennes, saisir adresse et téléphone de chacune et cocher « visible sur le site » (seules les antennes cochées s'affichent).
3. **Services** : conditions et antennes pour l'internat ; zones desservies par le transport ; conditions et calendrier de la formation AESH ; offre par antenne.
4. **Admission** : délai de réponse annoncé ; durée et déroulement de l'évaluation ; documents à signer.
5. **Tarifs** : frais d'inscription, frais mensuels, modes de paiement — ou la phrase « Les tarifs vous sont communiqués lors du rendez-vous. »
6. **Contact** : adresse, téléphone, e-mail, **horaires d'accueil**.
7. **Durée de conservation** des demandes reçues par les formulaires (Réglages : 12 mois par défaut ; à faire valider, Q30/Q32).

## C. Pages légales — **à créer, aujourd'hui absentes**
Les formulaires collectent des données personnelles (nom, téléphone, e-mail, message). Le pied de page n'a **aucun lien** vers des mentions légales ni une politique de confidentialité.
À rédiger/valider par le conseil juridique (loi 2013-450, ARTCI), puis créer comme pages libres (Site public → Pages) et les ajouter au menu :
- **Mentions légales** : éditeur, directeur de la publication, hébergeur (Likuid : raison sociale et adresse exactes), contact.
- **Politique de confidentialité** : données collectées, finalité, durée, droits d'accès/rectification/suppression, contact du responsable de la protection des données (point 6 du go/no-go).
- Texte de la case de consentement des formulaires : à valider (il figure dans `resources/views/site/form*.php`).
**Liens du pied de page : en place.** Ils apparaissent automatiquement dès que les pages sont publiées avec ces titres exacts (adresses `mentions-legales` et `politique-de-confidentialite`) ; sinon aucun lien n'est affiché.

## D. Photos (go/no-go 18 bis)
12 photos fournies, dans `public/assets/img/site/`, déclarées libres de droits. Avant l'ouverture, **confirmer par écrit** :
- origine : images de synthèse ou photos réelles ? Si des personnes réelles apparaissent (enfants surtout) : **autorisation écrite des responsables légaux** ;
- licence/droit d'usage de chacune ; certaines images portent des **textes déformés** (à remplacer ou retirer) ;
- légendes de la galerie « Vie du centre » (événements cités : formation AESH, sensibilisation à l'autisme) : exactes ?

## E. Réglages et publication (`/site-admin`)
- [ ] Liens des réseaux sociaux : saisir les vrais comptes (https), sinon les icônes restent inertes.
- [ ] Règle des quatre yeux : **désactivée** (décision de la direction, une seule personne). La personne qui publie coche à chaque fois « aucune donnée d'enfant » ; la former.
- [ ] Chaque page : publiée, présente dans le menu, relue sur téléphone.
- [ ] Au moins une actualité réelle (sinon la section reste vide).
- [ ] Domaine du site (Q32) choisi, HTTPS actif, certificat valide.
- [ ] Tester avec de **fausses** demandes : contact, préinscription, rendez-vous ; vérifier la réception dans la modération et l'accusé affiché.
- [ ] Une fois tout validé : Réglages → **activer le site**. Cron `site:purge` actif.

## F. Ce qui ne bloque pas l'ouverture mais reste à faire
Accusé de réception par e-mail aux visiteurs (non prévu), SMS (non retenu), réseaux sociaux (comptes à fournir).
