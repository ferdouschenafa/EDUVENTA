
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('student');

$pdo = auth_db();
$studentId = (int) (current_user()['id'] ?? 0);

$pageTitle = 'Messages';
$activePage = 'messages';

$error = '';

/*
|--------------------------------------------------------------------------
| Destinataires autorisés
|--------------------------------------------------------------------------
| Administrateurs actifs et enseignants des cours suivis par l'étudiant.
*/

$stmt = $pdo->prepare("
    SELECT DISTINCT
        u.id,
        u.first_name,
        u.last_name,
        u.role
    FROM users u
    WHERE u.status = 'active'
      AND (
          u.role = 'admin'
          OR (
              u.role = 'teacher'
              AND EXISTS (
                  SELECT 1
                  FROM courses c
                  INNER JOIN enrollments e
                      ON e.course_id = c.id
                  WHERE c.teacher_id = u.id
                    AND e.student_id = ?
                    AND e.status IN ('active', 'completed')
              )
          )
      )
    ORDER BY u.role ASC, u.first_name ASC
");

$stmt->execute([$studentId]);

$recipients = $stmt->fetchAll(PDO::FETCH_ASSOC);

$recipientMap = [];

foreach ($recipients as $recipient) {
    $recipientMap[(int) $recipient['id']] = $recipient;
}

/*
|--------------------------------------------------------------------------
| Envoyer un message
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals(auth_csrf_token(), $_POST['csrf_token'] ?? '')) {

        $error = 'Session expirée. Veuillez réessayer.';

    } else {

        $receiverId = filter_input(
            INPUT_POST,
            'receiver_id',
            FILTER_VALIDATE_INT
        );

        $subject = trim($_POST['subject'] ?? '');
        $body = trim($_POST['body'] ?? '');

        if (!$receiverId || !isset($recipientMap[$receiverId])) {

            $error = 'Destinataire invalide.';

        } elseif ($body === '') {

            $error = 'Le contenu du message est obligatoire.';

        } elseif (mb_strlen($subject) > 200) {

            $error = 'Le sujet ne doit pas dépasser 200 caractères.';

        } else {

            $stmt = $pdo->prepare("
                INSERT INTO messages
                    (sender_id, receiver_id, subject, body)
                VALUES (?, ?, ?, ?)
            ");

            $stmt->execute([
                $studentId,
                $receiverId,
                $subject ?: null,
                $body
            ]);

            auth_flash('success', 'Votre message a été envoyé.');

            auth_redirect(
                'student/messages/index.php?user=' . $receiverId
            );

            exit;
        }
    }
}

/*
|--------------------------------------------------------------------------
| Charger les conversations
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        m.*,
        CASE
            WHEN m.sender_id = ? THEN m.receiver_id
            ELSE m.sender_id
        END AS other_id,
        u.first_name AS other_first_name,
        u.last_name AS other_last_name,
        u.role AS other_role
    FROM messages m
    INNER JOIN users u
        ON u.id = CASE
            WHEN m.sender_id = ? THEN m.receiver_id
            ELSE m.sender_id
        END
    WHERE m.sender_id = ?
       OR m.receiver_id = ?
    ORDER BY m.sent_at DESC, m.id DESC
");

$stmt->execute([
    $studentId,
    $studentId,
    $studentId,
    $studentId
]);

$allMessages = $stmt->fetchAll(PDO::FETCH_ASSOC);

$conversations = [];

foreach ($allMessages as $message) {

    $otherId = (int) $message['other_id'];

    if (!isset($conversations[$otherId])) {

        $message['unread_count'] = 0;

        $conversations[$otherId] = $message;
    }

    if (
        (int) $message['receiver_id'] === $studentId &&
        (int) $message['is_read'] === 0
    ) {
        $conversations[$otherId]['unread_count']++;
    }
}

/*
|--------------------------------------------------------------------------
| Conversation sélectionnée
|--------------------------------------------------------------------------
*/

$selectedUserId = filter_input(
    INPUT_GET,
    'user',
    FILTER_VALIDATE_INT
);

$selectedContact = null;
$conversationMessages = [];

if ($selectedUserId && isset($recipientMap[$selectedUserId])) {

    $selectedContact = $recipientMap[$selectedUserId];

    /* Marquer les messages reçus comme lus */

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
        $studentId
    ]);

    /* Charger les messages */

    $stmt = $pdo->prepare("
        SELECT
            m.*,
            u.first_name,
            u.last_name
        FROM messages m
        INNER JOIN users u
            ON u.id = m.sender_id
        WHERE (
            (m.sender_id = ? AND m.receiver_id = ?)
            OR
            (m.sender_id = ? AND m.receiver_id = ?)
        )
        ORDER BY m.sent_at ASC, m.id ASC
    ");

    $stmt->execute([
        $studentId,
        $selectedUserId,
        $selectedUserId,
        $studentId
    ]);

    $conversationMessages = $stmt->fetchAll(PDO::FETCH_ASSOC);

} elseif ($selectedUserId) {

    $error = 'Vous ne pouvez pas ouvrir cette conversation.';
}

/*
|--------------------------------------------------------------------------
| Header étudiant
|--------------------------------------------------------------------------
*/

require __DIR__ . '/../_header.php';

?>

<div class="teacher-messages-page student-messages-page">

    <!-- Titre de la page -->

    <div class="teacher-page-heading">

        <div>

            <h2>Ma messagerie</h2>

            <p>
                Communiquez avec vos enseignants et l'administration.
            </p>

        </div>

        <span class="teacher-message-total">

            <i class="fa-solid fa-comments"></i>

            <?= count($conversations) ?> conversation(s)

        </span>

    </div>

    <!-- Messages d'erreur -->

    <?php if ($error !== ''): ?>

        <div class="teacher-message-alert error">
            <i class="fa-solid fa-circle-exclamation"></i>
            <?= e($error) ?>
        </div>

    <?php endif; ?>

    <!-- Messages de confirmation -->

    <?php if ($flash = get_flash()): ?>

        <div class="teacher-message-alert <?= e($flash['type'] === 'success' ? 'success' : 'error') ?>">

            <?php if ($flash['type'] === 'success'): ?>
                <i class="fa-solid fa-circle-check"></i>
            <?php endif; ?>

            <?= e($flash['message']) ?>

        </div>

    <?php endif; ?>

    <!-- Messagerie -->

    <div class="teacher-messages-layout">

        <!-- COLONNE GAUCHE : CONVERSATIONS -->

        <aside class="teacher-conversations">

            <div class="teacher-conversations-header">

                <h3>Conversations</h3>

            </div>

            <div class="teacher-conversations-list">

                <?php if (empty($conversations)): ?>

                    <div class="teacher-message-empty-small">

                        <i class="fa-regular fa-comments"></i>

                        <p>
                            Aucune conversation pour le moment.
                        </p>

                    </div>

                <?php else: ?>

                    <?php foreach ($conversations as $conversation): ?>

                        <?php

                        $contactId = (int) $conversation['other_id'];

                        $isActive = $contactId === (int) $selectedUserId;

                        $contactName = trim(
                            $conversation['other_first_name'] . ' ' .
                            $conversation['other_last_name']
                        );

                        $initial = mb_strtoupper(
                            mb_substr($conversation['other_first_name'], 0, 1)
                        );

                        $roleLabel = $conversation['other_role'] === 'admin'
                            ? 'Administration'
                            : 'Enseignant';

                        ?>

                        <a
                            href="<?= e(url('student/messages/index.php?user=' . $contactId)) ?>"
                            class="teacher-conversation-item <?= $isActive ? 'active' : '' ?>"
                        >

                            <span class="teacher-conversation-avatar <?= $conversation['other_role'] === 'admin' ? 'admin' : '' ?>">

                                <?= e($initial) ?>

                            </span>

                            <span class="teacher-conversation-info">

                                <strong>
                                    <?= e($contactName) ?>
                                </strong>

                                <small>
                                    <?= e($roleLabel) ?>
                                </small>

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

            <!-- NOUVEAU MESSAGE -->

            <div class="teacher-new-message-area">

                <h3>Nouveau message</h3>

                <form
                    method="GET"
                    action="<?= e(url('student/messages/index.php')) ?>"
                >

                    <label for="new_contact">
                        Choisir un destinataire
                    </label>

                    <select
                        name="user"
                        id="new_contact"
                        required
                    >

                        <option value="">
                            Sélectionner...
                        </option>

                        <optgroup label="Administration">

                            <?php foreach ($recipients as $recipient): ?>

                                <?php if ($recipient['role'] === 'admin'): ?>

                                    <option value="<?= (int) $recipient['id'] ?>">

                                        <?= e(
                                            $recipient['first_name'] . ' ' .
                                            $recipient['last_name']
                                        ) ?>

                                    </option>

                                <?php endif; ?>

                            <?php endforeach; ?>

                        </optgroup>

                        <optgroup label="Enseignants">

                            <?php foreach ($recipients as $recipient): ?>

                                <?php if ($recipient['role'] === 'teacher'): ?>

                                    <option value="<?= (int) $recipient['id'] ?>">

                                        <?= e(
                                            $recipient['first_name'] . ' ' .
                                            $recipient['last_name']
                                        ) ?>

                                    </option>

                                <?php endif; ?>

                            <?php endforeach; ?>

                        </optgroup>

                    </select>

                    <button
                        type="submit"
                        class="teacher-message-new-button"
                    >

                        <i class="fa-solid fa-pen"></i>

                        Écrire un message

                    </button>

                </form>

            </div>

        </aside>

        <!-- COLONNE DROITE : CONVERSATION -->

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
                    : 'Enseignant';

                ?>

                <!-- En-tête de la conversation -->

                <div class="teacher-conversation-top">

                    <div class="teacher-conversation-user">

                        <span class="teacher-conversation-avatar large <?= $selectedContact['role'] === 'admin' ? 'admin' : '' ?>">

                            <?= e(
                                mb_strtoupper(
                                    mb_substr($selectedContact['first_name'], 0, 1)
                                )
                            ) ?>

                        </span>

                        <div>

                            <strong>
                                <?= e($selectedName) ?>
                            </strong>

                            <small>
                                <?= e($selectedRole) ?>
                            </small>

                        </div>

                    </div>

                </div>

                <!-- Historique -->

                <div
                    class="teacher-conversation-messages"
                    id="messageList"
                >

                    <?php if (empty($conversationMessages)): ?>

                        <div class="teacher-message-empty">

                            <i class="fa-regular fa-message"></i>

                            <p>
                                Commencez la conversation en envoyant votre premier message.
                            </p>

                        </div>

                    <?php else: ?>

                        <?php $lastDate = ''; ?>

                        <?php foreach ($conversationMessages as $message): ?>

                            <?php

                            $isMine = (int) $message['sender_id'] === $studentId;

                            $messageDate = date(
                                'Y-m-d',
                                strtotime($message['sent_at'])
                            );

                            ?>

                            <?php if ($messageDate !== $lastDate): ?>

                                <div class="teacher-message-date">

                                    <?= e(
                                        date('d/m/Y', strtotime($message['sent_at']))
                                    ) ?>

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

                                    <p>
                                        <?= nl2br(e($message['body'])) ?>
                                    </p>

                                    <div class="teacher-message-time">

                                        <?= e(
                                            date('H:i', strtotime($message['sent_at']))
                                        ) ?>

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

                <form
                    method="POST"
                    class="teacher-message-compose"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e(auth_csrf_token()) ?>"
                    >

                    <input
                        type="hidden"
                        name="receiver_id"
                        value="<?= (int) $selectedContact['id'] ?>"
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

                        <button
                            type="submit"
                            class="teacher-message-send-button"
                        >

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
