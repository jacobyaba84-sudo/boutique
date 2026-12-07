<?php
/**
 * ====================================================================
 * FICHIER : config/db.php
 * RÔLE : Initialisation de la connexion à la base de données MySQL via PDO
 *        et configuration des constantes de chemins du projet.
 * ====================================================================
 * Pourquoi ce fichier existe-t-il ?
 * Plutôt que de répéter le code de connexion dans chaque page, on le
 * centralise ici. Chaque page qui a besoin de la base de données
 * fera simplement un require_once de ce fichier.
 */

// 1. DÉFINITION DES CHEMINS DU PROJET
// ROOT_PATH donne le chemin absolu sur le disque dur (ex: C:\wamp64\www\boutique)
// Cela permet d'inclure des fichiers PHP de manière sûre, peu importe le dossier actuel.
if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', dirname(__DIR__));
}

// BASE_URL donne l'URL web de base pour le navigateur (ex: /boutique/ en local, ou / à la racine d'un domaine)
// Calcul dynamique portable : fonctionne sans modification sous WAMP ou sur un hébergement distant.
if (!defined('BASE_URL')) {
    $doc_root  = str_replace('\\', '/', rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/\\'));
    $root_norm = str_replace('\\', '/', ROOT_PATH);

    if ($doc_root !== '' && strpos($root_norm, $doc_root) === 0) {
        $relatif = trim(substr($root_norm, strlen($doc_root)), '/');
        define('BASE_URL', $relatif === '' ? '/' : '/' . $relatif . '/');
    } else {
        $script_path = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        if (strpos($script_path, '/boutique/') !== false) {
            define('BASE_URL', '/boutique/');
        } else {
            define('BASE_URL', '/');
        }
    }
}

// 2. PARAMÈTRES DE CONNEXION À LA BASE DE DONNÉES
$db_host = 'localhost';      // Adresse du serveur de base de données (local)
$db_name = 'boutique';       // Nom de la base de données créée avec boutique.sql
$db_user = 'root';           // Identifiant par défaut sous WAMP
$db_pass = '';               // Mot de passe vide par défaut sous WAMP
$db_charset = 'utf8mb4';     // Gère tous les caractères et accents (ex: é, è, à...)

// Chaîne de connexion (DSN : Data Source Name)
$dsn = "mysql:host=$db_host;dbname=$db_name;charset=$db_charset";

// Options de configuration de PDO
$options = [
    // Déclenche une exception (erreur) en cas de problème SQL, ce qui évite les erreurs silencieuses
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    
    // Récupère les résultats sous forme de tableau associatif (clé = nom de colonne)
    // Exemple : $produit['nom'], $produit['prix_vente']
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    
    // Désactive l'émulation des requêtes préparées pour utiliser le vrai système du moteur MySQL
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    // Création de l'objet PDO (la variable $pdo sera utilisée pour exécuter les requêtes)
    $pdo = new PDO($dsn, $db_user, $db_pass, $options);
} catch (PDOException $e) {
    // RÈGLE DE SÉCURITÉ : On n'affiche JAMAIS l'erreur technique ($e->getMessage()) à l'utilisateur,
    // car elle pourrait révéler des informations sensibles (mots de passe, structure, etc.).
    // On enregistre l'erreur dans les logs du serveur pour le développeur :
    error_log("Erreur PDO : " . $e->getMessage());
    
    // Et on affiche un message convivial et sécurisé :
    die("Impossible de se connecter à la base de données. Veuillez vérifier que WAMP est bien lancé et que les services sont actifs.");
}
