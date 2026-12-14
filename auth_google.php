<?php
/**
 * ====================================================================
 * FICHIER : auth_google.php
 * RÔLE : Démarre le flux OAuth 2.0 « Continuer avec Google ».
 * ====================================================================
 * Pourquoi ce fichier vérifie-t-il les clés avant de rediriger ?
 * Si les identifiants OAuth (client_id / client_secret) ne sont pas encore
 * configurés dans config/google.php, rediriger vers Google provoquerait une
 * page d'erreur technique Google. On affiche donc un message clair et propre
 * directement sur la page de connexion.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/fonctions.php';

if (!empty($_SESSION['user_id'])) {
    header("Location: " . BASE_URL . "index.php");
    exit;
}

$google_cfg_path = __DIR__ . '/config/google.php';
if (!file_exists($google_cfg_path)) {
    $_SESSION['message_erreur'] = "Connexion avec Google non configurée : créez le fichier config/google.php à partir de config/google.example.php.";
    header("Location: " . BASE_URL . "login.php");
    exit;
}

$google_cfg    = require $google_cfg_path;
$client_id     = trim((string)($google_cfg['client_id']     ?? $google_cfg['CLIENT_ID']     ?? ''));
$client_secret = trim((string)($google_cfg['client_secret'] ?? $google_cfg['CLIENT_SECRET'] ?? ''));
$redirect_uri  = trim((string)($google_cfg['redirect_uri']  ?? $google_cfg['REDIRECT_URI']  ?? ''));

if ($client_id === '' || $client_secret === '') {
    $_SESSION['message_erreur'] = "La connexion avec Google n'est pas encore configurée. Veuillez renseigner client_id et client_secret dans config/google.php.";
    header("Location: " . BASE_URL . "login.php");
    exit;
}

if (!function_exists('curl_init')) {
    $_SESSION['message_erreur'] = "L'extension PHP cURL est requise pour la connexion avec Google.";
    header("Location: " . BASE_URL . "login.php");
    exit;
}

if ($redirect_uri === '') {
    $redirect_uri = url_absolue_base() . 'auth_google_callback.php';
}

// Jeton anti-CSRF pour sécuriser le retour OAuth
$state = bin2hex(random_bytes(16));
$_SESSION['oauth2_state'] = $state;

$params = [
    'client_id'     => $client_id,
    'redirect_uri'  => $redirect_uri,
    'response_type' => 'code',
    'scope'         => 'openid email profile',
    'state'         => $state,
    'prompt'        => 'select_account',
];

header("Location: https://accounts.google.com/o/oauth2/v2/auth?" . http_build_query($params));
exit;
