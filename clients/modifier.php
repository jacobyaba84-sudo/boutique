<?php
/**
 * ====================================================================
 * FICHIER : clients/modifier.php
 * RÔLE : Modification des coordonnées d'un client existant.
 * ====================================================================
 */

// RÈGLE 7 : Contrôle de session
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

$stmt = $pdo->prepare("SELECT id, nom, telephone, solde_credit FROM clients WHERE id = :id AND supprime = 0 LIMIT 1");
$stmt->execute([':id' => $id]);
$client = $stmt->fetch();

if (!$client) {
    $_SESSION['message_erreur'] = "Client introuvable.";
    header("Location: " . BASE_URL . "clients/liste.php");
    exit;
}

$erreurs = [];
$nom = $client['nom'];
$telephone = $client['telephone'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom       = trim($_POST['nom'] ?? '');
    $telephone = preg_replace('/\s+/', '', trim($_POST['telephone'] ?? ''));

    if (mb_strlen($nom) < 2) {
        $erreurs[] = "Le nom du client doit comporter au moins 2 caractères.";
    }

    if ($telephone !== '' && mb_strlen($telephone) > 10) {
        $erreurs[] = "Le numéro de téléphone ne doit pas dépasser 10 chiffres.";
    }

    if (empty($erreurs)) {
        $sql_up = "UPDATE clients SET nom = :nom, telephone = :tel WHERE id = :id";
        $pdo->prepare($sql_up)->execute([
            ':nom' => $nom,
            ':tel' => ($telephone !== '' ? $telephone : null),
            ':id'  => $id
        ]);

        enregistrer_action($pdo, 'modification_client', "Mise à jour du client « $nom » (ID: $id)");

        $_SESSION['message_succes'] = "Le client « $nom » a été mis à jour.";
        header("Location: " . BASE_URL . "clients/liste.php");
        exit;
    }
}

$titre_page = "Modifier un client - Boutique";
require_once __DIR__ . '/../includes/header.php';
?>

<div class="carte" style="max-width: 550px; margin: 0 auto;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
        <h2 class="carte-titre" style="margin-bottom: 0;">✏️ Modifier le client</h2>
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

    <form action="<?= BASE_URL ?>clients/modifier.php?id=<?= $id ?>" method="POST">
        <input type="hidden" name="id" value="<?= $id ?>">

        <div class="groupe-formulaire">
            <label for="nom">Nom complet du client : *</label>
            <input type="text" id="nom" name="nom" required value="<?= htmlspecialchars($nom) ?>">
        </div>

        <div class="groupe-formulaire">
            <label for="telephone">Téléphone (10 chiffres max) :</label>
            <input type="text" id="telephone" name="telephone" maxlength="10" value="<?= htmlspecialchars($telephone) ?>">
        </div>

        <div class="groupe-formulaire">
            <label>Solde crédit actuel :</label>
            <input type="text" value="<?= htmlspecialchars(formater_fcfa((int)$client['solde_credit'])) ?>" disabled style="background: #f3f4f6; font-weight: bold;">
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
