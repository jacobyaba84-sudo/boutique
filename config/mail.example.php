<?php
/**
 * ====================================================================
 * FICHIER : config/mail.example.php
 * RÔLE : Modèle de configuration SMTP pour l'envoi d'e-mails via PHPMailer.
 * ====================================================================
 * Pourquoi un fichier .example.php sans secrets ?
 * Le vrai fichier config/mail.php contient votre mot de passe d'application
 * SMTP et ne doit JAMAIS être envoyé sur Git (.gitignore).
 *
 * COMMENT CONFIGURER GMAIL :
 * 1. Copiez ce fichier vers config/mail.php
 * 2. Activez la validation en 2 étapes sur votre compte Google
 * 3. Générez un "Mot de passe d'application" (16 caractères, sans espaces)
 *    dans Compte Google > Sécurité > Mots de passe des applications
 * 4. Renseignez les clés ci-dessous :
 *    - host       : serveur SMTP (ex: smtp.gmail.com)
 *    - port       : 587 (tls) ou 465 (ssl)
 *    - encryption : 'tls' ou 'ssl'
 *    - username   : votre adresse Gmail complète
 *    - password   : votre mot de passe d'application Google (16 caractères)
 *    - from_email : adresse d'expéditeur affichée
 *    - from_name  : nom affiché dans la boîte de réception
 */

return [
    'host'       => 'smtp.gmail.com',
    'port'       => 587,
    'encryption' => 'tls', // 'tls' (port 587) ou 'ssl' (port 465)
    'username'   => 'votre.adresse@gmail.com',
    'password'   => 'xxxxxxxxxxxxxxxx', // Mot de passe d'application Google
    'from_email' => 'votre.adresse@gmail.com',
    'from_name'  => 'Boutique de Quartier',
];
