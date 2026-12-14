
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('teacher');

$pdo = auth_db();
$user = current_user();

$teacherId = (int) ($user['id'] ?? 0);

$pageTitle = 'Messagerie';
$activePage = 'messages';

$errors = [];
$selectedUserId = (int) ($_GET['with'] ?? 0);

/*
|--------------------------------------------------------------------------
| Vérifier si l'enseignant peut contacter cet utilisateur
|--------------------------------------------------------------------------
*/

function teacher_can_message(PDO $pdo, int $teacherId, int $receiverId): bool
{
    $stmt = $pdo->prepare("
        SELECT id
        FROM users
        WHERE id = ?
          AND status = 'active'
          AND (
              role = 'admin'
              OR (
                  role = 'student'
                  AND EXISTS (
                      SELECT 1
                      FROM enrollments e
                      INNER JOIN courses c ON c.id = e.course_id
                      WHERE e.student_id = users.id
                        AND e.status IN ('active', 'completed')
                        AND c.teacher_id = ?
                  )
              )
          )
        LIMIT 1
    ");

    $stmt->execute([$receiverId, $teacherId]);

    return (bool) $stmt->fetchColumn();
}

/*
|--------------------------------------------------------------------------
| Envoyer un message
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals(auth_csrf_token(), $token)) {
        $errors[] = 'Votre session a expiré. Veuillez réessayer.';
    } else {

        $receiverId = (int) ($_POST['receiver_id'] ?? 0);
        $subject = trim($_POST['subject'] ?? '');
        $body = trim($_POST['body'] ?? '');

        if ($receiverId <= 0 || !teacher_can_message($pdo, $teacherId, $receiverId)) {
            $errors[] = 'Destinataire invalide.';
        }

        if ($body === '') {
            $errors[] = 'Le contenu du message est obligatoire.';
        }

        if (mb_strlen($body) > 10000) {
            $errors[] = 'Le message est trop long (10 000 caractères maximum).';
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
                $teacherId,
                $receiverId,
                $subject !== '' ? $subject : null,
                $body
            ]);

            header('Location: ' . url('teacher/messages/index.php?with=' . $receiverId . '&sent=1'));
            exit;
        }

        $selectedUserId = $receiverId;
    }
}

/*
|--------------------------------------------------------------------------
| Charger les destinataires possibles
|--------------------------------------------------------------------------
| Administrateurs + étudiants inscrits aux cours de l'enseignant.
*/

$stmt = $pdo->prepare("
    SELECT DISTINCT
        u.id,
        u.first_name,
        u.last_name,
        u.email,
        u.role
    FROM users u
    WHERE u.status = 'active'
      AND (
          u.role = 'admin'
          OR (
              u.role = 'student'
              AND EXISTS (
                  SELECT 1
                  FROM enrollments e
                  INNER JOIN courses c ON c.id = e.course_id
                  WHERE e.student_id = u.id
                    AND e.status IN ('active', 'completed')
                    AND c.teacher_id = ?
              )
          )
      )
    ORDER BY
        CASE WHEN u.role = 'admin' THEN 0 ELSE 1 END,
        u.first_name ASC,
        u.last_name ASC
");

$stmt->execute([$teacherId]);
$contacts = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Charger la liste des conversations existantes
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        u.id,
        u.first_name,
        u.last_name,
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
    GROUP BY u.id, u.first_name, u.last_name, u.role
    ORDER BY last_message_at DESC
");

$stmt->execute([
    $teacherId,
    $teacherId,
    $teacherId,
    $teacherId
]);

$conversations = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Vérifier le destinataire sélectionné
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
            SELECT id, first_name, last_name, email, role
            FROM users
            WHERE id = ?
              AND status = 'active'
              AND (
                  role = 'admin'
                  OR role = 'student'
              )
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
            $teacherId,
            $teacherId
        ]);

        $selectedContact = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    if (!$selectedContact) {
        $selectedUserId = 0;
    }
}

/*
|--------------------------------------------------------------------------
| Marquer les messages reçus comme lus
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
        $teacherId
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
        $teacherId,
        $selectedUserId,
        $selectedUserId,
        $teacherId
    ]);

    $conversationMessages = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

require __DIR__ . '/../_header.php';

?>

<div class="teacher-messages-page">

    <div class="teacher-page-heading">
        <div>
            <h2>Ma messagerie</h2>
            <p>Communiquez avec vos étudiants et l'administration.</p>
        </div>

        <span class="teacher-message-total">
            <i class="fa-solid fa-comments"></i>
            <?= count($conversations) ?> conversation(s)
        </span>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="teacher-message-alert error">
            <?php foreach ($errors as $error): ?>
                <p><?= e($error) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['sent'])): ?>
        <div class="teacher-message-alert success">
            <i class="fa-solid fa-circle-check"></i>
            Votre message a été envoyé avec succès.
        </div>
    <?php endif; ?>

    <div class="teacher-messages-layout">

        <!-- Liste des conversations -->
        <aside class="teacher-conversations">

            <div class="teacher-conversations-header">
                <h3>Conversations</h3>
            </div>

            <div class="teacher-conversations-list">

                <?php if (empty($conversations)): ?>

                    <div class="teacher-message-empty-small">
                        <i class="fa-regular fa-comments"></i>
                        <p>Aucune conversation pour le moment.</p>
                    </div>

                <?php else: ?>

                    <?php foreach ($conversations as $conversation): ?>

                        <?php
                        $contactId = (int) $conversation['id'];
                        $isActive = $contactId === $selectedUserId;

                        $contactName = trim(
                            $conversation['first_name'] . ' ' .
                            $conversation['last_name']
                        );

                        $initial = strtoupper(
                            mb_substr($conversation['first_name'], 0, 1)
                        );

                        $roleLabel = $conversation['role'] === 'admin'
                            ? 'Administration'
                            : 'Étudiant';
                        ?>

                        <a
                            href="<?= e(url('teacher/messages/index.php?with=' . $contactId)) ?>"
                            class="teacher-conversation-item <?= $isActive ? 'active' : '' ?>"
                        >

                            <span class="teacher-conversation-avatar <?= $conversation['role'] === 'admin' ? 'admin' : '' ?>">
                                <?= e($initial) ?>
                            </span>

                            <span class="teacher-conversation-info">
                                <strong><?= e($contactName) ?></strong>
                                <small><?= e($roleLabel) ?></small>
                            </span>

                            <?php if ((int) $conversation['unread_count'] > 0): ?>
                                <span class="teacher-message-unread">
                                    <?= (int) $conversation['unread_count'] ?>
                                </span>
                            <?php endif; ?>

                        </a>

                    <?php endforeach; ?>

                <?php endif; ?>

            </div>

            <div class="teacher-new-message-area">

                <h3>Nouveau message</h3>

                <form method="GET" action="<?= e(url('teacher/messages/index.php')) ?>">

                    <label for="new_contact">Choisir un destinataire</label>

                    <select name="with" id="new_contact" required>
                        <option value="">Sélectionner...</option>

                        <optgroup label="Administration">
                            <?php foreach ($contacts as $contact): ?>
                                <?php if ($contact['role'] === 'admin'): ?>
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

                    <button type="submit" class="teacher-message-new-button">
                        <i class="fa-solid fa-pen"></i>
                        Écrire un message
                    </button>

                </form>

            </div>

        </aside>

        <!-- Zone de conversation -->
        <section class="teacher-conversation-panel">

            <?php if (!$selectedContact): ?>

                <div class="teacher-message-welcome">

                    <div class="teacher-message-welcome-icon">
                        <i class="fa-regular fa-paper-plane"></i>
                    </div>

                    <h3>Bienvenue dans votre messagerie</h3>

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

                $selectedRole = $selectedContact['role'] === 'admin'
                    ? 'Administration'
                    : 'Étudiant';
                ?>

                <div class="teacher-conversation-top">

                    <div class="teacher-conversation-user">

                        <span class="teacher-conversation-avatar large <?= $selectedContact['role'] === 'admin' ? 'admin' : '' ?>">
                            <?= e(mb_strtoupper(mb_substr($selectedContact['first_name'], 0, 1))) ?>
                        </span>

                        <div>
                            <strong><?= e($selectedName) ?></strong>
                            <small><?= e($selectedRole) ?></small>
                        </div>

                    </div>

                </div>

                <div class="teacher-conversation-messages" id="messageList">

                    <?php if (empty($conversationMessages)): ?>

                        <div class="teacher-message-empty">
                            <i class="fa-regular fa-message"></i>
                            <p>Commencez la conversation en envoyant votre premier message.</p>
                        </div>

                    <?php else: ?>

                        <?php
                        $lastDate = '';
                        ?>

                        <?php foreach ($conversationMessages as $message): ?>

                            <?php
                            $isMine = (int) $message['sender_id'] === $teacherId;
                            $messageDate = date('Y-m-d', strtotime($message['sent_at']));
                            ?>

                            <?php if ($messageDate !== $lastDate): ?>
                                <div class="teacher-message-date">
                                    <?= e(date('d/m/Y', strtotime($message['sent_at']))) ?>
                                </div>
                                <?php $lastDate = $messageDate; ?>
                            <?php endif; ?>

                            <div class="teacher-message-row <?= $isMine ? 'mine' : 'received' ?>">

                                <div class="teacher-message-bubble">

                                    <?php if (!empty($message['subject'])): ?>
                                        <strong class="teacher-message-subject">
                                            <?= e($message['subject']) ?>
                                        </strong>
                                    <?php endif; ?>

                                    <p><?= nl2br(e($message['body'])) ?></p>

                                    <div class="teacher-message-time">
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

                <form method="POST" class="teacher-message-compose">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e(auth_csrf_token()) ?>"
                    >

                    <input
                        type="hidden"
                        name="receiver_id"
                        value="<?= (int) $selectedUserId ?>"
                    >

                    <input
                        type="text"
                        name="subject"
                        placeholder="Sujet (facultatif)"
                        maxlength="200"
                        class="teacher-message-subject-input"
                    >

                    <div class="teacher-message-compose-bottom">

                        <textarea
                            name="body"
                            placeholder="Écrivez votre message..."
                            rows="3"
                            maxlength="10000"
                            required
                        ></textarea>

                        <button type="submit" class="teacher-message-send-button">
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
    var messageList = document.getElementById('messageList');

    if (messageList) {
        messageList.scrollTop = messageList.scrollHeight;
    }
});
</script>

<?php require __DIR__ . '/../_footer.php'; ?>
