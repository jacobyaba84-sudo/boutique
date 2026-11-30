<?php
/**
 * ====================================================================
 * FICHIER : test_db.php
 * RÔLE : Page de vérification temporaire de la connexion à la base de données
 *        et du bon fonctionnement des premières fonctions utilitaires.
 * ====================================================================
 * Ce fichier est destiné aux tests initiaux. Il pourra être supprimé
 * une fois que le fonctionnement général est validé.
 */

// 1. Inclusion des fichiers de configuration et des fonctions
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/fonctions.php';

// Définition du titre de la page pour le <title> dans header.php
$titre_page = "Test de Connexion - Boutique";

// 2. Inclusion de l'en-tête HTML commun
require_once __DIR__ . '/includes/header.php';

// 3. Test de requête SQL sur la table produits
try {
    // RÈGLE : Requête SQL préparée pour compter le nombre de produits en base
    $sql = "SELECT COUNT(*) AS total_produits FROM produits";
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $ligne = $stmt->fetch();
    $total_produits = (int) $ligne['total_produits'];
    $connexion_reussie = true;
} catch (PDOException $e) {
    $connexion_reussie = false;
    $message_erreur = $e->getMessage();
}

// 4. Test des fonctions de calcul (RG1, RG2 et formater_fcfa)
$test_montant = 127500;
$test_format = formater_fcfa($test_montant);

// Test de calcul de la remise sur un achat de 60 000 FCFA (seuil = 50 000 FCFA -> remise 5% = 3 000 FCFA)
$test_achat = 60000;
$remise_calculee = calculer_remise($pdo, $test_achat);
?>

<div class="carte">
    <h2 class="carte-titre">🛠️ Page de test des fondations du projet</h2>
    
    <?php if ($connexion_reussie): ?>
        <div class="succes">
            <strong>Succès :</strong> La connexion à la base de données MySQL <code>boutique</code> fonctionne parfaitement !
        </div>
        
        <p>
            <strong>Nombre de produits enregistrés dans la table <code>produits</code> :</strong>
            <span class="btn btn-sm btn-primaire"><?= htmlspecialchars((string)$total_produits) ?> produit(s)</span>
        </p>

        <hr style="margin: 20px 0; border: 0; border-top: 1px solid #e5e7eb;">

        <h3>Vérification des fonctions utilitaires :</h3>
        <ul style="margin-top: 10px; margin-left: 20px;">
            <li>
                <strong>Fonction <code>formater_fcfa()</code> :</strong>
                127500 est formaté en <em><?= htmlspecialchars($test_format) ?></em>
            </li>
            <li>
                <strong>Fonction <code>calculer_remise()</code> (Règle RG2) :</strong>
                Pour un sous-total de <?= htmlspecialchars(formater_fcfa($test_achat)) ?>,
                la remise calculée (5 %) est de : <strong><?= htmlspecialchars(formater_fcfa($remise_calculee)) ?></strong>
            </li>
            <li>
                <strong>Valeur du paramètre <code>seuil_remise</code> en base :</strong>
                <?= htmlspecialchars(formater_fcfa((int)lire_parametre($pdo, 'seuil_remise'))) ?>
            </li>
            <li>
                <strong>Valeur du paramètre <code>taux_remise</code> en base :</strong>
                <?= htmlspecialchars(lire_parametre($pdo, 'taux_remise')) ?> %
            </li>
        </ul>
    <?php else: ?>
        <div class="alerte">
            <strong>Échec de la connexion :</strong> Impossible d'interroger la table <code>produits</code>.
        </div>
    <?php endif; ?>
</div>

<?php
// 5. Inclusion du pied de page commun
require_once __DIR__ . '/includes/footer.php';
?>
