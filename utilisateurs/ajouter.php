<?php
/**
 * ====================================================================
 * FICHIER : utilisateurs/ajouter.php
 * RÔLE : Formulaire et traitement d'ajout d'un nouvel utilisateur.
 * ACCÈS : Réservé exclusivement au gérant (RG8).
 * ====================================================================
 * Pourquoi ce fichier existe-t-il ?
 * Il permet au gérant de créer de nouveaux comptes pour ses vendeurs ou
 * pour un autre gérant. Les saisies sont strictement contrôlées côté
 * serveur pour garantir la sécurité et l'intégrité de la base.
 */

// RÈGLE 7 & RG8 : Contrôle d'accès strict en première ligne
require_once __DIR__ . '/../includes/auth.php';
exiger_role('gerant');

// Inclusion de la connexion et des fonctions
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

$erreurs = [];
$nom = '';
$login = '';
$role = 'vendeur';

// Traitement de la soumission en POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Nettoyage des saisies
    $nom = trim($_POST['nom'] ?? '');
    $login = trim($_POST['login'] ?? '');
    $mot_de_passe = $_POST['mot_de_passe'] ?? '';
    $role = $_POST['role'] ?? 'vendeur';

    // 1. Validation du nom : au moins 3 caractères
    if (mb_strlen($nom) < 3) {
        $erreurs[] = "Le nom complet doit comporter au moins 3 caractères.";
    }

    // 2. Validation du login : au moins 3 caractères et caractères autorisés
    if (mb_strlen($login) < 3) {
        $erreurs[] = "L'identifiant (login) doit comporter au moins 3 caractères.";
    } else {
        // RÈGLE 2 : Requête préparée pour vérifier l'unicité du login
        $sql_check = "SELECT id FROM utilisateurs WHERE login = :login LIMIT 1";
        $stmt_check = $pdo->prepare($sql_check);
        $stmt_check->execute([':login' => $login]);
        if ($stmt_check->fetch()) {
            $erreurs[] = "L'identifiant '" . htmlspecialchars($login) . "' est déjà utilisé par un autre compte.";
        }
    }

    // 3. Validation du mot de passe : au moins 8 caractères
    if (strlen($mot_de_passe) < 8) {
        $erreurs[] = "Le mot de passe doit comporter au moins 8 caractères.";
    }

    // 4. Validation du rôle (doit être 'vendeur' ou 'gerant')
    if (!in_array($role, ['vendeur', 'gerant'], true)) {
        $erreurs[] = "Le rôle choisi est invalide.";
    }

    // 5. Si aucune erreur n'a été détectée, on insère l'utilisateur
    if (empty($erreurs)) {
        /**
         * POURQUOI password_hash() ?
         * On ne stocke JAMAIS de mot de passe en clair dans la base de données.
         * password_hash avec PASSWORD_DEFAULT utilise actuellement un algorithme bcrypt fort
         * avec un sel (salt) généré aléatoirement. Même si la base de données fuité,
         * les mots de passe des utilisateurs restent indéchiffrables.
         */
        $hash = password_hash($mot_de_passe, PASSWORD_DEFAULT);

        try {
            $gerant_id_rattache = ($role === 'vendeur') ? (int)$_SESSION['user_id'] : null;
            $sql_insert = "INSERT INTO utilisateurs (nom, login, mot_de_passe, role, gerant_id, actif) 
                           VALUES (:nom, :login, :mot_de_passe, :role, :gerant_id, 1)";
            $stmt_insert = $pdo->prepare($sql_insert);
            $stmt_insert->execute([
                ':nom'          => $nom,
                ':login'        => $login,
                ':mot_de_passe' => $hash,
                ':role'         => $role,
                ':gerant_id'    => $gerant_id_rattache
            ]);

            // Audit dans journal_actions
            $nouvel_user_id = (int)$pdo->lastInsertId();
            enregistrer_action($pdo, 'creation_utilisateur', "Création du compte « " . $nom . " » (Login: " . $login . ", Rôle: " . $role . ", ID: " . $nouvel_user_id . ")");

            // RÈGLE 5 : Message flash et redirection après POST (Pattern PRG)
            $_SESSION['message_succes'] = "L'utilisateur '$nom' a été créé avec succès.";
            header("Location: " . BASE_URL . "utilisateurs/liste.php");
            exit;
        } catch (PDOException $e) {
            // Gestion de l'erreur au cas où une contrainte d'unicité serait violée au même instant
            $erreurs[] = "Une erreur est survenue lors de l'enregistrement de l'utilisateur.";
        }
    }
}

$titre_page = "Ajouter un utilisateur - Boutique";
require_once __DIR__ . '/../includes/header.php';
?>

<div class="carte" style="max-width: 600px; margin: 0 auto;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
        <h2 class="carte-titre" style="margin-bottom: 0;">➕ Nouvel utilisateur</h2>
        <a href="<?= BASE_URL ?>utilisateurs/liste.php" class="btn btn-sm btn-secondaire">
            ⬅️ Retour à la liste
        </a>
    </div>

    <!-- Affichage groupé de toutes les erreurs de validation -->
    <?php if (!empty($erreurs)): ?>
        <div class="alerte">
            <strong>Veuillez corriger les erreurs suivantes :</strong>
            <ul style="margin-top: 8px; margin-left: 20px;">
                <?php foreach ($erreurs as $erreur): ?>
                    <li><?= htmlspecialchars($erreur) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <!-- Formulaire d'ajout : on conserve les valeurs saisies pour ne pas forcer l'utilisateur à tout retaper -->
    <form action="<?= BASE_URL ?>utilisateurs/ajouter.php" method="POST">
        <div class="groupe-formulaire">
            <label for="nom">Nom complet :</label>
            <input type="text" id="nom" name="nom" required 
                   value="<?= htmlspecialchars($nom) ?>" 
                   placeholder="Ex: Kouamé Jean">
            <small style="color: var(--couleur-texte-secondaire);">Au moins 3 caractères.</small>
        </div>

        <div class="groupe-formulaire">
            <label for="login">Identifiant de connexion (login) :</label>
            <input type="text" id="login" name="login" required 
                   value="<?= htmlspecialchars($login) ?>" 
                   placeholder="Ex: jean2026">
            <small style="color: var(--couleur-texte-secondaire);">Unique pour chaque compte, au moins 3 caractères.</small>
        </div>

        <div class="groupe-formulaire">
            <label for="mot_de_passe">Mot de passe :</label>
            <input type="password" id="mot_de_passe" name="mot_de_passe" required 
                   placeholder="Au moins 8 caractères">
            <small style="color: var(--couleur-texte-secondaire);">Sera crypté automatiquement avec password_hash().</small>
        </div>

        <div class="groupe-formulaire">
            <label for="role">Rôle de l'utilisateur :</label>
            <select id="role" name="role" required>
                <option value="vendeur" <?= $role === 'vendeur' ? 'selected' : '' ?>>🛒 Vendeur (Encaissement et consultation)</option>
                <option value="gerant" <?= $role === 'gerant' ? 'selected' : '' ?>>⭐ Gérant (Tous les droits d'administration)</option>
            </select>
            <small style="color: var(--couleur-texte-secondaire);">
                Conformément à RG8, seuls les gérants peuvent gérer les utilisateurs, les prix et le stock.
            </small>
        </div>

        <div style="display: flex; gap: 10px; margin-top: 20px;">
            <button type="submit" class="btn btn-primaire" style="flex: 1;">
                💾 Enregistrer l'utilisateur
            </button>
            <a href="<?= BASE_URL ?>utilisateurs/liste.php" class="btn btn-secondaire">
                Annuler
            </a>
        </div>
    </form>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
