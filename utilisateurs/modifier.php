<?php
/**
 * ====================================================================
 * FICHIER : utilisateurs/modifier.php
 * RÔLE : Formulaire et traitement de modification d'un utilisateur existant.
 * ACCÈS : Réservé exclusivement au gérant (RG8).
 * ====================================================================
 * Pourquoi ce fichier existe-t-il ?
 * Il permet au gérant de modifier les informations d'un compte (nom,
 * rôle, statut actif/désactivé) et de réinitialiser son mot de passe
 * si besoin.
 */

// RÈGLE 7 & RG8 : Contrôle d'accès strict en première ligne
require_once __DIR__ . '/../includes/auth.php';
exiger_role('gerant');

// Inclusion de la connexion et des fonctions
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

// Récupération sécurisée de l'ID passé en URL ou en POST
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

// RÈGLE 2 : Requête préparée pour charger l'utilisateur ciblé
$sql = "SELECT id, nom, login, role, gerant_id, actif FROM utilisateurs WHERE id = :id LIMIT 1";
$stmt = $pdo->prepare($sql);
$stmt->execute([':id' => $id]);
$utilisateur = $stmt->fetch();

// Si l'utilisateur n'existe pas en base, redirection avec message d'erreur
if (!$utilisateur) {
    $_SESSION['message_erreur'] = "Utilisateur introuvable.";
    header("Location: " . BASE_URL . "utilisateurs/liste.php");
    exit;
}

// Contrôle strict : le gérant ne peut modifier que son propre compte ou ses vendeurs rattachés
$mon_id = (int) $_SESSION['user_id'];
if ((int)$utilisateur['id'] !== $mon_id && (int)$utilisateur['gerant_id'] !== $mon_id) {
    http_response_code(403);
    die("Accès refusé : vous ne pouvez gérer que vos propres vendeurs.");
}

// Détection : est-ce que le gérant connecté est en train de modifier son propre compte ?
$est_soi_meme = ($id === (int)$_SESSION['user_id']);

$erreurs = [];
$nom = $utilisateur['nom'];
$role = $utilisateur['role'];
$actif = (int) $utilisateur['actif'];

// Traitement de la modification lors de la soumission en POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom = trim($_POST['nom'] ?? '');
    $role = $_POST['role'] ?? 'vendeur';
    // Si la case à cocher 'actif' est cochée, elle envoie "1", sinon elle n'est pas présente dans $_POST
    $actif = isset($_POST['actif']) ? 1 : 0;
    $nouveau_mdp = $_POST['nouveau_mot_de_passe'] ?? '';

    // RÈGLE DE SÉCURITÉ MÉTIER : Un gérant ne peut pas se désactiver lui-même
    if ($est_soi_meme && $actif === 0) {
        $erreurs[] = "Règle de sécurité : Vous ne pouvez pas désactiver votre propre compte administrateur.";
        $actif = 1; // Rétablit l'état actif
    }

    // Un gérant ne peut pas retirer son propre rôle gérant (pour ne pas s'enfermer dehors)
    if ($est_soi_meme && $role !== 'gerant') {
        $erreurs[] = "Vous ne pouvez pas retirer votre propre rôle de gérant.";
        $role = 'gerant';
    }

    // 1. Validation du nom
    if (mb_strlen($nom) < 3) {
        $erreurs[] = "Le nom doit comporter au moins 3 caractères.";
    }

    // 2. Validation du rôle
    if (!in_array($role, ['vendeur', 'gerant'], true)) {
        $erreurs[] = "Le rôle choisi est invalide.";
    }

    // 3. Validation du mot de passe (optionnel)
    // S'il est vide, on garde l'ancien. S'il est rempli, il doit faire au moins 8 caractères.
    if ($nouveau_mdp !== '' && strlen($nouveau_mdp) < 8) {
        $erreurs[] = "Le nouveau mot de passe doit comporter au moins 8 caractères (laissez vide pour conserver le mot de passe actuel).";
    }

    // 4. Si aucune erreur, on procède à la mise à jour
    if (empty($erreurs)) {
        if ($nouveau_mdp !== '') {
            // Modification AVEC changement de mot de passe haché
            $hash = password_hash($nouveau_mdp, PASSWORD_DEFAULT);
            $sql_update = "UPDATE utilisateurs 
                           SET nom = :nom, role = :role, actif = :actif, mot_de_passe = :mot_de_passe 
                           WHERE id = :id";
            $stmt_update = $pdo->prepare($sql_update);
            $stmt_update->execute([
                ':nom'          => $nom,
                ':role'         => $role,
                ':actif'        => $actif,
                ':mot_de_passe' => $hash,
                ':id'           => $id
            ]);
        } else {
            // Modification SANS toucher au mot de passe existant
            $sql_update = "UPDATE utilisateurs 
                           SET nom = :nom, role = :role, actif = :actif 
                           WHERE id = :id";
            $stmt_update = $pdo->prepare($sql_update);
            $stmt_update->execute([
                ':nom'   => $nom,
                ':role'  => $role,
                ':actif' => $actif,
                ':id'    => $id
            ]);
        }

        // Si l'utilisateur connecté a modifié son propre nom, on met à jour la session
        if ($est_soi_meme) {
            $_SESSION['nom'] = $nom;
            $_SESSION['utilisateur_nom'] = $nom;
        }

        // Audit dans journal_actions
        $mdp_info = ($nouveau_mdp !== '') ? ' (mot de passe réinitialisé)' : '';
        enregistrer_action($pdo, 'modification_utilisateur', "Mise à jour du compte « " . $nom . " » (Login: " . $utilisateur['login'] . ", Rôle: " . $role . ", Actif: " . $actif . ")" . $mdp_info);

        // RÈGLE 5 : Message flash et redirection après modification
        $_SESSION['message_succes'] = "L'utilisateur '$nom' a été mis à jour avec succès.";
        header("Location: " . BASE_URL . "utilisateurs/liste.php");
        exit;
    }
}

$titre_page = "Modifier un utilisateur - Boutique";
require_once __DIR__ . '/../includes/header.php';
?>

<div class="carte" style="max-width: 600px; margin: 0 auto;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
        <h2 class="carte-titre" style="margin-bottom: 0;">✏️ Modifier l'utilisateur</h2>
        <a href="<?= BASE_URL ?>utilisateurs/liste.php" class="btn btn-sm btn-secondaire">
            ⬅️ Retour à la liste
        </a>
    </div>

    <!-- Affichage des erreurs si présentes -->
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

    <form action="<?= BASE_URL ?>utilisateurs/modifier.php?id=<?= $id ?>" method="POST">
        <input type="hidden" name="id" value="<?= $id ?>">

        <!-- L'identifiant (login) est unique et sert de clé technique, on ne le change pas -->
        <div class="groupe-formulaire">
            <label>Identifiant (login) :</label>
            <input type="text" value="<?= htmlspecialchars($utilisateur['login']) ?>" disabled 
                   style="background-color: #f3f4f6; cursor: not-allowed;">
            <small style="color: var(--couleur-texte-secondaire);">L'identifiant de connexion ne peut pas être modifié.</small>
        </div>

        <div class="groupe-formulaire">
            <label for="nom">Nom complet :</label>
            <input type="text" id="nom" name="nom" required 
                   value="<?= htmlspecialchars($nom) ?>">
        </div>

        <div class="groupe-formulaire">
            <label for="role">Rôle :</label>
            <select id="role" name="role" required <?= $est_soi_meme ? 'disabled' : '' ?>>
                <option value="vendeur" <?= $role === 'vendeur' ? 'selected' : '' ?>>🛒 Vendeur</option>
                <option value="gerant" <?= $role === 'gerant' ? 'selected' : '' ?>>⭐ Gérant</option>
            </select>
            <?php if ($est_soi_meme): ?>
                <!-- Champ caché pour conserver le rôle si le select est désactivé -->
                <input type="hidden" name="role" value="gerant">
                <small style="color: var(--couleur-texte-secondaire);">Vous ne pouvez pas modifier votre propre rôle.</small>
            <?php endif; ?>
        </div>

        <div class="groupe-formulaire">
            <label for="nouveau_mot_de_passe">Nouveau mot de passe (optionnel) :</label>
            <input type="password" id="nouveau_mot_de_passe" name="nouveau_mot_de_passe" 
                   placeholder="Laissez vide pour conserver l'actuel">
            <small style="color: var(--couleur-texte-secondaire);">Remplir uniquement si vous souhaitez réinitialiser son mot de passe (min. 8 caractères).</small>
        </div>

        <!-- RÈGLE MÉTIER : Activation / Désactivation -->
        <div class="groupe-formulaire" style="background: #f9fafb; padding: 12px; border-radius: var(--rayon); border: 1px solid var(--bordure);">
            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; margin-bottom: 0;">
                <input type="checkbox" name="actif" value="1" <?= $actif === 1 ? 'checked' : '' ?> 
                       <?= $est_soi_meme ? 'disabled' : '' ?> style="width: auto; height: 18px; transform: scale(1.2);">
                <span><strong>Compte actif</strong> (autorisé à se connecter)</span>
            </label>
            <?php if ($est_soi_meme): ?>
                <input type="hidden" name="actif" value="1">
                <small style="display: block; margin-top: 6px; color: var(--couleur-texte-secondaire);">
                    🔒 Vous ne pouvez pas désactiver votre propre compte.
                </small>
            <?php else: ?>
                <small style="display: block; margin-top: 6px; color: var(--couleur-texte-secondaire);">
                    Décocher cette case désactive le compte sans supprimer son historique de ventes.
                </small>
            <?php endif; ?>
        </div>

        <div style="display: flex; gap: 10px; margin-top: 24px;">
            <button type="submit" class="btn btn-primaire" style="flex: 1;">
                💾 Enregistrer les modifications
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
