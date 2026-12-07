<?php
/**
 * ====================================================================
 * FICHIER : ventes/enregistrer.php
 * RÔLE : Validation transactionnelle définitive d'une vente en base (F6).
 * ====================================================================
 * Pourquoi ce fichier utilise-t-il une TRANSACTION UNIQUE ?
 * Une vente commerciale est un ensemble complexe d'opérations critiques :
 * 1. Créer le ticket principal dans 'ventes'
 * 2. Insérer chaque article dans 'lignes_vente' avec le prix figé (RG7)
 * 3. Décrémenter le stock dans 'produits' (RG3)
 * 4. Tracer la sortie dans 'mouvements_stock' pour chaque produit (RG9)
 *
 * Si la moindre anomalie survient (ex: stock devenu insuffisant entretemps,
 * coupure de courant, erreur SQL), le rollBack() annule TOUT immédiatement.
 * Ainsi, il est strictement impossible d'avoir une vente enregistrée sans
 * que le stock ne soit déduit, ou inversement !
 */

// RÈGLE 7 : Contrôle de session
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

// RÈGLE 6 : POST uniquement
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: " . BASE_URL . "ventes/nouvelle.php");
    exit;
}

// 1. VÉRIFICATION DU PANIER
if (empty($_SESSION['panier']) || !is_array($_SESSION['panier'])) {
    $_SESSION['message_erreur'] = "Impossible de valider : le panier est vide.";
    header("Location: " . BASE_URL . "ventes/nouvelle.php");
    exit;
}

// 2. VÉRIFICATION DU MODE DE PAIEMENT ET DU CLIENT
$mode_paiement = $_POST['mode_paiement'] ?? 'especes';
if (!in_array($mode_paiement, ['especes', 'mobile_money', 'credit'], true)) {
    $mode_paiement = 'especes';
}

$client_id_post = (int) ($_POST['client_id'] ?? 0);
$client_id_final = ($client_id_post > 0) ? $client_id_post : null;

$utilisateur_id = (int) $_SESSION['user_id'];

try {
    // DÉBUT DE LA TRANSACTION ATOMIQUE PDO
    $pdo->beginTransaction();

    // 3. VÉRIFICATION DES PRIX ET DES STOCKS DISPONIBLES EN BASE POUR CHAQUE ARTICLE
    $lignes_a_traiter = [];
    $sous_total_officiel = 0;

    foreach ($_SESSION['panier'] as $item) {
        $produit_id       = (int) $item['id'];
        $quantite_demandee = (int) $item['quantite'];

        if ($quantite_demandee <= 0) {
            throw new Exception("La quantité pour l'article « " . $item['nom'] . " » est invalide.");
        }

        // On recharge les données fraîches du produit depuis MySQL
        $sql_verif = "SELECT id, nom, prix_vente, stock, actif, supprime FROM produits WHERE id = :id FOR UPDATE";
        $stmt_verif = $pdo->prepare($sql_verif);
        $stmt_verif->execute([':id' => $produit_id]);
        $prod_db = $stmt_verif->fetch();

        if (!$prod_db || (int)$prod_db['actif'] !== 1 || (int)$prod_db['supprime'] === 1) {
            throw new Exception("Le produit « " . $item['nom'] . " » n'est plus disponible dans le catalogue ou a été supprimé.");
        }

        // RÈGLE DE GESTION RG3 : Vente refusée si une quantité dépasse le stock disponible
        $stock_actuel = (int) $prod_db['stock'];
        if ($quantite_demandee > $stock_actuel) {
            throw new Exception("Rupture de stock pour « " . $prod_db['nom'] . " » : demandé = " . $quantite_demandee . ", disponible = " . $stock_actuel . ".");
        }

        // RÈGLE RG7 : On utilise le prix de vente actuel de la table produits
        $prix_unitaire_officiel = (int) $prod_db['prix_vente'];
        $sous_total_officiel   += ($prix_unitaire_officiel * $quantite_demandee);

        $lignes_a_traiter[] = [
            'produit_id'    => $produit_id,
            'nom'           => $prod_db['nom'],
            'quantite'      => $quantite_demandee,
            'prix_unitaire' => $prix_unitaire_officiel
        ];
    }

    // 4. CALCULS OFFICIELS DES REMISES ET TOTAUX CÔTÉ SERVEUR (RG1 & RG2)
    // RG2 : 5 % dès 50 000 FCFA inclus (paramétrable dans la table parametres)
    $remise_officielle = calculer_remise($pdo, $sous_total_officiel);
    // RG1 : total = sous_total - remise
    $total_a_payer     = max(0, $sous_total_officiel - $remise_officielle);

    // 4b. CONTRÔLES SPÉCIFIQUES AUX VENTES À CRÉDIT (RG5 & PLAFOND)
    $dette_ajoutee = 0;
    $nom_client_log = 'Client de passage';

    if ($client_id_final !== null) {
        $stmt_cli = $pdo->prepare("SELECT id, nom, solde_credit, supprime FROM clients WHERE id = :id FOR UPDATE");
        $stmt_cli->execute([':id' => $client_id_final]);
        $client_db = $stmt_cli->fetch();

        if (!$client_db || (int)$client_db['supprime'] === 1) {
            throw new Exception("Le client sélectionné est introuvable ou a été supprimé.");
        }
        $nom_client_log = $client_db['nom'];
    }

    if ($mode_paiement === 'credit') {
        // RÈGLE RG5 : Un client doit obligatoirement être renseigné pour une vente à crédit
        if ($client_id_final === null) {
            throw new Exception("Veuillez sélectionner ou créer un client pour enregistrer une vente à crédit (RG5).");
        }

        $acompte = (int) ($_POST['montant_paye'] ?? 0);
        if ($acompte < 0) {
            throw new Exception("L'acompte versé ne peut pas être négatif.");
        }
        if ($acompte >= $total_a_payer) {
            throw new Exception("L'acompte couvre déjà tout le total : choisissez plutôt Espèces ou Mobile Money.");
        }

        $montant_paye  = $acompte;
        $dette_ajoutee = $total_a_payer - $acompte;

        // Vérification du plafond de crédit paramétré dans `parametres`
        $plafond_val = lire_parametre($pdo, 'plafond_credit');
        $plafond_credit = ($plafond_val !== '') ? (int)$plafond_val : 0;
        $nouveau_solde_client = (int)$client_db['solde_credit'] + $dette_ajoutee;

        if ($plafond_credit > 0 && $nouveau_solde_client > $plafond_credit) {
            throw new Exception(
                "Plafond de crédit dépassé pour « " . $client_db['nom'] . " » : "
                . "solde actuel (" . formater_fcfa((int)$client_db['solde_credit']) . ") + nouveau crédit (" . formater_fcfa($dette_ajoutee) . ") "
                . "= " . formater_fcfa($nouveau_solde_client) . " > plafond autorisé (" . formater_fcfa($plafond_credit) . ")."
            );
        }
    } else {
        $montant_paye = $total_a_payer; // En caisse comptant, le client règle l'intégralité
    }

    // 5. INSERTION DE L'EN-TÊTE DANS LA TABLE 'ventes'
    $sql_vente = "INSERT INTO ventes (utilisateur_id, client_id, remise, total, montant_paye, mode_paiement, date_vente) 
                  VALUES (:utilisateur_id, :client_id, :remise, :total, :montant_paye, :mode_paiement, NOW())";
    $stmt_vente = $pdo->prepare($sql_vente);
    $stmt_vente->execute([
        ':utilisateur_id' => $utilisateur_id,
        ':client_id'      => $client_id_final,
        ':remise'         => $remise_officielle,
        ':total'          => $total_a_payer,
        ':montant_paye'   => $montant_paye,
        ':mode_paiement'  => $mode_paiement
    ]);

    $nouvelle_vente_id = (int) $pdo->lastInsertId();

    // 5b. MISE À JOUR DU SOLDE DE CRÉDIT DU CLIENT DANS LA MÊME TRANSACTION
    if ($mode_paiement === 'credit' && $dette_ajoutee > 0) {
        $pdo->prepare("UPDATE clients SET solde_credit = solde_credit + :dette WHERE id = :id")
            ->execute([
                ':dette' => $dette_ajoutee,
                ':id'    => $client_id_final
            ]);
    }

    // 6. TRAITEMENT DE CHAQUE LIGNE DE VENTE (Lignes, Décrémentation Stock, Journal RG9)
    $sql_ligne = "INSERT INTO lignes_vente (vente_id, produit_id, quantite, prix_unitaire) 
                  VALUES (:vente_id, :produit_id, :quantite, :prix_unitaire)";
    $stmt_ligne = $pdo->prepare($sql_ligne);

    $sql_stock = "UPDATE produits SET stock = stock - :quantite WHERE id = :id";
    $stmt_stock = $pdo->prepare($sql_stock);

    $sql_mvt = "INSERT INTO mouvements_stock (produit_id, type, quantite, motif) 
                VALUES (:produit_id, 'sortie', :quantite, 'Vente')";
    $stmt_mvt = $pdo->prepare($sql_mvt);

    foreach ($lignes_a_traiter as $ligne) {
        // A. Insertion dans lignes_vente avec copie du prix unitaire (RG7)
        $stmt_ligne->execute([
            ':vente_id'      => $nouvelle_vente_id,
            ':produit_id'    => $ligne['produit_id'],
            ':quantite'      => $ligne['quantite'],
            ':prix_unitaire' => $ligne['prix_unitaire']
        ]);

        // B. Décrémentation immédiate du stock (RG3)
        $stmt_stock->execute([
            ':quantite' => $ligne['quantite'],
            ':id'       => $ligne['produit_id']
        ]);

        // C. Traçabilité dans mouvements_stock (RG9)
        $stmt_mvt->execute([
            ':produit_id' => $ligne['produit_id'],
            ':quantite'   => $ligne['quantite']
        ]);
    }

    // VALIDATION DÉFINITIVE DE TOUTES LES ACTIONS
    $pdo->commit();

    // Journalisation de la vente dans le journal d'actions
    $nb_articles_total = count($lignes_a_traiter);
    $action_log = ($mode_paiement === 'credit') ? 'vente_credit' : 'vente';
    $info_credit = ($mode_paiement === 'credit') ? ", crédit ajouté: " . formater_fcfa($dette_ajoutee) : "";
    $details_vente = "Vente n°#" . $nouvelle_vente_id . " (" . $nom_client_log . ") de " . formater_fcfa($total_a_payer) . " (" . $nb_articles_total . " article(s), mode: " . $mode_paiement . ", remise: " . formater_fcfa($remise_officielle) . $info_credit . ")";
    enregistrer_action($pdo, $action_log, $details_vente);

    // Vidage du panier de session maintenant que la vente est confirmée en base
    $_SESSION['panier'] = [];
    unset($_SESSION['panier_client_id']);
    $_SESSION['message_succes'] = "Vente n°" . $nouvelle_vente_id . " enregistrée avec succès ! Total : " . formater_fcfa($total_a_payer);

    // Redirection vers le ticket de caisse / reçu
    header("Location: " . BASE_URL . "ventes/recu.php?id=" . $nouvelle_vente_id);
    exit;

} catch (Exception $e) {
    // EN CAS D'ERREUR : ANNULATION TOTALE
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Erreur validation vente : " . $e->getMessage());
    $_SESSION['message_erreur'] = "Échec de l'encaissement : " . $e->getMessage();
    header("Location: " . BASE_URL . "ventes/nouvelle.php");
    exit;
}
