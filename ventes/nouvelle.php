<?php
/**
 * ====================================================================
 * FICHIER : ventes/nouvelle.php
 * RÔLE : Caisse enregistreuse et gestion du panier de vente (F5 & F6).
 * ====================================================================
 * Pourquoi ce fichier gère-t-il le panier en SESSION ?
 * L'utilisation de $_SESSION['panier'] permet de composer une vente
 * article par article sans rien écrire prématurément dans la base de données.
 * Les vérifications de stock (RG3) sont faites à chaque ajout, et la vente
 * ne devient définitive que lors du clic sur "Valider la vente".
 */

// RÈGLE 7 : Contrôle de session
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

// Initialisation du panier en session s'il n'existe pas encore
if (!isset($_SESSION['panier']) || !is_array($_SESSION['panier'])) {
    $_SESSION['panier'] = [];
}

$erreurs = [];

// ====================================================================
// TRAITEMENT DES ACTIONS DU PANIER (AJOUT, RETRAIT, VIDAGE) EN POST
// ====================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ACTION 1 : AJOUTER UN ARTICLE AU PANIER
    if ($action === 'ajouter') {
        $produit_id = (int) ($_POST['produit_id'] ?? 0);
        $quantite   = (int) ($_POST['quantite'] ?? 1);

        if ($produit_id <= 0 || $quantite <= 0) {
            $erreurs[] = "Veuillez sélectionner un produit et indiquer une quantité valide (au moins 1).";
        } else {
            // RÈGLE 2 : Requête préparée pour vérifier l'existence, le prix et le stock réel
            $sql_p = "SELECT id, nom, prix_vente, stock, actif FROM produits WHERE id = :id AND actif = 1 AND supprime = 0";
            $stmt_p = $pdo->prepare($sql_p);
            $stmt_p->execute([':id' => $produit_id]);
            $produit = $stmt_p->fetch();

            if (!$produit) {
                $erreurs[] = "Ce produit n'existe pas ou a été désactivé.";
            } else {
                $stock_disponible = (int) $produit['stock'];
                $deja_au_panier   = isset($_SESSION['panier'][$produit_id]) ? (int)$_SESSION['panier'][$produit_id]['quantite'] : 0;
                $nouvelle_quantite_totale = $deja_au_panier + $quantite;

                // RÈGLE DE GESTION RG3 : Vente refusée si une quantité dépasse le stock disponible
                if ($nouvelle_quantite_totale > $stock_disponible) {
                    $erreurs[] = "Impossible d'ajouter " . $quantite . " unité(s) de « " . $produit['nom'] . " » : le stock disponible est de " . $stock_disponible . " unité(s) (dont " . $deja_au_panier . " déjà dans votre panier).";
                } else {
                    // Ajout ou cumul dans le panier
                    $_SESSION['panier'][$produit_id] = [
                        'id'            => (int) $produit['id'],
                        'nom'           => $produit['nom'],
                        'prix_unitaire' => (int) $produit['prix_vente'],
                        'quantite'      => $nouvelle_quantite_totale,
                        'stock_max'     => $stock_disponible
                    ];

                    $_SESSION['message_succes'] = "« " . $produit['nom'] . " » ajouté au panier.";
                    header("Location: " . BASE_URL . "ventes/nouvelle.php");
                    exit;
                }
            }
        }
    }

    // ACTION 2 : MODIFIER LA QUANTITÉ D'UNE LIGNE DU PANIER
    elseif ($action === 'modifier_quantite') {
        $produit_id = (int) ($_POST['produit_id'] ?? 0);
        $nouvelle_qte = (int) ($_POST['quantite'] ?? 0);

        if (isset($_SESSION['panier'][$produit_id])) {
            if ($nouvelle_qte <= 0) {
                // Si la quantité passe à 0, on retire le produit
                unset($_SESSION['panier'][$produit_id]);
            } else {
                // Vérification du stock disponible
                $sql_p = "SELECT stock, nom FROM produits WHERE id = :id";
                $stmt_p = $pdo->prepare($sql_p);
                $stmt_p->execute([':id' => $produit_id]);
                $prod = $stmt_p->fetch();

                if ($prod && $nouvelle_qte > (int)$prod['stock']) {
                    $erreurs[] = "Stock insuffisant pour « " . $prod['nom'] . " ». Stock disponible : " . $prod['stock'] . " unité(s).";
                } else {
                    $_SESSION['panier'][$produit_id]['quantite'] = $nouvelle_qte;
                    header("Location: " . BASE_URL . "ventes/nouvelle.php");
                    exit;
                }
            }
        }
    }

    // ACTION 3 : RETIRER UN ARTICLE DU PANIER
    elseif ($action === 'retirer') {
        $produit_id = (int) ($_POST['produit_id'] ?? 0);
        if (isset($_SESSION['panier'][$produit_id])) {
            $nom_retire = $_SESSION['panier'][$produit_id]['nom'];
            unset($_SESSION['panier'][$produit_id]);
            $_SESSION['message_succes'] = "« " . $nom_retire . " » retiré du panier.";
        }
        header("Location: " . BASE_URL . "ventes/nouvelle.php");
        exit;
    }

    // ACTION 4 : VIDER TOTALEMENT LE PANIER
    elseif ($action === 'vider') {
        $_SESSION['panier'] = [];
        unset($_SESSION['panier_client_id']);
        $_SESSION['message_succes'] = "Le panier a été vidé.";
        header("Location: " . BASE_URL . "ventes/nouvelle.php");
        exit;
    }

    // ACTION 5 : CRÉER RAPIDEMENT UN CLIENT DEPUIS LA CAISSE
    elseif ($action === 'creer_client_rapide') {
        $nom_cli = trim($_POST['nouveau_client_nom'] ?? '');
        $tel_cli = preg_replace('/\s+/', '', trim($_POST['nouveau_client_tel'] ?? ''));

        if (mb_strlen($nom_cli) < 2) {
            $erreurs[] = "Le nom du nouveau client doit comporter au moins 2 caractères.";
        } elseif ($tel_cli !== '' && mb_strlen($tel_cli) > 10) {
            $erreurs[] = "Le téléphone du client ne doit pas dépasser 10 chiffres.";
        } else {
            $stmt_nc = $pdo->prepare("INSERT INTO clients (nom, telephone, solde_credit, supprime) VALUES (:nom, :tel, 0, 0)");
            $stmt_nc->execute([
                ':nom' => $nom_cli,
                ':tel' => ($tel_cli !== '' ? $tel_cli : null)
            ]);
            $new_cli_id = (int)$pdo->lastInsertId();
            $_SESSION['panier_client_id'] = $new_cli_id;
            enregistrer_action($pdo, 'creation_client', "Création rapide en caisse du client « $nom_cli » (ID: $new_cli_id)");
            $_SESSION['message_succes'] = "Client « $nom_cli » créé et sélectionné pour cette vente.";
            header("Location: " . BASE_URL . "ventes/nouvelle.php");
            exit;
        }
    }
}

// Récupération des clients actifs pour la sélection au comptoir
$clients_actifs = $pdo->query("SELECT id, nom, telephone, solde_credit FROM clients WHERE supprime = 0 ORDER BY nom ASC")->fetchAll();
$client_selectionne = (int) ($_SESSION['panier_client_id'] ?? 0);
$plafond_credit = (int) (lire_parametre($pdo, 'plafond_credit') ?: 100000);

// Récupération de tous les produits actifs et non supprimés avec stock > 0 pour le sélecteur
$sql_produits_dispos = "SELECT id, nom, prix_vente, stock FROM produits WHERE actif = 1 AND supprime = 0 AND stock > 0 ORDER BY nom ASC";
$stmt_prods = $pdo->prepare($sql_produits_dispos);
$stmt_prods->execute();
$produits_disponibles = $stmt_prods->fetchAll();

// ====================================================================
// CALCULS DES TOTAUX DU PANIER (RG1 & RG2)
// ====================================================================
$sous_total = 0;
foreach ($_SESSION['panier'] as $item) {
    $sous_total += ($item['prix_unitaire'] * $item['quantite']);
}

// Calcul de la remise commerciale selon RG2 (5 % dès 50 000 FCFA inclus)
$remise = calculer_remise($pdo, $sous_total);

// Total net à payer selon RG1 : sous-total - remise
$total_a_payer = max(0, $sous_total - $remise);

$titre_page = "Caisse - Nouvelle vente";
require_once __DIR__ . '/../includes/header.php';
?>

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 24px; align-items: start;">

    <!-- COLONNE GAUCHE : AJOUT D'ARTICLES AU PANIER -->
    <div class="carte">
        <h2 class="carte-titre">🛒 Ajouter un article au panier</h2>

        <?php if (!empty($erreurs)): ?>
            <div class="alerte">
                <strong>Attention :</strong>
                <ul style="margin-top: 6px; margin-left: 18px;">
                    <?php foreach ($erreurs as $err): ?>
                        <li><?= htmlspecialchars($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form action="<?= BASE_URL ?>ventes/nouvelle.php" method="POST">
            <input type="hidden" name="action" value="ajouter">

            <div class="groupe-formulaire">
                <label for="select_produit">Sélectionner un produit disponible : *</label>
                <select id="select_produit" name="produit_id" required>
                    <option value="">-- Choisir un produit en rayon --</option>
                    <?php foreach ($produits_disponibles as $p): ?>
                        <option value="<?= (int)$p['id'] ?>" data-stock="<?= (int)$p['stock'] ?>" data-prix="<?= (int)$p['prix_vente'] ?>">
                            <?= htmlspecialchars($p['nom']) ?> - <?= htmlspecialchars(formater_fcfa((int)$p['prix_vente'])) ?> (Stock: <?= (int)$p['stock'] ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <small id="info_stock_dispo" style="color: var(--couleur-primaire); font-weight: bold;"></small>
            </div>

            <div class="groupe-formulaire">
                <label for="input_quantite">Quantité à vendre : *</label>
                <input type="number" id="input_quantite" name="quantite" min="1" value="1" required>
                <small style="color: var(--couleur-texte-secondaire);">La vente sera bloquée si la quantité dépasse le stock (RG3).</small>
            </div>

            <button type="submit" class="btn btn-primaire btn-large">
                ➕ Ajouter au panier
            </button>
        </form>
    </div>

    <!-- COLONNE DROITE : TICKET ET VALIDATION DE LA VENTE -->
    <div class="carte">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h2 class="carte-titre" style="margin-bottom: 0;">🧾 Panier en cours</h2>
            <?php if (!empty($_SESSION['panier'])): ?>
                <form action="<?= BASE_URL ?>ventes/nouvelle.php" method="POST" onsubmit="return confirm('Voulez-vous vraiment vider tout le panier ?');">
                    <input type="hidden" name="action" value="vider">
                    <button type="submit" class="btn btn-sm btn-secondaire">🗑️ Vider</button>
                </form>
            <?php endif; ?>
        </div>

        <?php if (empty($_SESSION['panier'])): ?>
            <div style="text-align: center; padding: 40px 10px; color: var(--couleur-texte-secondaire);">
                <p style="font-size: 2.5rem; margin-bottom: 8px;">🛒</p>
                <p>Le panier est actuellement vide.</p>
                <small>Sélectionnez un article à gauche pour commencer l'encaissement.</small>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Article</th>
                            <th class="text-droite">P.U.</th>
                            <th class="text-centre" style="width: 90px;">Qté</th>
                            <th class="text-droite">Total</th>
                            <th class="text-centre"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($_SESSION['panier'] as $pid => $item): ?>
                            <?php $total_ligne = $item['prix_unitaire'] * $item['quantite']; ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($item['nom']) ?></strong>
                                </td>
                                <td class="text-droite">
                                    <?= htmlspecialchars(formater_fcfa($item['prix_unitaire'])) ?>
                                </td>
                                <td class="text-centre">
                                    <form action="<?= BASE_URL ?>ventes/nouvelle.php" method="POST" style="display: flex; align-items: center; justify-content: center;">
                                        <input type="hidden" name="action" value="modifier_quantite">
                                        <input type="hidden" name="produit_id" value="<?= (int)$pid ?>">
                                        <input type="number" name="quantite" value="<?= (int)$item['quantite'] ?>" min="1" max="<?= (int)$item['stock_max'] ?>"
                                               class="js-quantite-panier" 
                                               data-prix="<?= (int)$item['prix_unitaire'] ?>" 
                                               data-ligne-id="<?= (int)$pid ?>"
                                               style="width: 65px; padding: 4px; text-align: center; font-weight: bold;" 
                                               onchange="this.form.submit()">
                                    </form>
                                </td>
                                <td class="text-droite" id="total-ligne-<?= (int)$pid ?>" style="font-weight: bold;">
                                    <?= htmlspecialchars(formater_fcfa($total_ligne)) ?>
                                </td>
                                <td class="text-centre">
                                    <form action="<?= BASE_URL ?>ventes/nouvelle.php" method="POST">
                                        <input type="hidden" name="action" value="retirer">
                                        <input type="hidden" name="produit_id" value="<?= (int)$pid ?>">
                                        <button type="submit" class="btn btn-sm btn-deconnexion" title="Retirer de la vente" style="padding: 2px 6px;">
                                            ✕
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- RÉCAPITULATIF FINANCIER & APPLICATION DE RG1 & RG2 -->
            <div style="background: #f9fafb; padding: 16px; border-radius: var(--rayon); border: 1px solid var(--bordure); margin-bottom: 20px;">
                <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                    <span>Sous-total brut :</span>
                    <strong id="js-sous-total"><?= htmlspecialchars(formater_fcfa($sous_total)) ?></strong>
                </div>

                <div style="display: flex; justify-content: space-between; margin-bottom: 8px; color: var(--couleur-succes);">
                    <span>Remise commerciale (RG2) :</span>
                    <strong id="js-remise">- <?= htmlspecialchars(formater_fcfa($remise)) ?></strong>
                </div>

                <p id="js-ligne-remise-info" style="font-size: 0.85rem; color: var(--couleur-succes); margin-bottom: 8px; display: <?= $remise > 0 ? 'block' : 'none' ?>;">
                    🎉 <strong>Remise de 5 % appliquée</strong> (sous-total &ge; 50 000 FCFA).
                </p>

                <hr style="border: 0; border-top: 2px solid var(--bordure); margin: 10px 0;">

                <div style="display: flex; justify-content: space-between; font-size: 1.25rem;">
                    <span><strong>Total net à payer (RG1) :</strong></span>
                    <strong id="js-total-final" style="color: var(--couleur-primaire);"><?= htmlspecialchars(formater_fcfa($total_a_payer)) ?></strong>
                </div>
            </div>

            <!-- CRÉATION RAPIDE D'UN CLIENT (AU BESOIN, SANS QUITTER LA CAISSE) -->
            <details style="margin-bottom: 16px; background: #f8fafc; padding: 10px 14px; border-radius: var(--rayon); border: 1px dashed var(--bordure);">
                <summary style="cursor: pointer; font-weight: 600; color: var(--couleur-primaire);">
                    ➕ Nouveau client rapide (pour vente à crédit ou suivi)
                </summary>
                <form action="<?= BASE_URL ?>ventes/nouvelle.php" method="POST" style="margin-top: 12px;">
                    <input type="hidden" name="action" value="creer_client_rapide">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                        <div class="groupe-formulaire" style="margin-bottom: 8px;">
                            <label for="nouveau_client_nom" style="font-size: 0.85rem;">Nom du client : *</label>
                            <input type="text" id="nouveau_client_nom" name="nouveau_client_nom" required placeholder="Ex: M. Konan">
                        </div>
                        <div class="groupe-formulaire" style="margin-bottom: 8px;">
                            <label for="nouveau_client_tel" style="font-size: 0.85rem;">Téléphone (10 chiffres) :</label>
                            <input type="text" id="nouveau_client_tel" name="nouveau_client_tel" maxlength="10" placeholder="Ex: 0708091011">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primaire">💾 Créer et sélectionner ce client</button>
                </form>
            </details>

            <!-- FORMULAIRE DE FINALISATION ET PAIEMENT -->
            <form action="<?= BASE_URL ?>ventes/enregistrer.php" method="POST">
                <div class="groupe-formulaire">
                    <label for="client_id">Client (obligatoire si vente à crédit - RG5) :</label>
                    <select id="client_id" name="client_id">
                        <option value="">-- Client de passage (anonyme) --</option>
                        <?php foreach ($clients_actifs as $cl): ?>
                            <option value="<?= (int)$cl['id'] ?>" <?= ((int)$cl['id'] === $client_selectionne) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($cl['nom']) ?>
                                <?= !empty($cl['telephone']) ? ' (' . htmlspecialchars($cl['telephone']) . ')' : '' ?>
                                <?= (int)$cl['solde_credit'] > 0 ? ' — Dette actuelle: ' . htmlspecialchars(formater_fcfa((int)$cl['solde_credit'])) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="groupe-formulaire">
                    <label for="mode_paiement">Mode de règlement : *</label>
                    <select id="mode_paiement" name="mode_paiement" required style="font-size: 1.05rem; font-weight: bold;">
                        <option value="especes">💵 Espèces (Cash)</option>
                        <option value="mobile_money">📱 Mobile Money (Wave, Orange, MTN, Moov)</option>
                        <option value="credit">📒 À crédit (Dette client — Plafond : <?= htmlspecialchars(formater_fcfa($plafond_credit)) ?>)</option>
                    </select>
                </div>

                <!-- BLOC ACOMPTE VISIBLE UNIQUEMENT SI MODE CRÉDIT -->
                <div id="bloc-acompte-credit" class="groupe-formulaire" style="display: none; background: #fffbeb; padding: 12px; border-radius: var(--rayon); border: 1px solid #fcd34d;">
                    <label for="montant_paye">Acompte versé aujourd'hui (FCFA) :</label>
                    <input type="number" id="montant_paye" name="montant_paye" min="0" max="<?= max(0, $total_a_payer - 1) ?>" value="0" step="1">
                    <small style="color: #92400e;">
                        Laissez 0 FCFA si le client prend tout à crédit. Le reste sera ajouté à son solde dû (plafond max : <?= htmlspecialchars(formater_fcfa($plafond_credit)) ?>).
                    </small>
                </div>

                <button type="submit" class="btn btn-succes btn-large" style="font-size: 1.15rem; padding: 14px;">
                    ✅ Valider et encaisser la vente
                </button>
            </form>

            <script>
            document.addEventListener("DOMContentLoaded", function () {
                const selectMode = document.getElementById("mode_paiement");
                const blocAcompte = document.getElementById("bloc-acompte-credit");
                const selectClient = document.getElementById("client_id");
                if (selectMode && blocAcompte) {
                    function toggleCredit() {
                        const isCredit = (selectMode.value === "credit");
                        blocAcompte.style.display = isCredit ? "block" : "none";
                        if (selectClient) {
                            selectClient.required = isCredit;
                        }
                    }
                    selectMode.addEventListener("change", toggleCredit);
                    toggleCredit();
                }
            });
            </script>
        <?php endif; ?>
    </div>

</div>

<!-- Chargement du script JavaScript pour le recalcul interactif en temps réel -->
<script src="<?= BASE_URL ?>assets/js/vente.js"></script>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
