<?php
/**
 * ====================================================================
 * FICHIER : includes/header.php
 * RÔLE : En-tête HTML commun avec barre de navigation latérale (Sidebar) responsive.
 * ====================================================================
 * Pourquoi une navigation latérale regroupée ?
 * Dans une application de caisse et de gestion commerciale, une barre latérale
 * permet d'accéder instantanément à tous les modules sans encombrer la vue.
 * Sur ordinateur, elle reste fixe pour un confort maximal au comptoir.
 * Sur smartphone ou tablette, elle se replie élégamment derrière un bouton menu.
 */

// Démarrage de la session si elle n'est pas encore active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// S'assure que les constantes BASE_URL et ROOT_PATH et l'objet $pdo sont disponibles
if (!defined('BASE_URL') || !isset($pdo)) {
    require_once __DIR__ . '/../config/db.php';
}

// Récupération des informations de la session utilisateur
$utilisateur_nom = $_SESSION['nom'] ?? $_SESSION['utilisateur_nom'] ?? null;
$utilisateur_role = $_SESSION['role'] ?? $_SESSION['utilisateur_role'] ?? null;
$est_connecte = !empty($_SESSION['user_id']);
$est_gerant = ($utilisateur_role === 'gerant');

// Détection de la page courante pour surligner le menu actif
$page_courante = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');

// Calcul du nombre de produits actifs en alerte de stock (RG4) pour le badge du menu (excluant supprimés)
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
    <!-- Feuille de styles principale du projet (avec versionning pour éviter le cache navigateur) -->
    <?php $css_version = @filemtime(__DIR__ . '/../assets/css/style.css') ?: time(); ?>
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css?v=<?= $css_version ?>">
    <!-- Chart.js pour les tableaux de bord et visualisations interactives -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body class="corps-avec-sidebar">

    <!-- BARRE SUPÉRIEURE POUR ÉCRANS MOBILES -->
    <header class="topbar-mobile">
        <button id="btn-toggle-sidebar" class="btn-burger" aria-label="Ouvrir le menu">
            <span></span>
            <span></span>
            <span></span>
        </button>
        <a href="<?= BASE_URL ?>index.php" class="logo-mobile">🏪 <strong>Boutique</strong></a>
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
                <a href="<?= BASE_URL ?>index.php" class="sidebar-logo">
                    🏪 <span>Boutique de Quartier</span>
                </a>
                <button id="btn-fermer-sidebar" class="btn-fermer-sidebar" aria-label="Fermer le menu">&times;</button>
            </div>

            <!-- PROFIL UTILISATEUR CONNECTÉ -->
            <?php if ($est_connecte): ?>
                <div class="sidebar-profil">
                    <div class="sidebar-avatar">👤</div>
                    <div class="sidebar-infos-utilisateur">
                        <strong class="sidebar-nom-utilisateur"><?= htmlspecialchars($utilisateur_nom ?? '') ?></strong>
                        <span class="badge-role-sidebar <?= $est_gerant ? 'role-gerant' : 'role-vendeur' ?>">
                            <?= $est_gerant ? '⭐ Gérant' : '🛒 Vendeur' ?>
                        </span>
                    </div>
                </div>
            <?php endif; ?>

            <!-- LIENS DE NAVIGATION REGROUPÉS PAR SECTION -->
            <nav class="sidebar-nav">
                
                <!-- GROUPE : GÉNÉRAL -->
                <div class="sidebar-groupe">
                    <span class="sidebar-groupe-titre">Général</span>
                    <?php $est_accueil = (basename($page_courante) === 'index.php' && strpos($page_courante, '/produits/') === false && strpos($page_courante, '/stock/') === false && strpos($page_courante, '/utilisateurs/') === false && strpos($page_courante, '/ventes/') === false); ?>
                    <a href="<?= BASE_URL ?>index.php" class="sidebar-lien <?= $est_accueil ? 'actif' : '' ?>">
                        <span class="sidebar-icone">📊</span> Dashboard
                    </a>
                    <a href="<?= BASE_URL ?>profil.php" class="sidebar-lien <?= strpos($page_courante, 'profil.php') !== false ? 'actif' : '' ?>">
                        <span class="sidebar-icone">🔐</span> Mon profil &amp; 2FA
                    </a>
                </div>

                <!-- GROUPE : VENTES -->
                <div class="sidebar-groupe">
                    <span class="sidebar-groupe-titre">Ventes</span>
                    <a href="<?= BASE_URL ?>ventes/nouvelle.php" class="sidebar-lien <?= strpos($page_courante, 'ventes/nouvelle.php') !== false ? 'actif' : '' ?>">
                        <span class="sidebar-icone">🛒</span> Nouvelle vente
                    </a>
                    <a href="<?= BASE_URL ?>ventes/historique.php" class="sidebar-lien <?= strpos($page_courante, 'ventes/historique.php') !== false ? 'actif' : '' ?>">
                        <span class="sidebar-icone">🧾</span> Historique des ventes
                    </a>
                </div>

                <!-- GROUPE : PRODUITS -->
                <div class="sidebar-groupe">
                    <span class="sidebar-groupe-titre">Produits</span>
                    <a href="<?= BASE_URL ?>produits/liste.php" class="sidebar-lien <?= strpos($page_courante, 'produits/liste.php') !== false ? 'actif' : '' ?>">
                        <span class="sidebar-icone">📦</span> Catalogue
                    </a>
                    <a href="<?= BASE_URL ?>produits/ajouter.php" class="sidebar-lien <?= strpos($page_courante, 'produits/ajouter.php') !== false ? 'actif' : '' ?>">
                        <span class="sidebar-icone">➕</span> Ajouter un produit
                    </a>
                </div>

                <!-- GROUPE : STOCK -->
                <div class="sidebar-groupe">
                    <span class="sidebar-groupe-titre">Stock</span>
                    <a href="<?= BASE_URL ?>stock/entree.php" class="sidebar-lien <?= strpos($page_courante, 'stock/entree.php') !== false ? 'actif' : '' ?>">
                        <span class="sidebar-icone">📥</span> Entrée de stock
                    </a>
                    <a href="<?= BASE_URL ?>stock/sortie.php" class="sidebar-lien <?= strpos($page_courante, 'stock/sortie.php') !== false ? 'actif' : '' ?>">
                        <span class="sidebar-icone">📤</span> Sortie manuelle
                    </a>
                    <a href="<?= BASE_URL ?>stock/mouvements.php" class="sidebar-lien <?= strpos($page_courante, 'stock/mouvements.php') !== false ? 'actif' : '' ?>">
                        <span class="sidebar-icone">📜</span> Mouvements
                    </a>
                </div>

                <!-- GROUPE : ALERTES -->
                <div class="sidebar-groupe">
                    <span class="sidebar-groupe-titre">Surveillance</span>
                    <a href="<?= BASE_URL ?>stock/alertes.php" class="sidebar-lien <?= strpos($page_courante, 'stock/alertes.php') !== false ? 'actif' : '' ?>">
                        <span class="sidebar-icone">⚠️</span> Alertes stock
                        <?php if ($nb_produits_alerte > 0): ?>
                            <span class="badge-alerte-nav"><?= $nb_produits_alerte ?></span>
                        <?php endif; ?>
                    </a>
                </div>

                <!-- GROUPE : ADMINISTRATION (RÉSERVÉ AU GÉRANT, RG8) -->
                <?php if ($est_gerant): ?>
                    <div class="sidebar-groupe">
                        <span class="sidebar-groupe-titre">Administration</span>
                        <a href="<?= BASE_URL ?>utilisateurs/liste.php" class="sidebar-lien <?= strpos($page_courante, 'utilisateurs/') !== false ? 'actif' : '' ?>">
                            <span class="sidebar-icone">👥</span> Utilisateurs
                        </a>
                        <a href="<?= BASE_URL ?>journal.php" class="sidebar-lien <?= strpos($page_courante, 'journal.php') !== false ? 'actif' : '' ?>">
                            <span class="sidebar-icone">🛡️</span> Journal d'actions
                        </a>
                        <a href="<?= BASE_URL ?>corbeille.php" class="sidebar-lien <?= strpos($page_courante, 'corbeille.php') !== false ? 'actif' : '' ?>">
                            <span class="sidebar-icone">🗑️</span> Corbeille
                        </a>
                    </div>
                <?php endif; ?>

                <!-- DÉCONNEXION -->
                <div class="sidebar-groupe" style="margin-top: auto; padding-top: 15px; border-top: 1px solid rgba(255, 255, 255, 0.1);">
                    <a href="<?= BASE_URL ?>logout.php" class="sidebar-lien sidebar-lien-logout">
                        <span class="sidebar-icone">🚪</span> Déconnexion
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
