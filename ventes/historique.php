<?php
/**
 * ====================================================================
 * FICHIER : ventes/historique.php
 * RÔLE : Consultation de l'historique complet des ventes de la boutique.
 * ====================================================================
 */

// RÈGLE 7 : Contrôle de session
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

$titre_page = "Historique des ventes - Boutique";

// Pagination simple (20 ventes par page)
$limite = 20;
$page = (int) ($_GET['page'] ?? 1);
if ($page < 1) $page = 1;

$stmt_cnt = $pdo->query("SELECT COUNT(*) AS total FROM ventes");
$total_ventes = (int) $stmt_cnt->fetch()['total'];
$nb_pages = max(1, (int) ceil($total_ventes / $limite));
if ($page > $nb_pages) $page = $nb_pages;
$offset = ($page - 1) * $limite;

// RÈGLE 2 : Requête préparée pour charger les ventes du plus récent au plus ancien
$sql_ventes = "SELECT v.id, v.date_vente, v.remise, v.total, v.mode_paiement, u.nom AS vendeur_nom,
               (SELECT COUNT(*) FROM lignes_vente l WHERE l.vente_id = v.id) AS nb_articles
               FROM ventes v
               JOIN utilisateurs u ON u.id = v.utilisateur_id
               ORDER BY v.date_vente DESC, v.id DESC
               LIMIT :limite OFFSET :offset";
$stmt_v = $pdo->prepare($sql_ventes);
$stmt_v->bindValue(':limite', $limite, PDO::PARAM_INT);
$stmt_v->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt_v->execute();
$ventes = $stmt_v->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="carte">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
        <h2 class="carte-titre" style="margin-bottom: 0;">📋 Historique des ventes</h2>
        <a href="<?= BASE_URL ?>ventes/nouvelle.php" class="btn btn-primaire">
            🛒 Nouvelle vente
        </a>
    </div>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>N° Ticket</th>
                    <th>Date &amp; heure</th>
                    <th>Vendeur</th>
                    <th class="text-centre">Articles</th>
                    <th class="text-centre">Paiement</th>
                    <th class="text-droite">Remise</th>
                    <th class="text-droite">Total payé</th>
                    <th class="text-centre">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($ventes)): ?>
                    <tr>
                        <td colspan="8" class="text-centre" style="padding: 24px; color: var(--couleur-texte-secondaire);">
                            Aucune vente enregistrée.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($ventes as $v): ?>
                        <tr>
                            <td><strong>#<?= str_pad((string)$v['id'], 5, '0', STR_PAD_LEFT) ?></strong></td>
                            <td><?= date('d/m/Y H:i', strtotime($v['date_vente'])) ?></td>
                            <td><?= htmlspecialchars($v['vendeur_nom']) ?></td>
                            <td class="text-centre"><?= (int)$v['nb_articles'] ?> article(s)</td>
                            <td class="text-centre">
                                <?php if ($v['mode_paiement'] === 'mobile_money'): ?>
                                    <span style="background: #fef3c7; color: #92400e; padding: 3px 8px; border-radius: 4px; font-size: 0.85rem; font-weight: bold;">
                                        📱 Mobile Money
                                    </span>
                                <?php else: ?>
                                    <span style="background: #e0e7ff; color: #3730a3; padding: 3px 8px; border-radius: 4px; font-size: 0.85rem; font-weight: bold;">
                                        💵 Espèces
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="text-droite" style="color: <?= (int)$v['remise'] > 0 ? 'var(--couleur-succes)' : 'var(--couleur-texte-secondaire)' ?>;">
                                <?= (int)$v['remise'] > 0 ? '-' . htmlspecialchars(formater_fcfa((int)$v['remise'])) : '-' ?>
                            </td>
                            <td class="text-droite" style="font-weight: bold; color: var(--couleur-primaire);">
                                <?= htmlspecialchars(formater_fcfa((int)$v['total'])) ?>
                            </td>
                            <td class="text-centre">
                                <a href="<?= BASE_URL ?>ventes/recu.php?id=<?= (int)$v['id'] ?>" class="btn btn-sm btn-secondaire">
                                    🧾 Voir reçu
                                </a>
                            </td>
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
                <a href="<?= BASE_URL ?>ventes/historique.php?page=<?= $page - 1 ?>" class="btn btn-sm btn-secondaire">
                    &laquo; Précédent
                </a>
            <?php endif; ?>

            <span style="font-weight: 500; color: var(--couleur-texte-secondaire);">
                Page <?= $page ?> sur <?= $nb_pages ?> (<?= $total_ventes ?> ventes)
            </span>

            <?php if ($page < $nb_pages): ?>
                <a href="<?= BASE_URL ?>ventes/historique.php?page=<?= $page + 1 ?>" class="btn btn-sm btn-secondaire">
                    Suivant &raquo;
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
