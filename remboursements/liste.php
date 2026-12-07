<?php
/**
 * ====================================================================
 * FICHIER : remboursements/liste.php
 * RÔLE : Suivi des ventes à crédit et historique des remboursements.
 * ====================================================================
 */

// RÈGLE 7 : Contrôle de session
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

$titre_page = "Crédits & Remboursements - Boutique";

$client_filtre = (int) ($_GET['client_id'] ?? 0);
$statut_filtre = $_GET['statut'] ?? 'en_cours'; // 'en_cours', 'soldee', 'toutes'

// Chargement des clients actifs pour le filtre
$clients_liste = $pdo->query("SELECT id, nom, solde_credit FROM clients WHERE supprime = 0 ORDER BY nom ASC")->fetchAll();

// Requête des ventes à crédit (non supprimées) avec calcul du total remboursé et de la dette restante
$conditions = ["v.mode_paiement = 'credit'", "v.supprime = 0"];
$params = [];

if ($client_filtre > 0) {
    $conditions[] = "v.client_id = :client_id";
    $params[':client_id'] = $client_filtre;
}

$where = "WHERE " . implode(" AND ", $conditions);

$sql_credits = "SELECT v.id, v.date_vente, v.total, v.montant_paye, v.client_id,
                       c.nom AS client_nom, c.telephone AS client_tel,
                       COALESCE(SUM(r.montant), 0) AS total_rembourse,
                       GREATEST(0, v.total - v.montant_paye - COALESCE(SUM(r.montant), 0)) AS dette_restante
                FROM ventes v
                JOIN clients c ON c.id = v.client_id
                LEFT JOIN remboursements r ON r.vente_id = v.id
                $where
                GROUP BY v.id, v.date_vente, v.total, v.montant_paye, v.client_id, c.nom, c.telephone";

if ($statut_filtre === 'en_cours') {
    $sql_credits .= " HAVING dette_restante > 0";
} elseif ($statut_filtre === 'soldee') {
    $sql_credits .= " HAVING dette_restante = 0";
}

$sql_credits .= " ORDER BY dette_restante DESC, v.date_vente DESC";

$stmt = $pdo->prepare($sql_credits);
$stmt->execute($params);
$ventes_credit = $stmt->fetchAll();

// Chargement des 15 derniers remboursements enregistrés
$sql_hist_remb = "SELECT r.id, r.vente_id, r.montant, r.date_remb, r.mode_paiement, c.nom AS client_nom
                  FROM remboursements r
                  JOIN ventes v ON v.id = r.vente_id
                  JOIN clients c ON c.id = v.client_id
                  WHERE v.supprime = 0
                  ORDER BY r.date_remb DESC, r.id DESC
                  LIMIT 15";
$derniers_remb = $pdo->query($sql_hist_remb)->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="carte">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
        <h2 class="carte-titre" style="margin-bottom: 0;">💳 Ventes à crédit &amp; Remboursements</h2>
        <a href="<?= BASE_URL ?>clients/liste.php" class="btn btn-secondaire">
            👥 Liste des clients
        </a>
    </div>

    <!-- Filtres -->
    <form action="<?= BASE_URL ?>remboursements/liste.php" method="GET" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; background: #f9fafb; padding: 14px; border-radius: var(--rayon); border: 1px solid var(--bordure); margin-bottom: 20px;">
        <div class="groupe-formulaire" style="margin-bottom: 0; min-width: 200px; flex: 1;">
            <label for="client_id" style="font-size: 0.85rem;">Client :</label>
            <select name="client_id" id="client_id" style="padding: 8px;">
                <option value="0">-- Tous les clients --</option>
                <?php foreach ($clients_liste as $cl): ?>
                    <option value="<?= (int)$cl['id'] ?>" <?= ((int)$cl['id'] === $client_filtre) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($cl['nom']) ?> (Dû: <?= htmlspecialchars(formater_fcfa((int)$cl['solde_credit'])) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="groupe-formulaire" style="margin-bottom: 0; min-width: 170px;">
            <label for="statut" style="font-size: 0.85rem;">Statut :</label>
            <select name="statut" id="statut" style="padding: 8px;">
                <option value="en_cours" <?= $statut_filtre === 'en_cours' ? 'selected' : '' ?>>⏳ En cours (non soldées)</option>
                <option value="soldee" <?= $statut_filtre === 'soldee' ? 'selected' : '' ?>>✅ Soldées</option>
                <option value="toutes" <?= $statut_filtre === 'toutes' ? 'selected' : '' ?>>📋 Toutes</option>
            </select>
        </div>

        <button type="submit" class="btn btn-sm btn-primaire" style="height: 38px;">🔍 Filtrer</button>
    </form>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Ticket</th>
                    <th>Date vente</th>
                    <th>Client</th>
                    <th class="text-droite">Total vente</th>
                    <th class="text-droite">Déjà payé</th>
                    <th class="text-droite">Reste à payer</th>
                    <th class="text-centre">Statut</th>
                    <th class="text-centre">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($ventes_credit)): ?>
                    <tr>
                        <td colspan="8" class="text-centre" style="padding: 24px; color: var(--couleur-texte-secondaire);">
                            Aucune vente à crédit trouvée pour ces critères.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($ventes_credit as $vc): ?>
                        <?php 
                        $deja_paye = (int)$vc['montant_paye'] + (int)$vc['total_rembourse'];
                        $reste = (int)$vc['dette_restante'];
                        ?>
                        <tr class="<?= $reste > 0 ? 'ligne-alerte' : '' ?>">
                            <td><strong>#<?= str_pad((string)$vc['id'], 5, '0', STR_PAD_LEFT) ?></strong></td>
                            <td><?= date('d/m/Y H:i', strtotime($vc['date_vente'])) ?></td>
                            <td>
                                <strong><?= htmlspecialchars($vc['client_nom']) ?></strong>
                                <?php if (!empty($vc['client_tel'])): ?>
                                    <br><small style="color: var(--couleur-texte-secondaire);"><?= htmlspecialchars($vc['client_tel']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td class="text-droite"><?= htmlspecialchars(formater_fcfa((int)$vc['total'])) ?></td>
                            <td class="text-droite" style="color: var(--couleur-succes);"><?= htmlspecialchars(formater_fcfa($deja_paye)) ?></td>
                            <td class="text-droite" style="font-weight: bold; color: <?= $reste > 0 ? 'var(--couleur-alerte)' : 'var(--couleur-succes)' ?>;">
                                <?= htmlspecialchars(formater_fcfa($reste)) ?>
                            </td>
                            <td class="text-centre">
                                <?php if ($reste > 0): ?>
                                    <span class="badge-alerte">En cours</span>
                                <?php else: ?>
                                    <span class="badge-succes">Soldée</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-centre" style="white-space: nowrap;">
                                <?php if ($reste > 0): ?>
                                    <a href="<?= BASE_URL ?>remboursements/enregistrer.php?vente_id=<?= (int)$vc['id'] ?>" class="btn btn-sm btn-succes">
                                        💳 Rembourser
                                    </a>
                                <?php endif; ?>
                                <a href="<?= BASE_URL ?>ventes/recu.php?id=<?= (int)$vc['id'] ?>" class="btn btn-sm btn-secondaire" target="_blank">
                                    🧾 Reçu
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Historique des derniers remboursements -->
<div class="carte">
    <h3 class="carte-titre">📜 Derniers remboursements encaissés</h3>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Client</th>
                    <th>Ticket concerné</th>
                    <th>Mode</th>
                    <th class="text-droite">Montant remboursé</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($derniers_remb)): ?>
                    <tr>
                        <td colspan="5" class="text-centre" style="padding: 20px; color: var(--couleur-texte-secondaire);">
                            Aucun remboursement enregistré pour le moment.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($derniers_remb as $r): ?>
                        <tr>
                            <td><?= date('d/m/Y H:i', strtotime($r['date_remb'])) ?></td>
                            <td><strong><?= htmlspecialchars($r['client_nom']) ?></strong></td>
                            <td>#<?= str_pad((string)$r['vente_id'], 5, '0', STR_PAD_LEFT) ?></td>
                            <td><?= $r['mode_paiement'] === 'mobile_money' ? '📱 Mobile Money' : '💵 Espèces' ?></td>
                            <td class="text-droite" style="font-weight: bold; color: var(--couleur-succes);">
                                + <?= htmlspecialchars(formater_fcfa((int)$r['montant'])) ?>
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
