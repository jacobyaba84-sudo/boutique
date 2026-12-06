<?php
/**
 * ====================================================================
 * FICHIER : stock/sortie.php
 * RÔLE : Formulaire et traitement des sorties de stock manuelles
 *        (casse, péremption, avarie, vol, perte, ajustement d'inventaire).
 * ====================================================================
 * Pourquoi ce fichier utilise-t-il une TRANSACTION PDO ?
 * Contrairement aux ventes automatiques, ces sorties reflètent des incidents
 * physiques en boutique. Deux opérations doivent réussir simultanément :
 * 1. Décrémenter la quantité physique dans 'produits'
 * 2. Enregistrer la sortie avec son motif explicite dans 'mouvements_stock' (RG9)
 * 3. Consigner l'incident dans 'journal_actions' pour l'audit du gérant.
 */

// RÈGLE 7 : Contrôle de session
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

$produit_id_selectionne = (int) ($_GET['produit_id'] ?? $_POST['produit_id'] ?? 0);
$erreurs = [];

// Chargement des produits actifs et non supprimés ayant au moins 1 unité en stock
$sql_produits = "SELECT id, nom, stock, seuil 
                 FROM produits 
                 WHERE actif = 1 AND supprime = 0 AND stock > 0 
                 ORDER BY nom ASC";
$stmt_produits = $pdo->prepare($sql_produits);
$stmt_produits->execute();
$produits_disponibles = $stmt_produits->fetchAll();

// Traitement de la sortie de stock manuelle en POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $produit_id = (int) ($_POST['produit_id'] ?? 0);
    $quantite   = (int) ($_POST['quantite'] ?? 0);
    $motif_type = trim($_POST['motif_type'] ?? '');
    $precision  = trim($_POST['precision_motif'] ?? '');

    // 1. Validation serveur
    if ($produit_id <= 0) {
        $erreurs[] = "Veuillez sélectionner un produit valide.";
    }

    if ($quantite <= 0) {
        $erreurs[] = "La quantité retirée doit être un nombre entier strictement supérieur à 0.";
    }

    if ($motif_type === '') {
        $erreurs[] = "Le motif de la sortie de stock est obligatoire (casse, péremption, etc.).";
    }

    // Construction du motif complet
    $motif_final = $motif_type;
    if ($precision !== '') {
        $motif_final .= " - " . $precision;
    }

    if (empty($erreurs)) {
        try {
            $pdo->beginTransaction();

            // Vérification du stock actuel avec verrou FOR UPDATE
            $sql_verif = "SELECT id, nom, stock FROM produits WHERE id = :id AND supprime = 0 FOR UPDATE";
            $stmt_verif = $pdo->prepare($sql_verif);
            $stmt_verif->execute([':id' => $produit_id]);
            $prod = $stmt_verif->fetch();

            if (!$prod) {
                throw new Exception("Ce produit n'existe pas ou a été supprimé.");
            }

            $stock_actuel = (int)$prod['stock'];
            if ($quantite > $stock_actuel) {
                throw new Exception("Stock insuffisant pour « " . $prod['nom'] . " » : vous demandez de retirer " . $quantite . " unité(s), mais il n'en reste que " . $stock_actuel . " en rayon.");
            }

            // Décrémentation du stock
            $sql_up = "UPDATE produits SET stock = stock - :quantite WHERE id = :id";
            $stmt_up = $pdo->prepare($sql_up);
            $stmt_up->execute([
                ':quantite' => $quantite,
                ':id'       => $produit_id
            ]);

            // Enregistrement dans le journal des mouvements_stock (RG9)
            $sql_mvt = "INSERT INTO mouvements_stock (produit_id, type, quantite, motif) 
                        VALUES (:produit_id, 'sortie', :quantite, :motif)";
            $stmt_mvt = $pdo->prepare($sql_mvt);
            $stmt_mvt->execute([
                ':produit_id' => $produit_id,
                ':quantite'   => $quantite,
                ':motif'      => $motif_final
            ]);

            $nouveau_stock = $stock_actuel - $quantite;

            $pdo->commit();

            // Traçabilité dans journal_actions
            $details_audit = "Sortie manuelle de " . $quantite . " unité(s) pour « " . $prod['nom'] . " » (ID: " . $produit_id . ") - Motif: " . $motif_final . " - Nouveau stock: " . $nouveau_stock;
            enregistrer_action($pdo, 'sortie_stock_manuelle', $details_audit);

            $_SESSION['message_succes'] = "Sortie enregistrée pour « " . $prod['nom'] . " » : -" . $quantite . " unité(s). Nouveau stock = " . $nouveau_stock . " unité(s).";
            header("Location: " . BASE_URL . "stock/sortie.php?produit_id=" . $produit_id);
            exit;

        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Erreur sortie stock manuelle : " . $e->getMessage());
            $erreurs[] = $e->getMessage();
        }
    }
}

$titre_page = "Sortie manuelle de stock - Boutique";
require_once __DIR__ . '/../includes/header.php';
?>

<div class="carte" style="max-width: 650px; margin: 0 auto;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
        <h2 class="carte-titre" style="margin-bottom: 0;">📤 Déclarer une sortie de stock</h2>
        <a href="<?= BASE_URL ?>stock/index.php" class="btn btn-sm btn-secondaire">
            ⬅️ Retour au stock
        </a>
    </div>

    <p style="color: var(--couleur-texte-secondaire); margin-bottom: 20px;">
        Ce formulaire permet de retirer des articles du stock pour des raisons autres qu'une vente au comptoir
        (casse, date de péremption dépassée, marchandise avariée, perte ou vol).
    </p>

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

    <form action="<?= BASE_URL ?>stock/sortie.php" method="POST">
        <div class="groupe-formulaire">
            <label for="produit_id">Produit concerné : *</label>
            <select id="produit_id" name="produit_id" required>
                <option value="">-- Sélectionnez un produit avec stock disponible --</option>
                <?php foreach ($produits_disponibles as $p): ?>
                    <option value="<?= (int)$p['id'] ?>" <?= ((int)$p['id'] === $produit_id_selectionne) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($p['nom']) ?> (Stock actuel : <?= (int)$p['stock'] ?> unité(s))
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="groupe-formulaire">
            <label for="quantite">Quantité à déduire du stock : *</label>
            <input type="number" id="quantite" name="quantite" min="1" step="1" required 
                   placeholder="Ex: 1, 2, 5...">
            <small style="color: var(--couleur-texte-secondaire);">Doit être inférieure ou égale au stock actuellement disponible.</small>
        </div>

        <div class="groupe-formulaire">
            <label for="motif_type">Motif obligatoire de la sortie : *</label>
            <select id="motif_type" name="motif_type" required>
                <option value="">-- Choisissez un motif --</option>
                <option value="Casse / Bouteille brisée">💥 Casse / Bouteille ou boîte brisée</option>
                <option value="Péremption / Date dépassée">⏳ Péremption / Date dépassée</option>
                <option value="Avarie / Marchandise abîmée">📦 Avarie / Marchandise abîmée ou pourrie</option>
                <option value="Perte / Vol constaté">🔍 Perte / Vol constaté</option>
                <option value="Consommation interne boutique">☕ Consommation interne boutique</option>
                <option value="Ajustement d'inventaire négatif">📝 Ajustement d'inventaire négatif</option>
                <option value="Autre motif">❓ Autre motif</option>
            </select>
        </div>

        <div class="groupe-formulaire">
            <label for="precision_motif">Précisions complémentaires (facultatif) :</label>
            <input type="text" id="precision_motif" name="precision_motif" 
                   placeholder="Ex: Paquet tombé de l'étagère, carton humide...">
        </div>

        <div style="display: flex; gap: 10px; margin-top: 24px;">
            <button type="submit" class="btn btn-danger" style="flex: 1;" 
                    onclick="return confirm('Confirmez-vous cette sortie manuelle de stock ? Cette opération décrémentera immédiatement le stock disponible.');">
                📤 Valider la sortie de stock
            </button>
            <a href="<?= BASE_URL ?>stock/mouvements.php" class="btn btn-secondaire">
                Historique des mouvements
            </a>
        </div>
    </form>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
