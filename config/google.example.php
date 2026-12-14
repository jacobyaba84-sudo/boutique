<?php
/**
 * ====================================================================
 * FICHIER : config/google.example.php
 * RÔLE : Modèle de configuration OAuth 2.0 pour « Continuer avec Google ».
 * ====================================================================
 * Comment obtenir vos identifiants Google OAuth 2.0 :
 * 1. Allez sur https://console.cloud.google.com/
 * 2. Créez un projet (ou sélectionnez-en un)
 * 3. Menu "API et services" > "Écran de consentement OAuth"
 * 4. Menu "Identifiants" > "Créer des identifiants" > "ID client OAuth" (Application Web)
 * 5. Dans "URI de redirection autorisés", ajoutez :
 *    - En local : http://localhost/boutique/auth_google_callback.php
 *    - En ligne : https://votre-domaine.com/auth_google_callback.php
 * 6. Copiez ce fichier vers config/google.php et renseignez client_id et client_secret.
 */

return [
    'client_id'     => '',
    'client_secret' => '',
    // Laissez vide pour détecter automatiquement http(s)://domaine/.../auth_google_callback.php
    'redirect_uri'  => '',
];
