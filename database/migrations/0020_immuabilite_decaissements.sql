-- Décaissements, transferts et clôtures de caisse : ajout seul.
CREATE TRIGGER trg_ep_no_update BEFORE UPDATE ON expense_payments FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Decaissement immuable';
CREATE TRIGGER trg_ep_no_delete BEFORE DELETE ON expense_payments FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Decaissement : suppression interdite';
CREATE TRIGGER trg_tr_no_update BEFORE UPDATE ON financial_transfers FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Transfert immuable';
CREATE TRIGGER trg_tr_no_delete BEFORE DELETE ON financial_transfers FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Transfert : suppression interdite';
CREATE TRIGGER trg_cc_no_update BEFORE UPDATE ON cash_closings FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cloture de caisse immuable';
CREATE TRIGGER trg_cc_no_delete BEFORE DELETE ON cash_closings FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cloture de caisse : suppression interdite';
