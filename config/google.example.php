<?php
/**
 * ====================================================================
 * FICHIER : config/google.example.php
 * RÔLE : Modèle de configuration OAuth 2.0 pour « Continuer avec Google ».
 * ====================================================================
 * Comment obtenir vos identifiants Google OAuth 2.0 :
 * 1. Allez sur https://console.cloud.google.com/
 * 2. Créez un projet (ou sélectionnez un projet existant)
 * 3. Menu "API et services" > "Écran de consentement OAuth" (configurez en Externe)
 * 4. Menu "Identifiants" > "Créer des identifiants" > "ID client OAuth" (Application Web)
 * 5. Dans "URI de redirection autorisés", ajoutez :
 *    - En local : http://localhost/boutique/google_callback.php
 *    - En ligne : https://votre-domaine.com/google_callback.php
 * 6. Copiez ce fichier vers config/google.php et collez votre Client ID & Secret.
 */

return [
    'CLIENT_ID'     => '',
    'CLIENT_SECRET' => '',
    // Laissez vide pour détecter automatiquement http(s)://domaine/google_callback.php
    'REDIRECT_URI'  => '',
];
