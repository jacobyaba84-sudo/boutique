<?php
/**
 * ====================================================================
 * FICHIER : corbeille.php
 * RÔLE : Corbeille unifiée des éléments supprimés logiquement
 *        (produits, ventes, clients) avec recherche unique et pagination.
 * ACCÈS : Réservé exclusivement au gérant (RG8).
 * ====================================================================
 */

// RÈGLE 7 & RG8 : Contrôle d'accès strict
require_once __DIR__ . '/includes/auth.php';
exiger_role('gerant');

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/fonctions.php';

// 1. RECHERCHE UNIFIÉE (par libellé/nom ou date jj/mm/aaaa)
$recherche = trim($_GET['q'] ?? '');

$sous_requete = "
    SELECT 'produit' AS type_element,
           p.id AS element_id,
           p.nom AS libelle,
           COALESCE(p.categorie, 'Produit') AS detail,
           p.supprime_le
    FROM produits p
    WHERE p.supprime = 1

    UNION ALL

    SELECT 'vente' AS type_element,
           v.id AS element_id,
           CONCAT('Ticket #', LPAD(v.id, 5, '0'), ' — ', u.nom) AS libelle,
           CONCAT(FORMAT(v.total, 0, 'fr_FR'), ' FCFA') AS detail,
           v.supprime_le
    FROM ventes v
    JOIN utilisateurs u ON u.id = v.utilisateur_id
    WHERE v.supprime = 1

    UNION ALL

    SELECT 'client' AS type_element,
           c.id AS element_id,
           c.nom AS libelle,
           COALESCE(c.telephone, 'Client') AS detail,
           c.supprime_le
    FROM clients c
    WHERE c.supprime = 1
";

$where = "";
$params = [];
if ($recherche !== '') {
    $where = "WHERE (corb.libelle LIKE :rech_lib OR corb.detail LIKE :rech_det OR DATE_FORMAT(corb.supprime_le, '%d/%m/%Y') LIKE :rech_date)";
    $motif = '%' . $recherche . '%';
    $params[':rech_lib']  = $motif;
    $params[':rech_det']  = $motif;
    $params[':rech_date'] = $motif;
}

// 2. PAGINATION (20 éléments par page)
$limite = 20;
$page = (int) ($_GET['page'] ?? 1);
if ($page < 1) $page = 1;

$sql_count = "SELECT COUNT(*) AS total FROM ($sous_requete) AS corb $where";
$stmt_cnt = $pdo->prepare($sql_count);
$stmt_cnt->execute($params);
$total_elements = (int) $stmt_cnt->fetch()['total'];

$nb_pages = max(1, (int) ceil($total_elements / $limite));
if ($page > $nb_pages) $page = $nb_pages;
$offset = ($page - 1) * $limite;

$sql_items = "SELECT corb.type_element, corb.element_id, corb.libelle, corb.detail, corb.supprime_le
              FROM ($sous_requete) AS corb
              $where
              ORDER BY corb.supprime_le DESC, corb.element_id DESC
              LIMIT :limite OFFSET :offset";
$stmt_items = $pdo->prepare($sql_items);
foreach ($params as $cle => $val) {
    $stmt_items->bindValue($cle, $val);
}
$stmt_items->bindValue(':limite', $limite, PDO::PARAM_INT);
$stmt_items->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt_items->execute();
$elements = $stmt_items->fetchAll();

$titre_page = "Corbeille & Restauration - Boutique";
require_once __DIR__ . '/includes/header.php';
?>

<div class="carte">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
        <h2 class="carte-titre" style="margin-bottom: 0;">🗑️ Corbeille &amp; Restauration</h2>
        <span style="color: var(--couleur-texte-secondaire); font-size: 0.9rem;">
            <?= $total_elements ?> élément(s) supprimé(s)
        </span>
    </div>

    <!-- CHAMP DE RECHERCHE UNIFIÉ -->
    <form action="<?= BASE_URL ?>corbeille.php" method="GET" style="display: flex; gap: 10px; margin-bottom: 20px; max-width: 520px;">
        <input type="text" name="q" value="<?= htmlspecialchars($recherche) ?>" 
               placeholder="Rechercher par nom, libellé, n° ticket ou date (jj/mm/aaaa)..." style="flex: 1;">
        <button type="submit" class="btn btn-secondaire">🔍 Rechercher</button>
        <?php if ($recherche !== ''): ?>
            <a href="<?= BASE_URL ?>corbeille.php" class="btn btn-sm btn-secondaire" style="display: flex; align-items: center;">Effacer</a>
        <?php endif; ?>
    </form>

    <?php if (empty($elements)): ?>
        <div style="background: #f9fafb; padding: 24px; border-radius: var(--rayon); border: 1px dashed var(--bordure); text-align: center; color: var(--couleur-texte-secondaire);">
            <?= $recherche !== '' ? 'Aucun élément trouvé dans la corbeille pour cette recherche.' : 'La corbeille est vide.' ?>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th style="width: 110px;">Type</th>
                        <th>Libellé / Nom</th>
                        <th>Détails</th>
                        <th>Supprimé le</th>
                        <th class="text-centre">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($elements as $el): ?>
                        <?php
                        $type = $el['type_element'];
                        $action_restaurer = BASE_URL . 'produits/restaurer.php';
                        $badge = '📦 Produit';
                        if ($type === 'vente') {
                            $action_restaurer = BASE_URL . 'ventes/restaurer.php';
                            $badge = '🧾 Vente';
                        } elseif ($type === 'client') {
                            $action_restaurer = BASE_URL . 'clients/restaurer.php';
                            $badge = '👥 Client';
                        }
                        ?>
                        <tr>
                            <td>
                                <span style="background: #f1f5f9; color: #334155; padding: 3px 8px; border-radius: 4px; font-size: 0.85rem; font-weight: 600;">
                                    <?= $badge ?>
                                </span>
                            </td>
                            <td><strong><?= htmlspecialchars($el['libelle']) ?></strong></td>
                            <td style="color: var(--couleur-texte-secondaire); font-size: 0.9rem;">
                                <?= htmlspecialchars($el['detail']) ?>
                            </td>
                            <td style="color: var(--couleur-texte-secondaire); font-size: 0.85rem;">
                                <?= $el['supprime_le'] ? date('d/m/Y H:i', strtotime($el['supprime_le'])) : 'Inconnue' ?>
                            </td>
                            <td class="text-centre" style="white-space: nowrap;">
                                <?php if ($type === 'vente'): ?>
                                    <a href="<?= BASE_URL ?>ventes/recu.php?id=<?= (int)$el['element_id'] ?>" class="btn btn-sm btn-secondaire" target="_blank">
                                        👁️ Voir
                                    </a>
                                <?php endif; ?>
                                <form action="<?= $action_restaurer ?>" method="POST" style="display: inline-block; margin-left: 4px;"
                                      onsubmit="return confirm('Voulez-vous restaurer cet élément ?');">
                                    <input type="hidden" name="id" value="<?= (int)$el['element_id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-succes">
                                        ♻️ Restaurer
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($nb_pages > 1): ?>
            <div style="display: flex; justify-content: center; gap: 8px; margin-top: 20px; align-items: center;">
                <?php if ($page > 1): ?>
                    <a href="<?= BASE_URL ?>corbeille.php?page=<?= $page - 1 ?>&q=<?= urlencode($recherche) ?>" class="btn btn-sm btn-secondaire">&laquo; Précédent</a>
                <?php endif; ?>
                <span style="color: var(--couleur-texte-secondaire); font-size: 0.9rem;">Page <?= $page ?> sur <?= $nb_pages ?> (<?= $total_elements ?> éléments)</span>
                <?php if ($page < $nb_pages): ?>
                    <a href="<?= BASE_URL ?>corbeille.php?page=<?= $page + 1 ?>&q=<?= urlencode($recherche) ?>" class="btn btn-sm btn-secondaire">Suivant &raquo;</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
