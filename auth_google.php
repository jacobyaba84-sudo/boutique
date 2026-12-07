<?php
/**
 * ====================================================================
 * FICHIER : auth_google.php
 * RÔLE : Point d'entrée pour « Continuer avec Google ».
 *        - Si config/google.php contient des clés OAuth réelles : redirige vers Google.
 *        - Sinon (en local / démo) : propose une sélection de compte Google simulée
 *          afin que le bouton reste fonctionnel et testable sans bloquer le parcours.
 * ====================================================================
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
$google_cfg    = file_exists($google_cfg_path) ? (require $google_cfg_path) : [];
$client_id     = trim($google_cfg['CLIENT_ID'] ?? '');
$client_secret = trim($google_cfg['CLIENT_SECRET'] ?? '');
$redirect_uri  = trim($google_cfg['REDIRECT_URI'] ?? '');

if ($redirect_uri === '') {
    $redirect_uri = url_absolue_base() . 'auth_google_callback.php';
}

// 1. Si les identifiants Google OAuth réels sont renseignés : flux OAuth 2.0 officiel
if ($client_id !== '' && $client_secret !== '') {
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
}

// 2. Sinon : si on n'est pas en local, refuser proprement avec message clair
if (!est_mode_dev_local()) {
    $_SESSION['message_erreur'] = "Connexion Google OAuth non configurée : veuillez renseigner CLIENT_ID et CLIENT_SECRET dans config/google.php.";
    header("Location: " . BASE_URL . "login.php");
    exit;
}

// 3. Mode développement local : sélecteur de compte Google simulé
$state_local = bin2hex(random_bytes(16));
$_SESSION['oauth2_local_state'] = $state_local;

$comptes_existants = $pdo->query("SELECT id, nom, login, email, role FROM utilisateurs WHERE actif = 1 AND email IS NOT NULL AND email != '' ORDER BY nom ASC")->fetchAll();

$titre_page = "Continuer avec Google (Mode local) - Boutique";
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($titre_page) ?></title>
    <?php $css_version = @filemtime(__DIR__ . '/assets/css/style.css') ?: time(); ?>
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css?v=<?= $css_version ?>">
    <style>
        .page-auth {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 85vh;
            padding: 20px 10px;
        }
        .carte-auth {
            width: 100%;
            max-width: 480px;
        }
        .carte-compte-google {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 14px;
            border: 1px solid var(--bordure);
            border-radius: var(--rayon);
            background: #f8fafc;
            margin-bottom: 10px;
        }
    </style>
</head>
<body>
    <div class="conteneur page-auth">
        <div class="carte carte-auth">
            <h2 class="carte-titre text-centre">🔵 Connexion avec Google</h2>

            <div style="background: #eff6ff; border: 1px solid #93c5fd; border-radius: var(--rayon); padding: 12px; margin-bottom: 18px; font-size: 0.88rem; color: #1e3a8a;">
                <strong>ℹ️ Mode simulation local :</strong> Les clés OAuth réelles (<code>CLIENT_ID</code> / <code>CLIENT_SECRET</code>) ne sont pas encore renseignées dans <code>config/google.php</code>. Vous pouvez simuler une connexion Google ci-dessous pour tester le flux complet.
            </div>

            <?php if (!empty($comptes_existants)): ?>
                <h3 style="font-size: 0.95rem; margin-bottom: 10px;">Choisir un compte existant avec e-mail :</h3>
                <?php foreach ($comptes_existants as $c): ?>
                    <form action="<?= BASE_URL ?>auth_google_callback.php" method="POST" class="carte-compte-google">
                        <input type="hidden" name="mode" value="local">
                        <input type="hidden" name="state" value="<?= htmlspecialchars($state_local) ?>">
                        <input type="hidden" name="google_email" value="<?= htmlspecialchars($c['email']) ?>">
                        <input type="hidden" name="google_name" value="<?= htmlspecialchars($c['nom']) ?>">
                        <div>
                            <strong><?= htmlspecialchars($c['nom']) ?></strong>
                            <br>
                            <small style="color: var(--couleur-texte-secondaire);"><?= htmlspecialchars($c['email']) ?> (<?= htmlspecialchars($c['role']) ?>)</small>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primaire">Choisir</button>
                    </form>
                <?php endforeach; ?>
                <hr style="border: 0; border-top: 1px solid var(--bordure); margin: 18px 0;">
            <?php endif; ?>

            <h3 style="font-size: 0.95rem; margin-bottom: 10px;">Ou simuler un autre compte Google :</h3>
            <form action="<?= BASE_URL ?>auth_google_callback.php" method="POST">
                <input type="hidden" name="mode" value="local">
                <input type="hidden" name="state" value="<?= htmlspecialchars($state_local) ?>">

                <div class="groupe-formulaire">
                    <label for="google_name">Nom du compte Google : *</label>
                    <input type="text" id="google_name" name="google_name" required placeholder="Ex: Koné Mariam">
                </div>

                <div class="groupe-formulaire">
                    <label for="google_email">Adresse Gmail : *</label>
                    <input type="text" id="google_email" name="google_email" required placeholder="Ex: mariam.kone@gmail.com">
                    <small style="color: var(--couleur-texte-secondaire);">
                        Si cet e-mail n'existe pas encore, un compte vendeur sera créé automatiquement.
                    </small>
                </div>

                <button type="submit" class="btn btn-primaire btn-large">
                    🔵 Continuer avec ce compte Google
                </button>
            </form>

            <div style="text-align: center; margin-top: 20px; padding-top: 14px; border-top: 1px solid var(--bordure);">
                <a href="<?= BASE_URL ?>login.php" style="color: var(--couleur-texte-secondaire); text-decoration: none;">
                    ⬅️ Retour à la connexion
                </a>
            </div>
        </div>
    </div>
</body>
</html>
