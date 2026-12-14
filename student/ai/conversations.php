<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/app.php';

auth_require_role('student');

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function conversations_response(
    bool $success,
    array $data = [],
    int $status = 200
): void {
    http_response_code($status);

    echo json_encode(
        array_merge(['success' => $success], $data),
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

$user = current_user();
$userId = (int) ($user['id'] ?? 0);

if ($userId <= 0) {
    conversations_response(false, ['message' => 'Utilisateur non identifié.'], 401);
}

$pdo = auth_db();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {

    $action = $_GET['action'] ?? 'list';

    if ($action === 'list') {

        $stmt = $pdo->prepare("
            SELECT
                id,
                title,
                created_at,
                updated_at
            FROM ai_conversations
            WHERE user_id = ?
            ORDER BY updated_at DESC, id DESC
        ");

        $stmt->execute([$userId]);

        conversations_response(true, [
            'conversations' => $stmt->fetchAll(PDO::FETCH_ASSOC)
        ]);
    }

    if ($action === 'messages') {

        $conversationId = (int) ($_GET['conversation_id'] ?? 0);

        if ($conversationId <= 0) {
            conversations_response(false, ['message' => 'Conversation invalide.'], 400);
        }

        $stmt = $pdo->prepare("
            SELECT id, title
            FROM ai_conversations
            WHERE id = ? AND user_id = ?
            LIMIT 1
        ");

        $stmt->execute([$conversationId, $userId]);

        $conversation = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$conversation) {
            conversations_response(false, ['message' => 'Conversation introuvable.'], 404);
        }

        $stmt = $pdo->prepare("
            SELECT role, content, created_at
            FROM ai_messages
            WHERE conversation_id = ?
            ORDER BY id ASC
        ");

        $stmt->execute([$conversationId]);

        conversations_response(true, [
            'conversation' => $conversation,
            'messages' => $stmt->fetchAll(PDO::FETCH_ASSOC)
        ]);
    }

    conversations_response(false, ['message' => 'Action inconnue.'], 400);
}


/*
|--------------------------------------------------------------------------
| Les actions suivantes nécessitent POST et une protection CSRF.
|--------------------------------------------------------------------------
*/

if ($method !== 'POST') {
    conversations_response(false, ['message' => 'Méthode non autorisée.'], 405);
}

if (!auth_csrf_valid()) {
    conversations_response(false, [
        'message' => 'Ta session a expiré. Recharge la page.'
    ], 419);
}

$action = $_POST['action'] ?? '';

if ($action === 'create') {

    $stmt = $pdo->prepare("
        INSERT INTO ai_conversations (user_id, title)
        VALUES (?, 'Nouvelle conversation')
    ");

    $stmt->execute([$userId]);

    conversations_response(true, [
        'conversation' => [
            'id' => (int) $pdo->lastInsertId(),
            'title' => 'Nouvelle conversation'
        ]
    ]);
}

if ($action === 'delete') {

    $conversationId = (int) ($_POST['conversation_id'] ?? 0);

    if ($conversationId <= 0) {
        conversations_response(false, ['message' => 'Conversation invalide.'], 400);
    }

    $stmt = $pdo->prepare("
        DELETE FROM ai_conversations
        WHERE id = ? AND user_id = ?
    ");

    $stmt->execute([$conversationId, $userId]);

    if ($stmt->rowCount() === 0) {
        conversations_response(false, ['message' => 'Conversation introuvable.'], 404);
    }

    conversations_response(true, [
        'message' => 'Conversation supprimée.'
    ]);
}

conversations_response(false, ['message' => 'Action inconnue.'], 400);
