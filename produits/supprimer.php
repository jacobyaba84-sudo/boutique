<?php
/**
 * ====================================================================
 * FICHIER : produits/supprimer.php
 * RÔLE : Suppression logique (mise à la corbeille) d'un produit.
 * ACCÈS : Réservé exclusivement au gérant (RG8).
 * ====================================================================
 * Pourquoi la SUPPRESSION LOGIQUE (soft delete) ?
 * On ne fait JAMAIS de DELETE direct sur la table produits.
 * Si un produit a été vendu par le passé, supprimer sa ligne casserait
 * les clés étrangères dans 'lignes_vente' et falsifierait les bilans.
 * On marque donc 'supprime = 1' et 'supprime_le = NOW()', ce qui masque
 * l'article des rayons tout en conservant son historique complet.
 */

// RÈGLE 7 & RG8 : Contrôle d'accès strict
require_once __DIR__ . '/../includes/auth.php';
exiger_role('gerant');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

// RÈGLE 6 : Action destructive en POST uniquement
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: " . BASE_URL . "produits/liste.php");
    exit;
}

$id = (int) ($_POST['id'] ?? 0);

if ($id > 0) {
    // Récupération préalable des infos pour le journal d'audit
    $sql_info = "SELECT nom FROM produits WHERE id = :id";
    $stmt_info = $pdo->prepare($sql_info);
    $stmt_info->execute([':id' => $id]);
    $prod = $stmt_info->fetch();

    if ($prod) {
        // RÈGLE 2 : Requête préparée pour le marquage logique
        $sql = "UPDATE produits SET supprime = 1, supprime_le = NOW() WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $id]);

        // Enregistrement dans le journal des actions
        enregistrer_action($pdo, 'suppression_produit', "Mise à la corbeille du produit « " . $prod['nom'] . " » (ID: " . $id . ")");

        $_SESSION['message_succes'] = "Le produit « " . $prod['nom'] . " » a été déplacé dans la corbeille.";
    } else {
        $_SESSION['message_erreur'] = "Produit introuvable.";
    }
} else {
    $_SESSION['message_erreur'] = "Identifiant de produit invalide.";
}

header("Location: " . BASE_URL . "produits/liste.php");
exit;
