# Audit de sécurité interne — Phase 6

Nature : **audit interne automatisé et manuel, réalisé par l'équipe de développement** sur données fictives. Ce n'est **pas** un test d'intrusion indépendant ; il ne remplace pas l'audit externe recommandé avant le passage aux données réelles (voir `go-no-go.md`).

## 1. Ce qui a été contrôlé (et comment)

| Contrôle | Méthode | Résultat |
|---|---|---|
| Toute route est protégée ou explicitement publique | `SecurityAuditTest` : 233 routes énumérées (223 à l'origine de la Phase 6, 10 ajoutées par l'internat) ; seules 11 routes publiques (connexion, MFA, mot de passe oublié/réinitialisation, activation du portail) | OK |
| Anonyme → aucune route interne ne répond 200 | requête sur chacune des routes, GET et POST | OK (302 vers `/login` ou 401/403/419) |
| Compte connecté **sans aucun droit** | chaque route à permission → 403/404 | OK |
| Compte **parent** sur les routes du personnel | chaque route du personnel → 403/404 | OK |
| Compte **personnel** sur les routes du portail | → 403/404 | OK |
| En-têtes de sécurité (CSP `default-src 'self'`, nosniff, X-Frame-Options, Referrer-Policy) | y compris sur les pages d'erreur | OK |
| Pas de script, style ni gestionnaire d'événement en ligne dans les vues (CSP stricte) | analyse de toutes les vues | OK |
| Sorties HTML échappées | seules sont nues les variables internes (`$i`, `$n`, `$cls`, `$content`) ; tout le reste passe par `e()` | OK |
| Pas de superglobales hors `Request`, pas d'`eval`/`shell_exec`/`unserialize` | analyse du code `app/` | OK |
| Isolation par antenne, par enfant, par responsable ; visibilité des écrits ; relecteur ≠ auteur ; immuabilité comptable | tests des phases 1 à 5b (229 tests au total) | OK |
| Sauvegarde : confidentialité, intégrité, troncature, mauvaise clé, base non vide | `BackupTest` + essai réel en ligne de commande | OK |
| Responsive (390/768/1280 px) et libellés de champs, 159 combinaisons page × taille × profil | Playwright (direction, comptabilité, caisse, orthophoniste) | 3 défauts trouvés et corrigés (voir §2) ; 0 anomalie restante |
| Performance indicative | 400 enfants + 50 000 lignes d'audit : pages principales entre 23 et 54 ms (serveur de développement) | OK pour l'ordre de grandeur visé |

## 2. Défauts trouvés et corrigés pendant l'audit
1. **Barre de navigation du personnel** : débordement horizontal sur écran large dès ~12 entrées → menu replié sous 1400 px, retour à la ligne au-delà.
2. **Tableaux « Demandes parents » et « Messages parents »** : débordement sur mobile → `table-responsive`.
3. **Champs de recherche sans libellé** (utilisateurs, journal d'audit) : ajout d'`aria-label`.

## 3. Risques résiduels connus (non corrigés)
| # | Risque | Gravité | Traitement proposé |
|---|---|---|---|
| R1 | Pas d'audit externe ni de test d'intrusion ; pas de scan de vulnérabilités des dépendances (aucune dépendance d'exécution Composer, Bootstrap 5.3.9 local) | élevée avant données réelles | audit externe avant go-live (condition 4 de `security-policy.md` §6) |
| R2 | Un SMTP de production est indispensable ; `LogMailer` refuse d'envoyer en production | élevée (fonctionnelle) | Q19 |
| R3 | MFA facultatif pour tous (décision du client, Q25) | moyenne — **risque accepté** | compensé par verrouillage, mots de passe de 12 caractères, journalisation ; réexaminable à tout moment |
| R4 | `portal.messages.staff` : tout le personnel détenteur voit tous les fils de son antenne | moyenne | filtrage par service (différé) |
| R5 | `crypto:rotate` ne couvre que le contenu clinique (pas `school`, `appointment`, `message`, documents, MFA) | moyenne | étendre avant la première rotation réelle |
| R6 | Plan comptable simplifié non validé par un expert-comptable ; clôture de période refusée tant que non validé | moyenne (métier) | B3 |
| R7 | Limitation de débit uniquement sur la connexion et le code MFA ; aucune sur « mot de passe oublié » (risque d'inondation d'e-mails), l'activation du portail ni globalement | faible à moyenne | étendre `RateLimiter` à « mot de passe oublié » et à l'activation ; règle WAF de l'hébergeur |
| R8 | HSTS et cookies `Secure` actifs uniquement avec `APP_ENV=production` et HTTPS | faible | vérifié par `health:check` (`APP_URL` en https) et par la liste go-live |
| R9 | Pas de test automatisé d'accessibilité complet (WCAG) ni de test de charge au-delà de 400 enfants | faible | recette utilisateur, tests de charge sur l'hébergement réel |
| R10 | Sauvegardes : la copie hors hébergeur reste une action humaine (téléchargement) | moyenne | procédure et responsable à nommer ; automatisation vers un stockage tiers possible après choix du fournisseur |

## 4. Verdict
Aucun écart **critique** n'a été trouvé par ce contrôle interne. Les risques R1, R2 et R10 doivent être levés avant toute donnée réelle ; R3 à R6 doivent être décidés par la direction. Aucune donnée réelle n'a été utilisée.
