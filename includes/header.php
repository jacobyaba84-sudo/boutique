<?php
/**
 * ====================================================================
 * FICHIER : includes/header.php
 * RÔLE : En-tête HTML commun avec barre de navigation latérale (Sidebar)
 *        responsive et persistante via localStorage (sans saut visuel).
 * ====================================================================
 * Pourquoi placer un script synchrone dans le <head> ?
 * Si on attendait la fin du chargement de la page (DOMContentLoaded) pour
 * appliquer l'état replié/ouvert sauvegardé dans localStorage, l'utilisateur
 * verrait la barre latérale s'afficher ouverte puis sauter vers l'état replié.
 * En appliquant les classes sur <html> dès le <head> avec `sans-transition`,
 * l'état exact est dessiné dès la première milliseconde, sans clignotement.
 */

// Démarrage de la session si elle n'est pas encore active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// S'assure que les constantes BASE_URL, ROOT_PATH, $pdo et le logo sont disponibles
if (!defined('BASE_URL') || !isset($pdo)) {
    require_once __DIR__ . '/../config/db.php';
}
if (!function_exists('url_logo_boutique')) {
    require_once __DIR__ . '/fonctions.php';
}
$logo_url = url_logo_boutique();

// Récupération des informations de la session utilisateur
$utilisateur_nom  = $_SESSION['nom'] ?? $_SESSION['utilisateur_nom'] ?? null;
$utilisateur_role = $_SESSION['role'] ?? $_SESSION['utilisateur_role'] ?? null;
$est_connecte     = !empty($_SESSION['user_id']);
$est_gerant       = ($utilisateur_role === 'gerant');

// Détection précise du chemin relatif courant via $_SERVER['PHP_SELF']
$php_self = str_replace('\\', '/', $_SERVER['PHP_SELF'] ?? $_SERVER['SCRIPT_NAME'] ?? '');
$base_norm = rtrim(BASE_URL, '/');
if ($base_norm !== '' && strpos($php_self, $base_norm . '/') === 0) {
    $chemin_actif = ltrim(substr($php_self, strlen($base_norm)), '/');
} else {
    $chemin_actif = ltrim($php_self, '/');
}

// Helper local pour tester l'état actif d'un lien ou d'un dossier
$est_actif = function (string $cible) use ($chemin_actif): bool {
    if (substr($cible, -1) === '/') {
        return strpos($chemin_actif, $cible) === 0;
    }
    return $chemin_actif === $cible;
};

// Calcul du nombre de produits actifs en alerte de stock (RG4) pour le badge du menu
$nb_produits_alerte = 0;
if (isset($pdo)) {
    try {
        $sql_badge = "SELECT COUNT(*) AS nb FROM produits WHERE actif = 1 AND supprime = 0 AND stock <= seuil";
        $stmt_badge = $pdo->prepare($sql_badge);
        $stmt_badge->execute();
        $nb_produits_alerte = (int) $stmt_badge->fetch()['nb'];
    } catch (PDOException $e) {
        $nb_produits_alerte = 0;
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($titre_page ?? 'Gestion de Boutique') ?></title>
    <?php $css_version = @filemtime(__DIR__ . '/../assets/css/style.css') ?: time(); ?>
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css?v=<?= $css_version ?>">
    <!-- Chart.js pour les tableaux de bord et visualisations interactives -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <!-- Restauration immédiate de l'état du menu latéral avant affichage (anti-FOUC) -->
    <script>
    (function () {
        var root = document.documentElement;
        root.classList.add("sans-transition");
        try {
            if (localStorage.getItem("boutique_sidebar_repliee") === "1") {
                root.classList.add("sidebar-repliee");
            }
            var fermes = JSON.parse(localStorage.getItem("boutique_sidebar_groupes_fermes") || "[]");
            if (Array.isArray(fermes) && fermes.length > 0) {
                var css = fermes.map(function (g) {
                    return '.sidebar-groupe[data-groupe="' + String(g).replace(/[^a-z0-9_-]/gi, '') + '"] .sidebar-sous-menu';
                }).join(", ");
                if (css) {
                    var styleEl = document.createElement("style");
                    styleEl.id = "style-sidebar-init";
                    styleEl.textContent = css + " { display: none; }";
                    document.head.appendChild(styleEl);
                }
            }
        } catch (e) {}
    })();
    </script>
</head>
<body class="corps-avec-sidebar">

    <!-- BARRE SUPÉRIEURE POUR ÉCRANS MOBILES -->
    <header class="topbar-mobile">
        <button id="btn-toggle-sidebar" class="btn-burger" aria-label="Ouvrir le menu">
            <span></span>
            <span></span>
            <span></span>
        </button>
        <a href="<?= BASE_URL ?>index.php" class="logo-mobile">
            <?php if ($logo_url): ?>
                <img src="<?= htmlspecialchars($logo_url) ?>" alt="Logo Boutique" class="logo-mobile-img">
            <?php else: ?>
                <span>🏪</span>
            <?php endif; ?>
            <strong>Boutique</strong>
        </a>
        <?php if ($nb_produits_alerte > 0): ?>
            <a href="<?= BASE_URL ?>stock/alertes.php" class="badge-alerte-mobile" title="Produits en alerte">
                ⚠️ <?= $nb_produits_alerte ?>
            </a>
        <?php endif; ?>
    </header>

    <!-- VOILE D'ARRIÈRE-PLAN POUR MOBILE -->
    <div class="sidebar-overlay" id="sidebar-overlay"></div>

    <!-- STRUCTURE GLOBALE DE L'APPLICATION -->
    <div class="app-disposition">
        
        <!-- SIDEBAR DE NAVIGATION LATÉRALE -->
        <aside class="barre-laterale" id="barre-laterale">
            <div class="sidebar-en-tete">
                <a href="<?= BASE_URL ?>index.php" class="sidebar-logo" title="Boutique de Quartier">
                    <?php if ($logo_url): ?>
                        <img src="<?= htmlspecialchars($logo_url) ?>" alt="Logo Boutique" class="sidebar-logo-img">
                    <?php else: ?>
                        <span>🏪</span>
                    <?php endif; ?>
                    <span class="sidebar-texte">Boutique de Quartier</span>
                </a>
                <button id="btn-replier-sidebar" class="btn-replier-sidebar" type="button" title="Replier / Déplier le menu" aria-label="Replier ou déplier le menu">
                    ◀
                </button>
                <button id="btn-fermer-sidebar" class="btn-fermer-sidebar" type="button" aria-label="Fermer le menu">&times;</button>
            </div>

            <!-- PROFIL UTILISATEUR CONNECTÉ -->
            <?php if ($est_connecte): ?>
                <a href="<?= BASE_URL ?>profil.php" class="sidebar-profil" title="Mon profil et sécurité 2FA">
                    <div class="sidebar-avatar">👤</div>
                    <div class="sidebar-infos-utilisateur sidebar-texte">
                        <strong class="sidebar-nom-utilisateur"><?= htmlspecialchars($utilisateur_nom ?? '') ?></strong>
                        <span class="badge-role-sidebar <?= $est_gerant ? 'role-gerant' : 'role-vendeur' ?>">
                            <?= $est_gerant ? '⭐ Gérant' : '🛒 Vendeur' ?>
                        </span>
                    </div>
                </a>
            <?php endif; ?>

            <!-- LIENS DE NAVIGATION REGROUPÉS PAR SECTION -->
            <nav class="sidebar-nav">
                
                <!-- GROUPE : GÉNÉRAL -->
                <div class="sidebar-groupe" data-groupe="general">
                    <button type="button" class="sidebar-groupe-btn">
                        <span class="sidebar-groupe-titre">Général</span>
                        <span class="sidebar-fleche">▾</span>
                    </button>
                    <div class="sidebar-sous-menu">
                        <a href="<?= BASE_URL ?>index.php" class="sidebar-lien <?= $est_actif('index.php') ? 'actif' : '' ?>" title="Dashboard">
                            <span class="sidebar-icone">📊</span> <span class="sidebar-texte">Dashboard</span>
                        </a>
                        <a href="<?= BASE_URL ?>profil.php" class="sidebar-lien <?= $est_actif('profil.php') ? 'actif' : '' ?>" title="Mon profil & 2FA">
                            <span class="sidebar-icone">🔐</span> <span class="sidebar-texte">Mon profil &amp; 2FA</span>
                        </a>
                    </div>
                </div>

                <!-- GROUPE : VENTES -->
                <div class="sidebar-groupe" data-groupe="ventes">
                    <button type="button" class="sidebar-groupe-btn">
                        <span class="sidebar-groupe-titre">Ventes</span>
                        <span class="sidebar-fleche">▾</span>
                    </button>
                    <div class="sidebar-sous-menu">
                        <a href="<?= BASE_URL ?>ventes/nouvelle.php" class="sidebar-lien <?= $est_actif('ventes/nouvelle.php') ? 'actif' : '' ?>" title="Nouvelle vente">
                            <span class="sidebar-icone">🛒</span> <span class="sidebar-texte">Nouvelle vente</span>
                        </a>
                        <a href="<?= BASE_URL ?>ventes/historique.php" class="sidebar-lien <?= ($est_actif('ventes/historique.php') || $est_actif('ventes/recu.php')) ? 'actif' : '' ?>" title="Historique des ventes">
                            <span class="sidebar-icone">🧾</span> <span class="sidebar-texte">Historique des ventes</span>
                        </a>
                    </div>
                </div>

                <!-- GROUPE : CLIENTS & CRÉDITS -->
                <div class="sidebar-groupe" data-groupe="clients">
                    <button type="button" class="sidebar-groupe-btn">
                        <span class="sidebar-groupe-titre">Clients &amp; Crédits</span>
                        <span class="sidebar-fleche">▾</span>
                    </button>
                    <div class="sidebar-sous-menu">
                        <a href="<?= BASE_URL ?>clients/liste.php" class="sidebar-lien <?= $est_actif('clients/') ? 'actif' : '' ?>" title="Clients">
                            <span class="sidebar-icone">👥</span> <span class="sidebar-texte">Clients</span>
                        </a>
                        <a href="<?= BASE_URL ?>remboursements/liste.php" class="sidebar-lien <?= $est_actif('remboursements/') ? 'actif' : '' ?>" title="Crédits & Remboursements">
                            <span class="sidebar-icone">💳</span> <span class="sidebar-texte">Crédits &amp; Remb.</span>
                        </a>
                    </div>
                </div>

                <!-- GROUPE : PRODUITS -->
                <div class="sidebar-groupe" data-groupe="produits">
                    <button type="button" class="sidebar-groupe-btn">
                        <span class="sidebar-groupe-titre">Produits</span>
                        <span class="sidebar-fleche">▾</span>
                    </button>
                    <div class="sidebar-sous-menu">
                        <a href="<?= BASE_URL ?>produits/liste.php" class="sidebar-lien <?= $est_actif('produits/') ? 'actif' : '' ?>" title="Catalogue des produits">
                            <span class="sidebar-icone">📦</span> <span class="sidebar-texte">Catalogue</span>
                        </a>
                    </div>
                </div>

                <!-- GROUPE : STOCK -->
                <div class="sidebar-groupe" data-groupe="stock">
                    <button type="button" class="sidebar-groupe-btn">
                        <span class="sidebar-groupe-titre">Stock</span>
                        <span class="sidebar-fleche">▾</span>
                    </button>
                    <div class="sidebar-sous-menu">
                        <a href="<?= BASE_URL ?>stock/entree.php" class="sidebar-lien <?= $est_actif('stock/entree.php') ? 'actif' : '' ?>" title="Entrée de stock">
                            <span class="sidebar-icone">📥</span> <span class="sidebar-texte">Entrée de stock</span>
                        </a>
                        <a href="<?= BASE_URL ?>stock/sortie.php" class="sidebar-lien <?= $est_actif('stock/sortie.php') ? 'actif' : '' ?>" title="Sortie manuelle">
                            <span class="sidebar-icone">📤</span> <span class="sidebar-texte">Sortie manuelle</span>
                        </a>
                        <a href="<?= BASE_URL ?>stock/mouvements.php" class="sidebar-lien <?= $est_actif('stock/mouvements.php') ? 'actif' : '' ?>" title="Mouvements">
                            <span class="sidebar-icone">📜</span> <span class="sidebar-texte">Mouvements</span>
                        </a>
                    </div>
                </div>

                <!-- GROUPE : ALERTES & JOURNAL -->
                <div class="sidebar-groupe" data-groupe="surveillance">
                    <button type="button" class="sidebar-groupe-btn">
                        <span class="sidebar-groupe-titre">Surveillance</span>
                        <span class="sidebar-fleche">▾</span>
                    </button>
                    <div class="sidebar-sous-menu">
                        <a href="<?= BASE_URL ?>stock/alertes.php" class="sidebar-lien <?= $est_actif('stock/alertes.php') ? 'actif' : '' ?>" title="Alertes stock">
                            <span class="sidebar-icone">⚠️</span> <span class="sidebar-texte">Alertes stock</span>
                            <?php if ($nb_produits_alerte > 0): ?>
                                <span class="badge-alerte-nav"><?= $nb_produits_alerte ?></span>
                            <?php endif; ?>
                        </a>
                        <a href="<?= BASE_URL ?>journal.php" class="sidebar-lien <?= $est_actif('journal.php') ? 'actif' : '' ?>" title="<?= $est_gerant ? 'Journal d\'actions (équipe)' : 'Mon journal d\'actions' ?>">
                            <span class="sidebar-icone">🛡️</span> <span class="sidebar-texte"><?= $est_gerant ? 'Journal d\'actions' : 'Mes actions' ?></span>
                        </a>
                    </div>
                </div>

                <!-- GROUPE : ADMINISTRATION (RÉSERVÉ AU GÉRANT, RG8) -->
                <?php if ($est_gerant): ?>
                    <div class="sidebar-groupe" data-groupe="admin">
                        <button type="button" class="sidebar-groupe-btn">
                            <span class="sidebar-groupe-titre">Administration</span>
                            <span class="sidebar-fleche">▾</span>
                        </button>
                        <div class="sidebar-sous-menu">
                            <a href="<?= BASE_URL ?>utilisateurs/liste.php" class="sidebar-lien <?= $est_actif('utilisateurs/') ? 'actif' : '' ?>" title="Utilisateurs">
                                <span class="sidebar-icone">👥</span> <span class="sidebar-texte">Utilisateurs</span>
                            </a>
                            <a href="<?= BASE_URL ?>corbeille.php" class="sidebar-lien <?= $est_actif('corbeille.php') ? 'actif' : '' ?>" title="Corbeille">
                                <span class="sidebar-icone">🗑️</span> <span class="sidebar-texte">Corbeille</span>
                            </a>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- DÉCONNEXION -->
                <div class="sidebar-groupe" style="margin-top: auto; padding-top: 15px; border-top: 1px solid rgba(255, 255, 255, 0.1);">
                    <a href="<?= BASE_URL ?>logout.php" class="sidebar-lien sidebar-lien-logout" title="Déconnexion">
                        <span class="sidebar-icone">🚪</span> <span class="sidebar-texte">Déconnexion</span>
                    </a>
                </div>
            </nav>
        </aside>

        <!-- ZONE DE CONTENU PRINCIPAL -->
        <div class="conteneur-corps-app">
            <main class="conteneur principal">
                
                <?php
                // Messages flash
                if (!empty($_SESSION['message_succes'])): ?>
                    <div class="succes">
                        <?= htmlspecialchars($_SESSION['message_succes']) ?>
                    </div>
                    <?php unset($_SESSION['message_succes']); ?>
                <?php endif; ?>

                <?php if (!empty($_SESSION['message_erreur'])): ?>
                    <div class="alerte">
                        <?= htmlspecialchars($_SESSION['message_erreur']) ?>
                    </div>
                    <?php unset($_SESSION['message_erreur']); ?>
                <?php endif; ?>

                <?php if (!empty($_GET['msg'])): ?>
                    <div class="succes">
                        <?= htmlspecialchars($_GET['msg']) ?>
                    </div>
                <?php endif; ?>
