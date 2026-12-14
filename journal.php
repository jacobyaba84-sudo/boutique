<?php
/**
 * ====================================================================
 * FICHIER : journal.php
 * RÔLE : Consultation du journal d'audit (journal_actions) selon le rôle.
 *        - Un gérant voit ses propres actions et celles de ses vendeurs,
 *          et peut purger les entrées de plus de 6 mois.
 *        - Un vendeur ne voit que ses propres actions.
 * ====================================================================
 */

// RÈGLE 7 : Contrôle de session obligatoire
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/fonctions.php';

$mon_id     = (int) $_SESSION['user_id'];
$est_gerant = (($_SESSION['role'] ?? '') === 'gerant');

// ====================================================================
// 1. ACTION DE PURGE DES ENTRÉES DE PLUS DE 6 MOIS (POST, GÉRANT UNIQUEMENT)
// ====================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'purger') {
    exiger_role('gerant');

    try {
        $sql_purge = "DELETE FROM journal_actions WHERE created_at < NOW() - INTERVAL 6 MONTH";
        $stmt_purge = $pdo->prepare($sql_purge);
        $stmt_purge->execute();
        $nb_purge = $stmt_purge->rowCount();

        enregistrer_action($pdo, 'purge_journal', "Purge de maintenance : " . $nb_purge . " enregistrement(s) de plus de 6 mois supprimé(s)");

        $_SESSION['message_succes'] = "Purge réussie : " . $nb_purge . " ancienne(s) entrée(s) de plus de 6 mois ont été nettoyées.";
    } catch (PDOException $e) {
        error_log("Erreur purge journal : " . $e->getMessage());
        $_SESSION['message_erreur'] = "Une erreur est survenue lors de la purge du journal.";
    }

    header("Location: " . BASE_URL . "journal.php");
    exit;
}

// ====================================================================
// 2. RESTRICTION SELON LE RÔLE + FILTRES DE RECHERCHE (GET)
// ====================================================================
$filtre_action      = trim($_GET['action'] ?? '');
$filtre_utilisateur = $est_gerant ? trim($_GET['utilisateur'] ?? '') : '';
$filtre_date_debut  = trim($_GET['date_debut'] ?? '');
$filtre_date_fin    = trim($_GET['date_fin'] ?? '');

$conditions = [];
$parametres = [];

if ($est_gerant) {
    // Le gérant voit son propre journal et celui de ses vendeurs rattachés
    $conditions[] = "(j.utilisateur_id = :mon_id_self OR u.gerant_id = :mon_id_gerant)";
    $parametres[':mon_id_self']   = $mon_id;
    $parametres[':mon_id_gerant'] = $mon_id;
} else {
    // Le vendeur ne voit strictement que ses propres actions
    $conditions[] = "j.utilisateur_id = :mon_id_vendeur";
    $parametres[':mon_id_vendeur'] = $mon_id;
}

if ($filtre_action !== '') {
    $conditions[] = "j.action = :action";
    $parametres[':action'] = $filtre_action;
}

if ($est_gerant && $filtre_utilisateur !== '') {
    $conditions[] = "j.nom_utilisateur LIKE :utilisateur";
    $parametres[':utilisateur'] = '%' . $filtre_utilisateur . '%';
}

if ($filtre_date_debut !== '') {
    $conditions[] = "DATE(j.created_at) >= :date_debut";
    $parametres[':date_debut'] = $filtre_date_debut;
}

if ($filtre_date_fin !== '') {
    $conditions[] = "DATE(j.created_at) <= :date_fin";
    $parametres[':date_fin'] = $filtre_date_fin;
}

$where_clause = "WHERE " . implode(" AND ", $conditions);

// ====================================================================
// 3. PAGINATION (25 lignes par page)
// ====================================================================
$limite = 25;
$page = (int) ($_GET['page'] ?? 1);
if ($page < 1) $page = 1;

$sql_count = "SELECT COUNT(*) AS total 
              FROM journal_actions j
              LEFT JOIN utilisateurs u ON u.id = j.utilisateur_id
              $where_clause";
$stmt_count = $pdo->prepare($sql_count);
$stmt_count->execute($parametres);
$total_lignes = (int) $stmt_count->fetch()['total'];

$nb_pages = max(1, (int) ceil($total_lignes / $limite));
if ($page > $nb_pages) $page = $nb_pages;
$offset = ($page - 1) * $limite;

// Récupération des entrées triées du plus récent au plus ancien
$sql_journal = "SELECT j.id, j.utilisateur_id, j.nom_utilisateur, j.role, j.action, j.details, j.ip_adresse, j.user_agent, j.created_at 
                FROM journal_actions j
                LEFT JOIN utilisateurs u ON u.id = j.utilisateur_id
                $where_clause 
                ORDER BY j.created_at DESC, j.id DESC 
                LIMIT :limite OFFSET :offset";
$stmt_journal = $pdo->prepare($sql_journal);
foreach ($parametres as $cle => $val) {
    $stmt_journal->bindValue($cle, $val);
}
$stmt_journal->bindValue(':limite', $limite, PDO::PARAM_INT);
$stmt_journal->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt_journal->execute();
$logs = $stmt_journal->fetchAll();

// Liste distincte des actions visibles pour cet utilisateur
$sql_act_scope = $est_gerant
    ? "SELECT DISTINCT j.action FROM journal_actions j LEFT JOIN utilisateurs u ON u.id = j.utilisateur_id WHERE (j.utilisateur_id = :m1 OR u.gerant_id = :m2) ORDER BY j.action ASC"
    : "SELECT DISTINCT j.action FROM journal_actions j WHERE j.utilisateur_id = :m1 ORDER BY j.action ASC";
$stmt_act = $pdo->prepare($sql_act_scope);
$stmt_act->bindValue(':m1', $mon_id, PDO::PARAM_INT);
if ($est_gerant) {
    $stmt_act->bindValue(':m2', $mon_id, PDO::PARAM_INT);
}
$stmt_act->execute();
$actions_disponibles = $stmt_act->fetchAll(PDO::FETCH_COLUMN);

$nb_vieux = 0;
if ($est_gerant) {
    $sql_vieux = "SELECT COUNT(*) AS nb_vieux FROM journal_actions WHERE created_at < NOW() - INTERVAL 6 MONTH";
    $nb_vieux = (int) $pdo->query($sql_vieux)->fetch()['nb_vieux'];
}

$titre_page = $est_gerant ? "Journal des actions & Audit - Boutique" : "Mon journal d'actions - Boutique";
require_once __DIR__ . '/includes/header.php';
?>

<div class="carte">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
        <h2 class="carte-titre" style="margin-bottom: 0;">
            🛡️ <?= $est_gerant ? 'Journal des actions &amp; Audit (Gérant + Vendeurs)' : 'Mon journal d\'actions' ?>
        </h2>
        
        <?php if ($est_gerant): ?>
            <form action="<?= BASE_URL ?>journal.php" method="POST" 
                  onsubmit="return confirm('Attention : voulez-vous vraiment purger définitivement les enregistrements d\'audit de plus de 6 mois (<?= $nb_vieux ?> entrées) ?');">
                <input type="hidden" name="action" value="purger">
                <button type="submit" class="btn btn-sm btn-secondaire" style="border-color: #fca5a5; color: var(--couleur-alerte);">
                    🧹 Purger les logs &gt; 6 mois (<?= $nb_vieux ?>)
                </button>
            </form>
        <?php endif; ?>
    </div>

    <p style="color: var(--couleur-texte-secondaire); margin-bottom: 20px;">
        <?php if ($est_gerant): ?>
            Vous visualisez vos propres actions ainsi que celles de vos vendeurs rattachés (connexions, ventes, mouvements de stock, modifications).
        <?php else: ?>
            Vous visualisez uniquement l'historique de vos propres actions effectuées dans l'application.
        <?php endif; ?>
    </p>

    <!-- FORMULAIRE DE FILTRAGE -->
    <form action="<?= BASE_URL ?>journal.php" method="GET" style="background: #f9fafb; padding: 16px; border-radius: var(--rayon); border: 1px solid var(--bordure); margin-bottom: 24px;">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; align-items: end;">
            <div class="groupe-formulaire" style="margin-bottom: 0;">
                <label for="action" style="font-size: 0.85rem;">Action :</label>
                <select name="action" id="action" style="padding: 8px;">
                    <option value="">-- Toutes les actions --</option>
                    <?php foreach ($actions_disponibles as $act): ?>
                        <option value="<?= htmlspecialchars($act) ?>" <?= ($filtre_action === $act) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($act) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if ($est_gerant): ?>
                <div class="groupe-formulaire" style="margin-bottom: 0;">
                    <label for="utilisateur" style="font-size: 0.85rem;">Utilisateur :</label>
                    <input type="text" name="utilisateur" id="utilisateur" value="<?= htmlspecialchars($filtre_utilisateur) ?>" placeholder="Nom ou login..." style="padding: 8px;">
                </div>
            <?php endif; ?>

            <div class="groupe-formulaire" style="margin-bottom: 0;">
                <label for="date_debut" style="font-size: 0.85rem;">Du :</label>
                <input type="date" name="date_debut" id="date_debut" value="<?= htmlspecialchars($filtre_date_debut) ?>" style="padding: 8px;">
            </div>

            <div class="groupe-formulaire" style="margin-bottom: 0;">
                <label for="date_fin" style="font-size: 0.85rem;">Au :</label>
                <input type="date" name="date_fin" id="date_fin" value="<?= htmlspecialchars($filtre_date_fin) ?>" style="padding: 8px;">
            </div>

            <div style="display: flex; gap: 8px;">
                <button type="submit" class="btn btn-sm btn-primaire" style="flex: 1; height: 38px;">🔍 Filtrer</button>
                <?php if ($filtre_action !== '' || $filtre_utilisateur !== '' || $filtre_date_debut !== '' || $filtre_date_fin !== ''): ?>
                    <a href="<?= BASE_URL ?>journal.php" class="btn btn-sm btn-secondaire" style="display: flex; align-items: center;">Effacer</a>
                <?php endif; ?>
            </div>
        </div>
    </form>

    <!-- TABLEAU DU JOURNAL -->
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th style="width: 150px;">Date &amp; heure</th>
                    <th>Utilisateur</th>
                    <th>Action</th>
                    <th>Détails de l'opération</th>
                    <th style="width: 120px;">Adresse IPv4</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="5" class="text-centre" style="padding: 24px; color: var(--couleur-texte-secondaire);">
                            Aucune entrée trouvée dans le journal pour ces critères.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td style="font-size: 0.85rem; color: var(--couleur-texte-secondaire);">
                                <?= date('d/m/Y H:i:s', strtotime($log['created_at'])) ?>
                            </td>
                            <td>
                                <strong><?= htmlspecialchars($log['nom_utilisateur']) ?></strong>
                                <br>
                                <small style="color: var(--couleur-texte-secondaire);">
                                    <?= htmlspecialchars($log['role']) ?>
                                </small>
                            </td>
                            <td>
                                <?php
                                $badge_style = "background: #e5e7eb; color: #374151;";
                                if (strpos($log['action'], 'connexion') !== false) {
                                    $badge_style = "background: #dbeafe; color: #1e40af;";
                                } elseif (strpos($log['action'], 'vente') !== false) {
                                    $badge_style = "background: #dcfce7; color: #166534;";
                                } elseif (strpos($log['action'], 'entree') !== false) {
                                    $badge_style = "background: #e0e7ff; color: #3730a3;";
                                } elseif (strpos($log['action'], 'sortie') !== false || strpos($log['action'], 'suppression') !== false) {
                                    $badge_style = "background: #fee2e2; color: #991b1b;";
                                } elseif (strpos($log['action'], 'restauration') !== false) {
                                    $badge_style = "background: #fef3c7; color: #92400e;";
                                }
                                ?>
                                <span style="display: inline-block; padding: 3px 8px; border-radius: 4px; font-size: 0.8rem; font-weight: bold; <?= $badge_style ?>">
                                    <?= htmlspecialchars($log['action']) ?>
                                </span>
                            </td>
                            <td style="font-size: 0.9rem;">
                                <?= htmlspecialchars($log['details'] ?? '-') ?>
                            </td>
                            <td style="font-size: 0.85rem; color: var(--couleur-texte-secondaire);">
                                <code><?= htmlspecialchars(($log['ip_adresse'] === '::1' || empty($log['ip_adresse'])) ? '127.0.0.1' : $log['ip_adresse']) ?></code>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- PAGINATION -->
    <?php if ($nb_pages > 1): ?>
        <div style="display: flex; justify-content: center; gap: 8px; margin-top: 20px; align-items: center; flex-wrap: wrap;">
            <?php
            $query_params = $_GET;
            unset($query_params['page']);
            $qs = http_build_query($query_params);
            $sep = $qs ? '&' : '';
            ?>
            <?php if ($page > 1): ?>
                <a href="<?= BASE_URL ?>journal.php?page=<?= $page - 1 ?><?= $sep ?><?= $qs ?>" class="btn btn-sm btn-secondaire">
                    &laquo; Précédent
                </a>
            <?php endif; ?>

            <span style="font-weight: 500; color: var(--couleur-texte-secondaire); font-size: 0.9rem;">
                Page <?= $page ?> sur <?= $nb_pages ?> (<?= $total_lignes ?> événements)
            </span>

            <?php if ($page < $nb_pages): ?>
                <a href="<?= BASE_URL ?>journal.php?page=<?= $page + 1 ?><?= $sep ?><?= $qs ?>" class="btn btn-sm btn-secondaire">
                    Suivant &raquo;
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
