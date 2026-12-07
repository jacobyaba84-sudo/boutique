# Guide de déploiement – Boutique de Quartier

Ce document résume les étapes pour mettre l'application en ligne sur un hébergement web PHP/MySQL avec un nom de domaine (ex. `https://maboutique.ci`).

## 1. Pré-requis serveur
- **PHP** 8.1 ou supérieur (avec extensions `pdo_mysql`, `mbstring`, `dom`, `gd`)
- **MySQL** 8.0+ ou **MariaDB** 10.6+
- **HTTPS** activé (certificat SSL Let's Encrypt) pour sécuriser les connexions et sessions

## 2. Base de données
1. Créez la base de données et un utilisateur MySQL dédié sur votre hébergeur.
2. Importez les scripts SQL dans l'ordre exact via phpMyAdmin ou en ligne de commande :
   - `sql/boutique.sql` (base initiale)
   - `sql/lot1_journal_suppression.sql`
   - `sql/lot3_securite.sql`
   - `sql/lot4_clients_credit.sql`
3. **Important** : changez immédiatement les mots de passe des comptes de départ (`gerant` et `vendeur1`) après la première connexion.

## 3. Configuration (`config/db.php` & `config/mail.php`)
1. Adaptez `config/db.php` à partir de `config/db.example.php` avec les identifiants MySQL de production.
2. `BASE_URL` est calculé dynamiquement à partir de `DOCUMENT_ROOT` et `ROOT_PATH` :
   - À la racine d'un domaine (`public_html/` ou `www/`), `BASE_URL` vaudra automatiquement `/`.
   - Dans un sous-dossier (`/boutique/`), il vaudra automatiquement `/boutique/`.
   - Aucune modification manuelle des redirections `header("Location: ...")` n'est nécessaire.
3. Adaptez `config/mail.php` à partir de `config/mail.example.php` pour activer PHPMailer (mot de passe d'application Gmail ou SMTP de l'hébergeur).

## 4. Dépendances (`vendor/`) & Permissions
- Si vous transférez par FTP, incluez le dossier `vendor/` (contenant `dompdf/dompdf` et `phpmailer/phpmailer`), ou exécutez `composer install --no-dev` sur le serveur.
- Permissions recommandées sous Linux :
  - Dossiers : `755`
  - Fichiers PHP/CSS/JS : `644`
  - `config/db.php` et `config/mail.php` : `600` (ou `640`)
- Assurez-vous que `display_errors = Off` et `log_errors = On` sont configurés dans le `php.ini` de production.
