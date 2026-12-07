<?php
/**
 * ====================================================================
 * FICHIER : clients/supprimer.php
 * RÔLE : Suppression logique d'un client (supprime = 1).
 * ACCÈS : Réservé exclusivement au gérant (RG8).
 * ====================================================================
 */

require_once __DIR__ . '/../includes/auth.php';
exiger_role('gerant');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: " . BASE_URL . "clients/liste.php");
    exit;
}

$id = (int) ($_POST['id'] ?? 0);

if ($id > 0) {
    $stmt = $pdo->prepare("SELECT id, nom, solde_credit FROM clients WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $id]);
    $client = $stmt->fetch();

    if (!$client) {
        $_SESSION['message_erreur'] = "Client introuvable.";
    } elseif ((int)$client['solde_credit'] > 0) {
        // Sécurité comptable : on empêche de masquer un client tant qu'il doit de l'argent
        $_SESSION['message_erreur'] = "Impossible de supprimer « " . $client['nom'] . " » : ce client a encore une dette de " . formater_fcfa((int)$client['solde_credit']) . ".";
    } else {
        $pdo->prepare("UPDATE clients SET supprime = 1, supprime_le = NOW() WHERE id = :id")
            ->execute([':id' => $id]);

        enregistrer_action($pdo, 'suppression_client', "Mise à la corbeille du client « " . $client['nom'] . " » (ID: $id)");
        $_SESSION['message_succes'] = "Le client « " . $client['nom'] . " » a été déplacé dans la corbeille.";
    }
}

header("Location: " . BASE_URL . "clients/liste.php");
exit;
