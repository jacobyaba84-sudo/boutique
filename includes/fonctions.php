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

/**
 * Enregistre un événement dans la table `journal_actions` pour la sécurité et la traçabilité.
 * 
 * RÈGLE D'AUDIT :
 * Chaque opération sensible (connexion, vente, entrée/sortie de stock, suppression/restauration)
 * doit laisser une trace avec l'auteur, l'adresse IP, le navigateur et la date précise.
 * 
 * @param PDO $pdo L'instance de connexion PDO.
 * @param string $action Nom court décrivant l'action (ex: 'connexion', 'vente', 'sortie_stock_manuelle').
 * @param string|null $details Précisions textuelles utiles pour comprendre l'événement.
 * @param int|null $utilisateur_id ID de l'utilisateur (automatiquement extrait de la session si omis).
 * @param string|null $nom_utilisateur Nom de l'utilisateur (automatiquement extrait de la session si omis).
 * @param string|null $role Rôle de l'utilisateur (automatiquement extrait de la session si omis).
 */
function enregistrer_action(
    PDO $pdo, 
    string $action, 
    ?string $details = null, 
    ?int $utilisateur_id = null, 
    ?string $nom_utilisateur = null, 
    ?string $role = null
): void {
    try {
        if ($utilisateur_id === null && isset($_SESSION['user_id'])) {
            $utilisateur_id = (int)$_SESSION['user_id'];
        }
        if ($nom_utilisateur === null) {
            $nom_utilisateur = $_SESSION['nom'] ?? $_SESSION['utilisateur_nom'] ?? 'Système/Visiteur';
        }
        if ($role === null) {
            $role = $_SESSION['role'] ?? $_SESSION['utilisateur_role'] ?? 'inconnu';
        }

        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $user_agent = substr($_SERVER['HTTP_USER_AGENT'] ?? 'Inconnu', 0, 255);

        $sql = "INSERT INTO journal_actions (utilisateur_id, nom_utilisateur, role, action, details, ip_adresse, user_agent, created_at)
                VALUES (:utilisateur_id, :nom_utilisateur, :role, :action, :details, :ip, :user_agent, NOW())";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':utilisateur_id' => $utilisateur_id,
            ':nom_utilisateur' => $nom_utilisateur,
            ':role'            => $role,
            ':action'          => $action,
            ':details'         => $details,
            ':ip'              => $ip,
            ':user_agent'      => $user_agent,
        ]);
    } catch (PDOException $e) {
        // En cas d'erreur de journalisation, on consigne dans les logs PHP sans bloquer l'action utilisateur
        error_log("Erreur enregistrement journal_actions : " . $e->getMessage());
    }
}

/**
 * Construit l'URL absolue de base du site (ex: http://localhost/boutique/)
 * afin d'envoyer des liens cliquables valides dans les e-mails.
 */
function url_absolue_base(): string {
    $protocole = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $hote = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $base = defined('BASE_URL') ? BASE_URL : '/boutique/';
    return $protocole . '://' . $hote . $base;
}

/**
 * Envoie un e-mail HTML via PHPMailer en utilisant la configuration de config/mail.php.
 * 
 * Pourquoi passer par PHPMailer plutôt que mail() natif de PHP ?
 * Sous WAMP (Windows), la fonction mail() native ne fonctionne pas sans serveur
 * SMTP local configuré. PHPMailer permet de se connecter directement à un vrai
 * serveur SMTP sécurisé (ex: Gmail avec TLS sur le port 587).
 * 
 * @param string $destinataire Adresse e-mail du destinataire.
 * @param string $sujet Objet de l'e-mail.
 * @param string $corps_html Contenu HTML du message.
 * @return bool true si l'envoi a réussi, false sinon.
 */
function envoyer_email(string $destinataire, string $sujet, string $corps_html): bool {
    $autoload = __DIR__ . '/../vendor/autoload.php';
    $config_path = __DIR__ . '/../config/mail.php';

    if (!file_exists($autoload) || !file_exists($config_path)) {
        error_log("PHPMailer ou config/mail.php manquant.");
        return false;
    }

    $config = require $config_path;
    if (empty($config['smtp_password']) || empty($config['smtp_username'])) {
        error_log("Configuration SMTP incomplète dans config/mail.php (mot de passe vide).");
        return false;
    }

    require_once $autoload;

    try {
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = $config['smtp_host'] ?? 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = $config['smtp_username'];
        $mail->Password   = $config['smtp_password'];
        $mail->SMTPSecure = ($config['smtp_secure'] ?? 'tls') === 'ssl'
            ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
            : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = (int)($config['smtp_port'] ?? 587);
        $mail->CharSet    = 'UTF-8';

        $mail->setFrom($config['from_email'] ?? $config['smtp_username'], $config['from_name'] ?? 'Boutique de Quartier');
        $mail->addAddress($destinataire);

        $mail->isHTML(true);
        $mail->Subject = $sujet;
        $mail->Body    = $corps_html;
        $mail->AltBody = strip_tags($corps_html);

        $mail->send();
        return true;
    } catch (\Throwable $e) {
        error_log("Erreur PHPMailer : " . $e->getMessage());
        return false;
    }
}
