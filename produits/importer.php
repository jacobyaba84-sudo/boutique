<?php
/**
 * ====================================================================
 * FICHIER : produits/importer.php
 * RÔLE : Importation en masse d'un catalogue de produits au format CSV.
 * ====================================================================
 * Pourquoi permettre l'import CSV ?
 * Lorsqu'une boutique démarre ou reçoit un nouveau tarif grossiste sous Excel,
 * saisir des dizaines de produits un par un est long. L'import CSV insère
 * tout le catalogue dans une transaction PDO sécurisée et trace les stocks
 * initiaux dans mouvements_stock (RG9).
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

$erreurs = [];
$rapport = '';

// Téléchargement d'un modèle CSV prêt à ouvrir dans Excel
if (isset($_GET['modele']) && $_GET['modele'] === '1') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="modele_catalogue_boutique.csv"');
    echo "\xEF\xBB\xBF"; // BOM UTF-8 pour Excel
    echo "nom;famille;prix_achat;prix_vente;stock;seuil\n";
    echo "Eau de Javel 1 L;Produits ménagers;450;600;24;8\n";
    echo "Détergent poudre 500 g;Produits ménagers;600;800;15;5\n";
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_FILES['fichier_csv']['tmp_name']) || $_FILES['fichier_csv']['error'] !== UPLOAD_ERR_OK) {
        $erreurs[] = "Veuillez sélectionner un fichier CSV valide.";
    } else {
        $ext = strtolower(pathinfo($_FILES['fichier_csv']['name'], PATHINFO_EXTENSION));
        if ($ext !== 'csv' && $ext !== 'txt') {
            $erreurs[] = "Format non supporté. Veuillez importer un fichier .csv.";
        }
    }

    if (empty($erreurs)) {
        $contenu = file_get_contents($_FILES['fichier_csv']['tmp_name']);
        // Suppression éventuelle du BOM UTF-8
        $contenu = preg_replace('/^\xEF\xBB\xBF/', '', $contenu);
        $lignes_brutes = preg_split('/\r\n|\r|\n/', trim($contenu));

        if (count($lignes_brutes) < 2) {
            $erreurs[] = "Le fichier CSV semble vide ou ne contient que l'en-tête.";
        } else {
            // Détection automatique du séparateur (; ou ,)
            $premiere = $lignes_brutes[0];
            $sep = (substr_count($premiere, ';') >= substr_count($premiere, ',')) ? ';' : ',';

            $seuil_defaut = (int) (lire_parametre($pdo, 'seuil_defaut') ?: 10);
            $nb_crees = 0;
            $nb_ignores = 0;

            try {
                $pdo->beginTransaction();

                $stmt_insert = $pdo->prepare(
                    "INSERT INTO produits (nom, categorie, prix_achat, prix_vente, stock, seuil, actif, supprime)
                     VALUES (:nom, :cat, :pa, :pv, :stock, :seuil, 1, 0)"
                );
                $stmt_mvt = $pdo->prepare(
                    "INSERT INTO mouvements_stock (produit_id, type, quantite, motif)
                     VALUES (:pid, 'entree', :qte, 'Import catalogue CSV')"
                );

                foreach ($lignes_brutes as $index => $ligne_str) {
                    if ($index === 0 || trim($ligne_str) === '') {
                        continue; // Ignore la ligne d'en-tête et les lignes vides
                    }

                    $cols = str_getcsv($ligne_str, $sep);
                    $nom        = trim($cols[0] ?? '');
                    $famille    = trim($cols[1] ?? '');
                    $prix_achat = (isset($cols[2]) && is_numeric(trim($cols[2]))) ? (int)trim($cols[2]) : null;
                    $prix_vente = (int) trim($cols[3] ?? '0');
                    $stock      = max(0, (int) trim($cols[4] ?? '0'));
                    $seuil      = (isset($cols[5]) && is_numeric(trim($cols[5]))) ? max(0, (int)trim($cols[5])) : $seuil_defaut;

                    if ($nom === '' || $prix_vente <= 0) {
                        $nb_ignores++;
                        continue;
                    }

                    $stmt_insert->execute([
                        ':nom'   => $nom,
                        ':cat'   => ($famille !== '' ? $famille : null),
                        ':pa'    => $prix_achat,
                        ':pv'    => $prix_vente,
                        ':stock' => $stock,
                        ':seuil' => $seuil
                    ]);

                    $pid = (int) $pdo->lastInsertId();
                    if ($stock > 0) {
                        $stmt_mvt->execute([':pid' => $pid, ':qte' => $stock]);
                    }
                    $nb_crees++;
                }

                $pdo->commit();

                enregistrer_action($pdo, 'import_catalogue', "Import CSV : $nb_crees produit(s) créé(s), $nb_ignores ligne(s) ignorée(s)");
                $_SESSION['message_succes'] = "Importation terminée : $nb_crees produit(s) ajouté(s) au catalogue" . ($nb_ignores > 0 ? " ($nb_ignores ignoré(s))." : ".");
                header("Location: " . BASE_URL . "produits/liste.php");
                exit;
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log("Erreur import CSV : " . $e->getMessage());
                $erreurs[] = "Erreur lors de l'importation du fichier CSV.";
            }
        }
    }
}

$titre_page = "Importer un catalogue CSV - Boutique";
require_once __DIR__ . '/../includes/header.php';
?>

<div class="carte" style="max-width: 650px; margin: 0 auto;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
        <h2 class="carte-titre" style="margin-bottom: 0;">📥 Importer un catalogue (CSV)</h2>
        <a href="<?= BASE_URL ?>produits/liste.php" class="btn btn-sm btn-secondaire">⬅️ Retour au catalogue</a>
    </div>

    <?php if (!empty($erreurs)): ?>
        <div class="alerte">
            <ul style="margin-left: 18px;">
                <?php foreach ($erreurs as $err): ?>
                    <li><?= htmlspecialchars($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div style="background: #f8fafc; padding: 14px; border-radius: var(--rayon); border: 1px solid var(--bordure); margin-bottom: 20px; font-size: 0.9rem;">
        <strong>Format attendu (colonnes séparées par <code>;</code> ou <code>,</code>) :</strong><br>
        <code>nom;famille;prix_achat;prix_vente;stock;seuil</code>
        <div style="margin-top: 10px;">
            <a href="<?= BASE_URL ?>produits/importer.php?modele=1" class="btn btn-sm btn-secondaire">
                📄 Télécharger un modèle CSV exemple
            </a>
        </div>
    </div>

    <form action="<?= BASE_URL ?>produits/importer.php" method="POST" enctype="multipart/form-data">
        <div class="groupe-formulaire">
            <label for="fichier_csv">Fichier CSV du catalogue :</label>
            <input type="file" id="fichier_csv" name="fichier_csv" accept=".csv,.txt" required>
        </div>

        <button type="submit" class="btn btn-primaire btn-large">
            📥 Lancer l'importation
        </button>
    </form>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
