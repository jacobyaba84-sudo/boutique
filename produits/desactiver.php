<?php
/**
 * ====================================================================
 * FICHIER : produits/desactiver.php
 * RÔLE : Désactivation d'un produit du catalogue (retrait logique).
 * ACCÈS : Réservé exclusivement au gérant (RG8).
 * ====================================================================
 * Pourquoi une DÉSACTIVATION et JAMAIS de suppression (DELETE) ?
 * Un produit vendu dans le passé apparaît dans la table 'lignes_vente'.
 * Si on supprimait physiquement la ligne dans 'produits', cela violerait
 * l'intégrité référentielle ou détruirait l'historique comptable de la boutique !
 * En passant 'actif = 0', le produit n'est plus proposé aux nouvelles ventes
 * mais reste intact dans les archives.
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
    // Récupération préalable du nom pour l'audit
    $stmt_p = $pdo->prepare("SELECT nom FROM produits WHERE id = :id");
    $stmt_p->execute([':id' => $id]);
    $p_nom = $stmt_p->fetchColumn() ?: ('ID ' . $id);

    // RÈGLE 2 : Requête préparée pour désactiver le produit
    $sql = "UPDATE produits SET actif = 0 WHERE id = :id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':id' => $id]);

    // Audit dans journal_actions
    enregistrer_action($pdo, 'desactivation_produit', "Désactivation du produit « " . $p_nom . " » (actif = 0)");

    $message = "Le produit a été désactivé du catalogue avec succès.";
} else {
    $message = "Identifiant de produit invalide.";
}

// RÈGLE 5 : Redirection après POST
header("Location: " . BASE_URL . "produits/liste.php?msg=" . urlencode($message));
exit;
