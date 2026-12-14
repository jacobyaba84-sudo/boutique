<?php
/**
 * ====================================================================
 * FICHIER : stock/alertes.php
 * RÔLE : Liste épurée des produits sous leur seuil d'alerte (RG4).
 * ====================================================================
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

$titre_page = "Alertes de stock - Boutique";

// RÈGLE RG4 : Produits actifs non supprimés où stock <= seuil, triés par criticité
$sql = "SELECT id, nom, categorie, stock, seuil 
        FROM produits 
        WHERE actif = 1 AND supprime = 0 AND stock <= seuil 
        ORDER BY (stock - seuil) ASC, nom ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute();
$produits_alerte = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="carte">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
        <h2 class="carte-titre" style="margin-bottom: 0;">⚠️ Alertes de stock (stock &le; seuil)</h2>
        <a href="<?= BASE_URL ?>stock/entree.php" class="btn btn-sm btn-secondaire">
            📥 Entrée de stock
        </a>
    </div>

    <?php if (empty($produits_alerte)): ?>
        <div class="succes" style="text-align: center; padding: 24px;">
            <strong>Aucun produit à réapprovisionner.</strong> Tous les articles sont au-dessus de leur seuil.
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Désignation</th>
                        <th>Famille</th>
                        <th class="text-centre">Stock actuel</th>
                        <th class="text-centre">Seuil</th>
                        <th class="text-centre">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($produits_alerte as $p): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($p['nom']) ?></strong></td>
                            <td style="color: var(--couleur-texte-secondaire);"><?= htmlspecialchars($p['categorie'] ?? 'Divers') ?></td>
                            <td class="text-centre" style="font-weight: bold; color: var(--couleur-alerte);">
                                <?= (int)$p['stock'] ?>
                            </td>
                            <td class="text-centre" style="color: var(--couleur-texte-secondaire);">
                                <?= (int)$p['seuil'] ?>
                            </td>
                            <td class="text-centre">
                                <a href="<?= BASE_URL ?>stock/entree.php?produit_id=<?= (int)$p['id'] ?>" class="btn btn-sm btn-secondaire">
                                    Réapprovisionner
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
