<?php
/**
 * ====================================================================
 * FICHIER : clients/liste.php
 * RÔLE : Liste des clients de la boutique avec recherche et suivi du solde crédit.
 * ====================================================================
 */

// RÈGLE 7 : Contrôle de session
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

$titre_page = "Clients & Crédits - Boutique";
$est_gerant = ($_SESSION['role'] === 'gerant');

$recherche = trim($_GET['recherche'] ?? '');

if ($recherche !== '') {
    $sql = "SELECT id, nom, telephone, solde_credit 
            FROM clients 
            WHERE supprime = 0 AND (nom LIKE :rech_nom OR telephone LIKE :rech_tel) 
            ORDER BY solde_credit DESC, nom ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':rech_nom' => '%' . $recherche . '%',
        ':rech_tel' => '%' . $recherche . '%'
    ]);
} else {
    $sql = "SELECT id, nom, telephone, solde_credit 
            FROM clients 
            WHERE supprime = 0 
            ORDER BY solde_credit DESC, nom ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
}
$clients = $stmt->fetchAll();

// Total des créances en cours
$total_creances = 0;
foreach ($clients as $c) {
    $total_creances += (int)$c['solde_credit'];
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="carte">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
        <div>
            <h2 class="carte-titre" style="margin-bottom: 4px;">👥 Gestion des clients</h2>
            <small style="color: var(--couleur-texte-secondaire);">
                Total des crédits dus à la boutique : 
                <strong style="color: <?= $total_creances > 0 ? 'var(--couleur-alerte)' : 'var(--couleur-succes)' ?>;">
                    <?= htmlspecialchars(formater_fcfa($total_creances)) ?>
                </strong>
            </small>
        </div>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <a href="<?= BASE_URL ?>remboursements/liste.php" class="btn btn-secondaire">
                💳 Voir les crédits &amp; remboursements
            </a>
            <a href="<?= BASE_URL ?>clients/ajouter.php" class="btn btn-primaire">
                ➕ Nouveau client
            </a>
        </div>
    </div>

    <!-- Barre de recherche -->
    <form action="<?= BASE_URL ?>clients/liste.php" method="GET" style="display: flex; gap: 10px; margin-bottom: 20px; max-width: 500px;">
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
                    <th>Nom du client</th>
                    <th>Téléphone</th>
                    <th class="text-droite">Solde crédit dû</th>
                    <th class="text-centre">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($clients)): ?>
                    <tr>
                        <td colspan="4" class="text-centre" style="padding: 24px; color: var(--couleur-texte-secondaire);">
                            Aucun client trouvé.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($clients as $c): ?>
                        <?php $a_dette = ((int)$c['solde_credit'] > 0); ?>
                        <tr class="<?= $a_dette ? 'ligne-alerte' : '' ?>">
                            <td><strong><?= htmlspecialchars($c['nom']) ?></strong></td>
                            <td><?= !empty($c['telephone']) ? htmlspecialchars($c['telephone']) : '<span style="color: #9ca3af;">Non renseigné</span>' ?></td>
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
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
