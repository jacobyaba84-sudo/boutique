<?php
/**
 * ====================================================================
 * FICHIER : config/db.example.php
 * RÔLE : Modèle de configuration de base de données pour le déploiement
 *        sur un hébergement distant (o2switch, Hostinger, LWS, VPS...).
 * ====================================================================
 * Pour déployer en production :
 * 1. Copiez ce fichier vers config/db.php (ou adaptez config/db.php)
 * 2. Renseignez les identifiants MySQL fournis par votre hébergeur.
 * 3. Ne publiez jamais vos vrais mots de passe dans un dépôt Git public.
 */

if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', dirname(__DIR__));
}

// Calcul automatique de BASE_URL (donne '/' à la racine d'un nom de domaine,
// ou '/sous-dossier/' si l'application est placée dans un sous-répertoire).
if (!defined('BASE_URL')) {
    $doc_root  = str_replace('\\', '/', rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/\\'));
    $root_norm = str_replace('\\', '/', ROOT_PATH);

    if ($doc_root !== '' && strpos($root_norm, $doc_root) === 0) {
        $relatif = trim(substr($root_norm, strlen($doc_root)), '/');
        define('BASE_URL', $relatif === '' ? '/' : '/' . $relatif . '/');
    } else {
        define('BASE_URL', '/');
    }
}

// Paramètres MySQL de l'hébergement distant
$db_host    = 'localhost';          // Souvent 'localhost' ou l'adresse fournie par l'hébergeur
$db_name    = 'nom_base_production';
$db_user    = 'utilisateur_mysql';
$db_pass    = 'mot_de_passe_robuste';
$db_charset = 'utf8mb4';

$dsn = "mysql:host=$db_host;dbname=$db_name;charset=$db_charset";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $db_user, $db_pass, $options);
} catch (PDOException $e) {
    error_log("Erreur PDO : " . $e->getMessage());
    die("Impossible de se connecter à la base de données.");
}
