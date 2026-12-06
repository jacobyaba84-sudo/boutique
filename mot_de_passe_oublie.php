<?php
/**
 * ====================================================================
 * FICHIER : mot_de_passe_oublie.php
 * RÔLE : Demande de réinitialisation de mot de passe par e-mail.
 * ====================================================================
 * Pourquoi génère-t-on un jeton avec random_bytes(32) ?
 * random_bytes(32) génère 256 bits d'aléa cryptographique imprévisible.
 * Converti en hexadécimal (64 caractères via bin2hex), ce jeton est
 * impossible à deviner par un attaquant. Il est stocké en base avec
 * une expiration stricte de 30 minutes.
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

$message_info = '';
$erreur = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $saisie = trim($_POST['identifiant_ou_email'] ?? '');

    if ($saisie === '') {
        $erreur = "Veuillez saisir votre adresse e-mail ou votre identifiant.";
    } else {
        // Recherche du compte actif correspondant par email ou login
        $sql = "SELECT id, nom, login, email 
                FROM utilisateurs 
                WHERE (email = :email_val OR login = :login_val) AND actif = 1 
                LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':email_val' => $saisie,
            ':login_val' => $saisie
        ]);
        $utilisateur = $stmt->fetch();

        if ($utilisateur && !empty($utilisateur['email'])) {
            // Génération d'un jeton cryptographique sécurisé (64 caractères hexa)
            $token = bin2hex(random_bytes(32));

            // Enregistrement du jeton avec expiration dans 30 minutes
            $sql_up = "UPDATE utilisateurs 
                       SET token_reset = :token, token_reset_expire = NOW() + INTERVAL 30 MINUTE 
                       WHERE id = :id";
            $pdo->prepare($sql_up)->execute([
                ':token' => $token,
                ':id'    => $utilisateur['id']
            ]);

            $lien_reset = url_absolue_base() . "reinitialiser_mot_de_passe.php?token=" . urlencode($token);
            $sujet = "Réinitialisation de votre mot de passe - Boutique de Quartier";
            $corps = "<p>Bonjour <strong>" . htmlspecialchars($utilisateur['nom']) . "</strong>,</p>"
                   . "<p>Vous avez demandé la réinitialisation de votre mot de passe pour le compte <code>" . htmlspecialchars($utilisateur['login']) . "</code>.</p>"
                   . "<p>Cliquez sur le lien ci-dessous pour choisir un nouveau mot de passe (valable <strong>30 minutes</strong>) :</p>"
                   . "<p><a href='" . htmlspecialchars($lien_reset) . "' style='display:inline-block;padding:10px 18px;background:#1e40af;color:#fff;text-decoration:none;border-radius:6px;'>Réinitialiser mon mot de passe</a></p>"
                   . "<p>Ou copiez ce lien dans votre navigateur :<br><small>" . htmlspecialchars($lien_reset) . "</small></p>"
                   . "<p>Si vous n'êtes pas à l'origine de cette demande, ignorez simplement cet e-mail.</p>";

            $envoi_ok = envoyer_email($utilisateur['email'], $sujet, $corps);

            enregistrer_action(
                $pdo,
                'demande_reset_mdp',
                $envoi_ok
                    ? "Lien de réinitialisation envoyé à " . $utilisateur['email']
                    : "Jeton généré mais échec d'envoi SMTP (vérifier config/mail.php) pour " . $utilisateur['login'],
                (int)$utilisateur['id'],
                $utilisateur['nom'],
                'utilisateur'
            );
        }

        // RÈGLE DE SÉCURITÉ : Toujours afficher un message générique pour éviter
        // qu'un attaquant ne découvre quelles adresses e-mail existent en base.
        $message_info = "Si un compte actif avec une adresse e-mail valide correspond à votre saisie, un lien de réinitialisation vient d'être envoyé (valable 30 minutes).";
    }
}

$titre_page = "Mot de passe oublié - Boutique";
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
            max-width: 440px;
        }
    </style>
</head>
<body>
    <div class="conteneur page-auth">
        <div class="carte carte-auth">
            <h2 class="carte-titre text-centre">🔑 Mot de passe oublié</h2>
            <p class="text-centre" style="margin-bottom: 20px; color: var(--couleur-texte-secondaire); font-size: 0.95rem;">
                Saisissez votre adresse e-mail ou votre identifiant pour recevoir un lien de réinitialisation.
            </p>

            <?php if ($erreur !== ''): ?>
                <div class="alerte"><?= htmlspecialchars($erreur) ?></div>
            <?php endif; ?>

            <?php if ($message_info !== ''): ?>
                <div class="succes"><?= htmlspecialchars($message_info) ?></div>
            <?php endif; ?>

            <form action="<?= BASE_URL ?>mot_de_passe_oublie.php" method="POST">
                <div class="groupe-formulaire">
                    <label for="identifiant_ou_email">Adresse e-mail ou identifiant :</label>
                    <input type="text" id="identifiant_ou_email" name="identifiant_ou_email" required autofocus
                           value="<?= htmlspecialchars($_POST['identifiant_ou_email'] ?? '') ?>"
                           placeholder="Ex: vendeur@gmail.com">
                </div>

                <button type="submit" class="btn btn-primaire btn-large">
                    📧 Envoyer le lien de réinitialisation
                </button>
            </form>

            <div style="text-align: center; margin-top: 22px; padding-top: 16px; border-top: 1px solid var(--bordure); font-size: 0.95rem;">
                <a href="<?= BASE_URL ?>login.php" style="color: var(--couleur-primaire); font-weight: bold; text-decoration: none;">
                    ⬅️ Retour à la connexion
                </a>
            </div>
        </div>
    </div>
</body>
</html>
