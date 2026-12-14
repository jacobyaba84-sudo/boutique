<?php
/**
 * ====================================================================
 * FICHIER : produits/ajouter.php
 * RÔLE : Formulaire et traitement d'ajout d'un nouveau produit au catalogue.
 * ====================================================================
 * Pourquoi ce fichier utilise-t-il une TRANSACTION PDO ?
 * Lorsqu'un nouveau produit est créé avec un stock de départ > 0, deux
 * opérations doivent impérativement réussir ensemble :
 * 1. La création du produit dans la table 'produits'
 * 2. L'enregistrement du mouvement dans 'mouvements_stock' (RG9)
 * Si l'une échoue, la transaction annule tout (rollBack) pour éviter
 * d'avoir un stock sans trace dans l'historique !
 */

// RÈGLE 7 : Contrôle de session
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

$erreurs = [];

// Récupération de la valeur par défaut pour le seuil d'alerte depuis la table 'parametres'
$seuil_defaut_val = (int) lire_parametre($pdo, 'seuil_defaut');
if ($seuil_defaut_val <= 0) {
    $seuil_defaut_val = 10; // Valeur de sécurité
}

$nom = '';
$categorie = '';
$prix_achat = '';
$prix_vente = '';
$stock_initial = '0';
$seuil = (string)$seuil_defaut_val;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom           = trim($_POST['nom'] ?? '');
    $categorie     = trim($_POST['categorie'] ?? '');
    $prix_achat    = trim($_POST['prix_achat'] ?? '');
    $prix_vente    = trim($_POST['prix_vente'] ?? '');
    $stock_initial = trim($_POST['stock_initial'] ?? '0');
    $seuil         = trim($_POST['seuil'] ?? (string)$seuil_defaut_val);

    // 1. VALIDATION CÔTÉ SERVEUR (RÈGLE 4)
    if ($nom === '') {
        $erreurs[] = "Le nom du produit est obligatoire.";
    }

    if (!is_numeric($prix_vente) || (int)$prix_vente <= 0) {
        $erreurs[] = "Le prix de vente doit être un nombre entier strictement supérieur à 0 FCFA.";
    }

    if (!is_numeric($stock_initial) || (int)$stock_initial < 0) {
        $erreurs[] = "Le stock initial ne peut pas être négatif (doit être &ge; 0).";
    }

    if (!is_numeric($seuil) || (int)$seuil < 0) {
        $erreurs[] = "Le seuil d'alerte ne peut pas être négatif.";
    }

    $prix_achat_val = ($prix_achat !== '' && is_numeric($prix_achat)) ? (int)$prix_achat : null;
    $prix_vente_val = (int)$prix_vente;
    $stock_val      = (int)$stock_initial;
    $seuil_val      = (int)$seuil;

    // 2. EXÉCUTION DANS UNE TRANSACTION PDO
    if (empty($erreurs)) {
        try {
            // Début de la transaction atomique
            $pdo->beginTransaction();

            // Étape A : Insertion du produit dans la table 'produits'
            $sql_prod = "INSERT INTO produits (nom, categorie, prix_achat, prix_vente, stock, seuil, actif) 
                         VALUES (:nom, :categorie, :prix_achat, :prix_vente, :stock, :seuil, 1)";
            $stmt_prod = $pdo->prepare($sql_prod);
            $stmt_prod->execute([
                ':nom'        => $nom,
                ':categorie'  => ($categorie !== '' ? $categorie : null),
                ':prix_achat' => $prix_achat_val,
                ':prix_vente' => $prix_vente_val,
                ':stock'      => $stock_val,
                ':seuil'      => $seuil_val
            ]);

            // Récupération de l'identifiant du produit nouvellement créé
            $nouveau_produit_id = (int)$pdo->lastInsertId();

            // Étape B (RÈGLE RG9) : Si le stock initial est supérieur à 0, on trace l'entrée de stock
            if ($stock_val > 0) {
                $sql_mvt = "INSERT INTO mouvements_stock (produit_id, type, quantite, motif) 
                            VALUES (:produit_id, 'entree', :quantite, 'Stock initial')";
                $stmt_mvt = $pdo->prepare($sql_mvt);
                $stmt_mvt->execute([
                    ':produit_id' => $nouveau_produit_id,
                    ':quantite'   => $stock_val
                ]);
            }

            // Tout s'est bien passé : on valide définitivement en base
            $pdo->commit();

            // Journalisation de la création dans journal_actions
            enregistrer_action($pdo, 'creation_produit', "Création du produit « " . $nom . " » (ID: " . $nouveau_produit_id . ", Prix: " . formater_fcfa($prix_vente_val) . ", Stock initial: " . $stock_val . ")");

            // RÈGLE 5 : Redirection après POST avec message explicite
            header("Location: " . BASE_URL . "produits/liste.php?msg=" . urlencode("Le produit '$nom' a été créé avec succès."));
            exit;

        } catch (PDOException $e) {
            // En cas d'anomalie, on annule toutes les opérations de la transaction
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Erreur ajout produit : " . $e->getMessage());
            $erreurs[] = "Une erreur est survenue lors de l'enregistrement en base de données.";
        }
    }
}

$titre_page = "Nouveau produit - Boutique";
require_once __DIR__ . '/../includes/header.php';
?>

<div class="carte" style="max-width: 650px; margin: 0 auto;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
        <h2 class="carte-titre" style="margin-bottom: 0;">➕ Ajouter un produit au catalogue</h2>
        <a href="<?= BASE_URL ?>produits/liste.php" class="btn btn-sm btn-secondaire">
            ⬅️ Retour au catalogue
        </a>
    </div>

    <?php if (!empty($erreurs)): ?>
        <div class="alerte">
            <strong>Veuillez corriger les erreurs suivantes :</strong>
            <ul style="margin-top: 8px; margin-left: 20px;">
                <?php foreach ($erreurs as $err): ?>
                    <li><?= htmlspecialchars($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form action="<?= BASE_URL ?>produits/ajouter.php" method="POST">
        <div class="groupe-formulaire">
            <label for="nom">Désignation du produit :</label>
            <input type="text" id="nom" name="nom" required 
                   value="<?= htmlspecialchars($nom) ?>" 
                   placeholder="Ex: Savon de ménage, Sucre 1 kg...">
        </div>

        <div class="groupe-formulaire">
            <label for="categorie">Famille de produits (Facultatif) :</label>
            <input type="text" id="categorie" name="categorie" list="liste-familles"
                   value="<?= htmlspecialchars($categorie) ?>" 
                   placeholder="Ex: Alimentation, Produits ménagers, Boissons...">
            <datalist id="liste-familles">
                <option value="Alimentation">
                <option value="Boissons">
                <option value="Hygiène">
                <option value="Produits ménagers">
                <option value="Entretien">
                <option value="Divers">
            </datalist>
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
            <div class="groupe-formulaire">
                <label for="prix_achat">Prix d'achat unitaire en FCFA (Facultatif) :</label>
                <input type="number" id="prix_achat" name="prix_achat" min="0" step="1" 
                       value="<?= htmlspecialchars($prix_achat) ?>" 
                       placeholder="Ex: 500">
            </div>

            <div class="groupe-formulaire">
                <label for="prix_vente">Prix de vente unitaire (FCFA) :</label>
                <input type="number" id="prix_vente" name="prix_vente" min="1" step="1" required 
                       value="<?= htmlspecialchars($prix_vente) ?>" 
                       placeholder="Ex: 650">
                <small style="color: var(--couleur-texte-secondaire);">Strictement supérieur à 0 FCFA.</small>
            </div>
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
            <div class="groupe-formulaire">
                <label for="stock_initial">Stock initial (unités) :</label>
                <input type="number" id="stock_initial" name="stock_initial" min="0" step="1" required 
                       value="<?= htmlspecialchars($stock_initial) ?>">
                <small style="color: var(--couleur-texte-secondaire);">Génère automatiquement une entrée de stock si &gt; 0 (RG9).</small>
            </div>

            <div class="groupe-formulaire">
                <label for="seuil">Seuil d'alerte :</label>
                <input type="number" id="seuil" name="seuil" min="0" step="1" required 
                       value="<?= htmlspecialchars($seuil) ?>">
                <small style="color: var(--couleur-texte-secondaire);">Alerte déclenchée si stock &le; seuil (RG4).</small>
            </div>
        </div>

        <div style="display: flex; gap: 10px; margin-top: 24px;">
            <button type="submit" class="btn btn-primaire" style="flex: 1;">
                💾 Enregistrer le produit
            </button>
            <a href="<?= BASE_URL ?>produits/liste.php" class="btn btn-secondaire">
                Annuler
            </a>
        </div>
    </form>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
