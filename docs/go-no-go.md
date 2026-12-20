# Go / no-go — passage aux données réelles

**Décision actuelle : NO-GO.** Le logiciel est prêt pour une recette sur données fictives ; plusieurs conditions non techniques ne sont pas remplies. Cette liste est celle de `security-policy.md` §6, complétée des contrôles de la Phase 6.

| # | Condition | Responsable | État | Preuve attendue |
|---|---|---|---|---|
| 1 | Avis juridique écrit sur l'hébergement (Likuid, localisation, transfert) et formalités ARTCI | Direction + conseil juridique | ❌ non fait | avis daté et signé |
| 2 | Contrat / DPA avec l'hébergeur (localisation, sous-traitants, sauvegardes, notification d'incident) | Direction | ❌ | contrat signé |
| 3 | Politique de conservation et textes de consentement validés | Direction + juridique | ❌ | documents validés |
| 4 | Audit de sécurité externe sans écart critique | Direction | ❌ (audit interne fait : `security-audit-phase6.md`) | rapport d'audit |
| 5 | **Restauration testée sur l'hébergement réel** (données fictives) | Admin technique | 🟡 testée en développement ; à refaire sur l'hébergeur | ligne dans le journal d'essais (`operations-runbook.md` §2) |
| 6 | Responsable de la protection des données nommé (Q16) | Direction | ❌ | décision écrite |
| 7 | SMTP Likuid (décidé) : paramètres relevés, configuré et testé (Q19) | Admin technique | ❌ | e-mail de test reçu ; `health:check` |
| 8 | Clé privée de sauvegarde et `APP_KEY` conservées hors serveur par ≥ 2 personnes habilitées (le directeur et un administrateur) | Direction | ❌ | procès-verbal de remise |
| 9 | Copie hebdomadaire hors hébergeur en place ; responsables : administrateurs et directeur (décidé), personnes à nommer | Direction | ❌ | première copie vérifiée par `backup:verify` |
| 10 | Politique MFA : **facultative (décidé)** ; risque accepté par la direction | Direction | ✅ | décision consignée (`open-questions.md` Q25) |
| 11 | Plan comptable validé par un expert-comptable (B3) si la comptabilité est utilisée | Direction + expert | ❌ | validation écrite ; `accounting.referential_validated`=1 |
| 12 | Recette utilisateur sur données fictives par chaque profil (§11 du cahier des charges) | Utilisateurs pilotes | ❌ | procès-verbal de recette |
| 13 | Formation des utilisateurs (guides : `user-guides.md`) | Direction | ❌ | liste d'émargement |
| 14 | Crons actifs et `health:check` sans `[KO]` pendant 7 jours consécutifs | Admin technique | ❌ | e-mails de cron |
| 15 | Validation écrite finale de la direction | Direction | ❌ | signature |

**Règle** : un seul ❌ parmi 1–9 et 15 suffit à maintenir le NO-GO. Les points 11 à 14 sont des prérequis du démarrage réel mais peuvent se faire pendant la phase pilote sur données fictives.
