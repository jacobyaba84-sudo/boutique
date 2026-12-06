<?php
/**
 * ====================================================================
 * FICHIER : stock/alertes.php
 * RÔLE : Gestion des alertes de réapprovisionnement de stock (RG4).
 * ====================================================================
 * Pourquoi ce fichier existe-t-il ?
 * RÈGLE RG4 : Lorsqu'un stock devient inférieur ou égal au seuil fixé
 * pour un produit, la boutique risque la rupture.
 * Cette page classe les articles en alerte du plus critique au moins
 * critique et calcule la quantité minimale à commander pour repasser
 * au-dessus du seuil d'alerte.
 */

// RÈGLE 7 : Contrôle de session
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

$titre_page = "Alertes de réapprovisionnement - Boutique";

// RÈGLE 2 & RG4 : Requête préparée pour extraire les produits actifs en alerte (stock <= seuil)
// Tri par criticité croissante : (stock - seuil) ASC
// Exemple : stock 2 et seuil 10 donne -8 (très critique), stock 6 et seuil 10 donne -4.
$sql = "SELECT id, nom, categorie, prix_vente, stock, seuil, (seuil - stock + 1) AS manque, (stock - seuil) AS diff 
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
        <h2 class="carte-titre" style="margin-bottom: 0;">⚠️ Produits sous le seuil de réapprovisionnement (RG4)</h2>
        <a href="<?= BASE_URL ?>stock/entree.php" class="btn btn-primaire">
            📥 Réapprovisionner un article
        </a>
    </div>

    <p style="color: var(--couleur-texte-secondaire); margin-bottom: 20px;">
        La règle RG4 définit qu'un article est en alerte dès que son stock disponible est inférieur ou égal à son seuil.
        La colonne <strong>Manque</strong> indique la quantité minimale à ajouter pour dépasser le seuil d'alerte.
    </p>

    <?php if (empty($produits_alerte)): ?>
        <div class="succes" style="text-align: center; padding: 30px;">
            <h3 style="margin-bottom: 8px;">🎉 Aucun produit à réapprovisionner</h3>
            <p>Tous les articles actifs du magasin sont actuellement au-dessus de leur seuil d'alerte.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Désignation du produit</th>
                        <th>Catégorie</th>
                        <th class="text-centre">Stock actuel</th>
                        <th class="text-centre">Seuil d'alerte</th>
                        <th class="text-centre">Quantité manquante</th>
                        <th class="text-centre">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($produits_alerte as $p): ?>
                        <tr class="ligne-alerte">
                            <td>
                                <strong><?= htmlspecialchars($p['nom']) ?></strong>
                            </td>
                            <td><?= htmlspecialchars($p['categorie'] ?? 'Divers') ?></td>
                            <td class="text-centre">
                                <span style="color: var(--couleur-alerte); font-weight: bold; font-size: 1.1rem;">
                                    <?= (int)$p['stock'] ?>
                                </span>
                            </td>
                            <td class="text-centre" style="font-weight: 500;">
                                <?= (int)$p['seuil'] ?>
                            </td>
                            <td class="text-centre">
                                <span class="badge-alerte" style="font-size: 0.9rem; padding: 4px 10px;">
                                    +<?= (int)$p['manque'] ?> min.
                                </span>
                            </td>
                            <td class="text-centre">
                                <a href="<?= BASE_URL ?>stock/entree.php?produit_id=<?= (int)$p['id'] ?>" class="btn btn-sm btn-succes">
                                    📥 Réapprovisionner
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
