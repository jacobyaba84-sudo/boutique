<?php
require_once __DIR__ . '/config/mail.php';

/**
 * ====================================================================
 * FICHIER : profil.php
 * RÔLE : Espace personnel de l'utilisateur connecté pour gérer son e-mail,
 *        activer/désactiver la double authentification (2FA par e-mail)
 *        et consulter l'état de liaison OAuth Google.
 * ====================================================================
 */

// RÈGLE 7 : Contrôle de session
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/fonctions.php';


$user_id = (int) $_SESSION['user_id'];
$erreurs = [];

// Chargement des informations actuelles
$sql = "SELECT id, nom, login, email, role, double_auth_active, auth_provider, google_sub 
        FROM utilisateurs 
        WHERE id = :id 
        LIMIT 1";
$stmt = $pdo->prepare($sql);
$stmt->execute([':id' => $user_id]);
$utilisateur = $stmt->fetch();

if (!$utilisateur) {
    header("Location: " . BASE_URL . "logout.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $double_auth = isset($_POST['double_auth_active']) ? 1 : 0;

    // Validation de l'e-mail (obligatoire si la 2FA est activée)
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erreurs[] = "L'adresse e-mail saisie n'est pas valide.";
    }

    if ($double_auth === 1 && $email === '') {
        $erreurs[] = "Vous devez renseigner une adresse e-mail valide pour activer la double authentification (2FA).";
    }

    // Vérification d'unicité de l'e-mail si renseigné
    if (empty($erreurs) && $email !== '') {
        $stmt_chk = $pdo->prepare("SELECT id FROM utilisateurs WHERE email = :email AND id != :id LIMIT 1");
        $stmt_chk->execute([':email' => $email, ':id' => $user_id]);
        if ($stmt_chk->fetch()) {
            $erreurs[] = "Cette adresse e-mail est déjà utilisée par un autre compte.";
        }
    }

    if (empty($erreurs)) {
        $sql_up = "UPDATE utilisateurs 
                   SET email = :email, double_auth_active = :double_auth 
                   WHERE id = :id";
        $pdo->prepare($sql_up)->execute([
            ':email'       => ($email !== '' ? $email : null),
            ':double_auth' => $double_auth,
            ':id'          => $user_id
        ]);

        enregistrer_action(
            $pdo,
            'modification_profil',
            "Mise à jour profil (e-mail: " . ($email ?: 'aucun') . ", 2FA: " . ($double_auth ? 'activée' : 'désactivée') . ")"
        );

        $_SESSION['message_succes'] = "Vos paramètres de sécurité et de profil ont été enregistrés.";
        
        // php mailer 





    // Expéditeur et destinataire
    
    $mail->addAddress($email, '');

    // Contenu
    try{ 
        $mail->isHTML(true);
    $mail->Subject = 'Confirmation de votre demande';
    $mail->Body    = '<h3>Bonjour,</h3><p>Votre demande a bien été enregistrée.</p>';
    $mail->AltBody = 'Bonjour, votre demande a bien été enregistrée.';

    $mail->send();
    echo 'Mail envoyé avec succès';
} catch (Exception $e) {
    echo "Erreur d'envoi : {$mail->ErrorInfo}";
}
        
        header("Location: " . BASE_URL . "profil.php");
        exit;
    }

    // Conservation des valeurs saisies en cas d'erreur
    $utilisateur['email'] = $email;
    $utilisateur['double_auth_active'] = $double_auth;
}

$titre_page = "Mon profil & Sécurité - Boutique";
require_once __DIR__ . '/includes/header.php';


?>

<div class="carte" style="max-width: 650px; margin: 0 auto;">
    <h2 class="carte-titre">🔐 Mon profil &amp; Sécurité du compte</h2>

    <?php if (!empty($erreurs)): ?>
        <div class="alerte">
            <ul style="margin-left: 18px;">
                <?php foreach ($erreurs as $err): ?>
                    <li><?= htmlspecialchars($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form action="<?= BASE_URL ?>profil.php" method="POST">
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
            <div class="groupe-formulaire">
                <label>Nom complet :</label>
                <input type="text" value="<?= htmlspecialchars($utilisateur['nom']) ?>" disabled style="background: #f3f4f6;">
            </div>
            <div class="groupe-formulaire">
                <label>Identifiant (login) :</label>
                <input type="text" value="<?= htmlspecialchars($utilisateur['login']) ?>" disabled style="background: #f3f4f6;">
            </div>
        </div>

        <div class="groupe-formulaire">
            <label for="email">Adresse e-mail (récupération mot de passe &amp; 2FA) :</label>
            <input type="text" id="email" name="email" 
                   value="<?= htmlspecialchars($utilisateur['email'] ?? '') ?>" 
                   placeholder="Ex: votre.nom@gmail.com">
            <small style="color: var(--couleur-texte-secondaire);">
                Indispensable pour recevoir un lien « Mot de passe oublié » ou les codes 2FA.
            </small>
        </div>

        <div class="groupe-formulaire" style="background: #f8fafc; padding: 14px; border-radius: var(--rayon); border: 1px solid var(--bordure);">
            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; margin-bottom: 0;">
                <input type="checkbox" name="double_auth_active" value="1" 
                       <?= ((int)$utilisateur['double_auth_active'] === 1) ? 'checked' : '' ?>
                       style="width: auto; transform: scale(1.2);">
                <span><strong>Activer la double authentification (2FA par e-mail)</strong></span>
            </label>
            <small style="display: block; margin-top: 6px; color: var(--couleur-texte-secondaire);">
                Si activée, un code à 6 chiffres vous sera envoyé par e-mail à chaque connexion.
                
            </small>
        </div>

        <div class="groupe-formulaire" style="background: #f9fafb; padding: 12px; border-radius: var(--rayon); border: 1px dashed var(--bordure);">
            <strong>Fournisseur d'authentification :</strong>
            <code><?= htmlspecialchars($utilisateur['auth_provider']) ?></code>
            <?php if (!empty($utilisateur['google_sub'])): ?>
                • Compte Google lié
            <?php else: ?>
                • <small style="color: var(--couleur-texte-secondaire);">Prêt pour liaison Google OAuth (<code>google_sub</code> disponible en base)</small>
            <?php endif; ?>
        </div>

        <button type="submit" class="btn btn-primaire btn-large">
            💾 Enregistrer mes préférences
        </button>
    </form>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
