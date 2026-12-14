
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('student');

$pdo = auth_db();

$studentId = (int) current_user()['id'];

$pageTitle = 'Mes notifications';
$activePage = 'notifications';

$error = '';

/*
|--------------------------------------------------------------------------
| Marquer les notifications comme lues
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals(
        auth_csrf_token(),
        $_POST['csrf_token'] ?? ''
    )) {

        $error = 'Session expirée. Veuillez réessayer.';

    } else {

        $action = $_POST['action'] ?? '';

        if ($action === 'read_all') {

            $stmt = $pdo->prepare("
                UPDATE notifications
                SET is_read = 1,
                    read_at = NOW()
                WHERE user_id = ?
                  AND is_read = 0
            ");

            $stmt->execute([$studentId]);

            auth_flash(
                'success',
                'Toutes les notifications ont été marquées comme lues.'
            );

            auth_redirect('student/notifications/index.php');

        } elseif ($action === 'read_one') {

            $notificationId = filter_input(
                INPUT_POST,
                'notification_id',
                FILTER_VALIDATE_INT
            );

            if ($notificationId) {

                $stmt = $pdo->prepare("
                    UPDATE notifications
                    SET is_read = 1,
                        read_at = NOW()
                    WHERE id = ?
                      AND user_id = ?
                ");

                $stmt->execute([
                    $notificationId,
                    $studentId
                ]);

                auth_flash(
                    'success',
                    'Notification marquée comme lue.'
                );

                auth_redirect('student/notifications/index.php');
            }

            $error = 'Notification invalide.';
        }
    }
}

/*
|--------------------------------------------------------------------------
| Compter les notifications non lues
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM notifications
    WHERE user_id = ?
      AND is_read = 0
");

$stmt->execute([$studentId]);

$unreadCount = (int) $stmt->fetchColumn();

/*
|--------------------------------------------------------------------------
| Récupérer les notifications
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        id,
        title,
        message,
        type,
        related_url,
        is_read,
        created_at
    FROM notifications
    WHERE user_id = ?
    ORDER BY created_at DESC
");

$stmt->execute([$studentId]);

$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

require __DIR__ . '/../_header.php';

?>

<div class="student-page-intro">

    <div>
        <h2>Mes notifications</h2>
        <p>
            Retrouvez les dernières informations concernant votre activité.
        </p>
    </div>

    <?php if ($unreadCount > 0): ?>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(auth_csrf_token()) ?>"
            >

            <input
                type="hidden"
                name="action"
                value="read_all"
            >

            <button
                type="submit"
                class="teacher-btn teacher-btn-light"
            >
                <i class="fa-solid fa-check-double"></i>
                Tout marquer comme lu
            </button>

        </form>

    <?php endif; ?>

</div>


<section class="student-notifications-panel">

    <div class="student-notifications-summary">

        <div>
            <strong><?= count($notifications) ?></strong>
            <span>Notification(s)</span>
        </div>

        <div>
            <strong><?= $unreadCount ?></strong>
            <span>Non lue(s)</span>
        </div>

    </div>


    <?php if ($error !== ''): ?>

        <div class="student-review-error">
            <?= e($error) ?>
        </div>

    <?php endif; ?>


    <?php if (!$notifications): ?>

        <div class="student-empty-state">

            <i class="fa-solid fa-bell-slash"></i>

            <h3>Aucune notification</h3>

            <p>
                Vous n'avez reçu aucune notification pour le moment.
            </p>

        </div>

    <?php else: ?>

        <div class="student-notification-list">

            <?php foreach ($notifications as $notification): ?>

                <article class="student-notification-item
                    <?= !(int) $notification['is_read'] ? 'unread' : '' ?>">

                    <div class="student-notification-icon">

                        <i class="fa-solid fa-bell"></i>

                    </div>

                    <div class="student-notification-content">

                        <div class="student-notification-heading">

                            <h3>
                                <?= e($notification['title']) ?>
                            </h3>

                            <?php if (!(int) $notification['is_read']): ?>

                                <span class="student-notification-new">
                                    Nouveau
                                </span>

                            <?php endif; ?>

                        </div>

                        <p>
                            <?= nl2br(e($notification['message'])) ?>
                        </p>

                        <small>
                            <?= e(date(
                                'd/m/Y à H:i',
                                strtotime($notification['created_at'])
                            )) ?>
                        </small>

                        <div class="student-notification-actions">

                            <?php if (!empty($notification['related_url'])): ?>

                                <a href="<?= e(url($notification['related_url'])) ?>">
                                    Consulter
                                </a>

                            <?php endif; ?>

                            <?php if (!(int) $notification['is_read']): ?>

                                <form method="POST">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= e(auth_csrf_token()) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="read_one"
                                    >

                                    <input
                                        type="hidden"
                                        name="notification_id"
                                        value="<?= (int) $notification['id'] ?>"
                                    >

                                    <button type="submit">
                                        Marquer comme lue
                                    </button>

                                </form>

                            <?php endif; ?>

                        </div>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</section>

<?php require __DIR__ . '/../_footer.php'; ?>
