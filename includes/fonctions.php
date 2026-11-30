<?php
/**
 * ====================================================================
 * FICHIER : includes/fonctions.php
 * RÔLE : Boîte à outils contenant les fonctions utilitaires réutilisables
 *        dans toute l'application (formatage, calculs métier, lecture de réglages).
 * ====================================================================
 * Pourquoi ce fichier existe-t-il ?
 * En programmation procédurale, regrouper les fonctions récurrentes
 * évite de dupliquer du code ("Don't Repeat Yourself" - DRY).
 * Si la formule de remise ou la devise change demain, on ne modifie qu'ici !
 */

/**
 * Formate un montant entier en devise FCFA avec séparateur de milliers.
 * 
 * Exemple : 127500 devient "127 500 FCFA"
 * 
 * @param int $montant Le montant en Francs CFA (les montants en FCFA n'ont pas de centimes).
 * @return string Le montant joliment formaté avec la mention FCFA.
 */
function formater_fcfa(int $montant): string {
    // number_format prend en paramètres :
    // 1. Le nombre à formater
    // 2. Le nombre de décimales (0 car le FCFA n'utilise pas de centimes)
    // 3. Le séparateur décimal (non utilisé ici car 0 décimales)
    // 4. Le séparateur des milliers (un espace pour la lisibilité)
    return number_format($montant, 0, '', ' ') . ' FCFA';
}

/**
 * Lit la valeur d'une configuration dans la table `parametres`.
 * 
 * Cette table fonctionne sur le principe clé / valeur (ex: clé="seuil_remise", valeur="50000").
 * Cela permet au gérant de modifier les réglages de la boutique sans toucher au code PHP.
 * 
 * @param PDO $pdo L'instance de connexion PDO à la base de données.
 * @param string $cle Le nom du paramètre à récupérer.
 * @return string La valeur du paramètre sous forme de chaîne de caractères, ou vide si introuvable.
 */
function lire_parametre(PDO $pdo, string $cle): string {
    // RÈGLE DE SÉCURITÉ : On utilise impérativement une requête préparée
    // avec prepare() et execute() pour éviter toute injection SQL.
    $sql = "SELECT valeur FROM parametres WHERE cle = :cle LIMIT 1";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':cle' => $cle]);
    
    // Récupération de la ligne
    $ligne = $stmt->fetch();
    
    // Si la clé existe, on renvoie sa valeur, sinon une chaîne vide
    return $ligne ? (string)$ligne['valeur'] : '';
}

/**
 * Calcule le montant de la remise commerciale selon la règle RG2.
 * 
 * RÈGLE DE GESTION RG2 :
 * - Remise accordée si le sous-total est supérieur ou égal au seuil (ex: 50 000 FCFA inclus).
 * - Le seuil (clé: seuil_remise) et le taux (clé: taux_remise) sont dynamiques et stockés en base.
 * 
 * @param PDO $pdo Connexion PDO pour lire les paramètres en base.
 * @param int $sous_total Somme brute des articles de la vente avant remise.
 * @return int Montant de la remise en FCFA (0 si pas de remise).
 */
function calculer_remise(PDO $pdo, int $sous_total): int {
    // Si le sous-total est nul ou négatif, aucune remise n'est applicable
    if ($sous_total <= 0) {
        return 0;
    }

    // Récupération des valeurs configurées en base de données
    $valeur_seuil = lire_parametre($pdo, 'seuil_remise');
    $valeur_taux = lire_parametre($pdo, 'taux_remise');

    // Valeurs de secours (fallback) au cas où la table parametres serait incomplète
    $seuil = ($valeur_seuil !== '') ? (int)$valeur_seuil : 50000;
    $taux = ($valeur_taux !== '') ? (float)$valeur_taux : 5.0;

    // Vérification de la condition d'éligibilité (seuil inclus)
    if ($sous_total >= $seuil) {
        // Calcul du montant de la remise : (sous_total * taux) / 100
        // On arrondit à l'entier le plus proche car le FCFA n'a pas de centimes.
        return (int) round(($sous_total * $taux) / 100);
    }

    // En dessous du seuil : pas de remise
    return 0;
}
