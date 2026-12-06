<?php
/**
 * ====================================================================
 * FICHIER : produits/restaurer.php
 * RÔLE : Restauration d'un produit depuis la corbeille.
 * ACCÈS : Réservé exclusivement au gérant (RG8).
 * ====================================================================
 */

// RÈGLE 7 & RG8 : Contrôle d'accès strict
require_once __DIR__ . '/../includes/auth.php';
exiger_role('gerant');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

// RÈGLE 6 : POST uniquement
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: " . BASE_URL . "corbeille.php");
    exit;
}

$id = (int) ($_POST['id'] ?? 0);

if ($id > 0) {
    $sql_info = "SELECT nom FROM produits WHERE id = :id";
    $stmt_info = $pdo->prepare($sql_info);
    $stmt_info->execute([':id' => $id]);
    $prod = $stmt_info->fetch();

    if ($prod) {
        // Restauration logique : remise à zéro de l'indicateur de suppression
        $sql = "UPDATE produits SET supprime = 0, supprime_le = NULL WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $id]);

        // Audit
        enregistrer_action($pdo, 'restauration_produit', "Restauration depuis la corbeille du produit « " . $prod['nom'] . " » (ID: " . $id . ")");

        $_SESSION['message_succes'] = "Le produit « " . $prod['nom'] . " » a été restauré avec succès dans le catalogue.";
    } else {
        $_SESSION['message_erreur'] = "Produit introuvable.";
    }
} else {
    $_SESSION['message_erreur'] = "Identifiant de produit invalide.";
}

header("Location: " . BASE_URL . "corbeille.php");
exit;
