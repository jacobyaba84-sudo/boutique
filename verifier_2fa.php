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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code_saisi = trim($_POST['code_2fa'] ?? '');

    if ($code_saisi === '') {
        $erreur = "Veuillez saisir le code à 6 chiffres reçu par e-mail.";
    } else {
        $sql = "SELECT id, nom, login, role, code_2fa, code_2fa_expire 
                FROM utilisateurs 
                WHERE id = :id AND actif = 1 
                LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $user_id]);
        $utilisateur = $stmt->fetch();

        if (
            $utilisateur &&
            !empty($utilisateur['code_2fa']) &&
            !empty($utilisateur['code_2fa_expire']) &&
            strtotime($utilisateur['code_2fa_expire']) > time() &&
            hash_equals((string)$utilisateur['code_2fa'], $code_saisi)
        ) {
            // Code valide : on efface le code 2FA et on finalise la connexion
            $pdo->prepare("UPDATE utilisateurs SET code_2fa = NULL, code_2fa_expire = NULL WHERE id = :id")
                ->execute([':id' => $utilisateur['id']]);

            unset($_SESSION['2fa_user_id']);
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
            enregistrer_action($pdo, '2fa_echec', 'Code 2FA invalide ou expiré saisi', $user_id, $utilisateur['nom'] ?? 'Inconnu', $utilisateur['role'] ?? 'inconnu');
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

            <?php if ($erreur !== ''): ?>
                <div class="alerte"><?= htmlspecialchars($erreur) ?></div>
            <?php endif; ?>

            <form action="<?= BASE_URL ?>verifier_2fa.php" method="POST">
                <div class="groupe-formulaire">
                    <label for="code_2fa">Code de vérification :</label>
                    <input type="text" id="code_2fa" name="code_2fa" required autofocus maxlength="6" pattern="[0-9]{6}"
                           placeholder="Ex: 123456" style="text-align: center; font-size: 1.4rem; letter-spacing: 6px; font-weight: bold;">
                </div>

                <button type="submit" class="btn btn-primaire btn-large">
                    ✅ Valider le code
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
