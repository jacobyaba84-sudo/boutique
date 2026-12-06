-- =====================================================================
--  MIGRATION LOT 1 : Journal des actions et suppression logique
--  Application de gestion de boutique
-- =====================================================================

USE boutique;

-- 1. Table journal_actions pour l'audit et la sécurité
CREATE TABLE IF NOT EXISTS journal_actions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    utilisateur_id INT NULL,
    nom_utilisateur VARCHAR(100) NOT NULL,
    role VARCHAR(50) NOT NULL,
    action VARCHAR(100) NOT NULL,
    details TEXT NULL,
    ip_adresse VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_journal_created_at (created_at),
    INDEX idx_journal_action (action),
    INDEX idx_journal_utilisateur (utilisateur_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 2. Ajout des colonnes de suppression logique (soft-delete) sur la table produits
-- (Exécuter si les colonnes ne sont pas encore présentes)
ALTER TABLE produits 
ADD COLUMN supprime TINYINT(1) NOT NULL DEFAULT 0,
ADD COLUMN supprime_le DATETIME NULL;

-- 3. Ajout des colonnes de suppression logique (soft-delete) sur la table ventes
-- (Exécuter si les colonnes ne sont pas encore présentes)
ALTER TABLE ventes 
ADD COLUMN supprime TINYINT(1) NOT NULL DEFAULT 0,
ADD COLUMN supprime_le DATETIME NULL;

-- 4. Nettoyage des libellés de démonstration dans utilisateurs
UPDATE utilisateurs 
SET nom = 'Gérant Principal' 
WHERE login = 'gerant';

UPDATE utilisateurs 
SET nom = 'Vendeur 1' 
WHERE login = 'vendeur1';
