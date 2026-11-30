<?php
/**
 * ====================================================================
 * FICHIER : includes/header.php
 * RÔLE : En-tête HTML commun à toutes les pages de l'application
 *        (DOCTYPE, balises meta, feuille de style CSS, barre de navigation).
 * ====================================================================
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

// Calcul du nombre de produits actifs en alerte de stock (RG4) pour le badge du menu
$nb_produits_alerte = 0;
if (isset($pdo)) {
    try {
        $sql_badge = "SELECT COUNT(*) AS nb FROM produits WHERE actif = 1 AND stock <= seuil";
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
    <!-- Feuille de styles principale du projet -->
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css">
</head>
<body>
    <header class="entete-principale">
        <div class="conteneur navigation-conteneur">
            <div class="logo">
                <a href="<?= BASE_URL ?>index.php">🏪 <strong>Boutique</strong></a>
            </div>

            <!-- Barre de navigation -->
            <nav class="barre-nav">
                <ul class="menu-navigation">
                    <li><a href="<?= BASE_URL ?>index.php">Accueil</a></li>
                    <li><a href="<?= BASE_URL ?>ventes/nouvelle.php">Nouvelle vente</a></li>
                    <li><a href="<?= BASE_URL ?>ventes/historique.php">Historique</a></li>
                    <li><a href="<?= BASE_URL ?>produits/liste.php">Produits</a></li>
                    <li><a href="<?= BASE_URL ?>stock/index.php">Stock</a></li>
                    <li>
                        <a href="<?= BASE_URL ?>stock/alertes.php">
                            Alertes
                            <?php if ($nb_produits_alerte > 0): ?>
                                <span class="badge-alerte"><?= $nb_produits_alerte ?></span>
                            <?php endif; ?>
                        </a>
                    </li>

                    <!-- RÈGLE RG8 : Le menu Utilisateurs est réservé exclusivement au gérant -->
                    <?php if ($est_gerant): ?>
                        <li><a href="<?= BASE_URL ?>utilisateurs/liste.php" class="lien-gerant">Utilisateurs</a></li>
                    <?php endif; ?>
                </ul>
            </nav>

            <!-- Zone utilisateur connecté / Déconnexion -->
            <div class="zone-utilisateur">
                <?php if ($est_connecte): ?>
                    <span class="badge-utilisateur">
                        👤 <?= htmlspecialchars($utilisateur_nom ?? '') ?> 
                        <small>(<?= htmlspecialchars($utilisateur_role ?? '') ?>)</small>
                    </span>
                    <a href="<?= BASE_URL ?>logout.php" class="btn btn-sm btn-deconnexion">Déconnexion</a>
                <?php else: ?>
                    <a href="<?= BASE_URL ?>login.php" class="btn btn-sm btn-primaire">Connexion</a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <!-- Début du contenu principal de la page -->
    <main class="conteneur principal">
        
        <?php
        // Affichage automatique des messages flash de succès ou d'erreur s'ils existent en session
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

        <?php
        // Prise en charge des messages passés via l'URL ?msg=...
        if (!empty($_GET['msg'])): ?>
            <div class="succes">
                <?= htmlspecialchars($_GET['msg']) ?>
            </div>
        <?php endif; ?>
