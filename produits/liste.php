<?php
/**
 * ====================================================================
 * FICHIER : produits/liste.php
 * RÔLE : Catalogue des produits actifs avec filtre par famille (catégorie),
 *        recherche par nom, pagination et accès à l'importation CSV.
 * ====================================================================
 */

// RÈGLE 7 : Contrôle de session
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

$titre_page = "Catalogue des produits - Boutique";
$est_gerant = ($_SESSION['role'] === 'gerant');

// 1. FILTRES (GET) : recherche par nom et filtre par famille de produits
$recherche = trim($_GET['recherche'] ?? '');
$famille   = trim($_GET['famille'] ?? '');

// Chargement des familles existantes
$familles_dispos = $pdo->query("SELECT DISTINCT categorie FROM produits WHERE actif = 1 AND supprime = 0 AND categorie IS NOT NULL AND categorie != '' ORDER BY categorie ASC")->fetchAll(PDO::FETCH_COLUMN);

$conditions = ["actif = 1", "supprime = 0"];
$params = [];

if ($recherche !== '') {
    $conditions[] = "nom LIKE :recherche";
    $params[':recherche'] = '%' . $recherche . '%';
}

if ($famille !== '') {
    $conditions[] = "categorie = :famille";
    $params[':famille'] = $famille;
}

$where = "WHERE " . implode(" AND ", $conditions);

// 2. PAGINATION (20 produits par page)
$limite = 20;
$page = (int) ($_GET['page'] ?? 1);
if ($page < 1) $page = 1;

$stmt_cnt = $pdo->prepare("SELECT COUNT(*) AS total FROM produits $where");
$stmt_cnt->execute($params);
$total_produits = (int) $stmt_cnt->fetch()['total'];

$nb_pages = max(1, (int) ceil($total_produits / $limite));
if ($page > $nb_pages) $page = $nb_pages;
$offset = ($page - 1) * $limite;

$sql = "SELECT id, nom, categorie, stock, seuil, actif 
        FROM produits 
        $where 
        ORDER BY categorie ASC, nom ASC 
        LIMIT :limite OFFSET :offset";
$stmt = $pdo->prepare($sql);
foreach ($params as $cle => $val) {
    $stmt->bindValue($cle, $val);
}
$stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$produits = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="carte">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
        <h2 class="carte-titre" style="margin-bottom: 0;">📦 Catalogue des produits</h2>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <a href="<?= BASE_URL ?>produits/importer.php" class="btn btn-secondaire">
                📥 Importer CSV
            </a>
            <a href="<?= BASE_URL ?>produits/ajouter.php" class="btn btn-primaire">
                ➕ Nouveau produit
            </a>
        </div>
    </div>

    <!-- Recherche par nom et filtre par famille de produits -->
    <form action="<?= BASE_URL ?>produits/liste.php" method="GET" style="display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 20px; align-items: center;">
        <input type="text" name="recherche" value="<?= htmlspecialchars($recherche) ?>" 
               placeholder="Rechercher un produit..." style="flex: 1; min-width: 200px;">

        <select name="famille" style="min-width: 190px; width: auto;">
            <option value="">-- Toutes les familles --</option>
            <?php foreach ($familles_dispos as $fam): ?>
                <option value="<?= htmlspecialchars($fam) ?>" <?= ($famille === $fam) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($fam) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button type="submit" class="btn btn-secondaire">🔍 Filtrer</button>
        <?php if ($recherche !== '' || $famille !== ''): ?>
            <a href="<?= BASE_URL ?>produits/liste.php" class="btn btn-sm btn-secondaire">Effacer</a>
        <?php endif; ?>
    </form>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Désignation</th>
                    <th>Famille de produits</th>
                    <th class="text-centre">Stock actuel</th>
                    <th class="text-centre">Seuil d'alerte</th>
                    <th class="text-centre">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($produits)): ?>
                    <tr>
                        <td colspan="5" class="text-centre" style="padding: 24px; color: var(--couleur-texte-secondaire);">
                            <?= ($recherche !== '' || $famille !== '') ? 'Aucun produit ne correspond à votre recherche.' : 'Le catalogue est actuellement vide.' ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($produits as $p): ?>
                        <?php $est_en_alerte = ((int)$p['stock'] <= (int)$p['seuil']); ?>
                        <tr>
                            <td>
                                <strong><?= htmlspecialchars($p['nom']) ?></strong>
                                <?php if ($est_en_alerte): ?>
                                    <span class="badge-alerte">Alerte</span>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($p['categorie'] ?? 'Divers') ?></td>
                            <td class="text-centre">
                                <span style="font-weight: bold; color: <?= $est_en_alerte ? 'var(--couleur-alerte)' : 'var(--couleur-succes)' ?>;">
                                    <?= (int)$p['stock'] ?>
                                </span>
                            </td>
                            <td class="text-centre" style="color: var(--couleur-texte-secondaire);">
                                <?= (int)$p['seuil'] ?>
                            </td>
                            <td class="text-centre" style="white-space: nowrap;">
                                <a href="<?= BASE_URL ?>produits/modifier.php?id=<?= (int)$p['id'] ?>" class="btn btn-sm btn-secondaire">
                                    ✏️ Modifier
                                </a>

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

    <?php if ($nb_pages > 1): ?>
        <div style="display: flex; justify-content: center; gap: 8px; margin-top: 20px; align-items: center; flex-wrap: wrap;">
            <?php
            $qp = $_GET;
            unset($qp['page']);
            $qs = http_build_query($qp);
            $sep = $qs ? '&' : '';
            ?>
            <?php if ($page > 1): ?>
                <a href="<?= BASE_URL ?>produits/liste.php?page=<?= $page - 1 ?><?= $sep ?><?= $qs ?>" class="btn btn-sm btn-secondaire">&laquo; Précédent</a>
            <?php endif; ?>
            <span style="color: var(--couleur-texte-secondaire); font-size: 0.9rem;">Page <?= $page ?> sur <?= $nb_pages ?> (<?= $total_produits ?> produits)</span>
            <?php if ($page < $nb_pages): ?>
                <a href="<?= BASE_URL ?>produits/liste.php?page=<?= $page + 1 ?><?= $sep ?><?= $qs ?>" class="btn btn-sm btn-secondaire">Suivant &raquo;</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
