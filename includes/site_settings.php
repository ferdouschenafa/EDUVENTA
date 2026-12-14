<?php

require_once __DIR__ . '/auth.php';

/**
 * Récupérer un paramètre enregistré dans la table site_settings.
 * Les paramètres sont chargés une seule fois par requête.
 */
if (!function_exists('site_setting')) {

    function site_setting(string $key, string $default = ''): string
    {
        static $settings = null;

        if ($settings === null) {
            $pdo = auth_db();

            $stmt = $pdo->query("
                SELECT setting_key, setting_value
                FROM site_settings
            ");

            $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        }

        return (string) ($settings[$key] ?? $default);
    }
}