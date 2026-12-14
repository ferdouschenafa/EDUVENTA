<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| EDUVENTA AI - CHAT AVEC CONVERSATIONS
|--------------------------------------------------------------------------
*/

require_once dirname(__DIR__, 2) . '/config/app.php';

auth_require_role('student');

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

require_once dirname(__DIR__, 2) . '/config/ai.php';


/*
|--------------------------------------------------------------------------
| Réponse JSON
|--------------------------------------------------------------------------
*/

function ai_json_response(
    bool $success,
    string $message,
    int $status = 200
): void {

    http_response_code($status);

    $data = $success
        ? ['success' => true, 'answer' => $message]
        : ['success' => false, 'message' => $message];

    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}


/*
|--------------------------------------------------------------------------
| Vérifications de base
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    ai_json_response(false, 'Méthode non autorisée.', 405);
}

if (!auth_csrf_valid()) {
    ai_json_response(false, 'Ta session a expiré. Recharge la page.', 419);
}

$user = current_user();
$userId = (int) ($user['id'] ?? 0);

if ($userId <= 0) {
    ai_json_response(false, 'Utilisateur non identifié.', 401);
}

$pdo = auth_db();

$message = trim((string) ($_POST['message'] ?? ''));
$conversationId = (int) ($_POST['conversation_id'] ?? 0);

if ($message === '') {
    ai_json_response(false, 'Écris une question avant de l’envoyer.', 400);
}

if (mb_strlen($message, 'UTF-8') > 2000) {
    ai_json_response(false, 'Ton message dépasse la limite de 2000 caractères.', 400);
}

if ($conversationId <= 0) {
    ai_json_response(false, 'Crée une nouvelle conversation avant d’envoyer un message.', 400);
}


/*
|--------------------------------------------------------------------------
| Vérifier la clé API
|--------------------------------------------------------------------------
*/

if (
    !defined('GEMINI_API_KEY') ||
    GEMINI_API_KEY === '' ||
    GEMINI_API_KEY === 'COLLE_TA_CLE_API_ICI'
) {
    ai_json_response(false, 'La clé API Gemini n’est pas configurée.', 503);
}


/*
|--------------------------------------------------------------------------
| Vérifier que la conversation appartient à l'étudiant
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT id, title
    FROM ai_conversations
    WHERE id = ? AND user_id = ?
    LIMIT 1
");

$stmt->execute([$conversationId, $userId]);

$conversationRow = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$conversationRow) {
    ai_json_response(false, 'Cette conversation est introuvable.', 404);
}


/*
|--------------------------------------------------------------------------
| Limiter le nombre de messages
|--------------------------------------------------------------------------
*/

$now = time();

if (!isset($_SESSION['eduventa_ai_requests'])) {
    $_SESSION['eduventa_ai_requests'] = [];
}

$_SESSION['eduventa_ai_requests'] = array_values(
    array_filter(
        $_SESSION['eduventa_ai_requests'],
        function ($time) use ($now) {
            return $time > ($now - 600);
        }
    )
);

if (count($_SESSION['eduventa_ai_requests']) >= 20) {
    ai_json_response(
        false,
        'Tu as envoyé beaucoup de messages. Réessaie dans quelques minutes.',
        429
    );
}

$_SESSION['eduventa_ai_requests'][] = $now;


/*
|--------------------------------------------------------------------------
| Charger les derniers messages de CETTE conversation
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT role, content
    FROM ai_messages
    WHERE conversation_id = ?
    ORDER BY id DESC
    LIMIT 10
");

$stmt->execute([$conversationId]);

$history = array_reverse($stmt->fetchAll(PDO::FETCH_ASSOC));

$conversation = '';

foreach ($history as $item) {

    $role = ($item['role'] ?? '') === 'assistant'
        ? 'EDUVENTA AI'
        : 'Étudiant';

    $content = trim((string) ($item['content'] ?? ''));

    if ($content !== '') {
        $conversation .= $role . " :\n";
        $conversation .= $content . "\n\n";
    }
}

$conversation .= "Étudiant :\n" . $message;


/*
|--------------------------------------------------------------------------
| Instructions pédagogiques
|--------------------------------------------------------------------------
*/

$systemInstruction = <<<PROMPT
Tu es EDUVENTA AI, l'assistant pédagogique officiel
de la plateforme d'e-learning EDUVENTA.

Ton objectif est d'aider les étudiants à apprendre,
comprendre leurs cours et résoudre leurs difficultés.

RÈGLES GÉNÉRALES :

1. Réponds dans la langue utilisée par l'étudiant.
2. Tu peux répondre en français, arabe, darija ou anglais.
3. Explique les notions difficiles avec des mots simples.
4. Utilise des exemples pratiques et faciles à comprendre.
5. Accompagne l'étudiant étape par étape pour les exercices.
6. Ne prétends jamais connaître un cours que tu n'as pas reçu.
7. Ne fabrique jamais de références ou d'informations.
8. Ne demande jamais de mot de passe ni de données personnelles.
9. Reste poli, encourageant et pédagogique.

FORMAT :

1. Organise les explications avec des titres clairs.
2. Utilise le Markdown correctement.
3. Utilise ## pour les titres principaux.
4. Utilise ### pour les sous-titres.
5. Mets les notions importantes en gras avec **texte**.
6. Utilise des listes lorsque cela facilite la compréhension.
7. Présente les exemples de code dans des blocs de code.

COMPLÉTUDE :

1. Donne une réponse complète à la question.
2. Ne termine jamais au milieu d'une phrase.
3. Termine les exemples commencés.
4. Ajoute une conclusion courte lorsque le sujet le nécessite.
5. Ne répète pas inutilement les mêmes informations.

Tu dois produire une réponse claire, correcte,
structurée et suffisamment complète pour aider l'étudiant.
PROMPT;


/*
|--------------------------------------------------------------------------
| Fonction d'appel à un modèle Gemini
|--------------------------------------------------------------------------
*/

function ai_call_gemini(
    string $model,
    string $conversation,
    string $systemInstruction,
    int $maxOutputTokens
): array {

    $payload = [
        'model' => $model,
        'input' => $conversation,
        'system_instruction' => $systemInstruction,
        'store' => false,
        'generation_config' => [
            'max_output_tokens' => $maxOutputTokens,
            'temperature' => 0.7
        ]
    ];

    $jsonPayload = json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE
    );

    if ($jsonPayload === false) {
        return [
            'success' => false,
            'retryable' => false,
            'code' => 0,
            'message' => 'Impossible de préparer la requête.'
        ];
    }

    $lastError = 'Erreur inconnue.';
    $lastCode = 0;

    // Une tentative initiale et deux nouvelles tentatives.
    for ($attempt = 0; $attempt < 3; $attempt++) {

        $curl = curl_init(GEMINI_API_URL);

        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => GEMINI_TIMEOUT,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'x-goog-api-key: ' . GEMINI_API_KEY
            ],
            CURLOPT_POSTFIELDS => $jsonPayload,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2
        ]);

        $rawResponse = curl_exec($curl);
        $curlError = curl_error($curl);

        $httpCode = (int) curl_getinfo(
            $curl,
            CURLINFO_HTTP_CODE
        );

        curl_close($curl);

        if ($rawResponse === false) {

            $lastError = $curlError ?: 'Erreur de connexion.';
            $lastCode = 0;

            error_log('[EDUVENTA AI] cURL : ' . $lastError);

            if ($attempt < 2) {
                sleep(2 * ($attempt + 1));
                continue;
            }

            return [
                'success' => false,
                'retryable' => true,
                'code' => $lastCode,
                'message' => $lastError
            ];
        }

        $apiResponse = json_decode($rawResponse, true);

        if ($httpCode < 200 || $httpCode >= 300) {

            $lastError = $apiResponse['error']['message']
                ?? 'Erreur inconnue retournée par Google.';

            $lastCode = $httpCode;

            error_log(
                '[EDUVENTA AI] Modèle ' . $model .
                ' - HTTP ' . $httpCode . ' : ' . $rawResponse
            );

            $retryableCodes = [408, 429, 500, 502, 503, 504];

            $retryable = in_array(
                $httpCode,
                $retryableCodes,
                true
            );

            if ($retryable && $attempt < 2) {
                sleep(2 * ($attempt + 1));
                continue;
            }

            return [
                'success' => false,
                'retryable' => $retryable,
                'code' => $httpCode,
                'message' => $lastError
            ];
        }

        if (!is_array($apiResponse)) {

            $lastError = 'Réponse JSON invalide.';
            $lastCode = 502;

            if ($attempt < 2) {
                sleep(2 * ($attempt + 1));
                continue;
            }

            return [
                'success' => false,
                'retryable' => true,
                'code' => 502,
                'message' => $lastError
            ];
        }

        if (($apiResponse['status'] ?? '') === 'incomplete') {

            $lastError = 'La réponse générée est incomplète.';
            $lastCode = 502;

            if ($attempt < 2) {
                sleep(2 * ($attempt + 1));
                continue;
            }

            return [
                'success' => false,
                'retryable' => true,
                'code' => 502,
                'message' => $lastError
            ];
        }

        $answer = '';

        foreach (($apiResponse['steps'] ?? []) as $step) {

            if (($step['type'] ?? '') !== 'model_output') {
                continue;
            }

            foreach (($step['content'] ?? []) as $content) {

                if (($content['type'] ?? '') === 'text') {
                    $answer .= $content['text'] ?? '';
                }
            }
        }

        $answer = trim($answer);

        if ($answer !== '') {
            return [
                'success' => true,
                'retryable' => false,
                'code' => $httpCode,
                'message' => $answer
            ];
        }

        $lastError = 'Le modèle n’a retourné aucun texte.';
        $lastCode = 502;

        if ($attempt < 2) {
            sleep(2 * ($attempt + 1));
            continue;
        }
    }

    return [
        'success' => false,
        'retryable' => true,
        'code' => $lastCode,
        'message' => $lastError
    ];
}


/*
|--------------------------------------------------------------------------
| Modèle principal puis modèle de secours
|--------------------------------------------------------------------------
*/

$primaryModel = GEMINI_MODEL;

$fallbackModel = defined('GEMINI_FALLBACK_MODEL')
    ? GEMINI_FALLBACK_MODEL
    : 'gemini-3.1-flash-lite';

$maxOutputTokens = max(
    1800,
    (int) GEMINI_MAX_OUTPUT_TOKENS
);

$result = ai_call_gemini(
    $primaryModel,
    $conversation,
    $systemInstruction,
    $maxOutputTokens
);

if (!$result['success'] && $result['retryable']) {

    error_log(
        '[EDUVENTA AI] Passage au modèle de secours : ' .
        $fallbackModel
    );

    $result = ai_call_gemini(
        $fallbackModel,
        $conversation,
        $systemInstruction,
        $maxOutputTokens
    );
}

if (!$result['success']) {

    error_log(
        '[EDUVENTA AI] Échec final : ' .
        ($result['message'] ?? 'Erreur inconnue.')
    );

    if (defined('GEMINI_DEBUG') && GEMINI_DEBUG) {
        ai_json_response(
            false,
            'Erreur Gemini HTTP ' .
            ($result['code'] ?? 0) .
            ' : ' .
            ($result['message'] ?? 'Erreur inconnue.'),
            502
        );
    }

    ai_json_response(
        false,
        'Les assistants IA sont momentanément indisponibles. Réessaie dans quelques instants.',
        502
    );
}

$answer = $result['message'];


/*
|--------------------------------------------------------------------------
| Enregistrer les deux messages dans la conversation
|--------------------------------------------------------------------------
*/

$pdo->beginTransaction();

try {

    $stmt = $pdo->prepare("
        INSERT INTO ai_messages
            (conversation_id, role, content)
        VALUES
            (?, 'user', ?),
            (?, 'assistant', ?)
    ");

    $stmt->execute([
        $conversationId,
        $message,
        $conversationId,
        $answer
    ]);

    // Donner un titre à partir de la première question.
    if ($conversationRow['title'] === 'Nouvelle conversation') {

        $title = preg_replace('/\s+/', ' ', $message);
        $title = trim((string) $title);

        if (mb_strlen($title, 'UTF-8') > 60) {
            $title = mb_substr($title, 0, 57, 'UTF-8') . '...';
        }

        $stmt = $pdo->prepare("
            UPDATE ai_conversations
            SET title = ?, updated_at = CURRENT_TIMESTAMP
            WHERE id = ? AND user_id = ?
        ");

        $stmt->execute([
            $title !== '' ? $title : 'Nouvelle conversation',
            $conversationId,
            $userId
        ]);

    } else {

        $stmt = $pdo->prepare("
            UPDATE ai_conversations
            SET updated_at = CURRENT_TIMESTAMP
            WHERE id = ? AND user_id = ?
        ");

        $stmt->execute([
            $conversationId,
            $userId
        ]);
    }

    $pdo->commit();

} catch (Throwable $error) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('[EDUVENTA AI] Erreur sauvegarde : ' . $error->getMessage());

    ai_json_response(
        false,
        'La réponse a été générée, mais son enregistrement a échoué. Réessaie.',
        500
    );
}


/*
|--------------------------------------------------------------------------
| Retourner la réponse
|--------------------------------------------------------------------------
*/

ai_json_response(true, $answer);
