<?php
/**
 * ====================================================================
 * FICHIER : corbeille.php
 * RÔLE : Gestion des éléments supprimés logiquement (produits et ventes).
 * ACCÈS : Réservé exclusivement au gérant (RG8).
 * ====================================================================
 * Pourquoi une corbeille dédiée ?
 * La suppression logique permet de récupérer immédiatement un article
 * ou une vente supprimé(e) par inadvertance. Cette page centralise
 * la consultation et la restauration de ces éléments.
 */

// RÈGLE 7 & RG8 : Contrôle d'accès strict
require_once __DIR__ . '/includes/auth.php';
exiger_role('gerant');

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/fonctions.php';

// 1. Chargement des produits supprimés
$sql_prods = "SELECT id, nom, categorie, prix_vente, stock, seuil, supprime_le 
              FROM produits 
              WHERE supprime = 1 
              ORDER BY supprime_le DESC, nom ASC";
$stmt_prods = $pdo->prepare($sql_prods);
$stmt_prods->execute();
$produits_supprimes = $stmt_prods->fetchAll();

// 2. Chargement des ventes supprimées / annulées
$sql_ventes = "SELECT v.id, v.date_vente, v.remise, v.total, v.mode_paiement, v.supprime_le, u.nom AS vendeur_nom 
               FROM ventes v
               JOIN utilisateurs u ON u.id = v.utilisateur_id
               WHERE v.supprime = 1 
               ORDER BY v.supprime_le DESC, v.id DESC";
$stmt_ventes = $pdo->prepare($sql_ventes);
$stmt_ventes->execute();
$ventes_supprimees = $stmt_ventes->fetchAll();

// 3. Chargement des clients supprimés
$sql_clients = "SELECT id, nom, telephone, solde_credit, supprime_le 
                FROM clients 
                WHERE supprime = 1 
                ORDER BY supprime_le DESC, nom ASC";
$stmt_clients = $pdo->prepare($sql_clients);
$stmt_clients->execute();
$clients_supprimes = $stmt_clients->fetchAll();

$titre_page = "Corbeille & Restauration - Boutique";
require_once __DIR__ . '/includes/header.php';
?>

<div class="carte">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
        <h2 class="carte-titre" style="margin-bottom: 0;">🗑️ Corbeille &amp; Restauration des éléments</h2>
    </div>

    <p style="color: var(--couleur-texte-secondaire); margin-bottom: 24px;">
        Les éléments ci-dessous ont été supprimés logiquement : ils sont masqués de la boutique et de la caisse.
        Vous pouvez les restaurer à tout moment d'un simple clic.
    </p>

    <!-- SECTION 1 : PRODUITS SUPPRIMÉS -->
    <h3 style="color: var(--couleur-primaire); font-size: 1.15rem; margin-bottom: 12px; display: flex; align-items: center; gap: 8px;">
        📦 Produits dans la corbeille (<?= count($produits_supprimes) ?>)
    </h3>

    <?php if (empty($produits_supprimes)): ?>
        <div style="background: #f9fafb; padding: 16px; border-radius: var(--rayon); border: 1px dashed var(--bordure); margin-bottom: 28px; text-align: center; color: var(--couleur-texte-secondaire);">
            Aucun produit dans la corbeille.
        </div>
    <?php else: ?>
        <div class="table-responsive" style="margin-bottom: 32px;">
            <table>
                <thead>
                    <tr>
                        <th>Désignation</th>
                        <th>Catégorie</th>
                        <th class="text-droite">Prix de vente</th>
                        <th class="text-centre">Stock</th>
                        <th>Date de suppression</th>
                        <th class="text-centre">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($produits_supprimes as $p): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($p['nom']) ?></strong></td>
                            <td><?= htmlspecialchars($p['categorie'] ?? 'Divers') ?></td>
                            <td class="text-droite"><?= htmlspecialchars(formater_fcfa((int)$p['prix_vente'])) ?></td>
                            <td class="text-centre"><?= (int)$p['stock'] ?></td>
                            <td style="color: var(--couleur-texte-secondaire); font-size: 0.85rem;">
                                <?= $p['supprime_le'] ? date('d/m/Y H:i', strtotime($p['supprime_le'])) : 'Inconnue' ?>
                            </td>
                            <td class="text-centre">
                                <form action="<?= BASE_URL ?>produits/restaurer.php" method="POST" style="display: inline-block;"
                                      onsubmit="return confirm('Voulez-vous restaurer le produit « <?= htmlspecialchars(addslashes($p['nom'])) ?> » dans le catalogue ?');">
                                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-succes">
                                        ♻️ Restaurer au catalogue
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <!-- SECTION 2 : VENTES ANNULÉES / SUPPRIMÉES -->
    <h3 style="color: var(--couleur-primaire); font-size: 1.15rem; margin-bottom: 12px; display: flex; align-items: center; gap: 8px;">
        🧾 Ventes annulées / dans la corbeille (<?= count($ventes_supprimees) ?>)
    </h3>

    <?php if (empty($ventes_supprimees)): ?>
        <div style="background: #f9fafb; padding: 16px; border-radius: var(--rayon); border: 1px dashed var(--bordure); text-align: center; color: var(--couleur-texte-secondaire);">
            Aucune vente annulée dans la corbeille.
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>N° Ticket</th>
                        <th>Date de la vente</th>
                        <th>Vendeur</th>
                        <th class="text-droite">Total payé</th>
                        <th class="text-centre">Mode</th>
                        <th>Date d'annulation</th>
                        <th class="text-centre">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($ventes_supprimees as $v): ?>
                        <tr>
                            <td><strong>#<?= str_pad((string)$v['id'], 5, '0', STR_PAD_LEFT) ?></strong></td>
                            <td><?= date('d/m/Y H:i', strtotime($v['date_vente'])) ?></td>
                            <td><?= htmlspecialchars($v['vendeur_nom']) ?></td>
                            <td class="text-droite" style="font-weight: bold;"><?= htmlspecialchars(formater_fcfa((int)$v['total'])) ?></td>
                            <td class="text-centre">
                                <?= $v['mode_paiement'] === 'mobile_money' ? '📱 Mobile Money' : '💵 Espèces' ?>
                            </td>
                            <td style="color: var(--couleur-texte-secondaire); font-size: 0.85rem;">
                                <?= $v['supprime_le'] ? date('d/m/Y H:i', strtotime($v['supprime_le'])) : 'Inconnue' ?>
                            </td>
                            <td class="text-centre" style="white-space: nowrap;">
                                <a href="<?= BASE_URL ?>ventes/recu.php?id=<?= (int)$v['id'] ?>" class="btn btn-sm btn-secondaire" target="_blank">
                                    👁️ Voir ticket
                                </a>
                                <form action="<?= BASE_URL ?>ventes/restaurer.php" method="POST" style="display: inline-block; margin-left: 6px;"
                                      onsubmit="return confirm('Voulez-vous restaurer la vente #<?= (int)$v['id'] ?> et réintégrer son montant dans les comptes ?');">
                                    <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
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
    <?php endif; ?>

    <!-- SECTION 3 : CLIENTS SUPPRIMÉS -->
    <h3 style="color: var(--couleur-primaire); font-size: 1.15rem; margin: 28px 0 12px 0; display: flex; align-items: center; gap: 8px;">
        👥 Clients dans la corbeille (<?= count($clients_supprimes) ?>)
    </h3>

    <?php if (empty($clients_supprimes)): ?>
        <div style="background: #f9fafb; padding: 16px; border-radius: var(--rayon); border: 1px dashed var(--bordure); text-align: center; color: var(--couleur-texte-secondaire);">
            Aucun client dans la corbeille.
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Nom</th>
                        <th>Téléphone</th>
                        <th>Date de suppression</th>
                        <th class="text-centre">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($clients_supprimes as $c): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($c['nom']) ?></strong></td>
                            <td><?= htmlspecialchars($c['telephone'] ?? 'Non renseigné') ?></td>
                            <td style="color: var(--couleur-texte-secondaire); font-size: 0.85rem;">
                                <?= $c['supprime_le'] ? date('d/m/Y H:i', strtotime($c['supprime_le'])) : 'Inconnue' ?>
                            </td>
                            <td class="text-centre">
                                <form action="<?= BASE_URL ?>clients/restaurer.php" method="POST" style="display: inline-block;"
                                      onsubmit="return confirm('Voulez-vous restaurer ce client ?');">
                                    <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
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
    <?php endif; ?>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
