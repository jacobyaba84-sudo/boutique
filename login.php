<?php
/**
 * ====================================================================
 * FICHIER : login.php
 * RÔLE : Formulaire et traitement de la connexion utilisateur.
 * ====================================================================
 * Pourquoi ce fichier existe-t-il ?
 * C'est le point d'entrée sécurisé pour accéder à l'application.
 * Il vérifie l'identité du vendeur ou du gérant avant de lui ouvrir l'accès.
 */

// 1. Démarrage de la session et inclusion de la base de données
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/fonctions.php';

// Si l'utilisateur est déjà connecté, inutile de réafficher le formulaire : on le redirige vers l'accueil
if (!empty($_SESSION['user_id'])) {
    header("Location: " . BASE_URL . "index.php");
    exit;
}

$erreur = '';

// 2. Traitement de la soumission du formulaire en POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Nettoyage des saisies utilisateur (suppression des espaces superflus)
    $login = trim($_POST['login'] ?? '');
    $mot_de_passe = $_POST['mot_de_passe'] ?? '';

    // Validation côté serveur : les champs ne doivent pas être vides
    if ($login === '' || $mot_de_passe === '') {
        $erreur = "Identifiant ou mot de passe incorrect.";
    } else {
        // RÈGLE 2 : Requête préparée obligatoire pour contrer les injections SQL.
        // On sélectionne uniquement les comptes actifs (actif = 1).
        $sql = "SELECT id, nom, login, mot_de_passe, role, actif 
                FROM utilisateurs 
                WHERE login = :login AND actif = 1 
                LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':login' => $login]);
        $utilisateur = $stmt->fetch();

        /**
         * POURQUOI password_verify() ?
         * Les mots de passe ne sont JAMAIS stockés en clair dans la base de données.
         * Ils sont hachés avec l'algorithme sécurisé bcrypt (fonction password_hash de PHP).
         * password_verify() permet de vérifier si le mot de passe tapé correspond
         * à l'empreinte hachée stockée en base, tout en étant résistant aux attaques
         * par analyse du temps de réponse (timing attacks).
         */
        if ($utilisateur && password_verify($mot_de_passe, $utilisateur['mot_de_passe'])) {
            /**
             * POURQUOI session_regenerate_id(true) ?
             * Cette fonction génère un nouvel identifiant de session aléatoire et supprime
             * l'ancien fichier de session.
             * Elle protège contre l'attaque dite de "Fixation de session" (Session Fixation),
             * où un pirate force la victime à utiliser un ID de session prédéfini pour ensuite
             * usurper son identité une fois qu'elle s'est connectée.
             */
            session_regenerate_id(true);

            // Enregistrement des données de l'utilisateur dans la session
            $_SESSION['user_id'] = (int) $utilisateur['id'];
            $_SESSION['nom']     = $utilisateur['nom'];
            $_SESSION['role']    = $utilisateur['role'];

            // Alias pour compatibilité
            $_SESSION['utilisateur_nom']  = $utilisateur['nom'];
            $_SESSION['utilisateur_role'] = $utilisateur['role'];

            // Traçabilité dans le journal des actions
            enregistrer_action($pdo, 'connexion', 'Connexion réussie au système', (int)$utilisateur['id'], $utilisateur['nom'], $utilisateur['role']);

            // RÈGLE 5 : Redirection après POST (pattern Post-Redirect-Get)
            header("Location: " . BASE_URL . "index.php");
            exit;
        } else {
            /**
             * POURQUOI un message d'erreur identique dans tous les cas ?
             * RÈGLE DE SÉCURITÉ : On ne dit jamais "utilisateur introuvable" ou "mot de passe faux".
             * Si on le faisait, un attaquant saurait exactement quels identifiants existent
             * sur la boutique (énumération d'utilisateurs). Le message unique ne donne aucun indice.
             */
            $erreur = "Identifiant ou mot de passe incorrect.";

            // Traçabilité de la tentative infructueuse
            enregistrer_action($pdo, 'connexion_echec', 'Tentative échouée pour le compte « ' . $login . ' »', null, $login, 'visiteur');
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
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css">
    <style>
        /* Centrage sobre du formulaire de connexion */
        .page-connexion {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 80vh;
        }
        .carte-connexion {
            width: 100%;
            max-width: 400px;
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

            <?php if ($erreur !== ''): ?>
                <!-- RÈGLE 3 : Protection XSS avec htmlspecialchars -->
                <div class="alerte">
                    <?= htmlspecialchars($erreur) ?>
                </div>
            <?php endif; ?>

            <form action="<?= BASE_URL ?>login.php" method="POST">
                <div class="groupe-formulaire">
                    <label for="login">Identifiant :</label>
                    <input type="text" id="login" name="login" required autofocus 
                           value="<?= htmlspecialchars($_POST['login'] ?? '') ?>" 
                           placeholder="Ex: gerant ou vendeur1">
                </div>

                <div class="groupe-formulaire">
                    <label for="mot_de_passe">Mot de passe :</label>
                    <input type="password" id="mot_de_passe" name="mot_de_passe" required 
                           placeholder="Votre mot de passe">
                </div>

                <button type="submit" class="btn btn-primaire btn-large" style="margin-top: 10px;">
                    Se connecter
                </button>
            </form>

            <div style="text-align: center; margin-top: 24px; padding-top: 16px; border-top: 1px solid var(--bordure); font-size: 0.95rem;">
                Pas encore de compte ? 
                <a href="<?= BASE_URL ?>inscription.php" style="color: var(--couleur-primaire); font-weight: bold; text-decoration: none;">
                    Créer un compte
                </a>
            </div>
        </div>
    </div>
</body>
</html>
