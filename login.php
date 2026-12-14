<?php
/**
 * ====================================================================
 * FICHIER : login.php
 * RÔLE : Formulaire et traitement sécurisé de la connexion utilisateur.
 *        Intègre le choix clair Gérant/Vendeur, l'anti-brute-force (15 min
 *        après 3 échecs), la 2FA par e-mail et « Continuer avec Google ».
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

$erreur = '';
$role_choisi = $_POST['role_choisi'] ?? $_GET['role'] ?? 'vendeur';
if (!in_array($role_choisi, ['vendeur', 'gerant'], true)) {
    $role_choisi = 'vendeur';
}
$ip_client = obtenir_ip_client();
$logo_url  = url_logo_boutique();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = trim($_POST['login'] ?? '');
    $mot_de_passe = $_POST['mot_de_passe'] ?? '';

    if ($login === '' || $mot_de_passe === '') {
        $erreur = "Identifiant ou mot de passe incorrect.";
    } else {
        // A. Vérification d'un blocage IP récent (3 échecs ou plus dans les 15 dernières minutes)
        $sql_ip = "SELECT COUNT(*) AS nb_echecs, MAX(date_tentative) AS derniere_tentative
                   FROM tentatives_connexion
                   WHERE ip_adresse = :ip
                     AND succes = 0
                     AND date_tentative >= NOW() - INTERVAL 15 MINUTE";
        $stmt_ip = $pdo->prepare($sql_ip);
        $stmt_ip->execute([':ip' => $ip_client]);
        $info_ip = $stmt_ip->fetch();

        // B. Recherche du compte utilisateur actif (par login ou par email)
        $sql = "SELECT id, nom, login, email, mot_de_passe, role, actif, 
                       tentatives_echouees, bloque_jusqu_a, double_auth_active
                FROM utilisateurs
                WHERE (login = :login_val OR email = :email_val) AND actif = 1
                LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':login_val' => $login,
            ':email_val' => $login
        ]);
        $utilisateur = $stmt->fetch();

        // C. Vérification du blocage anti-brute-force
        $est_bloque = false;
        $minutes_restantes = 0;

        if ($utilisateur && !empty($utilisateur['bloque_jusqu_a'])) {
            $fin_blocage = strtotime($utilisateur['bloque_jusqu_a']);
            if ($fin_blocage > time()) {
                $est_bloque = true;
                $minutes_restantes = (int) ceil(($fin_blocage - time()) / 60);
            }
        } elseif ((int)($info_ip['nb_echecs'] ?? 0) >= 3 && !empty($info_ip['derniere_tentative'])) {
            $fin_blocage_ip = strtotime($info_ip['derniere_tentative']) + (15 * 60);
            if ($fin_blocage_ip > time()) {
                $est_bloque = true;
                $minutes_restantes = (int) ceil(($fin_blocage_ip - time()) / 60);
            }
        }

        if ($est_bloque) {
            $minutes_restantes = max(1, $minutes_restantes);
            $erreur = "Trop de tentatives échouées. Accès temporairement bloqué. Réessayez dans environ $minutes_restantes minute(s).";
            enregistrer_action($pdo, 'connexion_bloquee', "Tentative sur un accès bloqué ($login, IP: $ip_client)", $utilisateur['id'] ?? null, $login, $utilisateur['role'] ?? 'visiteur');
        } else {
            if ($utilisateur && password_verify($mot_de_passe, $utilisateur['mot_de_passe'])) {
                // Vérification de cohérence avec l'espace choisi (Gérant / Vendeur)
                if ($utilisateur['role'] !== $role_choisi) {
                    $libelle_reel = ($utilisateur['role'] === 'gerant') ? 'Gérant' : 'Vendeur';
                    $erreur = "Ce compte est enregistré avec le rôle « $libelle_reel ». Veuillez sélectionner l'espace « $libelle_reel » ci-dessus pour vous connecter.";
                } else {
                    // SUCCÈS : Réinitialisation des tentatives et enregistrement du succès
                    $pdo->prepare("UPDATE utilisateurs SET tentatives_echouees = 0, bloque_jusqu_a = NULL WHERE id = :id")
                        ->execute([':id' => $utilisateur['id']]);
                    $pdo->prepare("INSERT INTO tentatives_connexion (login_tente, ip_adresse, succes) VALUES (:login, :ip, 1)")
                        ->execute([':login' => $login, ':ip' => $ip_client]);

                    // Vérification si la double authentification (2FA par e-mail) est activée
                    if ((int)$utilisateur['double_auth_active'] === 1 && !empty($utilisateur['email'])) {
                        $code_2fa = (string) random_int(100000, 999999);
                        $pdo->prepare("UPDATE utilisateurs SET code_2fa = :code, code_2fa_expire = NOW() + INTERVAL 10 MINUTE WHERE id = :id")
                            ->execute([':code' => $code_2fa, ':id' => $utilisateur['id']]);

                        $sujet = "Votre code de vérification (2FA) - Boutique de Quartier";
                        $corps = "<p>Bonjour <strong>" . htmlspecialchars($utilisateur['nom']) . "</strong>,</p>"
                               . "<p>Voici votre code de vérification à 6 chiffres pour finaliser votre connexion :</p>"
                               . "<h2 style='letter-spacing: 4px; color: #1e40af;'>$code_2fa</h2>"
                               . "<p>Ce code est valable pendant 10 minutes.</p>";

                        $erreur_smtp = null;
                        $envoi_2fa = envoyer_email($utilisateur['email'], $sujet, $corps, $erreur_smtp);

                        if (!$envoi_2fa && !est_mode_dev_local()) {
                            $erreur = "Double authentification activée, mais l'envoi du code par e-mail a échoué (" . ($erreur_smtp ?? "vérifiez config/mail.php") . ").";
                            enregistrer_action($pdo, 'echec_envoi_email', "Échec envoi code 2FA pour « $login » : " . ($erreur_smtp ?? 'Inconnu'), (int)$utilisateur['id'], $utilisateur['nom'], $utilisateur['role']);
                        } else {
                            session_regenerate_id(true);
                            $_SESSION['2fa_user_id'] = (int) $utilisateur['id'];
                            if (!$envoi_2fa && est_mode_dev_local()) {
                                $_SESSION['2fa_code_dev'] = $code_2fa;
                                $_SESSION['2fa_smtp_avertissement'] = $erreur_smtp;
                                enregistrer_action($pdo, '2fa_code_dev', 'Code 2FA affiché en mode dev local (SMTP non configuré)', (int)$utilisateur['id'], $utilisateur['nom'], $utilisateur['role']);
                            } else {
                                unset($_SESSION['2fa_code_dev'], $_SESSION['2fa_smtp_avertissement']);
                                enregistrer_action($pdo, '2fa_code_envoye', 'Code 2FA envoyé par e-mail', (int)$utilisateur['id'], $utilisateur['nom'], $utilisateur['role']);
                            }
                            header("Location: " . BASE_URL . "verifier_2fa.php");
                            exit;
                        }
                    } else {
                        session_regenerate_id(true);

                        $_SESSION['user_id']          = (int) $utilisateur['id'];
                        $_SESSION['nom']              = $utilisateur['nom'];
                        $_SESSION['role']             = $utilisateur['role'];
                        $_SESSION['utilisateur_nom']  = $utilisateur['nom'];
                        $_SESSION['utilisateur_role'] = $utilisateur['role'];

                        enregistrer_action($pdo, 'connexion', 'Connexion réussie au système', (int)$utilisateur['id'], $utilisateur['nom'], $utilisateur['role']);

                        header("Location: " . BASE_URL . "index.php");
                        exit;
                    }
                }
            } else {
                // ÉCHEC : Journalisation de la tentative et gestion du compteur anti-brute-force
                $pdo->prepare("INSERT INTO tentatives_connexion (login_tente, ip_adresse, succes) VALUES (:login, :ip, 0)")
                    ->execute([':login' => $login, ':ip' => $ip_client]);

                if ($utilisateur) {
                    $nouvelles_tentatives = (int)$utilisateur['tentatives_echouees'] + 1;
                    if ($nouvelles_tentatives >= 3) {
                        $pdo->prepare("UPDATE utilisateurs SET tentatives_echouees = :nb, bloque_jusqu_a = NOW() + INTERVAL 15 MINUTE WHERE id = :id")
                            ->execute([':nb' => $nouvelles_tentatives, ':id' => $utilisateur['id']]);
                        $erreur = "Trop de tentatives échouées (3/3). Votre compte est bloqué pendant 15 minutes par sécurité.";
                        enregistrer_action($pdo, 'blocage_bruteforce', "Compte « $login » bloqué 15 min après 3 échecs (IP: $ip_client)", (int)$utilisateur['id'], $utilisateur['nom'], $utilisateur['role']);
                    } else {
                        $pdo->prepare("UPDATE utilisateurs SET tentatives_echouees = :nb WHERE id = :id")
                            ->execute([':nb' => $nouvelles_tentatives, ':id' => $utilisateur['id']]);
                        $restantes = 3 - $nouvelles_tentatives;
                        $erreur = "Identifiant ou mot de passe incorrect. (Il reste $restantes tentative(s) avant blocage de 15 min.)";
                        enregistrer_action($pdo, 'connexion_echec', "Tentative échouée ($nouvelles_tentatives/3) pour « $login »", (int)$utilisateur['id'], $utilisateur['nom'], $utilisateur['role']);
                    }
                } else {
                    $nb_ip = (int)($info_ip['nb_echecs'] ?? 0) + 1;
                    if ($nb_ip >= 3) {
                        $erreur = "Trop de tentatives échouées depuis votre appareil. Accès bloqué pendant 15 minutes.";
                        enregistrer_action($pdo, 'blocage_bruteforce', "Blocage IP ($ip_client) après 3 tentatives sur compte inconnu « $login »", null, $login, 'visiteur');
                    } else {
                        $erreur = "Identifiant ou mot de passe incorrect.";
                        enregistrer_action($pdo, 'connexion_echec', "Tentative échouée pour le compte « $login »", null, $login, 'visiteur');
                    }
                }
            }
        }
    }
}

$titre_page = "Connexion - Gestion de Boutique";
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
        .page-connexion {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 85vh;
            padding: 20px 10px;
        }
        .carte-connexion {
            width: 100%;
            max-width: 440px;
        }
        .selecteur-role {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-bottom: 18px;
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
            padding: 12px 10px;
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
    <div class="conteneur page-connexion">
        <div class="carte carte-connexion">
            <?php if ($logo_url): ?>
                <div class="auth-logo-conteneur">
                    <img src="<?= htmlspecialchars($logo_url) ?>" alt="Logo Boutique" class="auth-logo-img">
                </div>
            <?php endif; ?>
            <h2 class="carte-titre text-centre"><?= $logo_url ? 'Connexion' : '🏪 Boutique de Quartier' ?></h2>
            <p class="text-centre" style="margin-bottom: 18px; color: var(--couleur-texte-secondaire);">
                Choisissez votre espace pour vous connecter
            </p>

            <?php if (!empty($_SESSION['message_succes'])): ?>
                <div class="succes">
                    <?= htmlspecialchars($_SESSION['message_succes']) ?>
                </div>
                <?php unset($_SESSION['message_succes']); ?>
            <?php endif; ?>

            <?php if (!empty($_SESSION['message_erreur'])): ?>
                <div class="alerte">
                    <?= htmlspecialchars($_SESSION['message_erreur']) ?>
                </div>
                <?php unset($_SESSION['message_erreur']); ?>
            <?php endif; ?>

            <?php if ($erreur !== ''): ?>
                <div class="alerte">
                    <?= htmlspecialchars($erreur) ?>
                </div>
            <?php endif; ?>

            <form action="<?= BASE_URL ?>login.php" method="POST">
                <!-- CHOIX CLAIR VENDEUR / GÉRANT -->
                <div class="selecteur-role">
                    <label class="option-role">
                        <input type="radio" name="role_choisi" value="vendeur" <?= $role_choisi === 'vendeur' ? 'checked' : '' ?>>
                        <span class="carte-role">
                            <span style="font-size: 1.4rem;">🛒</span>
                            <strong>Vendeur</strong>
                            <small style="font-weight: normal; color: var(--couleur-texte-secondaire);">Caisse &amp; Stock</small>
                        </span>
                    </label>
                    <label class="option-role">
                        <input type="radio" name="role_choisi" value="gerant" <?= $role_choisi === 'gerant' ? 'checked' : '' ?>>
                        <span class="carte-role">
                            <span style="font-size: 1.4rem;">⭐</span>
                            <strong>Gérant</strong>
                            <small style="font-weight: normal; color: var(--couleur-texte-secondaire);">Administration</small>
                        </span>
                    </label>
                </div>

                <div class="groupe-formulaire">
                    <label for="login">Identifiant ou e-mail :</label>
                    <input type="text" id="login" name="login" required autofocus 
                           value="<?= htmlspecialchars($_POST['login'] ?? '') ?>" 
                           placeholder="Ex: gerant, vendeur1 ou email@exemple.com">
                </div>

                <div class="groupe-formulaire">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <label for="mot_de_passe">Mot de passe :</label>
                        <a href="<?= BASE_URL ?>mot_de_passe_oublie.php" style="font-size: 0.85rem; color: var(--couleur-primaire); text-decoration: none;">
                            Mot de passe oublié ?
                        </a>
                    </div>
                    <input type="password" id="mot_de_passe" name="mot_de_passe" required 
                           placeholder="Votre mot de passe">
                </div>

                <button type="submit" class="btn btn-primaire btn-large" style="margin-top: 10px;">
                    Se connecter
                </button>
            </form>

            <!-- CONNEXION / INSCRIPTION AVEC GOOGLE -->
            <div style="margin-top: 18px; text-align: center;">
                <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 12px; color: var(--couleur-texte-secondaire); font-size: 0.82rem;">
                    <hr style="flex: 1; border: 0; border-top: 1px solid var(--bordure);">
                    <span>ou</span>
                    <hr style="flex: 1; border: 0; border-top: 1px solid var(--bordure);">
                </div>
                <a href="<?= BASE_URL ?>auth_google.php" class="btn btn-secondaire btn-large" style="font-size: 0.95rem;">
                    🔵 Continuer avec Google
                </a>
            </div>

            <div style="text-align: center; margin-top: 22px; padding-top: 16px; border-top: 1px solid var(--bordure); font-size: 0.95rem;">
                Pas encore de compte ? 
                <a href="<?= BASE_URL ?>inscription.php" style="color: var(--couleur-primaire); font-weight: bold; text-decoration: none;">
                    Créer un compte
                </a>
            </div>
        </div>
    </div>
</body>
</html>
