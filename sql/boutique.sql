-- =====================================================================
--  BASE DE DONNÉES : APPLICATION DE GESTION DE BOUTIQUE DE QUARTIER
--  Projet Sujet A – ISD – Licence 2 – 2026-2027
--
--  COMMENT L'UTILISER :
--   1. Démarrer WAMP (icône verte : Apache et MySQL actifs)
--   2. Ouvrir http://localhost/phpmyadmin
--   3. Onglet « SQL » : coller tout ce fichier, puis cliquer sur « Exécuter »
--      (ou onglet « Importer » et choisir ce fichier)
--
--  ATTENTION : le script SUPPRIME la base « boutique » si elle existe déjà
--  (pratique pour recommencer de zéro, dangereux si elle contient des données
--  que l'on veut garder).
--
--  CONVENTIONS :
--   - Les montants en FCFA sont des entiers (pas de centimes).
--   - PK = clé primaire, FK = clé étrangère.
--   - Les tables marquées (V2) ou (V3) ne servent qu'aux versions suivantes,
--     mais on les crée dès maintenant pour ne pas refaire la base plus tard.
-- =====================================================================

DROP DATABASE IF EXISTS boutique;

-- utf8mb4 : gère tous les accents (é, è, ç, œ...)
CREATE DATABASE boutique
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_general_ci;

USE boutique;

-- =====================================================================
--  1. TABLES SANS DÉPENDANCE
--  (on les crée en premier : les autres tables s'appuient sur elles)
-- =====================================================================

-- ---------------------------------------------------------------------
--  utilisateurs : les personnes qui se connectent à l'application
--  Rôle « gerant » : tous les droits / rôle « vendeur » : droits limités
-- ---------------------------------------------------------------------
CREATE TABLE utilisateurs (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  nom           VARCHAR(100) NOT NULL,
  login         VARCHAR(50)  NOT NULL UNIQUE,         -- identifiant de connexion, unique
  mot_de_passe  VARCHAR(255) NOT NULL,                -- jamais en clair : hash (password_hash)
  role          ENUM('gerant','vendeur') NOT NULL DEFAULT 'vendeur',
  actif         BOOLEAN NOT NULL DEFAULT TRUE         -- FALSE = compte désactivé (on ne supprime pas)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  produits : le catalogue de la boutique
--  « actif = FALSE » retire un produit du catalogue SANS le supprimer,
--  car il peut apparaître dans d'anciennes ventes (historique à conserver).
-- ---------------------------------------------------------------------
CREATE TABLE produits (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  nom         VARCHAR(100) NOT NULL,
  categorie   VARCHAR(50),
  prix_achat  INT,                                    -- ce que la boutique paie (pour calculer la marge, V3)
  prix_vente  INT NOT NULL,                           -- ce que paie le client
  stock       INT NOT NULL DEFAULT 0,                 -- quantité disponible
  seuil       INT NOT NULL DEFAULT 10,                -- en dessous (ou égal) : alerte de réapprovisionnement
  actif       BOOLEAN NOT NULL DEFAULT TRUE,
  CONSTRAINT ck_produits_prix  CHECK (prix_vente > 0),
  CONSTRAINT ck_produits_stock CHECK (stock >= 0)     -- le stock ne peut jamais être négatif (RG3)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  clients (V2) : les clients connus, indispensables pour le crédit
-- ---------------------------------------------------------------------
CREATE TABLE clients (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  nom        VARCHAR(100) NOT NULL,
  telephone  VARCHAR(10)                              -- texte (pas INT) pour garder le 0 du début
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  parametres : réglages modifiables par le gérant, sans toucher au code
--  Format « clé / valeur » : on lit la valeur grâce à sa clé.
-- ---------------------------------------------------------------------
CREATE TABLE parametres (
  cle     VARCHAR(50) PRIMARY KEY,
  valeur  VARCHAR(50) NOT NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  fournisseurs (V3) : pour les bons de commande
-- ---------------------------------------------------------------------
CREATE TABLE fournisseurs (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  nom        VARCHAR(100) NOT NULL,
  telephone  VARCHAR(10)
) ENGINE=InnoDB;

-- =====================================================================
--  2. TABLES QUI DÉPENDENT DES PRÉCÉDENTES (clés étrangères)
-- =====================================================================

-- ---------------------------------------------------------------------
--  ventes : une ligne par vente (l'« en-tête » du ticket)
--  Le détail des articles est dans lignes_vente.
--  Dette restante = total - montant_paye - somme des remboursements
-- ---------------------------------------------------------------------
CREATE TABLE ventes (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  date_vente      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  utilisateur_id  INT NOT NULL,                       -- qui a fait la vente
  client_id       INT NULL,                           -- NULL = client de passage (obligatoire si crédit, RG5)
  remise          INT NOT NULL DEFAULT 0,             -- montant de la remise en FCFA (RG2)
  total           INT NOT NULL,                       -- total À PAYER, remise déjà déduite
  montant_paye    INT NOT NULL DEFAULT 0,             -- somme versée au moment de la vente
  mode_paiement   ENUM('especes','mobile_money','credit') NOT NULL DEFAULT 'especes',
  CONSTRAINT fk_ventes_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id),
  CONSTRAINT fk_ventes_client      FOREIGN KEY (client_id)      REFERENCES clients(id),
  CONSTRAINT ck_ventes_montants    CHECK (total >= 0 AND remise >= 0 AND montant_paye >= 0),
  INDEX idx_ventes_date (date_vente)                  -- accélère les statistiques par jour
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  lignes_vente : chaque produit vendu dans une vente
--  Pourquoi une table à part ? Une vente contient PLUSIEURS produits.
--  prix_unitaire est COPIÉ ici : si le prix du produit change plus tard,
--  les anciennes ventes gardent leur prix d'origine (RG7).
-- ---------------------------------------------------------------------
CREATE TABLE lignes_vente (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  vente_id       INT NOT NULL,
  produit_id     INT NOT NULL,
  quantite       INT NOT NULL,
  prix_unitaire  INT NOT NULL,
  CONSTRAINT fk_lignes_vente   FOREIGN KEY (vente_id)   REFERENCES ventes(id) ON DELETE CASCADE,
  CONSTRAINT fk_lignes_produit FOREIGN KEY (produit_id) REFERENCES produits(id),
  CONSTRAINT ck_lignes_quantite CHECK (quantite > 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  remboursements (V2) : paiements d'une dette (ventes à crédit)
--  Un client peut rembourser en plusieurs fois : plusieurs lignes par vente.
-- ---------------------------------------------------------------------
CREATE TABLE remboursements (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  vente_id       INT NOT NULL,                        -- la vente à crédit concernée
  montant        INT NOT NULL,                        -- ne peut pas dépasser la dette restante (RG6, vérifié par PHP)
  date_remb      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  mode_paiement  ENUM('especes','mobile_money') NOT NULL DEFAULT 'especes',
  CONSTRAINT fk_remb_vente FOREIGN KEY (vente_id) REFERENCES ventes(id),
  CONSTRAINT ck_remb_montant CHECK (montant > 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  mouvements_stock : journal de TOUTES les entrées et sorties de stock (RG9)
--  Permet de comprendre pourquoi un stock a changé (vente, réappro, erreur...).
-- ---------------------------------------------------------------------
CREATE TABLE mouvements_stock (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  produit_id  INT NOT NULL,
  type        ENUM('entree','sortie') NOT NULL,
  quantite    INT NOT NULL,
  date_mvt    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  motif       VARCHAR(100),                           -- ex. « Vente », « Réapprovisionnement », « Correction »
  CONSTRAINT fk_mvt_produit FOREIGN KEY (produit_id) REFERENCES produits(id),
  CONSTRAINT ck_mvt_quantite CHECK (quantite > 0)
) ENGINE=InnoDB;

-- =====================================================================
--  3. DONNÉES DE DÉMONSTRATION
--  Utiles pour tester l'application et pour la présentation au prof.
-- =====================================================================

-- ---- Paramètres (RG2 et RG4) -----------------------------------------
INSERT INTO parametres (cle, valeur) VALUES
  ('seuil_remise',  '50000'),   -- RG2 : remise à partir de 50 000 FCFA (inclus)
  ('taux_remise',   '5'),       -- RG2 : 5 %
  ('seuil_defaut',  '10');      -- RG4 : seuil d'alerte par défaut des nouveaux produits

-- ---- Comptes de démonstration ----------------------------------------
--  Les mots de passe sont stockés sous forme de HASH (bcrypt), jamais en clair.
--  Connexion de test :
--     gerant   / Gerant@2026
--     vendeur1 / Vendeur@2026
--  À CHANGER avant toute vraie utilisation !
INSERT INTO utilisateurs (nom, login, mot_de_passe, role) VALUES
  ('Gérant de démonstration', 'gerant',   '$2y$10$zbX64dFUYV9mgHS.u8iED.5sN4C2F13sJgOv3YdPOc37HYQHk48xq', 'gerant'),
  ('Vendeur de démonstration', 'vendeur1', '$2y$10$SZA89RVdfrb36l9WOGnsxeDh1bHcauleVcHNFZ5z2UPwwuHlgETsq', 'vendeur');

-- ---- Produits (12 produits courants d'une boutique ivoirienne) -------
--  Volontairement, 3 produits sont déjà sous leur seuil
--  (Huile, Tomate concentrée, Sardines) pour tester les alertes.
INSERT INTO produits (nom, categorie, prix_achat, prix_vente, stock, seuil) VALUES
  ('Riz parfumé 5 kg',        'Alimentation', 3900, 4500, 40, 10),   -- id 1
  ('Huile végétale 1 L',      'Alimentation', 1250, 1500,  6, 10),   -- id 2  (alerte)
  ('Sucre 1 kg',              'Alimentation',  750,  900, 25, 10),   -- id 3
  ('Lait en poudre 400 g',    'Alimentation', 1900, 2200, 18, 10),   -- id 4
  ('Spaghetti 500 g',         'Alimentation',  480,  600, 50, 15),   -- id 5
  ('Tomate concentrée 70 g',  'Alimentation',  190,  250,  8, 15),   -- id 6  (alerte)
  ('Savon de ménage',         'Hygiène',       220,  300, 30, 10),   -- id 7
  ('Eau minérale 1,5 L',      'Boissons',      380,  500, 24, 12),   -- id 8
  ('Café soluble 50 g',       'Alimentation', 1000, 1200, 15,  8),   -- id 9
  ('Biscuits 400 g',          'Alimentation',  300,  400, 40, 10),   -- id 10
  ('Sardines en boîte',       'Alimentation',  560,  700,  3, 10),   -- id 11 (alerte)
  ('Farine de blé 1 kg',      'Alimentation',  650,  800, 20, 10);   -- id 12

-- ---- Clients (V2) ----------------------------------------------------
INSERT INTO clients (nom, telephone) VALUES
  ('Mme Koffi',     '0707000001'),   -- id 1
  ('M. Traoré',     '0505000002'),   -- id 2
  ('Awa Koné',      '0101000003');   -- id 3

-- ---- Fournisseurs (V3) -----------------------------------------------
INSERT INTO fournisseurs (nom, telephone) VALUES
  ('Grossiste Adjamé Marché', '0707111111'),
  ('Distribution Yopougon',   '0505222222');

-- ---- Ventes de démonstration (pour tester l'historique et les stats)
--  Vente 1 : simple, payée en espèces
INSERT INTO ventes (date_vente, utilisateur_id, client_id, remise, total, montant_paye, mode_paiement)
VALUES (NOW() - INTERVAL 2 DAY, 2, NULL, 0, 10500, 10500, 'especes');
INSERT INTO lignes_vente (vente_id, produit_id, quantite, prix_unitaire) VALUES
  (1, 1, 2, 4500),     -- 2 riz  = 9 000
  (1, 2, 1, 1500);     -- 1 huile = 1 500   -> total 10 500

--  Vente 2 : gros achat -> 12 x 4 500 = 54 000 >= 50 000 -> remise 5 % = 2 700
INSERT INTO ventes (date_vente, utilisateur_id, client_id, remise, total, montant_paye, mode_paiement)
VALUES (NOW() - INTERVAL 1 DAY, 2, NULL, 2700, 51300, 51300, 'mobile_money');
INSERT INTO lignes_vente (vente_id, produit_id, quantite, prix_unitaire) VALUES
  (2, 1, 12, 4500);    -- 54 000 - 2 700 = 51 300

--  Vente 3 : à crédit pour Mme Koffi (a payé 5 000 sur 15 300)
INSERT INTO ventes (date_vente, utilisateur_id, client_id, remise, total, montant_paye, mode_paiement)
VALUES (NOW() - INTERVAL 1 DAY, 2, 1, 0, 15300, 5000, 'credit');
INSERT INTO lignes_vente (vente_id, produit_id, quantite, prix_unitaire) VALUES
  (3, 1, 2, 4500),     -- 9 000
  (3, 2, 3, 1500),     -- 4 500
  (3, 3, 2,  900);     -- 1 800  -> total 15 300

--  Remboursement partiel de la vente 3 : 4 000 -> dette restante = 15 300 - 5 000 - 4 000 = 6 300
INSERT INTO remboursements (vente_id, montant, date_remb, mode_paiement)
VALUES (3, 4000, NOW(), 'especes');

-- ---- Journal du stock de démonstration -------------------------------
--  Entrées : le stock de départ de chaque produit. Sorties : les ventes ci-dessus.
INSERT INTO mouvements_stock (produit_id, type, quantite, motif)
  SELECT id, 'entree', stock, 'Stock initial (démo)' FROM produits WHERE stock > 0;
INSERT INTO mouvements_stock (produit_id, type, quantite, motif)
  SELECT produit_id, 'sortie', quantite, 'Vente (démo)' FROM lignes_vente;

-- =====================================================================
--  4. REQUÊTES UTILES (à copier dans l'onglet SQL pour vérifier)
--  Elles servent aussi de modèle pour le code PHP.
-- =====================================================================

-- Produits en alerte de réapprovisionnement (RG4)
--   SELECT nom, stock, seuil FROM produits WHERE actif = 1 AND stock <= seuil ORDER BY nom;

-- Chiffre d'affaires par jour
--   SELECT DATE(date_vente) AS jour, SUM(total) AS ca FROM ventes GROUP BY DATE(date_vente) ORDER BY jour DESC;

-- Détail d'une vente avec les noms des produits
--   SELECT p.nom, l.quantite, l.prix_unitaire, l.quantite * l.prix_unitaire AS montant
--   FROM lignes_vente l JOIN produits p ON p.id = l.produit_id WHERE l.vente_id = 1;

-- Dette restante de chaque vente à crédit
--   SELECT v.id, c.nom, v.total - v.montant_paye - COALESCE(SUM(r.montant), 0) AS dette
--   FROM ventes v
--   JOIN clients c ON c.id = v.client_id
--   LEFT JOIN remboursements r ON r.vente_id = v.id
--   WHERE v.mode_paiement = 'credit'
--   GROUP BY v.id, c.nom, v.total, v.montant_paye;

-- Produits les plus vendus
--   SELECT p.nom, SUM(l.quantite) AS qte FROM lignes_vente l
--   JOIN produits p ON p.id = l.produit_id GROUP BY p.id, p.nom ORDER BY qte DESC LIMIT 5;
