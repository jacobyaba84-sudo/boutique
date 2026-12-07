-- =====================================================================
--  MIGRATION LOT 4 : Clients, Ventes à crédit et Remboursements
--  Application de gestion de boutique
-- =====================================================================

USE boutique;

-- 1. Ajout de la suppression logique et du solde de crédit sur `clients`
ALTER TABLE clients
ADD COLUMN solde_credit INT NOT NULL DEFAULT 0,
ADD COLUMN supprime TINYINT(1) NOT NULL DEFAULT 0,
ADD COLUMN supprime_le DATETIME NULL;

-- 2. Paramètre configurable pour le plafond de crédit maximal par client (en FCFA)
INSERT IGNORE INTO parametres (cle, valeur) VALUES
('plafond_credit', '100000');

-- 3. Recalcul initial du solde de crédit des clients à partir des ventes à crédit existantes
UPDATE clients c
SET solde_credit = COALESCE((
    SELECT SUM(
        GREATEST(0, v.total - v.montant_paye - COALESCE((
            SELECT SUM(r.montant) FROM remboursements r WHERE r.vente_id = v.id
        ), 0))
    )
    FROM ventes v
    WHERE v.client_id = c.id
      AND v.mode_paiement = 'credit'
      AND v.supprime = 0
), 0);
