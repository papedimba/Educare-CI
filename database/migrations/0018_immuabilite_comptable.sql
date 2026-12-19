-- Immuabilité imposée par la base : aucune modification ni suppression des écritures et du grand livre de trésorerie.
-- Si l'hébergeur refuse CREATE TRIGGER, voir docs/deployment-guide.md : `accounting:verify` détecte alors l'absence de ces garde-fous.
CREATE TRIGGER trg_je_no_update BEFORE UPDATE ON journal_entries FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ecriture comptable immuable : contrepassation uniquement';
CREATE TRIGGER trg_je_no_delete BEFORE DELETE ON journal_entries FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ecriture comptable : suppression interdite';
CREATE TRIGGER trg_jl_no_update BEFORE UPDATE ON journal_entry_lines FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ligne comptable immuable : contrepassation uniquement';
CREATE TRIGGER trg_jl_no_delete BEFORE DELETE ON journal_entry_lines FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ligne comptable : suppression interdite';
CREATE TRIGGER trg_ft_no_update BEFORE UPDATE ON financial_transactions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Mouvement de tresorerie immuable';
CREATE TRIGGER trg_ft_no_delete BEFORE DELETE ON financial_transactions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Mouvement de tresorerie : suppression interdite';
