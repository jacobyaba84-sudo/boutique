<?php
/**
 * ====================================================================
 * FICHIER : produits/modifier.php
 * RÔLE : Formulaire et traitement de modification d'un produit existant.
 * ACCÈS : Vendeurs et gérants (avec restrictions strictes de prix pour vendeur).
 * ====================================================================
 * Pourquoi cette restriction de prix (RG8) ?
 * Dans la gestion d'une boutique de quartier, le vendeur n'a pas le droit
 * de fixer ou de changer les tarifs. Seul le gérant décide des prix.
 * Si un vendeur tente de falsifier la requête POST pour altérer le prix,
 * le serveur ignore sa valeur et conserve l'ancien prix intact.
 */

// RÈGLE 7 : Contrôle de session
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

// RÈGLE 2 : Requête préparée pour charger le produit (non supprimé)
$sql = "SELECT id, nom, categorie, prix_achat, prix_vente, stock, seuil, actif, supprime 
        FROM produits 
        WHERE id = :id AND supprime = 0 
        LIMIT 1";
$stmt = $pdo->prepare($sql);
$stmt->execute([':id' => $id]);
$produit = $stmt->fetch();

if (!$produit) {
    header("Location: " . BASE_URL . "produits/liste.php?msg=" . urlencode("Produit introuvable."));
    exit;
}

$est_gerant = ($_SESSION['role'] === 'gerant');
$erreurs = [];

$nom        = $produit['nom'];
$categorie  = $produit['categorie'] ?? '';
$prix_achat = $produit['prix_achat'] !== null ? (string)$produit['prix_achat'] : '';
$prix_vente = (string)$produit['prix_vente'];
$seuil      = (string)$produit['seuil'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom        = trim($_POST['nom'] ?? '');
    $categorie  = trim($_POST['categorie'] ?? '');
    $prix_achat = trim($_POST['prix_achat'] ?? '');
    $seuil      = trim($_POST['seuil'] ?? '');

    // 1. GESTION DU PRIX SELON RG8 :
    // Si c'est un gérant, on lit le prix soumis. Si c'est un vendeur, on force l'ancien prix de la base.
    if ($est_gerant) {
        $prix_vente = trim($_POST['prix_vente'] ?? '');
        if (!is_numeric($prix_vente) || (int)$prix_vente <= 0) {
            $erreurs[] = "Le prix de vente doit être strictement supérieur à 0 FCFA.";
        }
        $prix_vente_final = (int)$prix_vente;
    } else {
        // Sécurité côté serveur : on ignore toute valeur injectée par un vendeur
        $prix_vente_final = (int)$produit['prix_vente'];
    }

    // 2. VALIDATION DES AUTRES CHAMPS
    if ($nom === '') {
        $erreurs[] = "Le nom du produit ne peut pas être vide.";
    }

    if (!is_numeric($seuil) || (int)$seuil < 0) {
        $erreurs[] = "Le seuil d'alerte ne peut pas être négatif.";
    }

    $prix_achat_val = ($prix_achat !== '' && is_numeric($prix_achat)) ? (int)$prix_achat : null;
    $seuil_val      = (int)$seuil;

    // 3. MISE À JOUR EN BASE SI VALIDÉ
    if (empty($erreurs)) {
        try {
            $sql_update = "UPDATE produits 
                           SET nom = :nom, categorie = :categorie, prix_achat = :prix_achat, 
                               prix_vente = :prix_vente, seuil = :seuil 
                           WHERE id = :id";
            $stmt_update = $pdo->prepare($sql_update);
            $stmt_update->execute([
                ':nom'        => $nom,
                ':categorie'  => ($categorie !== '' ? $categorie : null),
                ':prix_achat' => $prix_achat_val,
                ':prix_vente' => $prix_vente_final,
                ':seuil'      => $seuil_val,
                ':id'         => $id
            ]);

            // Audit dans journal_actions
            enregistrer_action($pdo, 'modification_produit', "Mise à jour du produit « " . $nom . " » (ID: " . $id . ", Prix: " . formater_fcfa($prix_vente_final) . ", Seuil: " . $seuil_val . ")");

            // RÈGLE 5 : Redirection après POST
            header("Location: " . BASE_URL . "produits/liste.php?msg=" . urlencode("Le produit '$nom' a été mis à jour avec succès."));
            exit;
        } catch (PDOException $e) {
            error_log("Erreur modification produit : " . $e->getMessage());
            $erreurs[] = "Une erreur est survenue lors de la mise à jour du produit.";
        }
    }
}

$titre_page = "Modifier un produit - Boutique";
require_once __DIR__ . '/../includes/header.php';
?>

<div class="carte" style="max-width: 650px; margin: 0 auto;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
        <h2 class="carte-titre" style="margin-bottom: 0;">✏️ Modifier le produit</h2>
        <a href="<?= BASE_URL ?>produits/liste.php" class="btn btn-sm btn-secondaire">
            ⬅️ Retour au catalogue
        </a>
    </div>

    <?php if (!empty($erreurs)): ?>
        <div class="alerte">
            <strong>Erreurs rencontrées :</strong>
            <ul style="margin-top: 8px; margin-left: 20px;">
                <?php foreach ($erreurs as $err): ?>
                    <li><?= htmlspecialchars($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form action="<?= BASE_URL ?>produits/modifier.php?id=<?= $id ?>" method="POST">
        <input type="hidden" name="id" value="<?= $id ?>">

        <div class="groupe-formulaire">
            <label for="nom">Désignation du produit : *</label>
            <input type="text" id="nom" name="nom" required 
                   value="<?= htmlspecialchars($nom) ?>">
        </div>

        <div class="groupe-formulaire">
            <label for="categorie">Catégorie :</label>
            <input type="text" id="categorie" name="categorie" 
                   value="<?= htmlspecialchars($categorie) ?>">
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
            <div class="groupe-formulaire">
                <label for="prix_achat">Prix d'achat unitaire (FCFA) :</label>
                <input type="number" id="prix_achat" name="prix_achat" min="0" step="1" 
                       value="<?= htmlspecialchars($prix_achat) ?>" 
                       <?= !$est_gerant ? 'readonly style="background-color: #f3f4f6;"' : '' ?>>
                <?php if (!$est_gerant): ?>
                    <small style="color: var(--couleur-texte-secondaire);">Visible par le vendeur, modifiable uniquement par le gérant.</small>
                <?php endif; ?>
            </div>

            <div class="groupe-formulaire">
                <label for="prix_vente">Prix de vente unitaire (FCFA) : *</label>
                <!-- RÈGLE RG8 : Le vendeur ne peut pas modifier le prix de vente (lecture seule) -->
                <?php if ($est_gerant): ?>
                    <input type="number" id="prix_vente" name="prix_vente" min="1" step="1" required 
                           value="<?= htmlspecialchars($prix_vente) ?>">
                    <small style="color: var(--couleur-texte-secondaire);">Vous êtes gérant : vous pouvez modifier le prix.</small>
                <?php else: ?>
                    <input type="text" value="<?= htmlspecialchars(formater_fcfa((int)$prix_vente)) ?>" readonly 
                           style="background-color: #f3f4f6; cursor: not-allowed; font-weight: bold;">
                    <small style="color: var(--couleur-alerte);">
                        🔒 Règle RG8 : Seul le gérant a le droit de modifier le prix de vente.
                    </small>
                <?php endif; ?>
            </div>
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
            <div class="groupe-formulaire">
                <label>Stock actuel :</label>
                <input type="text" value="<?= (int)$produit['stock'] ?> unité(s)" disabled 
                       style="background-color: #f3f4f6; font-weight: bold;">
                <small style="color: var(--couleur-texte-secondaire);">
                    Pour ajuster le stock, utilisez le module <a href="<?= BASE_URL ?>stock/entree.php?produit_id=<?= $id ?>">Réapprovisionnement</a> (RG9).
                </small>
            </div>

            <div class="groupe-formulaire">
                <label for="seuil">Seuil d'alerte : *</label>
                <input type="number" id="seuil" name="seuil" min="0" step="1" required 
                       value="<?= htmlspecialchars($seuil) ?>">
                <small style="color: var(--couleur-texte-secondaire);">Déclenche l'alerte de stock (RG4).</small>
            </div>
        </div>

        <div style="display: flex; gap: 10px; margin-top: 24px;">
            <button type="submit" class="btn btn-primaire" style="flex: 1;">
                💾 Enregistrer les modifications
            </button>
            <a href="<?= BASE_URL ?>produits/liste.php" class="btn btn-secondaire">
                Annuler
            </a>
        </div>
    </form>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
