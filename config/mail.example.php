<?php
/**
 * ====================================================================
 * FICHIER : config/mail.example.php
 * RÔLE : Modèle de configuration SMTP pour l'envoi d'e-mails via PHPMailer.
 * ====================================================================
 * Pourquoi un fichier .example.php sans secrets ?
 * Le vrai fichier config/mail.php contient votre mot de passe d'application
 * Gmail et ne doit JAMAIS être envoyé sur Git (.gitignore).
 * Pour activer l'envoi d'e-mails :
 * 1. Copiez ce fichier vers config/mail.php
 * 2. Remplacez les valeurs ci-dessous par votre adresse Gmail et votre
 *    "Mot de passe d'application" Google (16 caractères, sans espaces).
 */

return [
    'smtp_host'       => 'smtp.gmail.com',
    'smtp_port'       => 587,
    'smtp_secure'     => 'tls', // 'tls' (port 587) ou 'ssl' (port 465)
    'smtp_username'   => 'votre.adresse@gmail.com',
    'smtp_password'   => 'xxxx xxxx xxxx xxxx', // Mot de passe d'application Google
    'from_email'      => 'votre.adresse@gmail.com',
    'from_name'       => 'Boutique de Quartier',
];
