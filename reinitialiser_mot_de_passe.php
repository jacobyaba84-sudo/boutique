<?php
/**
 * ====================================================================
 * FICHIER : reinitialiser_mot_de_passe.php
 * RÔLE : Validation du jeton et définition d'un nouveau mot de passe.
 * ====================================================================
 * Pourquoi invalide-t-on immédiatement le jeton après utilisation ?
 * Un lien de réinitialisation est à usage unique. Une fois le mot de passe
 * changé, on met `token_reset = NULL` et `token_reset_expire = NULL` pour
 * empêcher toute réutilisation du lien si quelqu'un y accède plus tard.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/fonctions.php';

$token = trim($_GET['token'] ?? $_POST['token'] ?? '');
$erreurs = [];
$utilisateur = null;
$token_valide = false;

if ($token !== '') {
    // Vérification du jeton et de sa date d'expiration (non expiré et compte actif)
    $sql = "SELECT id, nom, login, role 
            FROM utilisateurs 
            WHERE token_reset = :token 
              AND token_reset_expire > NOW() 
              AND actif = 1 
            LIMIT 1";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':token' => $token]);
    $utilisateur = $stmt->fetch();

    if ($utilisateur) {
        $token_valide = true;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $token_valide) {
    $nouveau_mdp = $_POST['mot_de_passe'] ?? '';
    $confirm_mdp = $_POST['mot_de_passe_confirm'] ?? '';

    if (strlen($nouveau_mdp) < 8) {
        $erreurs[] = "Le nouveau mot de passe doit comporter au moins 8 caractères.";
    }

    if ($nouveau_mdp !== $confirm_mdp) {
        $erreurs[] = "La confirmation ne correspond pas au mot de passe saisi.";
    }

    if (empty($erreurs)) {
        $hash = password_hash($nouveau_mdp, PASSWORD_DEFAULT);

        // Mise à jour du mot de passe, suppression du jeton et levée d'un éventuel blocage
        $sql_up = "UPDATE utilisateurs 
                   SET mot_de_passe = :mdp,
                       token_reset = NULL,
                       token_reset_expire = NULL,
                       tentatives_echouees = 0,
                       bloque_jusqu_a = NULL
                   WHERE id = :id";
        $pdo->prepare($sql_up)->execute([
            ':mdp' => $hash,
            ':id'  => $utilisateur['id']
        ]);

        enregistrer_action(
            $pdo,
            'reinitialisation_mdp',
            "Mot de passe réinitialisé avec succès via lien e-mail pour « " . $utilisateur['login'] . " »",
            (int)$utilisateur['id'],
            $utilisateur['nom'],
            $utilisateur['role']
        );

        $_SESSION['message_succes'] = "Votre mot de passe a été modifié avec succès. Vous pouvez vous connecter.";
        header("Location: " . BASE_URL . "login.php");
        exit;
    }
}

$titre_page = "Réinitialiser le mot de passe - Boutique";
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
            <h2 class="carte-titre text-centre">🔒 Nouveau mot de passe</h2>

            <?php if (!$token_valide): ?>
                <div class="alerte">
                    Ce lien de réinitialisation est invalide ou a expiré (validité : 30 minutes).
                </div>
                <div class="text-centre" style="margin-top: 16px;">
                    <a href="<?= BASE_URL ?>mot_de_passe_oublie.php" class="btn btn-primaire btn-large">
                        Demander un nouveau lien
                    </a>
                </div>
            <?php else: ?>
                <p class="text-centre" style="margin-bottom: 20px; color: var(--couleur-texte-secondaire);">
                    Compte : <strong><?= htmlspecialchars($utilisateur['login']) ?></strong>
                </p>

                <?php if (!empty($erreurs)): ?>
                    <div class="alerte">
                        <ul style="margin-left: 18px;">
                            <?php foreach ($erreurs as $err): ?>
                                <li><?= htmlspecialchars($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form action="<?= BASE_URL ?>reinitialiser_mot_de_passe.php" method="POST">
                    <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">

                    <div class="groupe-formulaire">
                        <label for="mot_de_passe">Nouveau mot de passe : *</label>
                        <input type="password" id="mot_de_passe" name="mot_de_passe" required autofocus
                               placeholder="Au moins 8 caractères">
                    </div>

                    <div class="groupe-formulaire">
                        <label for="mot_de_passe_confirm">Confirmer le nouveau mot de passe : *</label>
                        <input type="password" id="mot_de_passe_confirm" name="mot_de_passe_confirm" required
                               placeholder="Retapez le mot de passe">
                    </div>

                    <button type="submit" class="btn btn-succes btn-large">
                        💾 Enregistrer le mot de passe
                    </button>
                </form>
            <?php endif; ?>

            <div style="text-align: center; margin-top: 22px; padding-top: 16px; border-top: 1px solid var(--bordure); font-size: 0.95rem;">
                <a href="<?= BASE_URL ?>login.php" style="color: var(--couleur-primaire); text-decoration: none;">
                    ⬅️ Retour à la connexion
                </a>
            </div>
        </div>
    </div>
</body>
</html>
