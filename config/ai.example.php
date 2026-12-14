<?php
declare(strict_types=1);

// Clé API Gemini : à remplacer lors de l'installation.
define('GEMINI_API_KEY', 'VOTRE_CLE_API_ICI');

// Modèle Gemini
define('GEMINI_MODEL', 'gemini-3.8-flash');

// URL de l'API Gemini
define(
    'GEMINI_API_URL',
    'https://generativelanguage.googleapis.com/v1beta/interactions'
);

// Paramètres
define('GEMINI_MAX_OUTPUT_TOKENS', 700);
define('GEMINI_TIMEOUT', 60);
define('GEMINI_DEBUG', false);
