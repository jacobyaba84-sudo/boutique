-- =====================================================================
--  MIGRATION LOT 5 : Rattachement des vendeurs à un gérant
--  Application de gestion de boutique
-- =====================================================================

USE boutique;

-- Ajout de la colonne gerant_id sur utilisateurs (NULL pour les gérants)
ALTER TABLE utilisateurs
ADD COLUMN gerant_id INT NULL AFTER role,
ADD CONSTRAINT fk_utilisateurs_gerant FOREIGN KEY (gerant_id) REFERENCES utilisateurs(id) ON DELETE SET NULL;
