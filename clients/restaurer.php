<?php
/**
 * ====================================================================
 * FICHIER : clients/restaurer.php
 * RÔLE : Restauration logique d'un client depuis la corbeille.
 * ACCÈS : Réservé exclusivement au gérant (RG8).
 * ====================================================================
 */

require_once __DIR__ . '/../includes/auth.php';
exiger_role('gerant');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: " . BASE_URL . "corbeille.php");
    exit;
}

$id = (int) ($_POST['id'] ?? 0);

if ($id > 0) {
    $stmt = $pdo->prepare("SELECT nom FROM clients WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $id]);
    $nom = $stmt->fetchColumn();

    if ($nom) {
        $pdo->prepare("UPDATE clients SET supprime = 0, supprime_le = NULL WHERE id = :id")
            ->execute([':id' => $id]);

        enregistrer_action($pdo, 'restauration_client', "Restauration du client « $nom » (ID: $id)");
        $_SESSION['message_succes'] = "Le client « $nom » a été restauré avec succès.";
    } else {
        $_SESSION['message_erreur'] = "Client introuvable.";
    }
}

header("Location: " . BASE_URL . "corbeille.php");
exit;
