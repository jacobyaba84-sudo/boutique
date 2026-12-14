<?php
/**
 * ====================================================================
 * FICHIER : inscription.php
 * RÔLE : Formulaire d'inscription avec choix du rôle (Vendeur ou Gérant)
 *        et rattachement obligatoire d'un vendeur à un gérant existant.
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

// Chargement de la liste des gérants actifs pour le rattachement d'un vendeur
$gerants_actifs = $pdo->query("SELECT id, nom, login FROM utilisateurs WHERE role = 'gerant' AND actif = 1 ORDER BY nom ASC")->fetchAll();

$erreurs = [];
$nom = '';
$login = '';
$email = '';
$role_choisi = 'vendeur';
$gerant_id_choisi = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom                  = trim($_POST['nom'] ?? '');
    $login                = trim($_POST['login'] ?? '');
    $email                = trim($_POST['email'] ?? '');
    $role_choisi          = $_POST['role'] ?? 'vendeur';
    $gerant_id_choisi     = (int) ($_POST['gerant_id'] ?? 0);
    $mot_de_passe         = $_POST['mot_de_passe'] ?? '';
    $mot_de_passe_confirm = $_POST['mot_de_passe_confirm'] ?? '';

    if (!in_array($role_choisi, ['vendeur', 'gerant'], true)) {
        $erreurs[] = "Le rôle sélectionné est invalide.";
    }

    if (mb_strlen($nom) < 3) {
        $erreurs[] = "Le nom complet doit comporter au moins 3 caractères.";
    }

    if (mb_strlen($login) < 3) {
        $erreurs[] = "L'identifiant de connexion doit comporter au moins 3 caractères.";
    } else {
        $stmt_check = $pdo->prepare("SELECT id FROM utilisateurs WHERE login = :login LIMIT 1");
        $stmt_check->execute([':login' => $login]);
        if ($stmt_check->fetch()) {
            $erreurs[] = "L'identifiant « " . htmlspecialchars($login) . " » est déjà utilisé par un autre compte.";
        }
    }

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

    // Si le rôle choisi est Vendeur et qu'il existe des gérants en base, vérifier le rattachement
    $gerant_id_final = null;
    if ($role_choisi === 'vendeur' && !empty($gerants_actifs)) {
        if ($gerant_id_choisi <= 0) {
            $erreurs[] = "Veuillez sélectionner le gérant auquel ce compte vendeur est rattaché.";
        } else {
            $stmt_ger = $pdo->prepare("SELECT id, nom FROM utilisateurs WHERE id = :id AND role = 'gerant' AND actif = 1 LIMIT 1");
            $stmt_ger->execute([':id' => $gerant_id_choisi]);
            $gerant_valide = $stmt_ger->fetch();
            if (!$gerant_valide) {
                $erreurs[] = "Le gérant sélectionné est invalide ou désactivé.";
            } else {
                $gerant_id_final = (int)$gerant_valide['id'];
            }
        }
    }

    if (strlen($mot_de_passe) < 8) {
        $erreurs[] = "Le mot de passe doit comporter au moins 8 caractères.";
    }

    if ($mot_de_passe !== $mot_de_passe_confirm) {
        $erreurs[] = "La confirmation du mot de passe ne correspond pas au mot de passe saisi.";
    }

    if (empty($erreurs)) {
        $hash = password_hash($mot_de_passe, PASSWORD_DEFAULT);

        try {
            $sql_ins = "INSERT INTO utilisateurs (nom, login, email, mot_de_passe, role, gerant_id, actif) 
                        VALUES (:nom, :login, :email, :mot_de_passe, :role, :gerant_id, 1)";
            $stmt_ins = $pdo->prepare($sql_ins);
            $stmt_ins->execute([
                ':nom'          => $nom,
                ':login'        => $login,
                ':email'        => ($email !== '' ? $email : null),
                ':mot_de_passe' => $hash,
                ':role'         => $role_choisi,
                ':gerant_id'    => $gerant_id_final
            ]);

            $nouvel_id = (int)$pdo->lastInsertId();
            $info_gerant = ($gerant_id_final !== null) ? ", rattaché au gérant ID #$gerant_id_final" : "";

            enregistrer_action(
                $pdo,
                'inscription',
                "Nouvelle inscription : « $nom » (Login: $login, Rôle: $role_choisi$info_gerant)",
                $nouvel_id,
                $nom,
                $role_choisi
            );

            $_SESSION['message_succes'] = "Compte $role_choisi créé avec succès ! Vous pouvez maintenant vous connecter.";
            header("Location: " . BASE_URL . "login.php?role=" . urlencode($role_choisi));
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
            max-width: 480px;
        }
        .selecteur-role {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-bottom: 16px;
        }
        .option-role {
            position: relative;
            cursor: pointer;
            margin: 0;
        }
        .option-role input {
            position: absolute;
            opacity: 0;
            width: 0;
            height: 0;
        }
        .carte-role {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 10px;
            border: 2px solid var(--bordure);
            border-radius: var(--rayon);
            background: #f8fafc;
            text-align: center;
            transition: all 0.15s ease;
        }
        .option-role input:checked + .carte-role {
            border-color: var(--couleur-primaire);
            background: #eff6ff;
            color: var(--couleur-primaire);
            box-shadow: 0 0 0 3px rgba(30, 64, 175, 0.12);
        }
    </style>
</head>
<body>
    <div class="conteneur page-inscription">
        <div class="carte carte-inscription">
            <?php $logo_url = url_logo_boutique(); ?>
            <?php if ($logo_url): ?>
                <div class="auth-logo-conteneur">
                    <img src="<?= htmlspecialchars($logo_url) ?>" alt="Logo Boutique" class="auth-logo-img">
                </div>
            <?php endif; ?>
            <h2 class="carte-titre text-centre"><?= $logo_url ? 'Créer un compte' : '🏪 Boutique de Quartier' ?></h2>
            <p class="text-centre" style="margin-bottom: 18px; color: var(--couleur-texte-secondaire);">
                Création d'un nouveau compte utilisateur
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
                <!-- CHOIX DU RÔLE : VENDEUR OU GÉRANT -->
                <div class="groupe-formulaire">
                    <label>Type de compte :</label>
                    <div class="selecteur-role">
                        <label class="option-role">
                            <input type="radio" name="role" value="vendeur" id="role_vendeur" <?= $role_choisi === 'vendeur' ? 'checked' : '' ?>>
                            <span class="carte-role">
                                <span style="font-size: 1.3rem;">🛒</span>
                                <strong>Vendeur</strong>
                            </span>
                        </label>
                        <label class="option-role">
                            <input type="radio" name="role" value="gerant" id="role_gerant" <?= $role_choisi === 'gerant' ? 'checked' : '' ?>>
                            <span class="carte-role">
                                <span style="font-size: 1.3rem;">⭐</span>
                                <strong>Gérant</strong>
                            </span>
                        </label>
                    </div>
                </div>

                <!-- LISTE DES GÉRANTS (VISIBLE QUAND VENDEUR EST CHOISI) -->
                <?php if (!empty($gerants_actifs)): ?>
                    <div class="groupe-formulaire" id="bloc-gerant-rattachement" style="background: #f8fafc; padding: 12px; border-radius: var(--rayon); border: 1px solid var(--bordure);">
                        <label for="gerant_id">Gérant de rattachement :</label>
                        <select id="gerant_id" name="gerant_id">
                            <option value="">-- Sélectionner le gérant de la boutique --</option>
                            <?php foreach ($gerants_actifs as $g): ?>
                                <option value="<?= (int)$g['id'] ?>" <?= ((int)$g['id'] === $gerant_id_choisi) ? 'selected' : '' ?>>
                                    ⭐ <?= htmlspecialchars($g['nom']) ?> (<?= htmlspecialchars($g['login']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small style="color: var(--couleur-texte-secondaire);">
                            Indique avec quel gérant ce vendeur travaille.
                        </small>
                    </div>
                <?php endif; ?>

                <div class="groupe-formulaire">
                    <label for="nom">Nom complet :</label>
                    <input type="text" id="nom" name="nom" required autofocus 
                           value="<?= htmlspecialchars($nom) ?>" 
                           placeholder="Ex: Kouamé Jean-Marc">
                </div>

                <div class="groupe-formulaire">
                    <label for="login">Identifiant de connexion (login) :</label>
                    <input type="text" id="login" name="login" required 
                           value="<?= htmlspecialchars($login) ?>" 
                           placeholder="Ex: jean_marc26">
                    <small style="color: var(--couleur-texte-secondaire);">Doit être unique (au moins 3 caractères).</small>
                </div>

                <div class="groupe-formulaire">
                    <label for="email">Adresse e-mail (Facultatif, recommandée) :</label>
                    <input type="text" id="email" name="email" 
                           value="<?= htmlspecialchars($email) ?>" 
                           placeholder="Ex: jean@gmail.com">
                    <small style="color: var(--couleur-texte-secondaire);">Utile pour « Mot de passe oublié » et la 2FA.</small>
                </div>

                <div class="groupe-formulaire">
                    <label for="mot_de_passe">Mot de passe :</label>
                    <input type="password" id="mot_de_passe" name="mot_de_passe" required 
                           placeholder="Au moins 8 caractères">
                </div>

                <div class="groupe-formulaire">
                    <label for="mot_de_passe_confirm">Confirmer le mot de passe :</label>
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

    <script>
    document.addEventListener("DOMContentLoaded", function () {
        const radioVendeur = document.getElementById("role_vendeur");
        const radioGerant  = document.getElementById("role_gerant");
        const blocGerant   = document.getElementById("bloc-gerant-rattachement");
        const selectGerant = document.getElementById("gerant_id");

        function majBlocGerant() {
            if (!blocGerant || !radioVendeur) return;
            const estVendeur = radioVendeur.checked;
            blocGerant.style.display = estVendeur ? "block" : "none";
            if (selectGerant) {
                selectGerant.required = estVendeur;
            }
        }

        if (radioVendeur) radioVendeur.addEventListener("change", majBlocGerant);
        if (radioGerant) radioGerant.addEventListener("change", majBlocGerant);
        majBlocGerant();
    });
    </script>
</body>
</html>
