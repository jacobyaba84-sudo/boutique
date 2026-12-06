<?php
/**
 * ====================================================================
 * FICHIER : ventes/restaurer.php
 * RÔLE : Restauration d'une vente annulée depuis la corbeille.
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
    $sql_v = "SELECT id, total FROM ventes WHERE id = :id";
    $stmt_v = $pdo->prepare($sql_v);
    $stmt_v->execute([':id' => $id]);
    $vente = $stmt_v->fetch();

    if ($vente) {
        $sql = "UPDATE ventes SET supprime = 0, supprime_le = NULL WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $id]);

        enregistrer_action($pdo, 'restauration_vente', "Restauration de la vente n°#" . $id . " d'un montant de " . formater_fcfa((int)$vente['total']));

        $_SESSION['message_succes'] = "La vente n°#" . $id . " a été restaurée avec succès (réintégrée aux comptes).";
    } else {
        $_SESSION['message_erreur'] = "Vente introuvable.";
    }
} else {
    $_SESSION['message_erreur'] = "Identifiant de vente invalide.";
}

header("Location: " . BASE_URL . "corbeille.php");
exit;
