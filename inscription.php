<?php
/**
 * ====================================================================
 * FICHIER : inscription.php
 * RÔLE : Formulaire d'inscription publique pour les nouveaux vendeurs.
 * ====================================================================
 * Pourquoi ce fichier attribue-t-il le rôle 'vendeur' par défaut ?
 * RÈGLE DE SÉCURITÉ RG8 :
 * On ne permet JAMAIS à une personne s'inscrivant publiquement de s'auto-attribuer
 * le rôle de 'gérant'. Toute inscription reçoit le rôle de 'vendeur'.
 * Si cette personne doit devenir administratrice, seul un gérant déjà authentifié
 * pourra modifier son rôle depuis la gestion des utilisateurs.
 */

// 1. Démarrage de la session et inclusion des fichiers nécessaires
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/fonctions.php';

// Si l'utilisateur est déjà connecté, inutile d'afficher le formulaire d'inscription
if (!empty($_SESSION['user_id'])) {
    header("Location: " . BASE_URL . "index.php");
    exit;
}

$erreurs = [];
$nom = '';
$login = '';
$email = '';

// 2. Traitement du formulaire en POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom                  = trim($_POST['nom'] ?? '');
    $login                = trim($_POST['login'] ?? '');
    $email                = trim($_POST['email'] ?? '');
    $mot_de_passe         = $_POST['mot_de_passe'] ?? '';
    $mot_de_passe_confirm = $_POST['mot_de_passe_confirm'] ?? '';

    // Validation du nom (au moins 3 caractères)
    if (mb_strlen($nom) < 3) {
        $erreurs[] = "Le nom complet doit comporter au moins 3 caractères.";
    }

    // Validation du login (au moins 3 caractères)
    if (mb_strlen($login) < 3) {
        $erreurs[] = "L'identifiant de connexion doit comporter au moins 3 caractères.";
    } else {
        // Vérification de l'unicité du login en base
        $sql_check = "SELECT id FROM utilisateurs WHERE login = :login LIMIT 1";
        $stmt_check = $pdo->prepare($sql_check);
        $stmt_check->execute([':login' => $login]);
        if ($stmt_check->fetch()) {
            $erreurs[] = "L'identifiant « " . htmlspecialchars($login) . " » est déjà utilisé par un autre compte.";
        }
    }

    // Validation de l'e-mail (facultatif, mais doit être valide et unique s'il est saisi)
    if ($email !== '') {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erreurs[] = "L'adresse e-mail saisie n'est pas valide.";
        } else {
            $stmt_email = $pdo->prepare("SELECT id FROM utilisateurs WHERE email = :email LIMIT 1");
            $stmt_email->execute([':email' => $email]);
            if ($stmt_email->fetch()) {
                $erreurs[] = "Cette adresse e-mail est déjà associée à un autre compte.";
            }
        }
    }

    // Validation du mot de passe (au moins 8 caractères)
    if (strlen($mot_de_passe) < 8) {
        $erreurs[] = "Le mot de passe doit comporter au moins 8 caractères.";
    }

    // Vérification de la correspondance des deux mots de passe
    if ($mot_de_passe !== $mot_de_passe_confirm) {
        $erreurs[] = "La confirmation du mot de passe ne correspond pas au mot de passe saisi.";
    }

    // Si aucune erreur, enregistrement de l'utilisateur
    if (empty($erreurs)) {
        // Hachage sécurisé du mot de passe
        $hash = password_hash($mot_de_passe, PASSWORD_DEFAULT);
        $role_defaut = 'vendeur'; // Rôle sécurisé attribué par défaut

        try {
            $sql_ins = "INSERT INTO utilisateurs (nom, login, email, mot_de_passe, role, actif) 
                        VALUES (:nom, :login, :email, :mot_de_passe, :role, 1)";
            $stmt_ins = $pdo->prepare($sql_ins);
            $stmt_ins->execute([
                ':nom'          => $nom,
                ':login'        => $login,
                ':email'        => ($email !== '' ? $email : null),
                ':mot_de_passe' => $hash,
                ':role'         => $role_defaut
            ]);

            $nouvel_id = (int)$pdo->lastInsertId();

            // Enregistrement de l'inscription dans le journal d'actions
            enregistrer_action(
                $pdo, 
                'inscription', 
                "Nouvelle inscription publique : « " . $nom . " » (Login: " . $login . ", Rôle: " . $role_defaut . ")",
                $nouvel_id,
                $nom,
                $role_defaut
            );

            // Message flash et redirection vers la connexion
            $_SESSION['message_succes'] = "Compte créé avec succès ! Vous pouvez maintenant vous connecter.";
            header("Location: " . BASE_URL . "login.php");
            exit;

        } catch (PDOException $e) {
            error_log("Erreur inscription : " . $e->getMessage());
            $erreurs[] = "Une erreur est survenue lors de la création de votre compte.";
        }
    }
}

$titre_page = "Créer un compte - Boutique de Quartier";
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
        .page-inscription {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 85vh;
            padding: 20px 10px;
        }
        .carte-inscription {
            width: 100%;
            max-width: 460px;
        }
    </style>
</head>
<body>
    <div class="conteneur page-inscription">
        <div class="carte carte-inscription">
            <h2 class="carte-titre text-centre">🏪 Boutique de Quartier</h2>
            <p class="text-centre" style="margin-bottom: 20px; color: var(--couleur-texte-secondaire);">
                Création d'un nouveau compte vendeur
            </p>

            <?php if (!empty($erreurs)): ?>
                <div class="alerte">
                    <strong>Veuillez corriger les erreurs suivantes :</strong>
                    <ul style="margin-top: 6px; margin-left: 18px;">
                        <?php foreach ($erreurs as $err): ?>
                            <li><?= htmlspecialchars($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form action="<?= BASE_URL ?>inscription.php" method="POST">
                <div class="groupe-formulaire">
                    <label for="nom">Nom complet : *</label>
                    <input type="text" id="nom" name="nom" required autofocus 
                           value="<?= htmlspecialchars($nom) ?>" 
                           placeholder="Ex: Kouamé Jean-Marc">
                </div>

                <div class="groupe-formulaire">
                    <label for="login">Identifiant de connexion (login) : *</label>
                    <input type="text" id="login" name="login" required 
                           value="<?= htmlspecialchars($login) ?>" 
                           placeholder="Ex: jean_marc26">
                    <small style="color: var(--couleur-texte-secondaire);">Doit être unique (au moins 3 caractères).</small>
                </div>

                <div class="groupe-formulaire">
                    <label for="email">Adresse e-mail (recommandée) :</label>
                    <input type="text" id="email" name="email" 
                           value="<?= htmlspecialchars($email) ?>" 
                           placeholder="Ex: jean@gmail.com">
                    <small style="color: var(--couleur-texte-secondaire);">Utile pour « Mot de passe oublié » et la 2FA.</small>
                </div>

                <div class="groupe-formulaire">
                    <label for="mot_de_passe">Mot de passe : *</label>
                    <input type="password" id="mot_de_passe" name="mot_de_passe" required 
                           placeholder="Au moins 8 caractères">
                </div>

                <div class="groupe-formulaire">
                    <label for="mot_de_passe_confirm">Confirmer le mot de passe : *</label>
                    <input type="password" id="mot_de_passe_confirm" name="mot_de_passe_confirm" required 
                           placeholder="Retapez votre mot de passe">
                </div>

                <button type="submit" class="btn btn-primaire btn-large" style="margin-top: 10px;">
                    📝 Créer mon compte
                </button>
            </form>

            <div style="text-align: center; margin-top: 24px; padding-top: 16px; border-top: 1px solid var(--bordure); font-size: 0.95rem;">
                Déjà inscrit ? 
                <a href="<?= BASE_URL ?>login.php" style="color: var(--couleur-primaire); font-weight: bold; text-decoration: none;">
                    Se connecter
                </a>
            </div>
        </div>
    </div>
</body>
</html>
