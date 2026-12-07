<?php
/**
 * ====================================================================
 * FICHIER : remboursements/enregistrer.php
 * RÔLE : Formulaire et traitement d'un remboursement (partiel ou total)
 *        sur une vente à crédit.
 * ====================================================================
 * Pourquoi ce fichier utilise-t-il une TRANSACTION PDO ?
 * RÈGLE RG6 : Le montant remboursé ne peut pas dépasser la dette restante.
 * De plus, deux tables doivent être mises à jour simultanément :
 * 1. Insertion dans `remboursements`
 * 2. Décrémentation du `solde_credit` sur le compte du client dans `clients`
 * Si l'une échoue, la transaction annule tout pour garantir la cohérence comptable.
 */

// RÈGLE 7 : Contrôle de session
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

$vente_id = (int) ($_GET['vente_id'] ?? $_POST['vente_id'] ?? 0);
$erreurs = [];

// Chargement de la vente à crédit et calcul précis de la dette restante
$sql = "SELECT v.id, v.date_vente, v.total, v.montant_paye, v.mode_paiement, v.client_id,
               c.nom AS client_nom, c.solde_credit,
               COALESCE(SUM(r.montant), 0) AS total_rembourse
        FROM ventes v
        JOIN clients c ON c.id = v.client_id
        LEFT JOIN remboursements r ON r.vente_id = v.id
        WHERE v.id = :id AND v.mode_paiement = 'credit' AND v.supprime = 0
        GROUP BY v.id, v.date_vente, v.total, v.montant_paye, v.mode_paiement, v.client_id, c.nom, c.solde_credit
        LIMIT 1";
$stmt = $pdo->prepare($sql);
$stmt->execute([':id' => $vente_id]);
$vente = $stmt->fetch();

if (!$vente) {
    $_SESSION['message_erreur'] = "Vente à crédit introuvable.";
    header("Location: " . BASE_URL . "remboursements/liste.php");
    exit;
}

$deja_paye = (int)$vente['montant_paye'] + (int)$vente['total_rembourse'];
$dette_restante = max(0, (int)$vente['total'] - $deja_paye);

if ($dette_restante <= 0) {
    $_SESSION['message_succes'] = "Cette vente (#" . $vente_id . ") est déjà entièrement soldée.";
    header("Location: " . BASE_URL . "remboursements/liste.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $montant = (int) ($_POST['montant'] ?? 0);
    $mode_paiement = $_POST['mode_paiement'] ?? 'especes';
    if (!in_array($mode_paiement, ['especes', 'mobile_money'], true)) {
        $mode_paiement = 'especes';
    }

    if ($montant <= 0) {
        $erreurs[] = "Le montant du remboursement doit être strictement supérieur à 0 FCFA.";
    } elseif ($montant > $dette_restante) {
        $erreurs[] = "Règle RG6 : Le montant saisi (" . formater_fcfa($montant) . ") dépasse la dette restante (" . formater_fcfa($dette_restante) . ").";
    }

    if (empty($erreurs)) {
        try {
            $pdo->beginTransaction();

            // 1. Verrouillage et re-calcul de la dette restante en base (sécurité concurrence)
            $sql_chk = "SELECT v.total, v.montant_paye, COALESCE(SUM(r.montant), 0) AS total_remb
                        FROM ventes v
                        LEFT JOIN remboursements r ON r.vente_id = v.id
                        WHERE v.id = :id AND v.supprime = 0
                        GROUP BY v.id, v.total, v.montant_paye
                        FOR UPDATE";
            $stmt_chk = $pdo->prepare($sql_chk);
            $stmt_chk->execute([':id' => $vente_id]);
            $etat = $stmt_chk->fetch();

            $dette_reelle = max(0, (int)$etat['total'] - (int)$etat['montant_paye'] - (int)$etat['total_remb']);
            if ($montant > $dette_reelle) {
                throw new Exception("Le montant dépasse la dette restante (" . formater_fcfa($dette_reelle) . ").");
            }

            // 2. Insertion du remboursement
            $sql_ins = "INSERT INTO remboursements (vente_id, montant, date_remb, mode_paiement)
                        VALUES (:vente_id, :montant, NOW(), :mode)";
            $pdo->prepare($sql_ins)->execute([
                ':vente_id' => $vente_id,
                ':montant'  => $montant,
                ':mode'     => $mode_paiement
            ]);

            // 3. Mise à jour du solde de crédit dû par le client
            $sql_cli = "UPDATE clients SET solde_credit = GREATEST(0, solde_credit - :montant) WHERE id = :client_id";
            $pdo->prepare($sql_cli)->execute([
                ':montant'   => $montant,
                ':client_id' => $vente['client_id']
            ]);

            $pdo->commit();

            $nouveau_reste = $dette_reelle - $montant;
            $statut_txt = ($nouveau_reste === 0) ? "Soldée" : ("Reste dû: " . formater_fcfa($nouveau_reste));

            enregistrer_action(
                $pdo,
                'remboursement',
                "Remboursement de " . formater_fcfa($montant) . " par « " . $vente['client_nom'] . " » sur vente #" . $vente_id . " ($mode_paiement) - $statut_txt"
            );

            $_SESSION['message_succes'] = "Remboursement de " . formater_fcfa($montant) . " enregistré pour « " . $vente['client_nom'] . " » ($statut_txt).";
            header("Location: " . BASE_URL . "remboursements/liste.php");
            exit;

        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Erreur remboursement : " . $e->getMessage());
            $erreurs[] = $e->getMessage();
        }
    }
}

$titre_page = "Encaisser un remboursement - Boutique";
require_once __DIR__ . '/../includes/header.php';
?>

<div class="carte" style="max-width: 580px; margin: 0 auto;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
        <h2 class="carte-titre" style="margin-bottom: 0;">💳 Encaisser un remboursement</h2>
        <a href="<?= BASE_URL ?>remboursements/liste.php" class="btn btn-sm btn-secondaire">⬅️ Retour</a>
    </div>

    <!-- Récapitulatif de la créance -->
    <div style="background: #f8fafc; padding: 16px; border-radius: var(--rayon); border: 1px solid var(--bordure); margin-bottom: 20px;">
        <p><strong>Client :</strong> <?= htmlspecialchars($vente['client_nom']) ?></p>
        <p><strong>Ticket concerné :</strong> #<?= str_pad((string)$vente['id'], 5, '0', STR_PAD_LEFT) ?> (du <?= date('d/m/Y', strtotime($vente['date_vente'])) ?>)</p>
        <p><strong>Total de la vente :</strong> <?= htmlspecialchars(formater_fcfa((int)$vente['total'])) ?></p>
        <p><strong>Déjà payé / remboursé :</strong> <span style="color: var(--couleur-succes);"><?= htmlspecialchars(formater_fcfa($deja_paye)) ?></span></p>
        <p style="font-size: 1.15rem; margin-top: 8px; padding-top: 8px; border-top: 1px solid var(--bordure);">
            <strong>Reste à payer :</strong> 
            <strong style="color: var(--couleur-alerte);"><?= htmlspecialchars(formater_fcfa($dette_restante)) ?></strong>
        </p>
    </div>

    <?php if (!empty($erreurs)): ?>
        <div class="alerte">
            <ul style="margin-left: 18px;">
                <?php foreach ($erreurs as $err): ?>
                    <li><?= htmlspecialchars($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form action="<?= BASE_URL ?>remboursements/enregistrer.php?vente_id=<?= $vente_id ?>" method="POST">
        <input type="hidden" name="vente_id" value="<?= $vente_id ?>">

        <div class="groupe-formulaire">
            <label for="montant">Montant versé (FCFA) : *</label>
            <input type="number" id="montant" name="montant" min="1" max="<?= $dette_restante ?>" step="1" required
                   value="<?= htmlspecialchars($_POST['montant'] ?? (string)$dette_restante) ?>">
            <small style="color: var(--couleur-texte-secondaire);">
                Saisissez un montant partiel ou laissez <?= htmlspecialchars(formater_fcfa($dette_restante)) ?> pour solder la dette.
            </small>
        </div>

        <div class="groupe-formulaire">
            <label for="mode_paiement">Mode de règlement : *</label>
            <select id="mode_paiement" name="mode_paiement" required>
                <option value="especes">💵 Espèces (Cash)</option>
                <option value="mobile_money">📱 Mobile Money (Wave, Orange, MTN, Moov)</option>
            </select>
        </div>

        <div style="display: flex; gap: 10px; margin-top: 20px;">
            <button type="submit" class="btn btn-succes" style="flex: 1;">
                ✅ Enregistrer le remboursement
            </button>
            <a href="<?= BASE_URL ?>remboursements/liste.php" class="btn btn-secondaire">Annuler</a>
        </div>
    </form>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
