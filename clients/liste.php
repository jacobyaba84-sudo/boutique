<?php
/**
 * ====================================================================
 * FICHIER : clients/liste.php
 * RÔLE : Liste simplifiée des clients (nom, contact, dernière transaction,
 *        solde crédit dû) avec recherche directe.
 * ====================================================================
 */

// RÈGLE 7 : Contrôle de session
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

$titre_page = "Clients - Boutique";
$est_gerant = ($_SESSION['role'] === 'gerant');

$recherche = trim($_GET['recherche'] ?? '');

$conditions = ["c.supprime = 0"];
$params = [];

if ($recherche !== '') {
    $conditions[] = "(c.nom LIKE :rech_nom OR c.telephone LIKE :rech_tel)";
    $params[':rech_nom'] = '%' . $recherche . '%';
    $params[':rech_tel'] = '%' . $recherche . '%';
}

$where = "WHERE " . implode(" AND ", $conditions);

// Pagination (20 clients par page)
$limite = 20;
$page = (int) ($_GET['page'] ?? 1);
if ($page < 1) $page = 1;

$stmt_cnt = $pdo->prepare("SELECT COUNT(*) AS total FROM clients c $where");
$stmt_cnt->execute($params);
$total_clients = (int) $stmt_cnt->fetch()['total'];

$nb_pages = max(1, (int) ceil($total_clients / $limite));
if ($page > $nb_pages) $page = $nb_pages;
$offset = ($page - 1) * $limite;

// Chargement des clients avec leur dernière transaction (date + montant)
$sql = "SELECT c.id, c.nom, c.telephone, c.solde_credit,
               (SELECT v.date_vente FROM ventes v WHERE v.client_id = c.id AND v.supprime = 0 ORDER BY v.date_vente DESC, v.id DESC LIMIT 1) AS derniere_date,
               (SELECT v.total FROM ventes v WHERE v.client_id = c.id AND v.supprime = 0 ORDER BY v.date_vente DESC, v.id DESC LIMIT 1) AS dernier_montant
        FROM clients c
        $where
        ORDER BY c.solde_credit DESC, c.nom ASC
        LIMIT :limite OFFSET :offset";
$stmt = $pdo->prepare($sql);
foreach ($params as $cle => $val) {
    $stmt->bindValue($cle, $val);
}
$stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$clients = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="carte">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
        <h2 class="carte-titre" style="margin-bottom: 0;">👥 Clients</h2>
        <a href="<?= BASE_URL ?>clients/ajouter.php" class="btn btn-primaire">
            ➕ Nouveau client
        </a>
    </div>

    <!-- Barre de recherche directe -->
    <form action="<?= BASE_URL ?>clients/liste.php" method="GET" style="display: flex; gap: 10px; margin-bottom: 20px; max-width: 480px;">
        <input type="text" name="recherche" value="<?= htmlspecialchars($recherche) ?>" 
               placeholder="Rechercher par nom ou téléphone..." style="flex: 1;">
        <button type="submit" class="btn btn-secondaire">🔍 Filtrer</button>
        <?php if ($recherche !== ''): ?>
            <a href="<?= BASE_URL ?>clients/liste.php" class="btn btn-sm btn-secondaire" style="display: flex; align-items: center;">Effacer</a>
        <?php endif; ?>
    </form>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Nom</th>
                    <th>Contact</th>
                    <th>Dernière transaction</th>
                    <th class="text-droite">Solde crédit dû</th>
                    <th class="text-centre">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($clients)): ?>
                    <tr>
                        <td colspan="5" class="text-centre" style="padding: 24px; color: var(--couleur-texte-secondaire);">
                            Aucun client trouvé.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($clients as $c): ?>
                        <?php $a_dette = ((int)$c['solde_credit'] > 0); ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($c['nom']) ?></strong></td>
                            <td><?= !empty($c['telephone']) ? htmlspecialchars($c['telephone']) : '<span style="color: #9ca3af;">Non renseigné</span>' ?></td>
                            <td style="font-size: 0.9rem; color: var(--couleur-texte-secondaire);">
                                <?php if (!empty($c['derniere_date'])): ?>
                                    <?= date('d/m/Y', strtotime($c['derniere_date'])) ?>
                                    • <strong><?= htmlspecialchars(formater_fcfa((int)$c['dernier_montant'])) ?></strong>
                                <?php else: ?>
                                    <span>Aucune transaction</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-droite">
                                <strong style="color: <?= $a_dette ? 'var(--couleur-alerte)' : 'var(--couleur-succes)' ?>;">
                                    <?= htmlspecialchars(formater_fcfa((int)$c['solde_credit'])) ?>
                                </strong>
                            </td>
                            <td class="text-centre" style="white-space: nowrap;">
                                <?php if ($a_dette): ?>
                                    <a href="<?= BASE_URL ?>remboursements/liste.php?client_id=<?= (int)$c['id'] ?>" class="btn btn-sm btn-succes">
                                        💳 Rembourser
                                    </a>
                                <?php endif; ?>

                                <a href="<?= BASE_URL ?>clients/modifier.php?id=<?= (int)$c['id'] ?>" class="btn btn-sm btn-secondaire">
                                    ✏️ Modifier
                                </a>

                                <?php if ($est_gerant): ?>
                                    <form action="<?= BASE_URL ?>clients/supprimer.php" method="POST" style="display: inline-block; margin-left: 4px;"
                                          onsubmit="return confirm('Mettre ce client dans la corbeille ?');">
                                        <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-danger">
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
        <div style="display: flex; justify-content: center; gap: 8px; margin-top: 20px; align-items: center;">
            <?php if ($page > 1): ?>
                <a href="<?= BASE_URL ?>clients/liste.php?page=<?= $page - 1 ?>&recherche=<?= urlencode($recherche) ?>" class="btn btn-sm btn-secondaire">&laquo; Précédent</a>
            <?php endif; ?>
            <span style="color: var(--couleur-texte-secondaire); font-size: 0.9rem;">Page <?= $page ?> sur <?= $nb_pages ?></span>
            <?php if ($page < $nb_pages): ?>
                <a href="<?= BASE_URL ?>clients/liste.php?page=<?= $page + 1 ?>&recherche=<?= urlencode($recherche) ?>" class="btn btn-sm btn-secondaire">Suivant &raquo;</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
