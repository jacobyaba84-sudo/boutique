<?php
/**
 * ====================================================================
 * FICHIER : clients/ajouter.php
 * RÔLE : Formulaire d'ajout d'un nouveau client dans la base.
 * ====================================================================
 */

// RÈGLE 7 : Contrôle de session
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

$erreurs = [];
$nom = '';
$telephone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom       = trim($_POST['nom'] ?? '');
    $telephone = preg_replace('/\s+/', '', trim($_POST['telephone'] ?? ''));

    if (mb_strlen($nom) < 2) {
        $erreurs[] = "Le nom du client doit comporter au moins 2 caractères.";
    }

    if ($telephone !== '' && mb_strlen($telephone) > 10) {
        $erreurs[] = "Le numéro de téléphone ne doit pas dépasser 10 chiffres (ex: 0707000001).";
    }

    if (empty($erreurs)) {
        try {
            $sql = "INSERT INTO clients (nom, telephone, solde_credit, supprime) VALUES (:nom, :tel, 0, 0)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':nom' => $nom,
                ':tel' => ($telephone !== '' ? $telephone : null)
            ]);

            $nouvel_id = (int)$pdo->lastInsertId();
            enregistrer_action($pdo, 'creation_client', "Création du client « $nom » (ID: $nouvel_id)");

            $_SESSION['message_succes'] = "Le client « $nom » a été enregistré avec succès.";
            header("Location: " . BASE_URL . "clients/liste.php");
            exit;
        } catch (PDOException $e) {
            error_log("Erreur ajout client : " . $e->getMessage());
            $erreurs[] = "Erreur lors de l'enregistrement du client.";
        }
    }
}

$titre_page = "Nouveau client - Boutique";
require_once __DIR__ . '/../includes/header.php';
?>

<div class="carte" style="max-width: 550px; margin: 0 auto;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
        <h2 class="carte-titre" style="margin-bottom: 0;">➕ Ajouter un client</h2>
        <a href="<?= BASE_URL ?>clients/liste.php" class="btn btn-sm btn-secondaire">⬅️ Retour</a>
    </div>

    <?php if (!empty($erreurs)): ?>
        <div class="alerte">
            <ul style="margin-left: 18px;">
                <?php foreach ($erreurs as $err): ?>
                    <li><?= htmlspecialchars($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form action="<?= BASE_URL ?>clients/ajouter.php" method="POST">
        <div class="groupe-formulaire">
            <label for="nom">Nom complet du client : *</label>
            <input type="text" id="nom" name="nom" required autofocus
                   value="<?= htmlspecialchars($nom) ?>" placeholder="Ex: Mme Kouadio">
        </div>

        <div class="groupe-formulaire">
            <label for="telephone">Téléphone (10 chiffres, facultatif) :</label>
            <input type="text" id="telephone" name="telephone" maxlength="10"
                   value="<?= htmlspecialchars($telephone) ?>" placeholder="Ex: 0707000001">
        </div>

        <div style="display: flex; gap: 10px; margin-top: 20px;">
            <button type="submit" class="btn btn-primaire" style="flex: 1;">💾 Enregistrer</button>
            <a href="<?= BASE_URL ?>clients/liste.php" class="btn btn-secondaire">Annuler</a>
        </div>
    </form>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
