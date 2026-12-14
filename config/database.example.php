<?php
/**
 * Exemple de connexion PDO à la base de données EDUVENTA.
 * Copier ce fichier vers database.php et configurer
 * les identifiants selon l'installation locale.
 */
declare(strict_types=1);

if (!defined('DB_HOST')) {
    define('DB_HOST', 'localhost');
    define('DB_NAME', 'eduventa');
    define('DB_USER', 'VOTRE_UTILISATEUR');
    define('DB_PASS', 'VOTRE_MOT_DE_PASSE');
    define('DB_CHARSET', 'utf8mb4');
}

try {
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;

    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

} catch (PDOException $exception) {
    error_log('EDUVENTA database error: ' . $exception->getMessage());
    http_response_code(500);
    exit('Impossible de se connecter à la base de données. Vérifie ta configuration.');
}
