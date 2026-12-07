<?php
/**
 * ====================================================================
 * FICHIER : verifier_2fa.php
 * RÔLE : Vérification du code de double authentification (2FA à 6 chiffres)
 *        envoyé par e-mail lors de la connexion (si activé sur le compte).
 * ====================================================================
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/fonctions.php';

// Si déjà complètement connecté
if (!empty($_SESSION['user_id'])) {
    header("Location: " . BASE_URL . "index.php");
    exit;
}

// Si aucune étape 2FA n'est en cours
if (empty($_SESSION['2fa_user_id'])) {
    header("Location: " . BASE_URL . "login.php");
    exit;
}

$user_id = (int) $_SESSION['2fa_user_id'];
$erreur = '';
$info = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'verifier';

    // Chargement de l'utilisateur concerné
    $sql = "SELECT id, nom, login, email, role, code_2fa, code_2fa_expire 
            FROM utilisateurs 
            WHERE id = :id AND actif = 1 
            LIMIT 1";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':id' => $user_id]);
    $utilisateur = $stmt->fetch();

    if (!$utilisateur) {
        unset($_SESSION['2fa_user_id']);
        header("Location: " . BASE_URL . "login.php");
        exit;
    }

    if ($action === 'renvoyer') {
        $dernier_envoi = (int) ($_SESSION['2fa_dernier_envoi'] ?? 0);
        if (time() - $dernier_envoi < 30) {
            $restant = 30 - (time() - $dernier_envoi);
            $erreur = "Veuillez patienter $restant seconde(s) avant de demander un nouveau code.";
        } elseif (empty($utilisateur['email'])) {
            $erreur = "Aucune adresse e-mail associée à ce compte.";
        } else {
            $nouveau_code = (string) random_int(100000, 999999);
            $pdo->prepare("UPDATE utilisateurs SET code_2fa = :code, code_2fa_expire = NOW() + INTERVAL 10 MINUTE WHERE id = :id")
                ->execute([':code' => $nouveau_code, ':id' => $utilisateur['id']]);

            $sujet = "Nouveau code de vérification (2FA) - Boutique de Quartier";
            $corps = "<p>Bonjour <strong>" . htmlspecialchars($utilisateur['nom']) . "</strong>,</p>"
                   . "<p>Voici votre nouveau code de vérification à 6 chiffres :</p>"
                   . "<h2 style='letter-spacing: 4px; color: #1e40af;'>$nouveau_code</h2>"
                   . "<p>Ce code est valable pendant 10 minutes.</p>";

            $err_smtp = null;
            if (envoyer_email($utilisateur['email'], $sujet, $corps, $err_smtp)) {
                $_SESSION['2fa_dernier_envoi'] = time();
                unset($_SESSION['2fa_code_dev'], $_SESSION['2fa_smtp_avertissement']);
                $info = "Un nouveau code à 6 chiffres vient d'être envoyé à votre adresse e-mail.";
                enregistrer_action($pdo, '2fa_renvoi_code', 'Nouveau code 2FA envoyé', (int)$utilisateur['id'], $utilisateur['nom'], $utilisateur['role']);
            } elseif (est_mode_dev_local()) {
                $_SESSION['2fa_dernier_envoi'] = time();
                $_SESSION['2fa_code_dev'] = $nouveau_code;
                $_SESSION['2fa_smtp_avertissement'] = $err_smtp;
                $info = "Nouveau code généré en mode développement local.";
                enregistrer_action($pdo, '2fa_code_dev', 'Nouveau code 2FA affiché en mode dev local', (int)$utilisateur['id'], $utilisateur['nom'], $utilisateur['role']);
            } else {
                $erreur = "Impossible de renvoyer le code (" . ($err_smtp ?? "vérifiez config/mail.php") . ").";
                enregistrer_action($pdo, 'echec_envoi_email', "Échec renvoi code 2FA : " . ($err_smtp ?? 'Inconnu'), (int)$utilisateur['id'], $utilisateur['nom'], $utilisateur['role']);
            }
        }
    } else {
        $code_saisi = trim($_POST['code_2fa'] ?? '');

        if ($code_saisi === '') {
            $erreur = "Veuillez saisir le code à 6 chiffres reçu par e-mail.";
        } elseif (
            !empty($utilisateur['code_2fa']) &&
            !empty($utilisateur['code_2fa_expire']) &&
            strtotime($utilisateur['code_2fa_expire']) > time() &&
            hash_equals((string)$utilisateur['code_2fa'], $code_saisi)
        ) {
            // Code valide : on efface le code 2FA et on finalise la connexion
            $pdo->prepare("UPDATE utilisateurs SET code_2fa = NULL, code_2fa_expire = NULL WHERE id = :id")
                ->execute([':id' => $utilisateur['id']]);

            unset($_SESSION['2fa_user_id'], $_SESSION['2fa_dernier_envoi'], $_SESSION['2fa_code_dev'], $_SESSION['2fa_smtp_avertissement']);
            session_regenerate_id(true);

            $_SESSION['user_id']          = (int) $utilisateur['id'];
            $_SESSION['nom']              = $utilisateur['nom'];
            $_SESSION['role']             = $utilisateur['role'];
            $_SESSION['utilisateur_nom']  = $utilisateur['nom'];
            $_SESSION['utilisateur_role'] = $utilisateur['role'];

            enregistrer_action($pdo, 'connexion_2fa', 'Connexion validée avec 2FA par e-mail', (int)$utilisateur['id'], $utilisateur['nom'], $utilisateur['role']);

            header("Location: " . BASE_URL . "index.php");
            exit;
        } else {
            $erreur = "Code de vérification invalide ou expiré.";
            enregistrer_action($pdo, '2fa_echec', 'Code 2FA invalide ou expiré saisi', $user_id, $utilisateur['nom'], $utilisateur['role']);
        }
    }
}

$titre_page = "Vérification en 2 étapes - Boutique";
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
            max-width: 420px;
        }
    </style>
</head>
<body>
    <div class="conteneur page-auth">
        <div class="carte carte-auth">
            <h2 class="carte-titre text-centre">🛡️ Vérification en 2 étapes (2FA)</h2>
            <p class="text-centre" style="margin-bottom: 20px; color: var(--couleur-texte-secondaire); font-size: 0.95rem;">
                Un code à 6 chiffres vient d'être envoyé à votre adresse e-mail (valable 10 minutes).
            </p>

            <?php if ($info !== ''): ?>
                <div class="succes"><?= htmlspecialchars($info) ?></div>
            <?php endif; ?>

            <?php if ($erreur !== ''): ?>
                <div class="alerte"><?= htmlspecialchars($erreur) ?></div>
            <?php endif; ?>

            <?php if (!empty($_SESSION['2fa_code_dev']) && est_mode_dev_local()): ?>
                <div style="background: #eff6ff; border: 1px solid #93c5fd; border-radius: var(--rayon); padding: 12px; margin-bottom: 16px; font-size: 0.88rem;">
                    <strong>🧪 Mode développement local :</strong>
                    <?php if (!empty($_SESSION['2fa_smtp_avertissement'])): ?>
                        <div style="color: #92400e; margin-top: 4px;"><?= htmlspecialchars($_SESSION['2fa_smtp_avertissement']) ?></div>
                    <?php endif; ?>
                    <div style="margin-top: 6px;">Code 2FA de test : <strong style="font-size: 1.15rem; letter-spacing: 3px; color: #1e40af;"><?= htmlspecialchars($_SESSION['2fa_code_dev']) ?></strong></div>
                </div>
            <?php endif; ?>

            <form action="<?= BASE_URL ?>verifier_2fa.php" method="POST">
                <input type="hidden" name="action" value="verifier">
                <div class="groupe-formulaire">
                    <label for="code_2fa">Code de vérification :</label>
                    <input type="text" id="code_2fa" name="code_2fa" required autofocus maxlength="6" pattern="[0-9]{6}"
                           placeholder="Ex: 123456" style="text-align: center; font-size: 1.4rem; letter-spacing: 6px; font-weight: bold;">
                </div>

                <button type="submit" class="btn btn-primaire btn-large">
                    ✅ Valider le code
                </button>
            </form>

            <form action="<?= BASE_URL ?>verifier_2fa.php" method="POST" style="margin-top: 12px;">
                <input type="hidden" name="action" value="renvoyer">
                <button type="submit" class="btn btn-secondaire btn-large" style="font-size: 0.9rem;">
                    🔄 Renvoyer un nouveau code
                </button>
            </form>

            <div style="text-align: center; margin-top: 22px; padding-top: 16px; border-top: 1px solid var(--bordure); font-size: 0.9rem;">
                <a href="<?= BASE_URL ?>logout.php" style="color: var(--couleur-texte-secondaire); text-decoration: none;">
                    Annuler et revenir à la connexion
                </a>
            </div>
        </div>
    </div>
</body>
</html>
