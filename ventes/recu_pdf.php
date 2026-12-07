<?php
/**
 * ====================================================================
 * FICHIER : ventes/recu_pdf.php
 * RÔLE : Génération et téléchargement direct du reçu de caisse en PDF avec Dompdf.
 * ====================================================================
 * Pourquoi ce fichier utilise-t-il Dompdf ?
 * Dompdf convertit du code HTML/CSS standard en document PDF fidèle et léger.
 * Cela permet au client ou au gérant d'archiver, partager ou imprimer
 * un ticket officiel au format A5 partout (smartphone, tablette, PC)
 * sans dépendre des fenêtres d'impression locales du navigateur.
 */

// RÈGLE 7 : Contrôle de session
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

// Chargement de l'autoloader Composer pour Dompdf
$autoload_path = __DIR__ . '/../vendor/autoload.php';
if (!file_exists($autoload_path)) {
    die("Erreur : la bibliothèque Dompdf n'est pas installée. Veuillez exécuter 'composer require dompdf/dompdf'.");
}
require_once $autoload_path;

use Dompdf\Dompdf;
use Dompdf\Options;

$vente_id = (int) ($_GET['id'] ?? 0);

// Chargement de la vente avec client et éventuels remboursements
$sql_vente = "SELECT v.id, v.date_vente, v.remise, v.total, v.montant_paye, v.mode_paiement, v.supprime, 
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
    header("Location: " . BASE_URL . "ventes/historique.php?msg=" . urlencode("Vente introuvable."));
    exit;
}

// Chargement des articles vendus
$sql_lignes = "SELECT l.quantite, l.prix_unitaire, (l.quantite * l.prix_unitaire) AS total_ligne, p.nom AS produit_nom 
               FROM lignes_vente l
               JOIN produits p ON p.id = l.produit_id
               WHERE l.vente_id = :id";
$stmt_l = $pdo->prepare($sql_lignes);
$stmt_l->execute([':id' => $vente_id]);
$lignes = $stmt_l->fetchAll();

$sous_total = 0;
foreach ($lignes as $l) {
    $sous_total += $l['total_ligne'];
}

$date_formatee = date('d/m/Y à H:i:s', strtotime($vente['date_vente']));
$num_ticket = str_pad((string)$vente['id'], 6, '0', STR_PAD_LEFT);
if ($vente['mode_paiement'] === 'mobile_money') {
    $mode_paiement_libelle = 'Mobile Money (Wave/Orange/MTN/Moov)';
} elseif ($vente['mode_paiement'] === 'credit') {
    $mode_paiement_libelle = 'À crédit (Dette client)';
} else {
    $mode_paiement_libelle = 'Espèces (Cash)';
}
$paye_total = (int)$vente['montant_paye'] + (int)$vente['total_rembourse'];
$reste_du = max(0, (int)$vente['total'] - $paye_total);

// Construction du template HTML optimisé pour Dompdf
ob_start();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Reçu #<?= $num_ticket ?></title>
    <style>
        body {
            font-family: 'DejaVu Sans', sans-serif;
            color: #1e293b;
            font-size: 12px;
            line-height: 1.4;
            margin: 0;
            padding: 10px;
        }
        .recu-container {
            width: 100%;
            border: 1px solid #cbd5e1;
            padding: 18px;
            background: #ffffff;
        }
        .header {
            text-align: center;
            border-bottom: 2px dashed #94a3b8;
            padding-bottom: 12px;
            margin-bottom: 14px;
        }
        .header h1 {
            font-size: 18px;
            margin: 0 0 4px 0;
            color: #1e40af;
        }
        .header p {
            margin: 2px 0;
            color: #64748b;
            font-size: 11px;
        }
        .ticket-num {
            font-size: 14px;
            font-weight: bold;
            color: #0f172a;
            margin-top: 6px;
        }
        .watermark-annule {
            color: #dc2626;
            font-size: 18px;
            font-weight: bold;
            text-align: center;
            border: 2px solid #dc2626;
            padding: 6px;
            margin-bottom: 12px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        th {
            background-color: #f1f5f9;
            color: #475569;
            font-size: 11px;
            text-transform: uppercase;
            padding: 7px 6px;
            border-bottom: 1px solid #cbd5e1;
            text-align: left;
        }
        td {
            padding: 7px 6px;
            border-bottom: 1px solid #f1f5f9;
            font-size: 11px;
        }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .totaux-section {
            border-top: 2px dashed #94a3b8;
            padding-top: 10px;
            margin-top: 10px;
        }
        .ligne-total {
            width: 100%;
            margin-bottom: 4px;
        }
        .ligne-total td {
            border: none;
            padding: 3px 0;
        }
        .grand-total {
            font-size: 15px;
            font-weight: bold;
            color: #1e40af;
            border-top: 1px solid #cbd5e1;
            padding-top: 6px;
        }
        .footer {
            text-align: center;
            border-top: 1px dashed #cbd5e1;
            padding-top: 12px;
            margin-top: 16px;
            color: #64748b;
            font-size: 10px;
        }
    </style>
</head>
<body>
    <div class="recu-container">
        
        <?php if ((int)$vente['supprime'] === 1): ?>
            <div class="watermark-annule">⚠️ VENTE ANNULÉE / SUPPRIMÉE</div>
        <?php endif; ?>

        <div class="header">
            <h1>🏪 BOUTIQUE DU QUARTIER</h1>
            <p>Vente au détail • Alimentation générale &amp; Boissons</p>
            <p>Abidjan, Côte d'Ivoire</p>
            <div class="ticket-num">TICKET N° #<?= $num_ticket ?></div>
            <p>Date : <?= $date_formatee ?></p>
            <p>Vendeur : <strong><?= htmlspecialchars($vente['vendeur_nom']) ?></strong></p>
            <?php if (!empty($vente['client_nom'])): ?>
                <p>Client : <strong><?= htmlspecialchars($vente['client_nom']) ?></strong></p>
            <?php endif; ?>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Article</th>
                    <th class="text-center" style="width: 40px;">Qté</th>
                    <th class="text-right" style="width: 80px;">P.U.</th>
                    <th class="text-right" style="width: 90px;">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($lignes as $item): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($item['produit_nom']) ?></strong></td>
                        <td class="text-center"><?= (int)$item['quantite'] ?></td>
                        <td class="text-right"><?= htmlspecialchars(formater_fcfa((int)$item['prix_unitaire'])) ?></td>
                        <td class="text-right"><strong><?= htmlspecialchars(formater_fcfa((int)$item['total_ligne'])) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="totaux-section">
            <table class="ligne-total">
                <tr>
                    <td>Sous-total brut :</td>
                    <td class="text-right"><?= htmlspecialchars(formater_fcfa($sous_total)) ?></td>
                </tr>
                <?php if ((int)$vente['remise'] > 0): ?>
                    <tr style="color: #15803d; font-weight: bold;">
                        <td>Remise commerciale (5 %) :</td>
                        <td class="text-right">- <?= htmlspecialchars(formater_fcfa((int)$vente['remise'])) ?></td>
                    </tr>
                <?php endif; ?>
                <tr class="grand-total">
                    <td>TOTAL VENTE :</td>
                    <td class="text-right"><?= htmlspecialchars(formater_fcfa((int)$vente['total'])) ?></td>
                </tr>
                <tr>
                    <td style="color: #64748b; font-size: 10px; padding-top: 6px;">Mode de règlement :</td>
                    <td class="text-right" style="color: #64748b; font-size: 10px; padding-top: 6px;"><strong><?= $mode_paiement_libelle ?></strong></td>
                </tr>
                <?php if ($vente['mode_paiement'] === 'credit'): ?>
                <tr>
                    <td style="color: #15803d; font-size: 10px;">Montant déjà réglé :</td>
                    <td class="text-right" style="color: #15803d; font-size: 10px;"><strong><?= htmlspecialchars(formater_fcfa($paye_total)) ?></strong></td>
                </tr>
                <tr>
                    <td style="color: #b91c1c; font-size: 11px; font-weight: bold;">Reste à payer :</td>
                    <td class="text-right" style="color: #b91c1c; font-size: 11px; font-weight: bold;"><?= htmlspecialchars(formater_fcfa($reste_du)) ?></td>
                </tr>
                <?php endif; ?>
            </table>
        </div>

        <div class="footer">
            <p><strong>Merci pour votre achat et votre confiance !</strong></p>
            <p>Ce ticket tient lieu de justificatif de paiement en FCFA.</p>
        </div>
    </div>
</body>
</html>
<?php
$html = ob_get_clean();

// Configuration et instanciation de Dompdf
$options = new Options();
$options->set('isHtml5ParserEnabled', true);
$options->set('isRemoteEnabled', false);
$options->set('defaultFont', 'DejaVu Sans');

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');

// Format A5 portrait (idéal pour les reçus de boutique)
$dompdf->setPaper('A5', 'portrait');

// Rendu du PDF
$dompdf->render();

// Envoi au navigateur pour téléchargement direct
$nom_fichier = "recu_vente_" . $num_ticket . ".pdf";
$dompdf->stream($nom_fichier, ["Attachment" => true]);
exit;
