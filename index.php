<?php
/**
 * ====================================================================
 * FICHIER : index.php
 * RÔLE : Tableau de bord principal de l'application (Page d'accueil protégée).
 * ====================================================================
 * Pourquoi ce fichier existe-t-il ?
 * C'est le point central où atterrit le vendeur ou le gérant après connexion.
 * Il donne en un coup d'œil les indicateurs clés de la journée :
 * chiffre d'affaires, volume de ventes et alertes de réapprovisionnement.
 */

// RÈGLE 7 : Obligatoire en TOUTE PREMIÈRE LIGNE des pages protégées
// Si l'utilisateur n'est pas connecté, auth.php le renvoie vers login.php
require_once __DIR__ . '/includes/auth.php';

// Inclusion des fichiers nécessaires (base de données, fonctions et gabarit)
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/fonctions.php';

$titre_page = "Tableau de bord - Boutique";

// ====================================================================
// CALCUL DES INDICATEURS CLÉS DU JOUR
// ====================================================================

// 1. Chiffre d'affaires du jour (somme des totaux des ventes d'aujourd'hui)
// RÈGLE : Requête préparée. CURDATE() filtre sur la date actuelle.
// COALESCE renvoie 0 si aucune vente n'a encore été réalisée aujourd'hui (au lieu de NULL).
$sql_ca = "SELECT COALESCE(SUM(total), 0) AS ca_jour 
           FROM ventes 
           WHERE DATE(date_vente) = CURDATE()";
$stmt_ca = $pdo->prepare($sql_ca);
$stmt_ca->execute();
$ca_du_jour = (int) $stmt_ca->fetch()['ca_jour'];

// 2. Nombre total de ventes réalisées aujourd'hui
$sql_ventes = "SELECT COUNT(*) AS nb_ventes 
               FROM ventes 
               WHERE DATE(date_vente) = CURDATE()";
$stmt_ventes = $pdo->prepare($sql_ventes);
$stmt_ventes->execute();
$ventes_du_jour = (int) $stmt_ventes->fetch()['nb_ventes'];

// 3. Nombre de produits en alerte de stock (RÈGLE RG4)
// Un produit actif est en alerte si sa quantité disponible est inférieure ou égale à son seuil.
$sql_alertes = "SELECT COUNT(*) AS nb_alertes 
                FROM produits 
                WHERE actif = 1 AND stock <= seuil";
$stmt_alertes = $pdo->prepare($sql_alertes);
$stmt_alertes->execute();
$produits_en_alerte = (int) $stmt_alertes->fetch()['nb_alertes'];

// Inclusion de l'en-tête HTML commun
require_once __DIR__ . '/includes/header.php';
?>

<!-- Message d'accueil personnalisé -->
<div class="carte" style="background: linear-gradient(135deg, #eff6ff 0%, #ffffff 100%);">
    <h2>👋 Bienvenue, <?= htmlspecialchars($_SESSION['nom'] ?? 'Utilisateur') ?> !</h2>
    <p style="color: var(--couleur-texte-secondaire); margin-top: 6px;">
        Connecté en tant que <strong><?= htmlspecialchars($_SESSION['role'] ?? '') ?></strong>. 
        Voici l'état des activités de votre boutique aujourd'hui.
    </p>
</div>

<!-- Grille des 3 chiffres clés -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 24px;">

    <!-- Chiffre clé 1 : Chiffre d'affaires du jour -->
    <div class="carte" style="text-align: center; border-top: 4px solid var(--couleur-primaire);">
        <h3 style="color: var(--couleur-texte-secondaire); font-size: 1rem; margin-bottom: 10px;">
            💰 Chiffre d'affaires du jour
        </h3>
        <p style="font-size: 1.8rem; font-weight: bold; color: var(--couleur-primaire);">
            <?= htmlspecialchars(formater_fcfa($ca_du_jour)) ?>
        </p>
        <small style="color: var(--couleur-texte-secondaire);">Total des encaissements aujourd'hui</small>
    </div>

    <!-- Chiffre clé 2 : Nombre de ventes du jour -->
    <div class="carte" style="text-align: center; border-top: 4px solid var(--couleur-succes);">
        <h3 style="color: var(--couleur-texte-secondaire); font-size: 1rem; margin-bottom: 10px;">
            🧾 Ventes du jour
        </h3>
        <p style="font-size: 1.8rem; font-weight: bold; color: var(--couleur-succes);">
            <?= htmlspecialchars((string)$ventes_du_jour) ?>
        </p>
        <small style="color: var(--couleur-texte-secondaire);">Tickets de caisse validés</small>
    </div>

    <!-- Chiffre clé 3 : Alertes de réapprovisionnement (RG4) -->
    <div class="carte" style="text-align: center; border-top: 4px solid <?= $produits_en_alerte > 0 ? 'var(--couleur-alerte)' : 'var(--couleur-succes)' ?>;">
        <h3 style="color: var(--couleur-texte-secondaire); font-size: 1rem; margin-bottom: 10px;">
            ⚠️ Produits en alerte (stock &le; seuil)
        </h3>
        <p style="font-size: 1.8rem; font-weight: bold; color: <?= $produits_en_alerte > 0 ? 'var(--couleur-alerte)' : 'var(--couleur-succes)' ?>;">
            <?= htmlspecialchars((string)$produits_en_alerte) ?>
        </p>
        <small style="color: var(--couleur-texte-secondaire);">Articles nécessitant un réapprovisionnement</small>
    </div>

</div>

<!-- Raccourcis rapides d'actions fréquentes -->
<div class="carte">
    <h3 class="carte-titre">⚡ Actions rapides</h3>
    <div style="display: flex; gap: 12px; flex-wrap: wrap;">
        <a href="<?= BASE_URL ?>ventes/nouvelle.php" class="btn btn-primaire">
            🛒 Enregistrer une nouvelle vente
        </a>
        <a href="<?= BASE_URL ?>stock/alertes.php" class="btn <?= $produits_en_alerte > 0 ? 'btn-danger' : 'btn-secondaire' ?>">
            ⚠️ Voir les alertes de stock (<?= (int)$produits_en_alerte ?>)
        </a>
        <a href="<?= BASE_URL ?>produits/index.php" class="btn btn-secondaire">
            📦 Consulter le catalogue des produits
        </a>
        <a href="<?= BASE_URL ?>ventes/historique.php" class="btn btn-secondaire">
            📋 Historique des ventes
        </a>
    </div>
</div>

<?php
// Inclusion du pied de page commun
require_once __DIR__ . '/includes/footer.php';
?>
