<?php
/**
 * ====================================================================
 * FICHIER : ventes/supprimer.php
 * RÔLE : Annulation / Suppression logique d'une vente en caisse.
 * ACCÈS : Réservé exclusivement au gérant (RG8).
 * ====================================================================
 * Pourquoi la SUPPRESSION LOGIQUE pour une vente ?
 * Supprimer physiquement un ticket de caisse fausserait la numérotation
 * des tickets et violerait la traçabilité comptable.
 * Le marquage 'supprime = 1' permet de l'exclure du chiffre d'affaires
 * du jour tout en gardant une trace exacte de l'erreur ou de l'annulation.
 */

// RÈGLE 7 & RG8 : Contrôle d'accès strict
require_once __DIR__ . '/../includes/auth.php';
exiger_role('gerant');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

// RÈGLE 6 : POST uniquement
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: " . BASE_URL . "ventes/historique.php");
    exit;
}

$id = (int) ($_POST['id'] ?? 0);

if ($id > 0) {
    $sql_v = "SELECT id, total, date_vente FROM ventes WHERE id = :id";
    $stmt_v = $pdo->prepare($sql_v);
    $stmt_v->execute([':id' => $id]);
    $vente = $stmt_v->fetch();

    if ($vente) {
        $sql = "UPDATE ventes SET supprime = 1, supprime_le = NOW() WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $id]);

        enregistrer_action($pdo, 'suppression_vente', "Annulation / mise à la corbeille de la vente n°#" . $id . " d'un montant de " . formater_fcfa((int)$vente['total']));

        $_SESSION['message_succes'] = "La vente n°#" . $id . " a été déplacée dans la corbeille (exclue du CA).";
    } else {
        $_SESSION['message_erreur'] = "Vente introuvable.";
    }
} else {
    $_SESSION['message_erreur'] = "Identifiant de vente invalide.";
}

header("Location: " . BASE_URL . "ventes/historique.php");
exit;
