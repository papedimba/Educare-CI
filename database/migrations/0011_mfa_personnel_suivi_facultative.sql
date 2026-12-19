-- Décision de l'utilisateur : la 2FA n'est PAS obligatoire pour le personnel de suivi (annule l'UPDATE de 0007).
-- Reste obligatoire pour les rôles de la Phase 1 : super administrateur, DG, directeur d'antenne, psychologue, infirmier, comptable, caissier.
UPDATE roles SET requires_mfa = 0 WHERE code IN
  ('responsable_pedagogique','enseignant','educateur_specialise','orthophoniste','psychomotricien','ergotherapeute','kinesitherapeute');
