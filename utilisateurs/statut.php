<?php
/**
 * ====================================================================
 * FICHIER : utilisateurs/statut.php
 * RÔLE : Action rapide d'activation / désactivation d'un utilisateur.
 * ACCÈS : Réservé exclusivement au gérant (RG8).
 * ====================================================================
 * Pourquoi ce fichier existe-t-il ?
 * RÈGLE 6 : Les suppressions et désactivations doivent impérativement
 * être envoyées en requête POST (jamais en GET via un simple lien).
 * Cela protège l'application contre les failles CSRF et les clics involontaires.
 */

// RÈGLE 7 & RG8 : Contrôle d'accès strict en première ligne
require_once __DIR__ . '/../includes/auth.php';
exiger_role('gerant');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

// RÈGLE 6 : POST uniquement
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: " . BASE_URL . "utilisateurs/liste.php");
    exit;
}

$id = (int) ($_POST['id'] ?? 0);
$nouveau_statut = (int) ($_POST['nouveau_statut'] ?? 0);

// RÈGLE DE SÉCURITÉ MÉTIER : Un gérant ne peut pas se désactiver lui-même
if ($id === (int) $_SESSION['user_id']) {
    $_SESSION['message_erreur'] = "Opération interdite : vous ne pouvez pas désactiver votre propre compte.";
    header("Location: " . BASE_URL . "utilisateurs/liste.php");
    exit;
}

// Validation du statut (0 ou 1)
$statut_final = ($nouveau_statut === 1) ? 1 : 0;

// RÈGLE 2 : Requête préparée pour mettre à jour l'état actif
$sql = "UPDATE utilisateurs SET actif = :actif WHERE id = :id";
$stmt = $pdo->prepare($sql);
$stmt->execute([
    ':actif' => $statut_final,
    ':id'    => $id
]);

// Récupération du login pour l'audit
$stmt_u = $pdo->prepare("SELECT nom, login FROM utilisateurs WHERE id = :id");
$stmt_u->execute([':id' => $id]);
$u_info = $stmt_u->fetch();
$u_nom = $u_info ? $u_info['nom'] . ' (' . $u_info['login'] . ')' : ('ID ' . $id);

$libelle = ($statut_final === 1) ? "réactivé" : "désactivé";
enregistrer_action($pdo, 'statut_utilisateur', "Compte « " . $u_nom . " » " . $libelle);

// RÈGLE 5 : Message flash et redirection
$_SESSION['message_succes'] = "Le compte utilisateur a été $libelle avec succès.";
header("Location: " . BASE_URL . "utilisateurs/liste.php");
exit;
