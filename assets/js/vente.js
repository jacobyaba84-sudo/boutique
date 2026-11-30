/**
 * ====================================================================
 * FICHIER : assets/js/vente.js
 * RÔLE : Calculs dynamiques côté client sur l'écran de caisse.
 * ====================================================================
 * Pourquoi ce script existe-t-il ?
 * Il offre un confort immédiat au vendeur en recalculant en temps réel
 * le sous-total, la remise commerciale (RG2) et le total à payer
 * dès qu'une quantité est modifiée dans le panier.
 * ATTENTION : Ce calcul est purement visuel. Le calcul officiel et
 * engageant est TOUJOURS revérifié et recalculé côté serveur en PHP
 * dans ventes/enregistrer.php pour garantir la sécurité comptable.
 */

document.addEventListener("DOMContentLoaded", function () {
    // Fonction utilitaire pour formater un montant en FCFA avec séparateur de milliers
    function formaterFCFA(montant) {
        return new Intl.NumberFormat("fr-FR").format(Math.round(montant)) + " FCFA";
    }

    // Sélection des éléments de totaux
    const sousTotalEl = document.getElementById("js-sous-total");
    const remiseEl = document.getElementById("js-remise");
    const totalFinalEl = document.getElementById("js-total-final");
    const ligneRemiseInfo = document.getElementById("js-ligne-remise-info");

    // Éléments du sélecteur de produit pour mise à jour de l'aide au stock
    const selectProduit = document.getElementById("select_produit");
    const infoStockDispo = document.getElementById("info_stock_dispo");
    const inputQuantite = document.getElementById("input_quantite");

    if (selectProduit && infoStockDispo) {
        selectProduit.addEventListener("change", function () {
            const option = selectProduit.options[selectProduit.selectedIndex];
            const stock = option.getAttribute("data-stock");
            const prix = option.getAttribute("data-prix");

            if (stock !== null) {
                infoStockDispo.textContent = "Stock disponible : " + stock + " unité(s) | Prix : " + formaterFCFA(prix);
                if (inputQuantite) {
                    inputQuantite.max = stock;
                }
            } else {
                infoStockDispo.textContent = "";
            }
        });
    }

    // Écoute des changements de quantités sur les lignes du panier
    const inputsQuantitePanier = document.querySelectorAll(".js-quantite-panier");

    function recalculerPanier() {
        let sousTotal = 0;

        inputsQuantitePanier.forEach(function (input) {
            const qte = parseInt(input.value, 10) || 0;
            const prix = parseInt(input.getAttribute("data-prix"), 10) || 0;
            const ligneId = input.getAttribute("data-ligne-id");
            const montantLigne = qte * prix;

            // Mise à jour de la colonne total de la ligne
            const totalLigneEl = document.getElementById("total-ligne-" + ligneId);
            if (totalLigneEl) {
                totalLigneEl.textContent = formaterFCFA(montantLigne);
            }

            sousTotal += montantLigne;
        });

        // RÈGLE DE GESTION RG2 :
        // 5 % de remise si le sous-total est >= 50 000 FCFA (inclus)
        let remise = 0;
        const seuilRemise = 50000;
        const tauxRemise = 0.05;

        if (sousTotal >= seuilRemise) {
            remise = Math.round(sousTotal * tauxRemise);
            if (ligneRemiseInfo) {
                ligneRemiseInfo.style.display = "block";
            }
        } else {
            if (ligneRemiseInfo) {
                ligneRemiseInfo.style.display = "none";
            }
        }

        const totalFinal = sousTotal - remise;

        // Mise à jour de l'affichage
        if (sousTotalEl) sousTotalEl.textContent = formaterFCFA(sousTotal);
        if (remiseEl) remiseEl.textContent = formaterFCFA(remise);
        if (totalFinalEl) totalFinalEl.textContent = formaterFCFA(totalFinal);
    }

    inputsQuantitePanier.forEach(function (input) {
        input.addEventListener("input", recalculerPanier);
        input.addEventListener("change", recalculerPanier);
    });
});
