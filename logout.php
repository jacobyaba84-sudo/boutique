<?php
/**
 * ====================================================================
 * FICHIER : logout.php
 * RÔLE : Déconnexion sécurisée de l'utilisateur et destruction de la session.
 * ====================================================================
 * Pourquoi ce fichier existe-t-il ?
 * Quand un vendeur ou un gérant a terminé son travail, il doit pouvoir
 * fermer sa session pour que personne d'autre n'utilise la machine avec
 * ses droits d'accès.
 */

// 1. Démarrage de la session pour pouvoir la manipuler
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 2. Chargement de la configuration pour la constante BASE_URL et des fonctions
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/fonctions.php';

// Enregistrement de la déconnexion dans le journal d'actions
if (!empty($_SESSION['user_id'])) {
    enregistrer_action($pdo, 'deconnexion', 'Déconnexion manuelle de la session');
}

// 3. Vidage du tableau $_SESSION
$_SESSION = [];

// 4. Suppression du cookie de session côté navigateur (s'il existe)
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// 5. Destruction totale de la session côté serveur
session_destroy();

// 6. RÈGLE 5 : Redirection vers la page de connexion
header("Location: " . BASE_URL . "login.php");
exit;
