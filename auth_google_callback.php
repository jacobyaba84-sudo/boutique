<?php
/**
 * ====================================================================
 * FICHIER : auth_google_callback.php
 * RÔLE : Callback OAuth 2.0 Google natif PHP + cURL.
 *        Échange le code d'autorisation contre un jeton d'accès,
 *        récupère l'identité Google, connecte ou crée le compte utilisateur
 *        (google_sub / auth_provider) et journalise dans journal_actions.
 * ====================================================================
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/fonctions.php';

$google_cfg_path = __DIR__ . '/config/google.php';
if (!file_exists($google_cfg_path)) {
    $_SESSION['message_erreur'] = "Configuration Google manquante (config/google.php).";
    header("Location: " . BASE_URL . "login.php");
    exit;
}

$google_cfg    = require $google_cfg_path;
$client_id     = trim((string)($google_cfg['client_id']     ?? $google_cfg['CLIENT_ID']     ?? ''));
$client_secret = trim((string)($google_cfg['client_secret'] ?? $google_cfg['CLIENT_SECRET'] ?? ''));
$redirect_uri  = trim((string)($google_cfg['redirect_uri']  ?? $google_cfg['REDIRECT_URI']  ?? ''));

if ($redirect_uri === '') {
    $redirect_uri = url_absolue_base() . 'auth_google_callback.php';
}

if ($client_id === '' || $client_secret === '') {
    $_SESSION['message_erreur'] = "La connexion avec Google n'est pas encore configurée dans config/google.php.";
    header("Location: " . BASE_URL . "login.php");
    exit;
}

if (!empty($_GET['error'])) {
    $_SESSION['message_erreur'] = "Connexion Google annulée ou refusée.";
    header("Location: " . BASE_URL . "login.php");
    exit;
}

// Vérification anti-CSRF du paramètre state
$code          = $_GET['code'] ?? '';
$state         = $_GET['state'] ?? '';
$state_attendu = $_SESSION['oauth2_state'] ?? '';
unset($_SESSION['oauth2_state']);

if ($code === '' || $state === '' || $state_attendu === '' || !hash_equals($state_attendu, $state)) {
    $_SESSION['message_erreur'] = "Session OAuth Google invalide ou expirée. Veuillez réessayer.";
    header("Location: " . BASE_URL . "login.php");
    exit;
}

/**
 * Exécute une requête HTTP via cURL natif PHP.
 */
function curl_oauth_json(string $url, ?array $post_data = null, ?string $bearer = null): ?array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    $headers = [];

    if ($post_data !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post_data));
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
    }
    if ($bearer !== null) {
        $headers[] = 'Authorization: Bearer ' . $bearer;
    }
    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }

    $reponse = curl_exec($ch);
    curl_close($ch);

    return $reponse ? json_decode($reponse, true) : null;
}

// 1. Échange du code contre un access_token
$token_data = curl_oauth_json('https://oauth2.googleapis.com/token', [
    'code'          => $code,
    'client_id'     => $client_id,
    'client_secret' => $client_secret,
    'redirect_uri'  => $redirect_uri,
    'grant_type'    => 'authorization_code',
]);

$access_token = $token_data['access_token'] ?? '';
if ($access_token === '') {
    $_SESSION['message_erreur'] = "Impossible d'obtenir le jeton d'accès auprès de Google.";
    header("Location: " . BASE_URL . "login.php");
    exit;
}

// 2. Récupération du profil utilisateur Google
$profil_google = curl_oauth_json('https://www.googleapis.com/oauth2/v3/userinfo', null, $access_token);
$google_sub = trim($profil_google['sub'] ?? '');
$email      = trim($profil_google['email'] ?? '');
$nom_google = trim($profil_google['name'] ?? '');

if ($google_sub === '' || $email === '') {
    $_SESSION['message_erreur'] = "Impossible de récupérer votre identité depuis Google.";
    header("Location: " . BASE_URL . "login.php");
    exit;
}

if ($nom_google === '') {
    $nom_google = explode('@', $email)[0];
}

// 3. Recherche ou création du compte utilisateur en base
$sql = "SELECT id, nom, login, email, role, actif 
        FROM utilisateurs 
        WHERE google_sub = :sub OR email = :email 
        LIMIT 1";
$stmt = $pdo->prepare($sql);
$stmt->execute([
    ':sub'   => $google_sub,
    ':email' => $email
]);
$utilisateur = $stmt->fetch();

if ($utilisateur) {
    if ((int)$utilisateur['actif'] !== 1) {
        $_SESSION['message_erreur'] = "Ce compte est désactivé. Contactez le gérant.";
        header("Location: " . BASE_URL . "login.php");
        exit;
    }

    $pdo->prepare("UPDATE utilisateurs SET google_sub = :sub, auth_provider = 'google', tentatives_echouees = 0, bloque_jusqu_a = NULL WHERE id = :id")
        ->execute([':sub' => $google_sub, ':id' => $utilisateur['id']]);

    enregistrer_action($pdo, 'connexion_google', "Connexion via Google OAuth ($email)", (int)$utilisateur['id'], $utilisateur['nom'], $utilisateur['role']);
} else {
    // Création d'un nouveau compte vendeur (RG8)
    $base_login = preg_replace('/[^a-zA-Z0-9_]/', '', explode('@', $email)[0]);
    if (strlen($base_login) < 3) {
        $base_login = 'user';
    }
    $login_unique = substr($base_login, 0, 40);
    $suffixe = 1;
    while (true) {
        $chk = $pdo->prepare("SELECT id FROM utilisateurs WHERE login = :login LIMIT 1");
        $chk->execute([':login' => $login_unique]);
        if (!$chk->fetch()) {
            break;
        }
        $login_unique = substr($base_login, 0, 35) . '_' . $suffixe;
        $suffixe++;
    }

    $mdp_aleatoire = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
    $sql_ins = "INSERT INTO utilisateurs (nom, login, email, mot_de_passe, role, actif, auth_provider, google_sub)
                VALUES (:nom, :login, :email, :mdp, 'vendeur', 1, 'google', :sub)";
    $pdo->prepare($sql_ins)->execute([
        ':nom'   => $nom_google,
        ':login' => $login_unique,
        ':email' => $email,
        ':mdp'   => $mdp_aleatoire,
        ':sub'   => $google_sub
    ]);

    $nouvel_id = (int)$pdo->lastInsertId();
    $utilisateur = [
        'id'   => $nouvel_id,
        'nom'  => $nom_google,
        'role' => 'vendeur',
    ];

    enregistrer_action($pdo, 'inscription_google', "Création automatique de compte vendeur via Google OAuth ($email)", $nouvel_id, $nom_google, 'vendeur');
}

// 4. Ouverture sécurisée de la session
session_regenerate_id(true);
$_SESSION['user_id']          = (int) $utilisateur['id'];
$_SESSION['nom']              = $utilisateur['nom'];
$_SESSION['role']             = $utilisateur['role'];
$_SESSION['utilisateur_nom']  = $utilisateur['nom'];
$_SESSION['utilisateur_role'] = $utilisateur['role'];

header("Location: " . BASE_URL . "index.php");
exit;
