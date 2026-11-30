<?php
/**
 * ====================================================================
 * FICHIER : stock/mouvements.php
 * RÔLE : Journal d'audit chronologique de tous les mouvements de stock.
 * ====================================================================
 * Pourquoi ce fichier existe-t-il ?
 * RÈGLE RG9 : Chaque entrée (réapprovisionnement, stock initial) et
 * chaque sortie (vente) est tracée. Ce journal permet au commerçant
 * d'auditer l'historique complet de chaque produit et d'expliquer
 * pourquoi une quantité en rayon a changé.
 */

// RÈGLE 7 : Contrôle de session
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

$titre_page = "Journal des mouvements de stock - Boutique";

// 1. FILTRE PAR PRODUIT (GET)
$produit_id = (int) ($_GET['produit_id'] ?? 0);

// Chargement des produits pour le menu déroulant de filtrage
$sql_prods = "SELECT id, nom FROM produits ORDER BY nom ASC";
$stmt_prods = $pdo->prepare($sql_prods);
$stmt_prods->execute();
$tous_produits = $stmt_prods->fetchAll();

// 2. PAGINATION SIMPLE (20 lignes par page)
$limite = 20;
$page = (int) ($_GET['page'] ?? 1);
if ($page < 1) {
    $page = 1;
}

// Calcul du total des lignes pour la pagination
if ($produit_id > 0) {
    $sql_count = "SELECT COUNT(*) AS total FROM mouvements_stock WHERE produit_id = :produit_id";
    $stmt_count = $pdo->prepare($sql_count);
    $stmt_count->execute([':produit_id' => $produit_id]);
} else {
    $sql_count = "SELECT COUNT(*) AS total FROM mouvements_stock";
    $stmt_count = $pdo->prepare($sql_count);
    $stmt_count->execute();
}
$total_mouvements = (int) $stmt_count->fetch()['total'];
$nb_pages = max(1, (int) ceil($total_mouvements / $limite));
if ($page > $nb_pages) {
    $page = $nb_pages;
}
$offset = ($page - 1) * $limite;

// 3. RÉCUPÉRATION DES MOUVEMENTS (du plus récent au plus ancien)
if ($produit_id > 0) {
    $sql_mvts = "SELECT m.id, m.date_mvt, m.type, m.quantite, m.motif, p.nom AS produit_nom 
                 FROM mouvements_stock m
                 JOIN produits p ON p.id = m.produit_id
                 WHERE m.produit_id = :produit_id
                 ORDER BY m.date_mvt DESC, m.id DESC
                 LIMIT :limite OFFSET :offset";
    $stmt_mvts = $pdo->prepare($sql_mvts);
    $stmt_mvts->bindValue(':produit_id', $produit_id, PDO::PARAM_INT);
} else {
    $sql_mvts = "SELECT m.id, m.date_mvt, m.type, m.quantite, m.motif, p.nom AS produit_nom 
                 FROM mouvements_stock m
                 JOIN produits p ON p.id = m.produit_id
                 ORDER BY m.date_mvt DESC, m.id DESC
                 LIMIT :limite OFFSET :offset";
    $stmt_mvts = $pdo->prepare($sql_mvts);
}

$stmt_mvts->bindValue(':limite', $limite, PDO::PARAM_INT);
$stmt_mvts->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt_mvts->execute();
$mouvements = $stmt_mvts->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="carte">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
        <h2 class="carte-titre" style="margin-bottom: 0;">📜 Journal des mouvements de stock</h2>
        <a href="<?= BASE_URL ?>stock/entree.php" class="btn btn-primaire">
            📥 Nouveau réapprovisionnement
        </a>
    </div>

    <!-- Filtre par produit -->
    <form action="<?= BASE_URL ?>stock/mouvements.php" method="GET" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap; margin-bottom: 20px;">
        <label for="produit_id" style="margin-bottom: 0;">Filtrer par produit :</label>
        <select name="produit_id" id="produit_id" style="max-width: 300px;">
            <option value="0">-- Tous les produits --</option>
            <?php foreach ($tous_produits as $tp): ?>
                <option value="<?= (int)$tp['id'] ?>" <?= ((int)$tp['id'] === $produit_id) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($tp['nom']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-sm btn-secondaire">Filtrer</button>
        <?php if ($produit_id > 0): ?>
            <a href="<?= BASE_URL ?>stock/mouvements.php" class="btn btn-sm btn-secondaire">Réinitialiser</a>
        <?php endif; ?>
    </form>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Date &amp; heure</th>
                    <th>Désignation du produit</th>
                    <th class="text-centre">Type</th>
                    <th class="text-centre">Quantité</th>
                    <th>Motif de l'opération</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($mouvements)): ?>
                    <tr>
                        <td colspan="5" class="text-centre" style="padding: 24px; color: var(--couleur-texte-secondaire);">
                            Aucun mouvement de stock enregistré.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($mouvements as $m): ?>
                        <tr>
                            <td>
                                <!-- Formatage lisible de la date -->
                                <?= htmlspecialchars(date('d/m/Y H:i', strtotime($m['date_mvt']))) ?>
                            </td>
                            <td><strong><?= htmlspecialchars($m['produit_nom']) ?></strong></td>
                            <td class="text-centre">
                                <?php if ($m['type'] === 'entree'): ?>
                                    <span style="background: var(--couleur-succes-fond); color: var(--couleur-succes); padding: 4px 8px; border-radius: 4px; font-weight: bold; font-size: 0.85rem;">
                                        ⬇️ Entrée
                                    </span>
                                <?php else: ?>
                                    <span style="background: var(--couleur-alerte-fond); color: var(--couleur-alerte); padding: 4px 8px; border-radius: 4px; font-weight: bold; font-size: 0.85rem;">
                                        ⬆️ Sortie
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="text-centre" style="font-weight: bold; font-size: 1.05rem;">
                                <?= $m['type'] === 'entree' ? '+' : '-' ?><?= (int)$m['quantite'] ?>
                            </td>
                            <td><?= htmlspecialchars($m['motif'] ?? 'Non précisé') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <?php if ($nb_pages > 1): ?>
        <div style="display: flex; justify-content: center; gap: 8px; margin-top: 20px; align-items: center;">
            <?php if ($page > 1): ?>
                <a href="<?= BASE_URL ?>stock/mouvements.php?page=<?= $page - 1 ?>&produit_id=<?= $produit_id ?>" class="btn btn-sm btn-secondaire">
                    &laquo; Précédent
                </a>
            <?php endif; ?>

            <span style="font-weight: 500; color: var(--couleur-texte-secondaire);">
                Page <?= $page ?> sur <?= $nb_pages ?> (<?= $total_mouvements ?> mouvements)
            </span>

            <?php if ($page < $nb_pages): ?>
                <a href="<?= BASE_URL ?>stock/mouvements.php?page=<?= $page + 1 ?>&produit_id=<?= $produit_id ?>" class="btn btn-sm btn-secondaire">
                    Suivant &raquo;
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
