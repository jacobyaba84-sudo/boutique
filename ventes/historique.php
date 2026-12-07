<?php
/**
 * ====================================================================
 * FICHIER : ventes/historique.php
 * RÔLE : Consultation de l'historique complet regroupé par vente avec
 *        détail dépliable des articles, recherche multi-critères et export PDF.
 * ====================================================================
 */

// RÈGLE 7 : Contrôle de session
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

$titre_page = "Historique des ventes - Boutique";
$est_gerant = ($_SESSION['role'] === 'gerant');

// ====================================================================
// 1. GESTION DES RECHERCHES ET FILTRES (GET)
// ====================================================================
$recherche   = trim($_GET['q'] ?? '');
$date_debut  = trim($_GET['date_debut'] ?? '');
$date_fin    = trim($_GET['date_fin'] ?? '');
$mode_filtre = trim($_GET['mode_paiement'] ?? '');

$conditions = ["v.supprime = 0"];
$parametres = [];

if ($recherche !== '') {
    // Chaque marqueur nommé doit être unique car PDO::ATTR_EMULATE_PREPARES est à false
    $motif_like = '%' . $recherche . '%';
    $parametres[':recherche_vendeur'] = $motif_like;
    $parametres[':recherche_article'] = $motif_like;
    $parametres[':recherche_date']    = $motif_like;

    // Si la recherche commence par un # ou est numérique, on inclut la recherche par numéro de ticket
    $recherche_id = ltrim($recherche, '#0');
    if ($recherche_id !== '' && ctype_digit($recherche_id)) {
        $conditions[] = "(v.id = :recherche_id OR u.nom LIKE :recherche_vendeur OR DATE_FORMAT(v.date_vente, '%d/%m/%Y') LIKE :recherche_date OR EXISTS (
            SELECT 1 FROM lignes_vente lv 
            JOIN produits pr ON pr.id = lv.produit_id 
            WHERE lv.vente_id = v.id AND pr.nom LIKE :recherche_article
        ))";
        $parametres[':recherche_id'] = (int)$recherche_id;
    } else {
        $conditions[] = "(u.nom LIKE :recherche_vendeur OR DATE_FORMAT(v.date_vente, '%d/%m/%Y') LIKE :recherche_date OR EXISTS (
            SELECT 1 FROM lignes_vente lv 
            JOIN produits pr ON pr.id = lv.produit_id 
            WHERE lv.vente_id = v.id AND pr.nom LIKE :recherche_article
        ))";
    }
}

if ($date_debut !== '') {
    $conditions[] = "DATE(v.date_vente) >= :date_debut";
    $parametres[':date_debut'] = $date_debut;
}

if ($date_fin !== '') {
    $conditions[] = "DATE(v.date_vente) <= :date_fin";
    $parametres[':date_fin'] = $date_fin;
}

if ($mode_filtre !== '') {
    $conditions[] = "v.mode_paiement = :mode_paiement";
    $parametres[':mode_paiement'] = $mode_filtre;
}

$where_clause = "WHERE " . implode(" AND ", $conditions);

// ====================================================================
// 2. PAGINATION (15 ventes regroupées par page)
// ====================================================================
$limite = 15;
$page = (int) ($_GET['page'] ?? 1);
if ($page < 1) $page = 1;

$sql_count = "SELECT COUNT(*) AS total 
              FROM ventes v 
              JOIN utilisateurs u ON u.id = v.utilisateur_id 
              $where_clause";
$stmt_count = $pdo->prepare($sql_count);
$stmt_count->execute($parametres);
$total_ventes = (int) $stmt_count->fetch()['total'];

$nb_pages = max(1, (int) ceil($total_ventes / $limite));
if ($page > $nb_pages) $page = $nb_pages;
$offset = ($page - 1) * $limite;

// ====================================================================
// 3. RÉCUPÉRATION DES VENTES REGROUPÉES (avec client & éventuel crédit restant)
// ====================================================================
$sql_ventes = "SELECT v.id, v.date_vente, v.remise, v.total, v.montant_paye, v.mode_paiement, 
                      u.nom AS vendeur_nom, c.nom AS client_nom,
                      COALESCE((SELECT SUM(r.montant) FROM remboursements r WHERE r.vente_id = v.id), 0) AS total_rembourse
               FROM ventes v 
               JOIN utilisateurs u ON u.id = v.utilisateur_id 
               LEFT JOIN clients c ON c.id = v.client_id
               $where_clause 
               ORDER BY v.date_vente DESC, v.id DESC 
               LIMIT :limite OFFSET :offset";
$stmt_v = $pdo->prepare($sql_ventes);
foreach ($parametres as $cle => $val) {
    $stmt_v->bindValue($cle, $val);
}
$stmt_v->bindValue(':limite', $limite, PDO::PARAM_INT);
$stmt_v->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt_v->execute();
$ventes = $stmt_v->fetchAll();

// ====================================================================
// 4. PRÉ-CHARGEMENT GROUPÉ DES ARTICLES PAR VENTE (Optimisation)
// ====================================================================
$articles_par_vente = [];
if (!empty($ventes)) {
    $vente_ids = array_column($ventes, 'id');
    $placeholders = implode(',', array_fill(0, count($vente_ids), '?'));
    
    $sql_lignes = "SELECT l.vente_id, l.quantite, l.prix_unitaire, (l.quantite * l.prix_unitaire) AS total_ligne, p.nom AS produit_nom 
                   FROM lignes_vente l
                   JOIN produits p ON p.id = l.produit_id
                   WHERE l.vente_id IN ($placeholders)
                   ORDER BY l.id ASC";
    $stmt_lignes = $pdo->prepare($sql_lignes);
    $stmt_lignes->execute($vente_ids);
    while ($ligne = $stmt_lignes->fetch()) {
        $articles_par_vente[$ligne['vente_id']][] = $ligne;
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="carte">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
        <h2 class="carte-titre" style="margin-bottom: 0;">🧾 Historique regroupé des ventes</h2>
        <a href="<?= BASE_URL ?>ventes/nouvelle.php" class="btn btn-primaire">
            🛒 Nouvelle vente
        </a>
    </div>

    <!-- FORMULAIRE DE RECHERCHE ET FILTRES -->
    <form action="<?= BASE_URL ?>ventes/historique.php" method="GET" style="background: #f9fafb; padding: 16px; border-radius: var(--rayon); border: 1px solid var(--bordure); margin-bottom: 24px;">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; align-items: end;">
            
            <div class="groupe-formulaire" style="margin-bottom: 0;">
                <label for="q" style="font-size: 0.85rem;">Rechercher :</label>
                <input type="text" name="q" id="q" value="<?= htmlspecialchars($recherche) ?>" 
                       placeholder="N° ticket, vendeur, article..." style="padding: 8px;">
            </div>

            <div class="groupe-formulaire" style="margin-bottom: 0;">
                <label for="date_debut" style="font-size: 0.85rem;">Date début :</label>
                <input type="date" name="date_debut" id="date_debut" value="<?= htmlspecialchars($date_debut) ?>" style="padding: 8px;">
            </div>

            <div class="groupe-formulaire" style="margin-bottom: 0;">
                <label for="date_fin" style="font-size: 0.85rem;">Date fin :</label>
                <input type="date" name="date_fin" id="date_fin" value="<?= htmlspecialchars($date_fin) ?>" style="padding: 8px;">
            </div>

            <div class="groupe-formulaire" style="margin-bottom: 0;">
                <label for="mode_paiement" style="font-size: 0.85rem;">Paiement :</label>
                <select name="mode_paiement" id="mode_paiement" style="padding: 8px;">
                    <option value="">-- Tous les modes --</option>
                    <option value="especes" <?= $mode_filtre === 'especes' ? 'selected' : '' ?>>💵 Espèces</option>
                    <option value="mobile_money" <?= $mode_filtre === 'mobile_money' ? 'selected' : '' ?>>📱 Mobile Money</option>
                    <option value="credit" <?= $mode_filtre === 'credit' ? 'selected' : '' ?>>📒 À crédit</option>
                </select>
            </div>

            <div style="display: flex; gap: 8px;">
                <button type="submit" class="btn btn-sm btn-primaire" style="flex: 1; height: 38px;">🔍 Filtrer</button>
                <?php if ($recherche !== '' || $date_debut !== '' || $date_fin !== '' || $mode_filtre !== ''): ?>
                    <a href="<?= BASE_URL ?>ventes/historique.php" class="btn btn-sm btn-secondaire" style="display: flex; align-items: center;">Effacer</a>
                <?php endif; ?>
            </div>
        </div>
    </form>

    <!-- LISTE DES VENTES REGROUPÉES -->
    <?php if (empty($ventes)): ?>
        <div style="text-align: center; padding: 40px; color: var(--couleur-texte-secondaire); background: #f9fafb; border-radius: var(--rayon); border: 1px dashed var(--bordure);">
            <p style="font-size: 2rem; margin-bottom: 8px;">🔍</p>
            <p><strong>Aucune vente trouvée</strong> pour ces critères de recherche.</p>
        </div>
    <?php else: ?>
        <div style="display: flex; flex-direction: column; gap: 16px;">
            <?php foreach ($ventes as $v): ?>
                <?php 
                $lignes = $articles_par_vente[$v['id']] ?? []; 
                $nb_articles_vente = array_sum(array_column($lignes, 'quantite'));
                ?>
                <div class="carte" style="margin-bottom: 0; padding: 18px; border: 1px solid var(--bordure); border-left: 5px solid var(--couleur-primaire);">
                    
                    <!-- EN-TÊTE DE LA VENTE -->
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 12px;">
                        <div>
                            <span style="font-size: 1.15rem; font-weight: 800; color: var(--couleur-primaire);">
                                Ticket #<?= str_pad((string)$v['id'], 6, '0', STR_PAD_LEFT) ?>
                            </span>
                            <span style="color: var(--couleur-texte-secondaire); font-size: 0.9rem; margin-left: 10px;">
                                📅 <?= date('d/m/Y à H:i', strtotime($v['date_vente'])) ?>
                            </span>
                            <span style="margin-left: 10px; font-size: 0.88rem; color: #475569;">
                                👤 Vendeur : <strong><?= htmlspecialchars($v['vendeur_nom']) ?></strong>
                            </span>
                        </div>

                        <!-- ACTIONS SUR LA VENTE -->
                        <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                            <a href="<?= BASE_URL ?>ventes/recu.php?id=<?= (int)$v['id'] ?>" class="btn btn-sm btn-secondaire" target="_blank" title="Afficher le ticket thermique">
                                👁️ Voir reçu
                            </a>

                            <!-- TÉLÉCHARGER LE REÇU EN PDF (DOMPDF) -->
                            <a href="<?= BASE_URL ?>ventes/recu_pdf.php?id=<?= (int)$v['id'] ?>" class="btn btn-sm btn-primaire" title="Télécharger le reçu PDF officiel">
                                📥 Télécharger PDF
                            </a>

                            <?php if ($est_gerant): ?>
                                <form action="<?= BASE_URL ?>ventes/supprimer.php" method="POST" style="display: inline-block;"
                                      onsubmit="return confirm('Mettre la vente #<?= (int)$v['id'] ?> dans la corbeille ? Son montant sera déduit du chiffre d\'affaires.');">
                                    <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-danger" title="Annuler cette vente">
                                        🗑️ Annuler
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- BANDEAU RÉCAPITULATIF FINANCIER DE LA VENTE -->
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; padding: 10px 14px; background: #f8fafc; border-radius: 6px; font-size: 0.95rem;">
                        <div>
                            <span>Paiement : </span>
                            <?php if ($v['mode_paiement'] === 'mobile_money'): ?>
                                <span style="background: #fef3c7; color: #92400e; padding: 3px 8px; border-radius: 4px; font-size: 0.85rem; font-weight: bold;">
                                    📱 Mobile Money
                                </span>
                            <?php elseif ($v['mode_paiement'] === 'credit'): ?>
                                <?php $reste_credit = max(0, (int)$v['total'] - (int)$v['montant_paye'] - (int)$v['total_rembourse']); ?>
                                <span style="background: #fee2e2; color: #991b1b; padding: 3px 8px; border-radius: 4px; font-size: 0.85rem; font-weight: bold;">
                                    📒 À crédit
                                </span>
                                <?php if (!empty($v['client_nom'])): ?>
                                    <span style="margin-left: 8px; font-size: 0.9rem;">
                                        Client : <strong><?= htmlspecialchars($v['client_nom']) ?></strong>
                                    </span>
                                <?php endif; ?>
                                <?php if ($reste_credit > 0): ?>
                                    <span style="margin-left: 8px; color: var(--couleur-alerte); font-weight: bold; font-size: 0.9rem;">
                                        (Reste dû : <?= htmlspecialchars(formater_fcfa($reste_credit)) ?>)
                                    </span>
                                    <a href="<?= BASE_URL ?>remboursements/enregistrer.php?vente_id=<?= (int)$v['id'] ?>" class="btn btn-sm btn-succes" style="margin-left: 6px; padding: 2px 8px;">
                                        💳 Rembourser
                                    </a>
                                <?php else: ?>
                                    <span style="margin-left: 8px; color: var(--couleur-succes); font-weight: bold; font-size: 0.85rem;">(✅ Soldée)</span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span style="background: #e0e7ff; color: #3730a3; padding: 3px 8px; border-radius: 4px; font-size: 0.85rem; font-weight: bold;">
                                    💵 Espèces
                                </span>
                                <?php if (!empty($v['client_nom'])): ?>
                                    <span style="margin-left: 8px; font-size: 0.9rem;">Client : <strong><?= htmlspecialchars($v['client_nom']) ?></strong></span>
                                <?php endif; ?>
                            <?php endif; ?>

                            <?php if ((int)$v['remise'] > 0): ?>
                                <span style="margin-left: 12px; color: var(--couleur-succes); font-size: 0.9rem; font-weight: 600;">
                                    🎉 Remise : -<?= htmlspecialchars(formater_fcfa((int)$v['remise'])) ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <div>
                            <span style="color: var(--couleur-texte-secondaire);">Total encaissé : </span>
                            <span style="font-size: 1.25rem; font-weight: 800; color: #1e3a8a;">
                                <?= htmlspecialchars(formater_fcfa((int)$v['total'])) ?>
                            </span>
                        </div>
                    </div>

                    <!-- DÉTAIL DÉPLIABLE DES ARTICLES VENDUS -->
                    <details style="margin-top: 12px; cursor: pointer;">
                        <summary style="font-weight: 600; color: var(--couleur-primaire); outline: none; user-select: none;">
                            📦 Afficher le détail des articles (<?= (int)$nb_articles_vente ?> unité(s) vendue(s))
                        </summary>

                        <div class="table-responsive" style="margin-top: 10px; background: #ffffff; border-radius: 6px; border: 1px solid var(--bordure);">
                            <table style="font-size: 0.9rem; margin-bottom: 0;">
                                <thead>
                                    <tr style="background: #f1f5f9;">
                                        <th>Article</th>
                                        <th class="text-centre" style="width: 80px;">Quantité</th>
                                        <th class="text-droite" style="width: 140px;">Prix unitaire</th>
                                        <th class="text-droite" style="width: 150px;">Total ligne</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($lignes as $art): ?>
                                        <tr>
                                            <td><strong><?= htmlspecialchars($art['produit_nom']) ?></strong></td>
                                            <td class="text-centre"><?= (int)$art['quantite'] ?></td>
                                            <td class="text-droite"><?= htmlspecialchars(formater_fcfa((int)$art['prix_unitaire'])) ?></td>
                                            <td class="text-droite" style="font-weight: 600;"><?= htmlspecialchars(formater_fcfa((int)$art['total_ligne'])) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </details>

                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- PAGINATION DE L'HISTORIQUE -->
    <?php if ($nb_pages > 1): ?>
        <div style="display: flex; justify-content: center; gap: 8px; margin-top: 24px; align-items: center; flex-wrap: wrap;">
            <?php
            $query_params = $_GET;
            unset($query_params['page']);
            $qs = http_build_query($query_params);
            $sep = $qs ? '&' : '';
            ?>
            <?php if ($page > 1): ?>
                <a href="<?= BASE_URL ?>ventes/historique.php?page=<?= $page - 1 ?><?= $sep ?><?= $qs ?>" class="btn btn-sm btn-secondaire">
                    &laquo; Précédent
                </a>
            <?php endif; ?>

            <span style="font-weight: 500; color: var(--couleur-texte-secondaire); font-size: 0.9rem;">
                Page <?= $page ?> sur <?= $nb_pages ?> (<?= $total_ventes ?> ventes trouvées)
            </span>

            <?php if ($page < $nb_pages): ?>
                <a href="<?= BASE_URL ?>ventes/historique.php?page=<?= $page + 1 ?><?= $sep ?><?= $qs ?>" class="btn btn-sm btn-secondaire">
                    Suivant &raquo;
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
