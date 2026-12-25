# Go / no-go — passage aux données réelles

**Décision actuelle : NO-GO** (synthèse mise à jour après la Phase 7h : tous les modules fonctionnels du cahier des charges sont réalisés et validés, SMS non retenu). Le logiciel est prêt pour une recette sur données fictives ; les conditions qui manquent ne sont **pas techniques** : elles dépendent de la direction, d'un juriste, d'un expert-comptable et de l'hébergeur. Cette liste est celle de `security-policy.md` §6, complétée des contrôles de la Phase 6.

| # | Condition | Responsable | État | Preuve attendue |
|---|---|---|---|---|
| 1 | Avis juridique écrit sur l'hébergement (Likuid, localisation, transfert) et formalités ARTCI | Direction + conseil juridique | ❌ non fait | avis daté et signé |
| 2 | Contrat / DPA avec l'hébergeur (localisation, sous-traitants, sauvegardes, notification d'incident) | Direction | ❌ | contrat signé |
| 3 | Politique de conservation et textes de consentement validés | Direction + juridique | ❌ | documents validés |
| 4 | Audit de sécurité externe sans écart critique | Direction | ❌ (audit interne fait : `security-audit-phase6.md`) | rapport d'audit |
| 5 | **Restauration testée sur l'hébergement réel** (données fictives) | Admin technique | 🟡 testée en développement ; à refaire sur l'hébergeur | ligne dans le journal d'essais (`operations-runbook.md` §2) |
| 6 | Responsable de la protection des données nommé (Q16) | Direction | ❌ | décision écrite |
| 7 | SMTP Likuid (décidé) : paramètres relevés, configuré et testé (Q19). **Code prêt** (`SmtpMailer`, variables `MAIL_*`, commande `mail:test`, essais contre un faux serveur local) ; reste l'essai réel sur l'hébergeur | Admin technique | 🟡 code livré, essai réel à faire | e-mail de test reçu ; `health:check` |
| 8 | Clé privée de sauvegarde et `APP_KEY` conservées hors serveur par ≥ 2 personnes habilitées (le directeur et un administrateur) | Direction | ❌ | procès-verbal de remise |
| 9 | Copie hebdomadaire hors hébergeur en place ; responsables : administrateurs et directeur (décidé), personnes à nommer | Direction | ❌ | première copie vérifiée par `backup:verify` |
| 10 | Politique MFA : **facultative (décidé)** ; risque accepté par la direction. **Désactivation temporaire pour les administrateurs** (`mfa:admins-off`) : à annuler (`mfa:admins-on`) avant toute donnée réelle | Direction | 🟡 à réactiver | `mfa:admins-on` exécuté, consigné au journal |
| 11 | Plan comptable validé par un expert-comptable (B3) si la comptabilité est utilisée. Référentiel : **plan de la Côte d'Ivoire (SYSCOHADA révisé)**, précisé par l'utilisateur ; le plan du logiciel est un plan simplifié, comptes 7066/7067/7068 à valider | Direction + expert | ❌ | validation écrite ; `accounting.referential_validated`=1 |
| 12 | Recette utilisateur sur données fictives par chaque profil (§11 du cahier des charges) | Utilisateurs pilotes | ❌ | procès-verbal de recette |
| 13 | Formation des utilisateurs (guides : `user-guides.md`) | Direction | ❌ | liste d'émargement |
| 14 | Crons actifs et `health:check` sans `[KO]` pendant 7 jours consécutifs | Admin technique | ❌ | e-mails de cron |
| 15 | Validation écrite finale de la direction | Direction | ❌ | signature |
| 16 | Cession / licence du code, réversibilité (export complet) et effacement en fin de contrat (Q22) | Direction + juridique | ❌ | contrat signé |
| 17 | Objectif de reprise (24 h proposé) et copie hors hébergeur hebdomadaire acceptés (Q24) | Direction | 🟡 proposés, à confirmer | décision consignée |
| 18 | **Seulement si le site public est activé** : textes (**projet rédigé dans `docs/site-textes-a-valider.md`, à valider**), **coordonnées et chiffres provisoires à remplacer (`site/_identity.php`)**, mentions légales, politique de confidentialité (Q32) | Direction + juridique | ❌ (site désactivé par défaut) | textes validés ; `site.enabled`=1 |
| 18 bis | **Photos du site public** (`public/assets/img/site/`, 12 images fournies par la direction, déclarées libres de droits) : confirmer par écrit leur **origine** (images de synthèse ou photos réelles) et, si ce sont de vraies personnes, les **droits à l'image** (enfants : autorisation des responsables légaux). Les textes déformés les plus visibles (car, polo et affiches de la classe, bannière et écran des deux photos de formation) ont été **retirés par recadrage** ; restent de **petits logos illisibles sur quelques vêtements** (sensibilisation, loisirs) et la façade, à remplacer ou retoucher avant mise en ligne | Direction + juridique | ❌ | origine et droits confirmés ; images retouchées ou remplacées |
| 18 ter | **Site public : règle des quatre yeux désactivée** (une seule personne gère le site). À réactiver (`site.four_eyes`, Réglages du site) dès qu'une seconde personne est habilitée, et avant toute publication de contenu sensible. | Direction | Ouvert |
| 18 quater | **Images téléversées sur le site** : la direction répond de leurs droits (confirmation consignée à chaque téléversement) ; aucun contrôle automatique n'empêche de téléverser le visage d'un enfant. Former la personne qui publie ; relire chaque image avant mise en ligne. | Direction | Ouvert |
| 19 | **Seulement si WhatsApp est activé** : compte Meta, deux gabarits approuvés, validation du transfert du numéro par le référent, essai réel avec numéros fictifs (Q33) | Direction + référent | ❌ reporté (canal inactif) | gabarits approuvés ; essai consigné |

## Synthèse

**Prêt côté logiciel** : socle et sécurité (RBAC, périmètre d'antenne, audit append-only), enfants, accompagnement, finance en partie double, portail parents, exploitation (sauvegardes chiffrées avec restauration testée, `health:check`, maintenance), modules 7a–7h. Suite de tests : 299 tests, 5710 assertions, OK à la fin de la Phase 7h. Audit interne : `security-audit-phase6.md`.

**Non vérifié ou non fait** (à ne pas présenter comme acquis) :
- aucun déploiement ni restauration sur l'hébergeur réel ; aucun audit de sécurité externe ;
- aucun envoi SMTP réel ; aucun appel réel à l'API WhatsApp ;
- paie sans barèmes (retenues saisies) : **ne pas utiliser pour une paie réelle** ;
- Mobile Money : aucun prestataire, aucune confirmation simulée ;
- plan comptable simplifié, non validé : clôture de période refusée tant que la validation manque.

**Chemin recommandé** :
1. Désigner le référent (6) et obtenir l'avis juridique et la confirmation écrite de Likuid (1, 2).
2. Faire valider conservation, consentements (3) et contrat de cession/réversibilité (16).
3. Mandater l'expert-comptable (11).
4. Déployer sur l'hébergeur avec **données fictives** : SMTP (7), restauration (5), crons (14), clés (8), copie hors hébergeur (9).
5. Recette par profil (12), formation (13), audit externe (4).
6. Décision écrite de la direction (15), puis seulement migration vers les données réelles.

**Règle** : un seul ❌ parmi 1–9 et 15 suffit à maintenir le NO-GO. Les points 11 à 14 sont des prérequis du démarrage réel mais peuvent se faire pendant la phase pilote sur données fictives.
