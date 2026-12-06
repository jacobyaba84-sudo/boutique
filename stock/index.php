<?php
/**
 * ====================================================================
 * FICHIER : stock/index.php
 * RÔLE : Tableau de bord et point d'entrée de la gestion du stock.
 * ====================================================================
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

$titre_page = "Gestion du stock - Boutique";

// Statistiques générales du stock (excluant les produits supprimés)
$sql_stats = "SELECT 
    COUNT(*) AS total_produits,
    SUM(CASE WHEN stock <= seuil THEN 1 ELSE 0 END) AS nb_alertes,
    SUM(stock) AS stock_total_unites
FROM produits WHERE actif = 1 AND supprime = 0";
$stats = $pdo->query($sql_stats)->fetch();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="carte">
    <h2 class="carte-titre">📦 Gestion des stocks et approvisionnements</h2>
    <p style="color: var(--couleur-texte-secondaire); margin-bottom: 24px;">
        Suivez les stocks en temps réel, tracez les entrées/sorties (RG9) et gérez les alertes (RG4).
    </p>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 24px;">
        <div class="carte" style="text-align: center; border-left: 4px solid var(--couleur-primaire); margin-bottom: 0;">
            <p style="color: var(--couleur-texte-secondaire); font-size: 0.9rem;">Articles actifs</p>
            <p style="font-size: 1.8rem; font-weight: bold; color: var(--couleur-primaire);"><?= (int)$stats['total_produits'] ?></p>
        </div>

        <div class="carte" style="text-align: center; border-left: 4px solid <?= (int)$stats['nb_alertes'] > 0 ? 'var(--couleur-alerte)' : 'var(--couleur-succes)' ?>; margin-bottom: 0;">
            <p style="color: var(--couleur-texte-secondaire); font-size: 0.9rem;">Articles en alerte (RG4)</p>
            <p style="font-size: 1.8rem; font-weight: bold; color: <?= (int)$stats['nb_alertes'] > 0 ? 'var(--couleur-alerte)' : 'var(--couleur-succes)' ?>;"><?= (int)$stats['nb_alertes'] ?></p>
        </div>

        <div class="carte" style="text-align: center; border-left: 4px solid var(--couleur-succes); margin-bottom: 0;">
            <p style="color: var(--couleur-texte-secondaire); font-size: 0.9rem;">Total unités en stock</p>
            <p style="font-size: 1.8rem; font-weight: bold; color: var(--couleur-succes);"><?= (int)$stats['stock_total_unites'] ?></p>
        </div>
    </div>

    <div style="display: flex; gap: 12px; flex-wrap: wrap;">
        <a href="<?= BASE_URL ?>stock/alertes.php" class="btn btn-danger">
            ⚠️ Voir les alertes (<?= (int)$stats['nb_alertes'] ?>)
        </a>
        <a href="<?= BASE_URL ?>stock/entree.php" class="btn btn-succes">
            📥 Faire un réapprovisionnement
        </a>
        <a href="<?= BASE_URL ?>stock/sortie.php" class="btn btn-danger">
            📤 Sortie manuelle (casse, péremption...)
        </a>
        <a href="<?= BASE_URL ?>stock/mouvements.php" class="btn btn-secondaire">
            📜 Consulter le journal des mouvements (RG9)
        </a>
    </div>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
