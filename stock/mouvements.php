<?php
/**
 * ====================================================================
 * FICHIER : stock/mouvements.php
 * RÔLE : Journal d'audit chronologique de tous les mouvements de stock (RG9),
 *        avec recherche rapide dès les 2 premiers caractères du nom du produit.
 * ====================================================================
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

$titre_page = "Journal des mouvements de stock - Boutique";

// 1. FILTRES (GET) : recherche rapide par nom de produit (dès 2 caractères) + type
$recherche = trim($_GET['q'] ?? '');
$type_filtre = trim($_GET['type'] ?? '');

$conditions = [];
$params = [];

if (mb_strlen($recherche) >= 2) {
    $conditions[] = "p.nom LIKE :recherche";
    $params[':recherche'] = '%' . $recherche . '%';
}

if (in_array($type_filtre, ['entree', 'sortie'], true)) {
    $conditions[] = "m.type = :type";
    $params[':type'] = $type_filtre;
}

$where = !empty($conditions) ? ("WHERE " . implode(" AND ", $conditions)) : "";

// 2. PAGINATION (20 lignes par page)
$limite = 20;
$page = (int) ($_GET['page'] ?? 1);
if ($page < 1) $page = 1;

$sql_count = "SELECT COUNT(*) AS total 
              FROM mouvements_stock m
              JOIN produits p ON p.id = m.produit_id
              $where";
$stmt_count = $pdo->prepare($sql_count);
$stmt_count->execute($params);
$total_mouvements = (int) $stmt_count->fetch()['total'];

$nb_pages = max(1, (int) ceil($total_mouvements / $limite));
if ($page > $nb_pages) $page = $nb_pages;
$offset = ($page - 1) * $limite;

// 3. RÉCUPÉRATION DES MOUVEMENTS
$sql_mvts = "SELECT m.id, m.date_mvt, m.type, m.quantite, m.motif, p.nom AS produit_nom 
             FROM mouvements_stock m
             JOIN produits p ON p.id = m.produit_id
             $where
             ORDER BY m.date_mvt DESC, m.id DESC
             LIMIT :limite OFFSET :offset";
$stmt_mvts = $pdo->prepare($sql_mvts);
foreach ($params as $cle => $val) {
    $stmt_mvts->bindValue($cle, $val);
}
$stmt_mvts->bindValue(':limite', $limite, PDO::PARAM_INT);
$stmt_mvts->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt_mvts->execute();
$mouvements = $stmt_mvts->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="carte">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
        <h2 class="carte-titre" style="margin-bottom: 0;">📜 Historique des mouvements de stock</h2>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <a href="<?= BASE_URL ?>stock/entree.php" class="btn btn-sm btn-succes">📥 Entrée</a>
            <a href="<?= BASE_URL ?>stock/sortie.php" class="btn btn-sm btn-danger">📤 Sortie</a>
        </div>
    </div>

    <!-- Recherche rapide dès 2 caractères + filtre par type -->
    <form id="form-filtre-mvt" action="<?= BASE_URL ?>stock/mouvements.php" method="GET" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap; margin-bottom: 20px;">
        <input type="text" id="recherche-produit-mvt" name="q" value="<?= htmlspecialchars($recherche) ?>" 
               placeholder="Rechercher un produit (dès 2 caractères)..." style="flex: 1; min-width: 220px;">

        <select name="type" style="width: auto; min-width: 160px;" onchange="this.form.submit()">
            <option value="">-- Tous types --</option>
            <option value="entree" <?= $type_filtre === 'entree' ? 'selected' : '' ?>>⬇️ Entrées</option>
            <option value="sortie" <?= $type_filtre === 'sortie' ? 'selected' : '' ?>>⬆️ Sorties</option>
        </select>

        <button type="submit" class="btn btn-sm btn-secondaire">🔍 Filtrer</button>
        <?php if ($recherche !== '' || $type_filtre !== ''): ?>
            <a href="<?= BASE_URL ?>stock/mouvements.php" class="btn btn-sm btn-secondaire">Réinitialiser</a>
        <?php endif; ?>
    </form>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Date &amp; heure</th>
                    <th>Produit</th>
                    <th class="text-centre">Type</th>
                    <th class="text-centre">Quantité</th>
                    <th>Motif / Commentaire</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($mouvements)): ?>
                    <tr>
                        <td colspan="5" class="text-centre" style="padding: 24px; color: var(--couleur-texte-secondaire);">
                            Aucun mouvement de stock trouvé.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($mouvements as $m): ?>
                        <tr>
                            <td><?= htmlspecialchars(date('d/m/Y H:i', strtotime($m['date_mvt']))) ?></td>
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
                            <td class="text-centre" style="font-weight: bold;">
                                <?= $m['type'] === 'entree' ? '+' : '-' ?><?= (int)$m['quantite'] ?>
                            </td>
                            <td><?= htmlspecialchars($m['motif'] ?? 'Non précisé') ?></td>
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
                <a href="<?= BASE_URL ?>stock/mouvements.php?page=<?= $page - 1 ?><?= $sep ?><?= $qs ?>" class="btn btn-sm btn-secondaire">&laquo; Précédent</a>
            <?php endif; ?>
            <span style="font-weight: 500; color: var(--couleur-texte-secondaire);">
                Page <?= $page ?> sur <?= $nb_pages ?> (<?= $total_mouvements ?> mouvements)
            </span>
            <?php if ($page < $nb_pages): ?>
                <a href="<?= BASE_URL ?>stock/mouvements.php?page=<?= $page + 1 ?><?= $sep ?><?= $qs ?>" class="btn btn-sm btn-secondaire">Suivant &raquo;</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<script>
// Recherche rapide dès que l'utilisateur saisit au moins 2 caractères (avec petit délai anti-rebond)
document.addEventListener("DOMContentLoaded", function () {
    const inputRech = document.getElementById("recherche-produit-mvt");
    const form = document.getElementById("form-filtre-mvt");
    if (!inputRech || !form) return;

    let timer = null;
    const valeurInitiale = inputRech.value.trim();

    inputRech.addEventListener("input", function () {
        clearTimeout(timer);
        const val = inputRech.value.trim();
        if (val.length >= 2 || (val.length === 0 && valeurInitiale.length >= 2)) {
            timer = setTimeout(function () {
                form.submit();
            }, 350);
        }
    });
});
</script>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
