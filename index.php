<?php
/**
 * ====================================================================
 * FICHIER : index.php
 * RÔLE : Tableau de bord enrichi avec indicateurs clés (KPIs) et graphiques Chart.js.
 * ====================================================================
 * Pourquoi ce tableau de bord enrichi ?
 * Le commerçant a besoin d'une vision synthétique et immédiate de sa boutique :
 * - Ses encaissements du jour et son chiffre d'affaires global
 * - Le volume d'activité (nombre de tickets émis aujourd'hui)
 * - La dynamique des ventes dans le temps (7 jours, semaines, mois)
 * - Les produits "stars" qui génèrent le plus de volume
 */

// RÈGLE 7 : Obligatoire en TOUTE PREMIÈRE LIGNE des pages protégées
require_once __DIR__ . '/includes/auth.php';

// Inclusion des fichiers de configuration et des fonctions utilitaires
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/fonctions.php';

$titre_page = "Tableau de bord - Boutique de Quartier";

// ====================================================================
// 1. CALCUL DES INDICATEURS CLÉS (KPIs)
// ====================================================================

// A. Chiffre d'affaires du jour (ventes non supprimées)
$sql_ca_jour = "SELECT COALESCE(SUM(total), 0) AS ca_jour 
                FROM ventes 
                WHERE DATE(date_vente) = CURDATE() AND supprime = 0";
$stmt_ca_jour = $pdo->prepare($sql_ca_jour);
$stmt_ca_jour->execute();
$ca_du_jour = (int) $stmt_ca_jour->fetch()['ca_jour'];

// B. Chiffre d'affaires global cumulé (ventes non supprimées)
$sql_ca_global = "SELECT COALESCE(SUM(total), 0) AS ca_global 
                  FROM ventes 
                  WHERE supprime = 0";
$stmt_ca_global = $pdo->prepare($sql_ca_global);
$stmt_ca_global->execute();
$ca_global = (int) $stmt_ca_global->fetch()['ca_global'];

// C. Nombre de ventes réalisées aujourd'hui (ventes non supprimées)
$sql_ventes_jour = "SELECT COUNT(*) AS nb_ventes 
                    FROM ventes 
                    WHERE DATE(date_vente) = CURDATE() AND supprime = 0";
$stmt_ventes_jour = $pdo->prepare($sql_ventes_jour);
$stmt_ventes_jour->execute();
$ventes_du_jour = (int) $stmt_ventes_jour->fetch()['nb_ventes'];

// D. Nombre de produits en alerte de réapprovisionnement (RG4)
$sql_alertes = "SELECT COUNT(*) AS nb_alertes 
                FROM produits 
                WHERE actif = 1 AND supprime = 0 AND stock <= seuil";
$stmt_alertes = $pdo->prepare($sql_alertes);
$stmt_alertes->execute();
$produits_en_alerte = (int) $stmt_alertes->fetch()['nb_alertes'];

// ====================================================================
// 2. PRÉPARATION DES DONNÉES POUR CHART.JS
// ====================================================================

// --- Graphique 1.A : CA des 7 derniers jours ---
$jours_labels = [];
$jours_data = [];
for ($i = 6; $i >= 0; $i--) {
    $date_iso = date('Y-m-d', strtotime("-$i days"));
    $date_fr  = date('d/m', strtotime("-$i days"));
    $jours_labels[$date_iso] = $date_fr;
    $jours_data[$date_iso] = 0;
}

$sql_7j = "SELECT DATE(date_vente) AS jour, COALESCE(SUM(total), 0) AS ca 
           FROM ventes 
           WHERE supprime = 0 AND date_vente >= CURDATE() - INTERVAL 6 DAY 
           GROUP BY DATE(date_vente)";
$stmt_7j = $pdo->prepare($sql_7j);
$stmt_7j->execute();
while ($row = $stmt_7j->fetch()) {
    if (isset($jours_data[$row['jour']])) {
        $jours_data[$row['jour']] = (int) $row['ca'];
    }
}

$chart_7j_labels = array_values($jours_labels);
$chart_7j_valeurs = array_values($jours_data);

// --- Graphique 1.B : CA par semaine (4 dernières semaines) ---
$sql_semaines = "SELECT YEARWEEK(date_vente, 1) AS yw,
                        CONCAT('Sem. ', WEEK(date_vente, 1), ' (', DATE_FORMAT(MIN(date_vente), '%d/%m'), ')') AS libelle,
                        COALESCE(SUM(total), 0) AS ca 
                 FROM ventes 
                 WHERE supprime = 0 AND date_vente >= CURDATE() - INTERVAL 8 WEEK 
                 GROUP BY YEARWEEK(date_vente, 1), WEEK(date_vente, 1)
                 ORDER BY yw ASC 
                 LIMIT 4";
$stmt_sem = $pdo->query($sql_semaines);
$chart_sem_labels = [];
$chart_sem_valeurs = [];
while ($row = $stmt_sem->fetch()) {
    $chart_sem_labels[] = $row['libelle'];
    $chart_sem_valeurs[] = (int) $row['ca'];
}

// --- Graphique 1.C : CA par mois (6 derniers mois) ---
$sql_mois = "SELECT DATE_FORMAT(date_vente, '%Y-%m') AS ym,
                    DATE_FORMAT(date_vente, '%M %Y') AS libelle,
                    COALESCE(SUM(total), 0) AS ca 
             FROM ventes 
             WHERE supprime = 0 AND date_vente >= CURDATE() - INTERVAL 6 MONTH 
             GROUP BY DATE_FORMAT(date_vente, '%Y-%m'), DATE_FORMAT(date_vente, '%M %Y')
             ORDER BY ym ASC";
$stmt_mois = $pdo->query($sql_mois);
$chart_mois_labels = [];
$chart_mois_valeurs = [];
while ($row = $stmt_mois->fetch()) {
    $chart_mois_labels[] = $row['libelle'];
    $chart_mois_valeurs[] = (int) $row['ca'];
}

// --- Graphique 2 : Top des 5 produits les plus vendus ---
$sql_top = "SELECT p.nom, SUM(l.quantite) AS qte_totale, SUM(l.quantite * l.prix_unitaire) AS ca_total 
            FROM lignes_vente l
            JOIN produits p ON p.id = l.produit_id
            JOIN ventes v ON v.id = l.vente_id
            WHERE v.supprime = 0
            GROUP BY p.id, p.nom
            ORDER BY qte_totale DESC
            LIMIT 5";
$stmt_top = $pdo->query($sql_top);
$top_labels = [];
$top_qtes   = [];
$top_cas    = [];
while ($r = $stmt_top->fetch()) {
    $top_labels[] = $r['nom'];
    $top_qtes[]   = (int) $r['qte_totale'];
    $top_cas[]    = (int) $r['ca_total'];
}

// Inclusion de l'en-tête HTML commun avec sidebar
require_once __DIR__ . '/includes/header.php';
?>

<!-- BANDEAU DE BIENVENUE -->
<div class="carte" style="background: linear-gradient(135deg, #1e40af 0%, #3b82f6 100%); color: #ffffff; margin-bottom: 24px;">
    <h2 style="color: #ffffff; margin-bottom: 4px;">👋 Bienvenue, <?= htmlspecialchars($_SESSION['nom'] ?? 'Utilisateur') ?> !</h2>
    <p style="opacity: 0.9; margin-top: 4px;">
        Connecté en tant que <strong><?= htmlspecialchars($_SESSION['role'] ?? '') ?></strong> • 
        Tableau de bord de gestion commerciale en temps réel (FCFA).
    </p>
</div>

<!-- 1. LES 3 CARTES KPIS PRINCIPALES (+ 1 ALERTE) -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 18px; margin-bottom: 24px;">

    <!-- KPI 1 : CA du jour -->
    <div class="carte" style="border-top: 4px solid #2563eb; margin-bottom: 0;">
        <span style="color: var(--couleur-texte-secondaire); font-size: 0.85rem; font-weight: 600; text-transform: uppercase;">
            💰 CA d'aujourd'hui
        </span>
        <p style="font-size: 1.85rem; font-weight: 800; color: #1e3a8a; margin: 8px 0 4px 0;">
            <?= htmlspecialchars(formater_fcfa($ca_du_jour)) ?>
        </p>
        <small style="color: var(--couleur-texte-secondaire);">Recettes encaissées ce jour</small>
    </div>

    <!-- KPI 2 : CA Global cumulé -->
    <div class="carte" style="border-top: 4px solid #10b981; margin-bottom: 0;">
        <span style="color: var(--couleur-texte-secondaire); font-size: 0.85rem; font-weight: 600; text-transform: uppercase;">
            📈 Chiffre d'affaires global
        </span>
        <p style="font-size: 1.85rem; font-weight: 800; color: #065f46; margin: 8px 0 4px 0;">
            <?= htmlspecialchars(formater_fcfa($ca_global)) ?>
        </p>
        <small style="color: var(--couleur-texte-secondaire);">Total historique (hors annulées)</small>
    </div>

    <!-- KPI 3 : Ventes du jour -->
    <div class="carte" style="border-top: 4px solid #f59e0b; margin-bottom: 0;">
        <span style="color: var(--couleur-texte-secondaire); font-size: 0.85rem; font-weight: 600; text-transform: uppercase;">
            🧾 Ventes du jour
        </span>
        <p style="font-size: 1.85rem; font-weight: 800; color: #b45309; margin: 8px 0 4px 0;">
            <?= htmlspecialchars((string)$ventes_du_jour) ?> ticket(s)
        </p>
        <small style="color: var(--couleur-texte-secondaire);">Passages en caisse enregistrés</small>
    </div>

    <!-- KPI 4 : Alertes stock -->
    <div class="carte" style="border-top: 4px solid <?= $produits_en_alerte > 0 ? '#ef4444' : '#10b981' ?>; margin-bottom: 0;">
        <span style="color: var(--couleur-texte-secondaire); font-size: 0.85rem; font-weight: 600; text-transform: uppercase;">
            ⚠️ Produits en alerte (RG4)
        </span>
        <p style="font-size: 1.85rem; font-weight: 800; color: <?= $produits_en_alerte > 0 ? '#b91c1c' : '#065f46' ?>; margin: 8px 0 4px 0;">
            <?= htmlspecialchars((string)$produits_en_alerte) ?>
        </p>
        <small>
            <a href="<?= BASE_URL ?>stock/alertes.php" style="color: <?= $produits_en_alerte > 0 ? 'var(--couleur-alerte)' : 'var(--couleur-succes)' ?>; font-weight: 600; text-decoration: none;">
                <?= $produits_en_alerte > 0 ? 'Voir les produits &rarr;' : 'Tous les stocks sont OK' ?>
            </a>
        </small>
    </div>

</div>

<!-- 2. BOUTONS D'ACTIONS RAPIDES AU CENTRE -->
<div class="carte" style="margin-bottom: 24px;">
    <h3 class="carte-titre" style="margin-bottom: 14px;">⚡ Actions rapides du comptoir</h3>
    <div style="display: flex; gap: 12px; flex-wrap: wrap;">
        <a href="<?= BASE_URL ?>ventes/nouvelle.php" class="btn btn-primaire" style="font-size: 0.95rem;">
            🛒 Nouvelle vente
        </a>
        <a href="<?= BASE_URL ?>produits/ajouter.php" class="btn btn-secondaire" style="font-size: 0.95rem;">
            ➕ Ajouter un produit
        </a>
        <a href="<?= BASE_URL ?>stock/entree.php" class="btn btn-succes" style="font-size: 0.95rem;">
            📥 Entrée de stock
        </a>
        <a href="<?= BASE_URL ?>stock/sortie.php" class="btn btn-danger" style="font-size: 0.95rem;">
            📤 Sortie manuelle (casse...)
        </a>
        <a href="<?= BASE_URL ?>stock/alertes.php" class="btn btn-secondaire" style="font-size: 0.95rem;">
            ⚠️ Voir les alertes (<?= (int)$produits_en_alerte ?>)
        </a>
    </div>
</div>

<!-- 3. GRAPHIQUES INTERACTIFS CHART.JS EN BAS -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 24px; margin-bottom: 24px;">

    <!-- GRAPHIQUE 1 : ÉVOLUTION DU CHIFFRE D'AFFAIRES AVEC SÉLECTEUR -->
    <div class="carte" style="margin-bottom: 0;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 16px;">
            <h3 style="font-size: 1.1rem; color: var(--couleur-primaire); margin: 0;">
                📊 Évolution du chiffre d'affaires
            </h3>
            
            <!-- Sélecteur d'onglets pour le graphique -->
            <div style="display: flex; gap: 4px; background: #f1f5f9; padding: 3px; border-radius: 6px;">
                <button type="button" class="btn btn-sm btn-chart-tab actif" id="tab-7j" onclick="changerPeriode('7j')">
                    7 jours
                </button>
                <button type="button" class="btn btn-sm btn-chart-tab" id="tab-sem" onclick="changerPeriode('sem')">
                    Semaines
                </button>
                <button type="button" class="btn btn-sm btn-chart-tab" id="tab-mois" onclick="changerPeriode('mois')">
                    Mois
                </button>
            </div>
        </div>

        <div style="position: relative; height: 280px; width: 100%;">
            <canvas id="chartEvolutionCA"></canvas>
        </div>
    </div>

    <!-- GRAPHIQUE 2 : TOP DES PRODUITS LES PLUS VENDUS -->
    <div class="carte" style="margin-bottom: 0;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h3 style="font-size: 1.1rem; color: var(--couleur-primaire); margin: 0;">
                🏆 Top des produits les plus vendus
            </h3>
            <span style="font-size: 0.8rem; color: var(--couleur-texte-secondaire);">Par quantité</span>
        </div>

        <div style="position: relative; height: 280px; width: 100%;">
            <canvas id="chartTopProduits"></canvas>
        </div>
    </div>

</div>

<!-- INITIALISATION DES GRAPHIQUES CHART.JS -->
<script>
// Données préparées côté serveur
const donneesCA = {
    '7j': {
        labels: <?= json_encode($chart_7j_labels) ?>,
        valeurs: <?= json_encode($chart_7j_valeurs) ?>,
        titre: 'Chiffre d\'affaires quotidien (FCFA)'
    },
    'sem': {
        labels: <?= json_encode(!empty($chart_sem_labels) ? $chart_sem_labels : ['Aucune vente']) ?>,
        valeurs: <?= json_encode(!empty($chart_sem_valeurs) ? $chart_sem_valeurs : [0]) ?>,
        titre: 'Chiffre d\'affaires hebdomadaire (FCFA)'
    },
    'mois': {
        labels: <?= json_encode(!empty($chart_mois_labels) ? $chart_mois_labels : ['Aucune vente']) ?>,
        valeurs: <?= json_encode(!empty($chart_mois_valeurs) ? $chart_mois_valeurs : [0]) ?>,
        titre: 'Chiffre d\'affaires mensuel (FCFA)'
    }
};

const topProduitsLabels = <?= json_encode(!empty($top_labels) ? $top_labels : ['Aucun article vendu']) ?>;
const topProduitsQtes   = <?= json_encode(!empty($top_qtes) ? $top_qtes : [0]) ?>;

// Configuration du graphique d'évolution du CA
let chartCA = null;
const ctxCA = document.getElementById('chartEvolutionCA').getContext('2d');

function initChartCA(periode) {
    const data = donneesCA[periode];
    
    if (chartCA) {
        chartCA.destroy();
    }

    chartCA = new Chart(ctxCA, {
        type: 'line',
        data: {
            labels: data.labels,
            datasets: [{
                label: data.titre,
                data: data.valeurs,
                borderColor: '#2563eb',
                backgroundColor: 'rgba(37, 99, 235, 0.1)',
                fill: true,
                tension: 0.3,
                borderWidth: 3,
                pointBackgroundColor: '#2563eb',
                pointRadius: 4,
                pointHoverRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: function (context) {
                            return new Intl.NumberFormat('fr-FR').format(context.raw) + ' FCFA';
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function (val) {
                            return new Intl.NumberFormat('fr-FR').format(val) + ' F';
                        }
                    }
                }
            }
        }
    });
}

function changerPeriode(periode) {
    document.querySelectorAll('.btn-chart-tab').forEach(btn => btn.classList.remove('actif'));
    document.getElementById('tab-' + periode).classList.add('actif');
    initChartCA(periode);
}

// Initialisation au chargement
document.addEventListener('DOMContentLoaded', function () {
    initChartCA('7j');

    // Configuration du graphique Top Produits
    const ctxTop = document.getElementById('chartTopProduits').getContext('2d');
    new Chart(ctxTop, {
        type: 'bar',
        data: {
            labels: topProduitsLabels,
            datasets: [{
                label: 'Unités vendues',
                data: topProduitsQtes,
                backgroundColor: [
                    '#10b981', '#3b82f6', '#f59e0b', '#8b5cf6', '#ec4899'
                ],
                borderRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            indexAxis: 'y', // Barres horizontales pour une meilleure lisibilité des noms de produits
            plugins: {
                legend: { display: false }
            },
            scales: {
                x: {
                    beginAtZero: true,
                    ticks: { stepSize: 1 }
                }
            }
        }
    });
});
</script>

<style>
.btn-chart-tab {
    background: transparent;
    border: none;
    padding: 4px 10px;
    font-size: 0.8rem;
    font-weight: 600;
    color: var(--couleur-texte-secondaire);
    border-radius: 4px;
    cursor: pointer;
    transition: all 0.15s ease;
}
.btn-chart-tab.actif {
    background: #ffffff;
    color: var(--couleur-primaire);
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.1);
}
</style>

<?php
// Inclusion du pied de page commun
require_once __DIR__ . '/includes/footer.php';
?>
