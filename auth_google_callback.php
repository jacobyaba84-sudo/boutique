<?php
/**
 * ====================================================================
 * FICHIER : auth_google_callback.php
 * RÔLE : Callback Google OAuth 2.0 (réel ou simulation locale).
 *        Retrouve ou crée l'utilisateur avec google_sub / auth_provider,
 *        enregistre l'événement dans journal_actions et ouvre la session.
 * ====================================================================
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/fonctions.php';

$google_cfg_path = __DIR__ . '/config/google.php';
$google_cfg    = file_exists($google_cfg_path) ? (require $google_cfg_path) : [];
$client_id     = trim($google_cfg['CLIENT_ID'] ?? '');
$client_secret = trim($google_cfg['CLIENT_SECRET'] ?? '');
$redirect_uri  = trim($google_cfg['REDIRECT_URI'] ?? '');
if ($redirect_uri === '') {
    $redirect_uri = url_absolue_base() . 'auth_google_callback.php';
}

// Helper HTTP pour appels OAuth
function appel_http_oauth(string $url, ?array $post_data = null, ?string $bearer = null): ?array {
    if (function_exists('curl_init')) {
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
        $rep = curl_exec($ch);
        curl_close($ch);
        return $rep ? json_decode($rep, true) : null;
    }

    $opts = ['http' => ['timeout' => 15]];
    $headers = [];
    if ($post_data !== null) {
        $opts['http']['method'] = 'POST';
        $opts['http']['content'] = http_build_query($post_data);
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
    }
    if ($bearer !== null) {
        $headers[] = 'Authorization: Bearer ' . $bearer;
    }
    if (!empty($headers)) {
        $opts['http']['header'] = implode("\r\n", $headers);
    }
    $rep = @file_get_contents($url, false, stream_context_create($opts));
    return $rep ? json_decode($rep, true) : null;
}

$google_sub = '';
$email      = '';
$nom_google = '';
$est_simulation = false;

// CAS A : Mode simulation locale (uniquement si clés OAuth vides et localhost)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['mode'] ?? '') === 'local') {
    if ($client_id !== '' || !est_mode_dev_local()) {
        $_SESSION['message_erreur'] = "Mode simulation Google non autorisé.";
        header("Location: " . BASE_URL . "login.php");
        exit;
    }

    $state_post = $_POST['state'] ?? '';
    $state_attendu = $_SESSION['oauth2_local_state'] ?? '';
    unset($_SESSION['oauth2_local_state']);

    if ($state_post === '' || $state_attendu === '' || !hash_equals($state_attendu, $state_post)) {
        $_SESSION['message_erreur'] = "Session de simulation expirée. Veuillez réessayer.";
        header("Location: " . BASE_URL . "login.php");
        exit;
    }

    $email      = trim($_POST['google_email'] ?? '');
    $nom_google = trim($_POST['google_name'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($nom_google) < 2) {
        $_SESSION['message_erreur'] = "Veuillez renseigner un nom et une adresse e-mail Google valides.";
        header("Location: " . BASE_URL . "auth_google.php");
        exit;
    }

    // Identifiant Google simulé déterministe basé sur l'e-mail
    $google_sub = 'local_google_' . substr(hash('sha256', strtolower($email)), 0, 24);
    $est_simulation = true;
}
// CAS B : Callback OAuth 2.0 réel de Google
else {
    if ($client_id === '' || $client_secret === '') {
        $_SESSION['message_erreur'] = "Clés Google OAuth non renseignées dans config/google.php.";
        header("Location: " . BASE_URL . "login.php");
        exit;
    }

    if (!empty($_GET['error'])) {
        $_SESSION['message_erreur'] = "Connexion Google annulée ou refusée.";
        header("Location: " . BASE_URL . "login.php");
        exit;
    }

    $code  = $_GET['code'] ?? '';
    $state = $_GET['state'] ?? '';
    $state_attendu = $_SESSION['oauth2_state'] ?? '';
    unset($_SESSION['oauth2_state']);

    if ($code === '' || $state === '' || $state_attendu === '' || !hash_equals($state_attendu, $state)) {
        $_SESSION['message_erreur'] = "Session OAuth invalide ou expirée. Veuillez réessayer.";
        header("Location: " . BASE_URL . "login.php");
        exit;
    }

    $token_data = appel_http_oauth('https://oauth2.googleapis.com/token', [
        'code'          => $code,
        'client_id'     => $client_id,
        'client_secret' => $client_secret,
        'redirect_uri'  => $redirect_uri,
        'grant_type'    => 'authorization_code',
    ]);

    $access_token = $token_data['access_token'] ?? '';
    if ($access_token === '') {
        $_SESSION['message_erreur'] = "Impossible d'obtenir le jeton d'accès Google.";
        header("Location: " . BASE_URL . "login.php");
        exit;
    }

    $profil_google = appel_http_oauth('https://www.googleapis.com/oauth2/v3/userinfo', null, $access_token);
    $google_sub = trim($profil_google['sub'] ?? '');
    $email      = trim($profil_google['email'] ?? '');
    $nom_google = trim($profil_google['name'] ?? '');

    if ($google_sub === '' || $email === '') {
        $_SESSION['message_erreur'] = "Impossible de récupérer votre identité Google.";
        header("Location: " . BASE_URL . "login.php");
        exit;
    }

    if ($nom_google === '') {
        $nom_google = explode('@', $email)[0];
    }
}

// Recherche du compte en base (par google_sub ou par email)
$sql = "SELECT id, nom, login, email, role, actif, double_auth_active 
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

    $mention = $est_simulation ? ' (simulation locale)' : '';
    enregistrer_action($pdo, 'connexion_google', "Connexion via Google$mention ($email)", (int)$utilisateur['id'], $utilisateur['nom'], $utilisateur['role']);
} else {
    // Création automatique d'un compte vendeur (RG8)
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

    $mention = $est_simulation ? ' (simulation locale)' : '';
    enregistrer_action($pdo, 'inscription_google', "Création automatique de compte vendeur via Google$mention ($email)", $nouvel_id, $nom_google, 'vendeur');
}

session_regenerate_id(true);
$_SESSION['user_id']          = (int) $utilisateur['id'];
$_SESSION['nom']              = $utilisateur['nom'];
$_SESSION['role']             = $utilisateur['role'];
$_SESSION['utilisateur_nom']  = $utilisateur['nom'];
$_SESSION['utilisateur_role'] = $utilisateur['role'];

header("Location: " . BASE_URL . "index.php");
exit;
