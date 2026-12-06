<?php
/**
 * ====================================================================
 * FICHIER : login.php
 * RÔLE : Formulaire et traitement sécurisé de la connexion utilisateur.
 *        Intègre la protection anti-brute-force (15 min après 3 échecs),
 *        la redirection vers le 2FA si activé, et le lien mot de passe oublié.
 * ====================================================================
 */

// 1. Démarrage de la session et inclusion de la base de données
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/fonctions.php';

// Si l'utilisateur est déjà connecté, on le redirige vers l'accueil
if (!empty($_SESSION['user_id'])) {
    header("Location: " . BASE_URL . "index.php");
    exit;
}

$erreur = '';
$ip_client = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

// 2. Traitement de la soumission du formulaire en POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // On accepte l'identifiant (login) ou l'adresse e-mail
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

        // C. Vérification si le compte est actuellement bloqué (anti-brute-force)
        $est_bloque = false;
        $minutes_restantes = 0;

        if ($utilisateur && !empty($utilisateur['bloque_jusqu_a'])) {
            $fin_blocage = strtotime($utilisateur['bloque_jusqu_a']);
            if ($fin_blocage > time()) {
                $est_bloque = true;
                $minutes_restantes = (int) ceil(($fin_blocage - time()) / 60);
            }
        } elseif ((int)($info_ip['nb_echecs'] ?? 0) >= 3 && !empty($info_ip['derniere_tentative'])) {
            // Blocage de sécurité si l'IP multiplie les tentatives sur des comptes inexistants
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
            /**
             * POURQUOI password_verify() ?
             * Les mots de passe sont hachés avec bcrypt via password_hash().
             * password_verify() compare le mot de passe saisi avec le hash
             * sans jamais stocker ni déchiffrer le mot de passe en clair.
             */
            if ($utilisateur && password_verify($mot_de_passe, $utilisateur['mot_de_passe'])) {
                // SUCCÈS : On réinitialise le compteur d'échecs et le blocage
                $sql_reset = "UPDATE utilisateurs SET tentatives_echouees = 0, bloque_jusqu_a = NULL WHERE id = :id";
                $pdo->prepare($sql_reset)->execute([':id' => $utilisateur['id']]);

                // Enregistrement du succès dans tentatives_connexion
                $pdo->prepare("INSERT INTO tentatives_connexion (login_tente, ip_adresse, succes) VALUES (:login, :ip, 1)")
                    ->execute([':login' => $login, ':ip' => $ip_client]);

                // Vérification si la double authentification (2FA par e-mail) est activée pour ce compte
                if ((int)$utilisateur['double_auth_active'] === 1 && !empty($utilisateur['email'])) {
                    $code_2fa = (string) random_int(100000, 999999);
                    $sql_2fa = "UPDATE utilisateurs 
                                SET code_2fa = :code, code_2fa_expire = NOW() + INTERVAL 10 MINUTE 
                                WHERE id = :id";
                    $pdo->prepare($sql_2fa)->execute([
                        ':code' => $code_2fa,
                        ':id'   => $utilisateur['id']
                    ]);

                    $sujet = "Votre code de vérification (2FA) - Boutique de Quartier";
                    $corps = "<p>Bonjour <strong>" . htmlspecialchars($utilisateur['nom']) . "</strong>,</p>"
                           . "<p>Voici votre code de vérification à 6 chiffres pour finaliser votre connexion :</p>"
                           . "<h2 style='letter-spacing: 4px; color: #1e40af;'>$code_2fa</h2>"
                           . "<p>Ce code est valable pendant 10 minutes.</p>";

                    envoyer_email($utilisateur['email'], $sujet, $corps);

                    session_regenerate_id(true);
                    $_SESSION['2fa_user_id'] = (int) $utilisateur['id'];
                    enregistrer_action($pdo, '2fa_code_envoye', 'Code 2FA envoyé par e-mail', (int)$utilisateur['id'], $utilisateur['nom'], $utilisateur['role']);

                    header("Location: " . BASE_URL . "verifier_2fa.php");
                    exit;
                }

                /**
                 * POURQUOI session_regenerate_id(true) ?
                 * Protège contre les attaques par fixation de session en renouvelant
                 * l'identifiant de session après authentification réussie.
                 */
                session_regenerate_id(true);

                $_SESSION['user_id']          = (int) $utilisateur['id'];
                $_SESSION['nom']              = $utilisateur['nom'];
                $_SESSION['role']             = $utilisateur['role'];
                $_SESSION['utilisateur_nom']  = $utilisateur['nom'];
                $_SESSION['utilisateur_role'] = $utilisateur['role'];

                enregistrer_action($pdo, 'connexion', 'Connexion réussie au système', (int)$utilisateur['id'], $utilisateur['nom'], $utilisateur['role']);

                header("Location: " . BASE_URL . "index.php");
                exit;
            } else {
                // ÉCHEC : Journalisation de la tentative et gestion du compteur anti-brute-force
                $pdo->prepare("INSERT INTO tentatives_connexion (login_tente, ip_adresse, succes) VALUES (:login, :ip, 0)")
                    ->execute([':login' => $login, ':ip' => $ip_client]);

                if ($utilisateur) {
                    $nouvelles_tentatives = (int)$utilisateur['tentatives_echouees'] + 1;
                    if ($nouvelles_tentatives >= 3) {
                        // Au bout de 3 échecs, on bloque le compte pendant 15 minutes
                        $sql_blk = "UPDATE utilisateurs 
                                    SET tentatives_echouees = :nb, bloque_jusqu_a = NOW() + INTERVAL 15 MINUTE 
                                    WHERE id = :id";
                        $pdo->prepare($sql_blk)->execute([
                            ':nb' => $nouvelles_tentatives,
                            ':id' => $utilisateur['id']
                        ]);
                        $erreur = "Trop de tentatives échouées (3/3). Votre compte est bloqué pendant 15 minutes par sécurité.";
                        enregistrer_action($pdo, 'blocage_bruteforce', "Compte « $login » bloqué 15 min après 3 échecs (IP: $ip_client)", (int)$utilisateur['id'], $utilisateur['nom'], $utilisateur['role']);
                    } else {
                        $pdo->prepare("UPDATE utilisateurs SET tentatives_echouees = :nb WHERE id = :id")
                            ->execute([
                                ':nb' => $nouvelles_tentatives,
                                ':id' => $utilisateur['id']
                            ]);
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

// 3. Affichage du formulaire de connexion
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
            max-width: 420px;
        }
    </style>
</head>
<body>
    <div class="conteneur page-connexion">
        <div class="carte carte-connexion">
            <h2 class="carte-titre text-centre">🏪 Boutique de Quartier</h2>
            <p class="text-centre" style="margin-bottom: 20px; color: var(--couleur-texte-secondaire);">
                Connectez-vous pour accéder au système
            </p>

            <?php if (!empty($_SESSION['message_succes'])): ?>
                <div class="succes">
                    <?= htmlspecialchars($_SESSION['message_succes']) ?>
                </div>
                <?php unset($_SESSION['message_succes']); ?>
            <?php endif; ?>

            <?php if ($erreur !== ''): ?>
                <div class="alerte">
                    <?= htmlspecialchars($erreur) ?>
                </div>
            <?php endif; ?>

            <form action="<?= BASE_URL ?>login.php" method="POST">
                <div class="groupe-formulaire">
                    <label for="login">Identifiant ou e-mail :</label>
                    <input type="text" id="login" name="login" required autofocus 
                           value="<?= htmlspecialchars($_POST['login'] ?? '') ?>" 
                           placeholder="Ex: gerant ou email@exemple.com">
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

            <!-- BLOC STRUCTURÉ PRÊT POUR OAUTH GOOGLE (Lot 3) -->
            <div style="margin-top: 18px; text-align: center;">
                <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 12px; color: var(--couleur-texte-secondaire); font-size: 0.82rem;">
                    <hr style="flex: 1; border: 0; border-top: 1px solid var(--bordure);">
                    <span>ou</span>
                    <hr style="flex: 1; border: 0; border-top: 1px solid var(--bordure);">
                </div>
                <button type="button" class="btn btn-secondaire btn-large" disabled 
                        title="Connexion Google prête en base (colonnes auth_provider et google_sub) - nécessite un Client ID OAuth"
                        style="opacity: 0.7; cursor: not-allowed; font-size: 0.9rem;">
                    🔵 Continuer avec Google (OAuth bientôt disponible)
                </button>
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
