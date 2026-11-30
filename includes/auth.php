<?php
/**
 * ====================================================================
 * FICHIER : includes/auth.php
 * RÔLE : Protection et contrôle d'accès aux pages privées de l'application.
 * ====================================================================
 * Pourquoi ce fichier existe-t-il ?
 * RÈGLE 7 : Ce fichier est inclus en toute première ligne de chaque page
 * protégée. Il vérifie immédiatement si le visiteur possède une session
 * active (utilisateur connecté).
 * Si ce n'est pas le cas, il le redirige immédiatement vers login.php
 * et stoppe le script avec exit pour empêcher l'exécution de code sensible.
 */

// Démarre la session PHP si elle n'a pas déjà été démarrée
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// On charge la configuration pour avoir accès à la constante BASE_URL
if (!defined('BASE_URL')) {
    require_once __DIR__ . '/../config/db.php';
}

// VÉRIFICATION DE CONNEXION :
// Si 'user_id' n'existe pas en session, l'utilisateur n'est pas authentifié
if (empty($_SESSION['user_id'])) {
    // Redirection vers la page de connexion
    header("Location: " . BASE_URL . "login.php");
    // RÈGLE : exit est indispensable après un header Location,
    // sinon le reste du fichier PHP continuerait de s'exécuter côté serveur !
    exit;
}

/**
 * Vérifie que l'utilisateur connecté possède le rôle requis pour la page.
 * 
 * RÈGLE DE GESTION RG8 :
 * Certaines fonctionnalités (modifier les prix, désactiver des produits,
 * gérer les utilisateurs) sont strictement réservées au "gerant".
 * 
 * @param string $role_requis Le rôle obligatoire (ex: 'gerant')
 */
function exiger_role(string $role_requis): void {
    $role_actuel = $_SESSION['role'] ?? '';
    
    if ($role_actuel !== $role_requis) {
        // Envoi du code HTTP 403 Forbidden (accès interdit)
        http_response_code(403);
        // Message d'erreur clair et sécurisé
        die("Accès refusé. Vous n'avez pas les autorisations nécessaires pour accéder à cette page.");
    }
}
