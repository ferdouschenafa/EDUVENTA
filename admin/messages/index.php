
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('admin');

$pdo = auth_db();
$user = current_user();

$adminId = (int) ($user['id'] ?? 0);

$pageTitle = 'Gestion des messages';
$activePage = 'messages';

$errors = [];
$selectedUserId = (int) ($_GET['with'] ?? 0);

/*
|--------------------------------------------------------------------------
| Envoyer un message ou marquer les messages comme lus
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals(auth_csrf_token(), $token)) {

        $errors[] = 'Votre session a expiré. Veuillez réessayer.';

    } else {

        $action = $_POST['action'] ?? '';

        /*
        |------------------------------------------------------------------
        | Envoyer un message
        |------------------------------------------------------------------
        */

        if ($action === 'send') {

            $receiverId = (int) ($_POST['receiver_id'] ?? 0);
            $subject = trim($_POST['subject'] ?? '');
            $body = trim($_POST['body'] ?? '');

            $stmt = $pdo->prepare("
                SELECT id
                FROM users
                WHERE id = ?
                  AND status = 'active'
                  AND role IN ('teacher', 'student')
                LIMIT 1
            ");

            $stmt->execute([$receiverId]);

            $receiverExists = (bool) $stmt->fetchColumn();

            if (!$receiverExists) {
                $errors[] = 'Destinataire invalide.';
            }

            if ($body === '') {
                $errors[] = 'Le contenu du message est obligatoire.';
            }

            if (mb_strlen($body) > 10000) {
                $errors[] = 'Le message ne doit pas dépasser 10 000 caractères.';
            }

            if (mb_strlen($subject) > 200) {
                $errors[] = 'Le sujet ne doit pas dépasser 200 caractères.';
            }

            if (empty($errors)) {

                $stmt = $pdo->prepare("
                    INSERT INTO messages (
                        sender_id,
                        receiver_id,
                        subject,
                        body,
                        is_read,
                        sent_at
                    )
                    VALUES (?, ?, ?, ?, 0, NOW())
                ");

                $stmt->execute([
                    $adminId,
                    $receiverId,
                    $subject !== '' ? $subject : null,
                    $body
                ]);

                header(
                    'Location: ' .
                    url('admin/messages/index.php?with=' . $receiverId . '&sent=1')
                );
                exit;
            }

            $selectedUserId = $receiverId;
        }

        /*
        |------------------------------------------------------------------
        | Marquer un message comme lu
        |------------------------------------------------------------------
        */

        elseif ($action === 'mark_read') {

            $messageId = (int) ($_POST['message_id'] ?? 0);

            $stmt = $pdo->prepare("
                UPDATE messages
                SET is_read = 1,
                    read_at = NOW()
                WHERE id = ?
                  AND receiver_id = ?
            ");

            $stmt->execute([$messageId, $adminId]);

            header('Location: ' . url('admin/messages/index.php?updated=1'));
            exit;
        }
    }
}

/*
|--------------------------------------------------------------------------
| Liste des destinataires possibles
|--------------------------------------------------------------------------
| L'administrateur peut contacter les enseignants et les étudiants actifs.
*/

$stmt = $pdo->query("
    SELECT
        id,
        first_name,
        last_name,
        email,
        role
    FROM users
    WHERE status = 'active'
      AND role IN ('teacher', 'student')
    ORDER BY
        CASE WHEN role = 'teacher' THEN 0 ELSE 1 END,
        first_name ASC,
        last_name ASC
");

$contacts = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Liste des conversations
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        u.id,
        u.first_name,
        u.last_name,
        u.email,
        u.role,
        MAX(m.sent_at) AS last_message_at,
        SUM(
            CASE
                WHEN m.receiver_id = ? AND m.is_read = 0 THEN 1
                ELSE 0
            END
        ) AS unread_count
    FROM messages m
    INNER JOIN users u
        ON u.id = CASE
            WHEN m.sender_id = ? THEN m.receiver_id
            ELSE m.sender_id
        END
    WHERE m.sender_id = ?
       OR m.receiver_id = ?
    GROUP BY
        u.id,
        u.first_name,
        u.last_name,
        u.email,
        u.role
    ORDER BY last_message_at DESC
");

$stmt->execute([
    $adminId,
    $adminId,
    $adminId,
    $adminId
]);

$conversations = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Statistiques
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN is_read = 0 THEN 1 ELSE 0 END) AS unread,
        SUM(CASE WHEN is_read = 1 THEN 1 ELSE 0 END) AS read_count
    FROM messages
    WHERE receiver_id = ?
       OR sender_id = ?
");

$stmt->execute([$adminId, $adminId]);

$stats = $stmt->fetch(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Vérifier le contact sélectionné
|--------------------------------------------------------------------------
*/

$selectedContact = null;

if ($selectedUserId > 0) {

    foreach ($contacts as $contact) {

        if ((int) $contact['id'] === $selectedUserId) {
            $selectedContact = $contact;
            break;
        }
    }

    // Autoriser aussi l'ouverture d'une ancienne conversation.
    if (!$selectedContact) {

        $stmt = $pdo->prepare("
            SELECT
                id,
                first_name,
                last_name,
                email,
                role
            FROM users
            WHERE id = ?
              AND EXISTS (
                  SELECT 1
                  FROM messages m
                  WHERE (
                      m.sender_id = users.id
                      AND m.receiver_id = ?
                  )
                  OR (
                      m.sender_id = ?
                      AND m.receiver_id = users.id
                  )
              )
            LIMIT 1
        ");

        $stmt->execute([
            $selectedUserId,
            $adminId,
            $adminId
        ]);

        $selectedContact = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    if (!$selectedContact) {
        $selectedUserId = 0;
    }
}

/*
|--------------------------------------------------------------------------
| Marquer automatiquement les messages reçus comme lus
|--------------------------------------------------------------------------
*/

if ($selectedContact) {

    $stmt = $pdo->prepare("
        UPDATE messages
        SET is_read = 1,
            read_at = NOW()
        WHERE sender_id = ?
          AND receiver_id = ?
          AND is_read = 0
    ");

    $stmt->execute([
        $selectedUserId,
        $adminId
    ]);
}

/*
|--------------------------------------------------------------------------
| Charger les messages de la conversation
|--------------------------------------------------------------------------
*/

$conversationMessages = [];

if ($selectedContact) {

    $stmt = $pdo->prepare("
        SELECT
            m.*,
            u.first_name,
            u.last_name
        FROM messages m
        INNER JOIN users u ON u.id = m.sender_id
        WHERE (
            (m.sender_id = ? AND m.receiver_id = ?)
            OR
            (m.sender_id = ? AND m.receiver_id = ?)
        )
        ORDER BY m.sent_at ASC, m.id ASC
    ");

    $stmt->execute([
        $adminId,
        $selectedUserId,
        $selectedUserId,
        $adminId
    ]);

    $conversationMessages = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

require dirname(__DIR__) . '/_header.php';

?>

<div class="admin-page admin-messages-page">

    <?php if (!empty($errors)): ?>
        <div class="admin-alert admin-alert-error">
            <?php foreach ($errors as $error): ?>
                <p><?= e($error) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['sent'])): ?>
        <div class="admin-alert admin-alert-success">
            Message envoyé avec succès.
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['updated'])): ?>
        <div class="admin-alert admin-alert-success">
            Message marqué comme lu.
        </div>
    <?php endif; ?>

    <!-- En-tête -->
    <div class="admin-message-page-heading">
        <div>
            <h1>Messagerie</h1>
            <p>Communiquez avec les enseignants et les étudiants.</p>
        </div>

        <span class="admin-message-total">
            <i class="fa-solid fa-comments"></i>
            <?= count($conversations) ?> conversation(s)
        </span>
    </div>

    <!-- Statistiques -->
    <div class="admin-stats-grid">

        <div class="admin-stat-card">
            <span>Messages envoyés et reçus</span>
            <strong><?= (int) ($stats['total'] ?? 0) ?></strong>
        </div>

        <div class="admin-stat-card">
            <span>Messages non lus</span>
            <strong><?= (int) ($stats['unread'] ?? 0) ?></strong>
        </div>

        <div class="admin-stat-card">
            <span>Messages lus</span>
            <strong><?= (int) ($stats['read_count'] ?? 0) ?></strong>
        </div>

    </div>

    <!-- Messagerie -->
    <div class="admin-message-layout">

        <!-- Colonne des conversations -->
        <aside class="admin-message-sidebar">

            <div class="admin-message-sidebar-heading">
                <h2>Conversations</h2>
            </div>

            <div class="admin-message-conversations">

                <?php if (empty($conversations)): ?>

                    <div class="admin-message-empty-small">
                        <i class="fa-regular fa-comments"></i>
                        <p>Aucune conversation pour le moment.</p>
                    </div>

                <?php else: ?>

                    <?php foreach ($conversations as $conversation): ?>

                        <?php
                        $contactId = (int) $conversation['id'];

                        $contactName = trim(
                            $conversation['first_name'] . ' ' .
                            $conversation['last_name']
                        );

                        $isActive = $contactId === $selectedUserId;

                        $roleLabel = $conversation['role'] === 'teacher'
                            ? 'Enseignant'
                            : 'Étudiant';

                        $initial = mb_strtoupper(
                            mb_substr($conversation['first_name'], 0, 1)
                        );
                        ?>

                        <a
                            href="<?= e(url('admin/messages/index.php?with=' . $contactId)) ?>"
                            class="admin-message-contact <?= $isActive ? 'active' : '' ?>"
                        >

                            <span class="admin-message-avatar <?= $conversation['role'] ?>">
                                <?= e($initial) ?>
                            </span>

                            <span class="admin-message-contact-info">
                                <strong><?= e($contactName) ?></strong>
                                <small><?= e($roleLabel) ?></small>
                            </span>

                            <?php if ((int) $conversation['unread_count'] > 0): ?>
                                <span class="admin-message-unread">
                                    <?= (int) $conversation['unread_count'] ?>
                                </span>
                            <?php endif; ?>

                        </a>

                    <?php endforeach; ?>

                <?php endif; ?>

            </div>

            <!-- Nouveau message -->
            <div class="admin-message-new">

                <h3>Nouveau message</h3>

                <form method="GET" action="<?= e(url('admin/messages/index.php')) ?>">

                    <label for="message_contact">
                        Choisir un destinataire
                    </label>

                    <select name="with" id="message_contact" required>

                        <option value="">Sélectionner...</option>

                        <optgroup label="Enseignants">

                            <?php foreach ($contacts as $contact): ?>

                                <?php if ($contact['role'] === 'teacher'): ?>

                                    <option value="<?= (int) $contact['id'] ?>">
                                        <?= e($contact['first_name'] . ' ' . $contact['last_name']) ?>
                                    </option>

                                <?php endif; ?>

                            <?php endforeach; ?>

                        </optgroup>

                        <optgroup label="Étudiants">

                            <?php foreach ($contacts as $contact): ?>

                                <?php if ($contact['role'] === 'student'): ?>

                                    <option value="<?= (int) $contact['id'] ?>">
                                        <?= e($contact['first_name'] . ' ' . $contact['last_name']) ?>
                                    </option>

                                <?php endif; ?>

                            <?php endforeach; ?>

                        </optgroup>

                    </select>

                    <button type="submit" class="admin-message-new-button">
                        <i class="fa-solid fa-pen"></i>
                        Écrire un message
                    </button>

                </form>

            </div>

        </aside>

        <!-- Zone de conversation -->
        <section class="admin-message-conversation">

            <?php if (!$selectedContact): ?>

                <div class="admin-message-welcome">

                    <div class="admin-message-welcome-icon">
                        <i class="fa-regular fa-paper-plane"></i>
                    </div>

                    <h2>Bienvenue dans votre messagerie</h2>

                    <p>
                        Sélectionnez une conversation ou choisissez un destinataire
                        pour commencer à échanger.
                    </p>

                </div>

            <?php else: ?>

                <?php
                $selectedName = trim(
                    $selectedContact['first_name'] . ' ' .
                    $selectedContact['last_name']
                );

                $selectedRole = $selectedContact['role'] === 'teacher'
                    ? 'Enseignant'
                    : 'Étudiant';
                ?>

                <!-- En-tête de la conversation -->
                <div class="admin-message-conversation-header">

                    <span class="admin-message-avatar large <?= e($selectedContact['role']) ?>">
                        <?= e(mb_strtoupper(mb_substr($selectedContact['first_name'], 0, 1))) ?>
                    </span>

                    <div>
                        <strong><?= e($selectedName) ?></strong>
                        <small><?= e($selectedRole) ?></small>
                    </div>

                </div>

                <!-- Historique des messages -->
                <div class="admin-message-history" id="adminMessageHistory">

                    <?php if (empty($conversationMessages)): ?>

                        <div class="admin-message-empty">
                            <i class="fa-regular fa-message"></i>
                            <p>
                                Aucun message dans cette conversation.
                                Envoyez le premier message !
                            </p>
                        </div>

                    <?php else: ?>

                        <?php $lastDate = ''; ?>

                        <?php foreach ($conversationMessages as $message): ?>

                            <?php
                            $isMine = (int) $message['sender_id'] === $adminId;

                            $messageDate = date(
                                'Y-m-d',
                                strtotime($message['sent_at'])
                            );
                            ?>

                            <?php if ($messageDate !== $lastDate): ?>

                                <div class="admin-message-date">
                                    <?= e(date('d/m/Y', strtotime($message['sent_at']))) ?>
                                </div>

                                <?php $lastDate = $messageDate; ?>

                            <?php endif; ?>

                            <div class="admin-message-row <?= $isMine ? 'mine' : 'received' ?>">

                                <div class="admin-message-bubble">

                                    <?php if (!empty($message['subject'])): ?>

                                        <strong class="admin-message-subject">
                                            <?= e($message['subject']) ?>
                                        </strong>

                                    <?php endif; ?>

                                    <p><?= nl2br(e($message['body'])) ?></p>

                                    <div class="admin-message-time">
                                        <?= e(date('H:i', strtotime($message['sent_at']))) ?>

                                        <?php if ($isMine): ?>
                                            <i class="fa-solid fa-check-double"></i>
                                        <?php endif; ?>
                                    </div>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </div>

                <!-- Formulaire de réponse -->
                <form method="POST" class="admin-message-compose">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e(auth_csrf_token()) ?>"
                    >

                    <input type="hidden" name="action" value="send">

                    <input
                        type="hidden"
                        name="receiver_id"
                        value="<?= (int) $selectedUserId ?>"
                    >

                    <input
                        type="text"
                        name="subject"
                        maxlength="200"
                        placeholder="Sujet (facultatif)"
                        class="admin-message-subject-input"
                    >

                    <div class="admin-message-compose-bottom">

                        <textarea
                            name="body"
                            rows="3"
                            maxlength="10000"
                            placeholder="Écrivez votre réponse..."
                            required
                        ></textarea>

                        <button type="submit" class="admin-message-send-button">
                            <i class="fa-solid fa-paper-plane"></i>
                            Envoyer
                        </button>

                    </div>

                </form>

            <?php endif; ?>

        </section>

    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    var history = document.getElementById('adminMessageHistory');

    if (history) {
        history.scrollTop = history.scrollHeight;
    }

});
</script>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
