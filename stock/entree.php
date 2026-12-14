<?php
/**
 * ====================================================================
 * FICHIER : stock/entree.php
 * RÔLE : Formulaire et enregistrement des réapprovisionnements de stock.
 * ====================================================================
 * Pourquoi ce fichier utilise-t-il une TRANSACTION PDO (RG9) ?
 * RÈGLE RG9 : Toute entrée de stock doit impérativement incrémenter le
 * stock du produit ET ajouter une ligne dans le journal 'mouvements_stock'.
 * La transaction garantit que ces deux requêtes s'exécutent de façon
 * indissociable. Si le serveur s'arrêtait au milieu, la base annulerait tout !
 */

// RÈGLE 7 : Contrôle de session
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

$produit_id_selectionne = (int) ($_GET['produit_id'] ?? $_POST['produit_id'] ?? 0);
$erreurs = [];

// Récupération de la liste de tous les produits actifs et non supprimés pour la liste déroulante
$sql_produits = "SELECT id, nom, stock, seuil FROM produits WHERE actif = 1 AND supprime = 0 ORDER BY nom ASC";
$stmt_produits = $pdo->prepare($sql_produits);
$stmt_produits->execute();
$produits_actifs = $stmt_produits->fetchAll();

// Traitement du réapprovisionnement en POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $produit_id = (int) ($_POST['produit_id'] ?? 0);
    $quantite   = (int) ($_POST['quantite'] ?? 0);
    $motif      = trim($_POST['motif'] ?? '');
    if ($motif === '') {
        $motif = 'Réapprovisionnement';
    }

    // 1. Validation serveur
    if ($produit_id <= 0) {
        $erreurs[] = "Veuillez sélectionner un produit valide.";
    }

    if ($quantite <= 0) {
        $erreurs[] = "La quantité ajoutée doit être strictement supérieure à 0 unité.";
    }

    // 2. Exécution atomique avec transaction PDO
    if (empty($erreurs)) {
        try {
            $pdo->beginTransaction();

            // A. Incrémentation du stock dans la table produits
            $sql_up = "UPDATE produits SET stock = stock + :quantite WHERE id = :id AND actif = 1";
            $stmt_up = $pdo->prepare($sql_up);
            $stmt_up->execute([
                ':quantite' => $quantite,
                ':id'       => $produit_id
            ]);

            // B. Enregistrement obligatoire dans le journal mouvements_stock (RG9)
            $sql_mvt = "INSERT INTO mouvements_stock (produit_id, type, quantite, motif) 
                        VALUES (:produit_id, 'entree', :quantite, :motif)";
            $stmt_mvt = $pdo->prepare($sql_mvt);
            $stmt_mvt->execute([
                ':produit_id' => $produit_id,
                ':quantite'   => $quantite,
                ':motif'      => $motif
            ]);

            // C. Récupération du nouveau stock et du nom pour le message
            $sql_info = "SELECT nom, stock FROM produits WHERE id = :id";
            $stmt_info = $pdo->prepare($sql_info);
            $stmt_info->execute([':id' => $produit_id]);
            $info = $stmt_info->fetch();

            $pdo->commit();

            // Traçabilité dans le journal des actions
            $details_entree = "Entrée de " . $quantite . " unité(s) pour « " . $info['nom'] . " » (ID: " . $produit_id . ") - Nouveau stock: " . $info['stock'] . " - Motif: " . $motif;
            enregistrer_action($pdo, 'entree_stock', $details_entree);

            // RÈGLE 5 : Message flash et redirection
            $_SESSION['message_succes'] = "Stock mis à jour pour « " . $info['nom'] . " » : +" . $quantite . " unité(s) ajoutée(s). Nouveau stock = " . $info['stock'] . " unité(s).";
            header("Location: " . BASE_URL . "stock/entree.php?produit_id=" . $produit_id);
            exit;

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Erreur réapprovisionnement : " . $e->getMessage());
            $erreurs[] = "Une erreur est survenue lors du réapprovisionnement.";
        }
    }
}

// Chargement des 15 dernières entrées de stock
$sql_dernieres = "SELECT m.date_mvt, m.quantite, m.motif, p.nom AS produit_nom 
                  FROM mouvements_stock m
                  JOIN produits p ON p.id = m.produit_id
                  WHERE m.type = 'entree'
                  ORDER BY m.date_mvt DESC, m.id DESC
                  LIMIT 15";
$dernieres_entrees = $pdo->query($sql_dernieres)->fetchAll();

$titre_page = "Entrées de stock - Boutique";
require_once __DIR__ . '/../includes/header.php';
?>

<div class="carte" style="max-width: 750px; margin: 0 auto 24px auto;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
        <h2 class="carte-titre" style="margin-bottom: 0;">📥 Nouvelle entrée de stock</h2>
        <a href="<?= BASE_URL ?>stock/alertes.php" class="btn btn-sm btn-secondaire">
            ⚠️ Voir les alertes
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

    <form action="<?= BASE_URL ?>stock/entree.php" method="POST">
        <div class="groupe-formulaire">
            <label for="produit_id">Produit à réapprovisionner :</label>
            <select id="produit_id" name="produit_id" required>
                <option value="">-- Sélectionnez un produit --</option>
                <?php foreach ($produits_actifs as $p): ?>
                    <option value="<?= (int)$p['id'] ?>" <?= ((int)$p['id'] === $produit_id_selectionne) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($p['nom']) ?> (Stock actuel : <?= (int)$p['stock'] ?> | Seuil : <?= (int)$p['seuil'] ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="groupe-formulaire">
            <label for="quantite">Quantité reçue (à ajouter au stock) :</label>
            <input type="number" id="quantite" name="quantite" min="1" step="1" required 
                   placeholder="Ex: 20, 50, 100...">
        </div>

        <div class="groupe-formulaire">
            <label for="motif">Commentaire / Motif (Facultatif) :</label>
            <input type="text" id="motif" name="motif" 
                   placeholder="Ex: Réapprovisionnement, Livraison Adjamé... (par défaut : Réapprovisionnement)">
        </div>

        <div style="display: flex; gap: 10px; margin-top: 20px;">
            <button type="submit" class="btn btn-succes" style="flex: 1;">
                ✅ Valider l'entrée en stock
            </button>
            <a href="<?= BASE_URL ?>stock/mouvements.php" class="btn btn-secondaire">
                Historique complet
            </a>
        </div>
    </form>
</div>

<!-- LISTE DES DERNIÈRES ENTRÉES DE STOCK -->
<div class="carte" style="max-width: 750px; margin: 0 auto;">
    <h3 class="carte-titre">📜 Dernières entrées de stock</h3>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Date &amp; heure</th>
                    <th>Produit</th>
                    <th class="text-centre">Quantité ajoutée</th>
                    <th>Commentaire / Motif</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($dernieres_entrees)): ?>
                    <tr><td colspan="4" class="text-centre">Aucune entrée enregistrée.</td></tr>
                <?php else: ?>
                    <?php foreach ($dernieres_entrees as $e): ?>
                        <tr>
                            <td><?= htmlspecialchars(date('d/m/Y H:i', strtotime($e['date_mvt']))) ?></td>
                            <td><strong><?= htmlspecialchars($e['produit_nom']) ?></strong></td>
                            <td class="text-centre" style="color: var(--couleur-succes); font-weight: bold;">+<?= (int)$e['quantite'] ?></td>
                            <td><?= htmlspecialchars($e['motif'] ?? 'Réapprovisionnement') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
