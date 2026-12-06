<?php
/**
 * ====================================================================
 * FICHIER : produits/liste.php
 * RÔLE : Catalogue et liste des produits actifs de la boutique.
 * ACCÈS : Vendeurs et gérants.
 * ====================================================================
 * Pourquoi ce fichier existe-t-il ?
 * C'est le catalogue de référence. Il permet de consulter les stocks
 * en temps réel, de rechercher un article par son nom et de repérer
 * immédiatement les articles en rupture ou sous leur seuil d'alerte (RG4).
 */

// RÈGLE 7 : Contrôle de connexion
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

$titre_page = "Catalogue des produits - Boutique";

// 1. GESTION DU FILTRE DE RECHERCHE PAR NOM (GET)
$recherche = trim($_GET['recherche'] ?? '');

// RÈGLE 2 : Requêtes préparées pour sécuriser la recherche (exclut les produits supprimés logiquement)
if ($recherche !== '') {
    // Recherche partielle avec LIKE (ex: %riz%)
    $sql = "SELECT id, nom, categorie, prix_achat, prix_vente, stock, seuil, actif 
            FROM produits 
            WHERE actif = 1 AND supprime = 0 AND nom LIKE :recherche 
            ORDER BY nom ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':recherche' => '%' . $recherche . '%']);
} else {
    $sql = "SELECT id, nom, categorie, prix_achat, prix_vente, stock, seuil, actif 
            FROM produits 
            WHERE actif = 1 AND supprime = 0 
            ORDER BY categorie ASC, nom ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
}
$produits = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="carte">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
        <h2 class="carte-titre" style="margin-bottom: 0;">📦 Catalogue des produits actifs</h2>
        <a href="<?= BASE_URL ?>produits/ajouter.php" class="btn btn-primaire">
            ➕ Nouveau produit
        </a>
    </div>

    <!-- Formulaire de recherche par nom -->
    <form action="<?= BASE_URL ?>produits/liste.php" method="GET" style="display: flex; gap: 10px; margin-bottom: 20px; max-width: 500px;">
        <input type="text" name="recherche" value="<?= htmlspecialchars($recherche) ?>" 
               placeholder="Rechercher un produit par son nom..." style="flex: 1;">
        <button type="submit" class="btn btn-secondaire">🔍 Filtrer</button>
        <?php if ($recherche !== ''): ?>
            <a href="<?= BASE_URL ?>produits/liste.php" class="btn btn-sm btn-secondaire" style="display: flex; align-items: center;">Effacer</a>
        <?php endif; ?>
    </form>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Désignation</th>
                    <th>Catégorie</th>
                    <th class="text-droite">Prix de vente</th>
                    <th class="text-centre">Stock actuel</th>
                    <th class="text-centre">Seuil d'alerte</th>
                    <th class="text-centre">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($produits)): ?>
                    <tr>
                        <td colspan="6" class="text-centre" style="padding: 24px; color: var(--couleur-texte-secondaire);">
                            <?= $recherche !== '' ? 'Aucun produit ne correspond à votre recherche.' : 'Le catalogue est actuellement vide.' ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($produits as $p): ?>
                        <?php 
                        // RÈGLE RG4 : Alerte si le stock est inférieur ou égal au seuil défini
                        $est_en_alerte = ($p['stock'] <= $p['seuil']); 
                        ?>
                        <tr class="<?= $est_en_alerte ? 'ligne-alerte' : '' ?>">
                            <td>
                                <!-- RÈGLE 3 : Protection XSS -->
                                <strong><?= htmlspecialchars($p['nom']) ?></strong>
                                <?php if ($est_en_alerte): ?>
                                    <span class="badge-alerte">Alerte stock</span>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($p['categorie'] ?? 'Divers') ?></td>
                            <td class="text-droite">
                                <!-- Formatage FCFA selon les consignes -->
                                <strong><?= htmlspecialchars(formater_fcfa((int)$p['prix_vente'])) ?></strong>
                            </td>
                            <td class="text-centre">
                                <span style="font-weight: bold; color: <?= $est_en_alerte ? 'var(--couleur-alerte)' : 'var(--couleur-succes)' ?>;">
                                    <?= (int)$p['stock'] ?>
                                </span>
                            </td>
                            <td class="text-centre" style="color: var(--couleur-texte-secondaire);">
                                <?= (int)$p['seuil'] ?>
                            </td>
                            <td class="text-centre" style="white-space: nowrap;">
                                <!-- Bouton Modifier accessible à tous (avec restrictions prix pour vendeur dans modifier.php) -->
                                <a href="<?= BASE_URL ?>produits/modifier.php?id=<?= (int)$p['id'] ?>" class="btn btn-sm btn-secondaire">
                                    ✏️ Modifier
                                </a>

                                <!-- RÈGLE RG8 & RÈGLE 6 : Seul le gérant peut désactiver ou supprimer un produit, en POST uniquement avec confirmation -->
                                <?php if ($est_gerant): ?>
                                    <form action="<?= BASE_URL ?>produits/desactiver.php" method="POST" style="display: inline-block; margin-left: 4px;"
                                          onsubmit="return confirm('Désactiver ce produit du catalogue ?');">
                                        <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-secondaire" title="Désactiver (actif = 0)">
                                            ○ Désactiver
                                        </button>
                                    </form>

                                    <form action="<?= BASE_URL ?>produits/supprimer.php" method="POST" style="display: inline-block; margin-left: 4px;"
                                          onsubmit="return confirm('Mettre ce produit dans la corbeille ? Il pourra être restauré plus tard.');">
                                        <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-danger" title="Mettre à la corbeille">
                                            🗑️ Supprimer
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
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
