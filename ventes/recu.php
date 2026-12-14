<?php
/**
 * ====================================================================
 * FICHIER : ventes/recu.php
 * RÔLE : Affichage et impression du ticket de caisse / reçu client.
 * ====================================================================
 * Pourquoi ce fichier est-il important ?
 * En caisse, le client demande souvent son ticket pour vérifier
 * les articles achetés, le montant payé et l'éventuelle remise appliquée.
 * Cette page utilise les styles CSS de base tout en étant optimisée
 * pour l'impression thermique ou papier standard (@media print).
 */

// RÈGLE 7 : Contrôle de session
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

$vente_id = (int) ($_GET['id'] ?? 0);

// Chargement de l'en-tête de la vente avec jointure sur l'utilisateur et l'éventuel client
$sql_vente = "SELECT v.id, v.date_vente, v.remise, v.total, v.montant_paye, v.mode_paiement, 
                     u.nom AS vendeur_nom, c.nom AS client_nom,
                     COALESCE((SELECT SUM(r.montant) FROM remboursements r WHERE r.vente_id = v.id), 0) AS total_rembourse
              FROM ventes v
              JOIN utilisateurs u ON u.id = v.utilisateur_id
              LEFT JOIN clients c ON c.id = v.client_id
              WHERE v.id = :id 
              LIMIT 1";
$stmt_v = $pdo->prepare($sql_vente);
$stmt_v->execute([':id' => $vente_id]);
$vente = $stmt_v->fetch();

if (!$vente) {
    header("Location: " . BASE_URL . "ventes/historique.php");
    exit;
}

// Chargement des lignes de vente avec les noms des produits
$sql_lignes = "SELECT l.quantite, l.prix_unitaire, (l.quantite * l.prix_unitaire) AS total_ligne, p.nom AS produit_nom 
               FROM lignes_vente l
               JOIN produits p ON p.id = l.produit_id
               WHERE l.vente_id = :id";
$stmt_l = $pdo->prepare($sql_lignes);
$stmt_l->execute([':id' => $vente_id]);
$lignes = $stmt_l->fetchAll();

// Calcul du sous-total brut
$sous_total = 0;
foreach ($lignes as $l) {
    $sous_total += $l['total_ligne'];
}

$titre_page = "Reçu de vente n°" . $vente_id . " - Boutique";
require_once __DIR__ . '/../includes/header.php';
?>

<div style="max-width: 500px; margin: 0 auto;">
    
    <!-- Zone de boutons d'action (masquée à l'impression) -->
    <div style="display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap;" class="zone-actions-recu">
        <button onclick="window.print();" class="btn btn-secondaire" style="flex: 1;">
            🖨️ Imprimer ticket
        </button>
        <a href="<?= BASE_URL ?>ventes/recu_pdf.php?id=<?= $vente_id ?>" class="btn btn-primaire" style="flex: 1;">
            📥 Télécharger PDF
        </a>
        <a href="<?= BASE_URL ?>ventes/nouvelle.php" class="btn btn-succes" style="flex: 1;">
            🛒 Nouvelle vente
        </a>
    </div>

    <!-- TICKET DE CAISSE STYLISÉ -->
    <div class="carte" id="ticket-de-caisse" style="font-family: monospace, sans-serif; background: #ffffff; border: 1px dashed #cbd5e1; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);">
        <div style="text-align: center; border-bottom: 1px dashed var(--bordure); padding-bottom: 12px; margin-bottom: 14px;">
            <?php if (!empty($logo_url)): ?>
                <img src="<?= htmlspecialchars($logo_url) ?>" alt="Logo Boutique" style="height: 68px; width: auto; object-fit: contain; display: block; margin: 0 auto 6px auto;">
            <?php else: ?>
                <h3 style="font-size: 1.3rem; margin-bottom: 4px;">🏪 BOUTIQUE DU QUARTIER</h3>
            <?php endif; ?>
            <p style="font-size: 0.85rem; color: var(--couleur-texte-secondaire);">Côte d'Ivoire • Ventes au détail (FCFA)</p>
            <p style="font-size: 0.9rem; font-weight: bold; margin-top: 6px;">TICKET N° #<?= str_pad((string)$vente['id'], 6, '0', STR_PAD_LEFT) ?></p>
            <small style="color: var(--couleur-texte-secondaire);">Date : <?= date('d/m/Y à H:i:s', strtotime($vente['date_vente'])) ?></small><br>
            <small style="color: var(--couleur-texte-secondaire);">Vendeur : <?= htmlspecialchars($vente['vendeur_nom']) ?></small>
            <?php if (!empty($vente['client_nom'])): ?>
                <br><small style="color: var(--couleur-texte-secondaire);">Client : <strong><?= htmlspecialchars($vente['client_nom']) ?></strong></small>
            <?php endif; ?>
        </div>

        <table style="width: 100%; font-size: 0.9rem; margin-bottom: 14px;">
            <thead>
                <tr style="border-bottom: 1px solid var(--bordure);">
                    <th style="padding: 4px 0;">Art.</th>
                    <th class="text-centre" style="padding: 4px 0;">Qté</th>
                    <th class="text-droite" style="padding: 4px 0;">P.U.</th>
                    <th class="text-droite" style="padding: 4px 0;">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($lignes as $l): ?>
                    <tr>
                        <td style="padding: 6px 0;"><strong><?= htmlspecialchars($l['produit_nom']) ?></strong></td>
                        <td class="text-centre" style="padding: 6px 0;"><?= (int)$l['quantite'] ?></td>
                        <td class="text-droite" style="padding: 6px 0;"><?= htmlspecialchars(formater_fcfa((int)$l['prix_unitaire'])) ?></td>
                        <td class="text-droite" style="padding: 6px 0; font-weight: bold;"><?= htmlspecialchars(formater_fcfa((int)$l['total_ligne'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div style="border-top: 1px dashed var(--bordure); padding-top: 10px; font-size: 0.95rem;">
            <div style="display: flex; justify-content: space-between; margin-bottom: 4px;">
                <span>Sous-total brut :</span>
                <span><?= htmlspecialchars(formater_fcfa($sous_total)) ?></span>
            </div>

            <?php if ((int)$vente['remise'] > 0): ?>
                <div style="display: flex; justify-content: space-between; margin-bottom: 4px; color: var(--couleur-succes); font-weight: bold;">
                    <span>Remise commerciale (5 %) :</span>
                    <span>- <?= htmlspecialchars(formater_fcfa((int)$vente['remise'])) ?></span>
                </div>
            <?php endif; ?>

            <div style="display: flex; justify-content: space-between; font-size: 1.2rem; font-weight: bold; margin-top: 8px; padding-top: 8px; border-top: 1px solid var(--bordure);">
                <span>TOTAL VENTE :</span>
                <span style="color: var(--couleur-primaire);"><?= htmlspecialchars(formater_fcfa((int)$vente['total'])) ?></span>
            </div>

            <div style="display: flex; justify-content: space-between; font-size: 0.85rem; color: var(--couleur-texte-secondaire); margin-top: 6px;">
                <span>Mode de règlement :</span>
                <span><strong>
                    <?php
                    if ($vente['mode_paiement'] === 'mobile_money') echo '📱 Mobile Money';
                    elseif ($vente['mode_paiement'] === 'credit') echo '📒 À crédit';
                    else echo '💵 Espèces';
                    ?>
                </strong></span>
            </div>

            <?php if ($vente['mode_paiement'] === 'credit'): ?>
                <?php
                $paye_total = (int)$vente['montant_paye'] + (int)$vente['total_rembourse'];
                $reste_du = max(0, (int)$vente['total'] - $paye_total);
                ?>
                <div style="display: flex; justify-content: space-between; font-size: 0.85rem; margin-top: 4px; color: var(--couleur-succes);">
                    <span>Montant réglé / remboursé :</span>
                    <strong><?= htmlspecialchars(formater_fcfa($paye_total)) ?></strong>
                </div>
                <div style="display: flex; justify-content: space-between; font-size: 0.95rem; margin-top: 4px; color: <?= $reste_du > 0 ? 'var(--couleur-alerte)' : 'var(--couleur-succes)' ?>;">
                    <span><strong>Reste à payer :</strong></span>
                    <strong><?= htmlspecialchars(formater_fcfa($reste_du)) ?></strong>
                </div>
            <?php endif; ?>
        </div>

        <div style="text-align: center; border-top: 1px dashed var(--bordure); margin-top: 16px; padding-top: 12px; font-size: 0.85rem; color: var(--couleur-texte-secondaire);">
            <p>Merci pour votre fidélité !</p>
            <p>À très bientôt dans votre boutique de quartier.</p>
        </div>
    </div>
</div>

<style>
@media print {
    /* Cache les en-têtes de page et boutons à l'impression */
    header, footer, .zone-actions-recu, .barre-nav {
        display: none !important;
    }
    body {
        background: #ffffff !important;
    }
    #ticket-de-caisse {
        border: none !important;
        box-shadow: none !important;
        width: 100% !important;
        max-width: 100% !important;
        padding: 0 !important;
    }
}
</style>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
