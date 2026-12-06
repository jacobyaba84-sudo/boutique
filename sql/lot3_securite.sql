-- =====================================================================
--  MIGRATION LOT 3 : Anti-brute-force, Mot de passe oublié, 2FA & Google OAuth
--  Application de gestion de boutique
-- =====================================================================

USE boutique;

-- 1. Ajout des colonnes de sécurité, récupération, 2FA et OAuth sur `utilisateurs`
ALTER TABLE utilisateurs
ADD COLUMN email VARCHAR(150) NULL UNIQUE AFTER login,
ADD COLUMN tentatives_echouees INT NOT NULL DEFAULT 0,
ADD COLUMN bloque_jusqu_a DATETIME NULL,
ADD COLUMN token_reset VARCHAR(64) NULL,
ADD COLUMN token_reset_expire DATETIME NULL,
ADD COLUMN double_auth_active TINYINT(1) NOT NULL DEFAULT 0,
ADD COLUMN code_2fa VARCHAR(10) NULL,
ADD COLUMN code_2fa_expire DATETIME NULL,
ADD COLUMN auth_provider VARCHAR(30) NOT NULL DEFAULT 'local',
ADD COLUMN google_sub VARCHAR(100) NULL;

-- 2. Table de journalisation des tentatives de connexion (suivi IP + login)
CREATE TABLE IF NOT EXISTS tentatives_connexion (
    id INT AUTO_INCREMENT PRIMARY KEY,
    login_tente VARCHAR(150) NOT NULL,
    ip_adresse VARCHAR(45) NOT NULL,
    succes TINYINT(1) NOT NULL DEFAULT 0,
    date_tentative DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tentative_ip (ip_adresse, date_tentative),
    INDEX idx_tentative_login (login_tente, date_tentative)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
