
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('teacher');

$pdo = auth_db();
$teacherId = (int) current_user()['id'];

$pageTitle = 'Mes notifications';
$activePage = 'notifications';

/*
|--------------------------------------------------------------------------
| Traitement des actions
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!auth_csrf_valid()) {

        auth_flash('error', 'Session expirée. Veuillez réessayer.');
        auth_redirect('teacher/notifications/index.php');

    }

    $action = $_POST['action'] ?? '';

    // Marquer une notification comme lue
    if ($action === 'read') {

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
                WHERE id = :id
                  AND user_id = :user_id
                  AND is_read = 0
            ");

            $stmt->execute([
                ':id' => $notificationId,
                ':user_id' => $teacherId
            ]);

            auth_flash('success', 'Notification marquée comme lue.');

        }

    }

    // Marquer toutes les notifications comme lues
    elseif ($action === 'read_all') {

        $stmt = $pdo->prepare("
            UPDATE notifications
            SET is_read = 1,
                read_at = NOW()
            WHERE user_id = :user_id
              AND is_read = 0
        ");

        $stmt->execute([
            ':user_id' => $teacherId
        ]);

        auth_flash('success', 'Toutes les notifications ont été marquées comme lues.');

    }

    // Ouvrir une notification et son contenu associé
    elseif ($action === 'open') {

        $notificationId = filter_input(
            INPUT_POST,
            'notification_id',
            FILTER_VALIDATE_INT
        );

        if ($notificationId) {

            $stmt = $pdo->prepare("
                SELECT related_url
                FROM notifications
                WHERE id = :id
                  AND user_id = :user_id
                LIMIT 1
            ");

            $stmt->execute([
                ':id' => $notificationId,
                ':user_id' => $teacherId
            ]);

            $notification = $stmt->fetch();

            if ($notification) {

                $update = $pdo->prepare("
                    UPDATE notifications
                    SET is_read = 1,
                        read_at = NOW()
                    WHERE id = :id
                      AND user_id = :user_id
                      AND is_read = 0
                ");

                $update->execute([
                    ':id' => $notificationId,
                    ':user_id' => $teacherId
                ]);

                $relatedUrl = $notification['related_url'] ?? '';

                // Autoriser uniquement les liens internes de l'espace professeur
                if (
                    strpos($relatedUrl, 'teacher/') === 0
                    && strpos($relatedUrl, '..') === false
                    && strpos($relatedUrl, '://') === false
                ) {
                    header('Location: ' . url($relatedUrl));
                    exit;
                }

            }

        }

        auth_redirect('teacher/notifications/index.php');
    }

    auth_redirect('teacher/notifications/index.php');
}

/*
|--------------------------------------------------------------------------
| Récupérer les notifications du professeur
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT id, title, message, type, related_url,
           is_read, read_at, created_at
    FROM notifications
    WHERE user_id = :user_id
    ORDER BY created_at DESC, id DESC
");

$stmt->execute([':user_id' => $teacherId]);

$notifications = $stmt->fetchAll();

$totalNotifications = count($notifications);
$unreadCount = 0;

foreach ($notifications as $notification) {
    if ((int) $notification['is_read'] === 0) {
        $unreadCount++;
    }
}

require dirname(__DIR__) . '/_header.php';

?>

<div class="teacher-notifications-page">

    <!-- Introduction -->
    <section class="teacher-page-intro">

        <div>
            <span class="teacher-notifications-eyebrow">
                COMMUNICATION
            </span>

            <h2>Mes notifications</h2>

            <p>
                Retrouvez ici toutes les informations concernant votre espace enseignant.
            </p>
        </div>

        <?php if ($unreadCount > 0): ?>

            <form method="POST">

                <input
                    type="hidden"
                    name="_csrf"
                    value="<?= e(auth_csrf_token()) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="read_all"
                >

                <button type="submit" class="teacher-notifications-read-all">
                    ✓ Tout marquer comme lu
                </button>

            </form>

        <?php endif; ?>

    </section>

    <!-- Statistiques -->
    <section class="teacher-notifications-stats">

        <div class="teacher-notification-stat">
            <div class="teacher-notification-stat-icon">♧</div>

            <div>
                <span>Total des notifications</span>
                <strong><?= $totalNotifications ?></strong>
            </div>
        </div>

        <div class="teacher-notification-stat">
            <div class="teacher-notification-stat-icon unread">●</div>

            <div>
                <span>Non lues</span>
                <strong><?= $unreadCount ?></strong>
            </div>
        </div>

        <div class="teacher-notification-stat">
            <div class="teacher-notification-stat-icon read">✓</div>

            <div>
                <span>Déjà lues</span>
                <strong><?= $totalNotifications - $unreadCount ?></strong>
            </div>
        </div>

    </section>

    <!-- Liste des notifications -->
    <section class="teacher-notifications-panel">

        <div class="teacher-notifications-panel-header">

            <div>
                <h3>Boîte de réception</h3>
                <p>Les notifications les plus récentes apparaissent en premier.</p>
            </div>

            <span class="teacher-notifications-count">
                <?= $totalNotifications ?>
                notification<?= $totalNotifications > 1 ? 's' : '' ?>
            </span>

        </div>

        <?php if (empty($notifications)): ?>

            <div class="teacher-notifications-empty">

                <div class="teacher-notifications-empty-icon">♧</div>

                <h3>Aucune notification pour le moment</h3>

                <p>
                    Lorsqu'une information importante sera disponible,
                    elle apparaîtra ici.
                </p>

            </div>

        <?php else: ?>

            <div class="teacher-notifications-list">

                <?php foreach ($notifications as $notification): ?>

                    <?php
                    $isUnread = (int) $notification['is_read'] === 0;

                    $notificationIcon = '●';

                    if ($notification['type'] === 'course_approved') {
                        $notificationIcon = '✓';
                    } elseif ($notification['type'] === 'course_rejected') {
                        $notificationIcon = '!';
                    }

                    $notificationDate = date(
                        'd/m/Y à H:i',
                        strtotime($notification['created_at'])
                    );
                    ?>

                    <article class="teacher-notification-item <?= $isUnread ? 'is-unread' : '' ?>">

                        <div class="teacher-notification-icon <?= e($notification['type']) ?>">
                            <?= e($notificationIcon) ?>
                        </div>

                        <div class="teacher-notification-content">

                            <div class="teacher-notification-heading">

                                <h4><?= e($notification['title']) ?></h4>

                                <?php if ($isUnread): ?>
                                    <span class="teacher-notification-new">
                                        Nouveau
                                    </span>
                                <?php endif; ?>

                            </div>

                            <p>
                                <?= nl2br(e($notification['message'])) ?>
                            </p>

                            <span class="teacher-notification-date">
                                ◷ <?= e($notificationDate) ?>
                            </span>

                            <div class="teacher-notification-actions">

                                <?php if (!empty($notification['related_url'])): ?>

                                    <form method="POST">

                                        <input
                                            type="hidden"
                                            name="_csrf"
                                            value="<?= e(auth_csrf_token()) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="open"
                                        >

                                        <input
                                            type="hidden"
                                            name="notification_id"
                                            value="<?= (int) $notification['id'] ?>"
                                        >

                                        <button type="submit" class="teacher-notification-open">
                                            Voir le contenu →
                                        </button>

                                    </form>

                                <?php endif; ?>

                                <?php if ($isUnread): ?>

                                    <form method="POST">

                                        <input
                                            type="hidden"
                                            name="_csrf"
                                            value="<?= e(auth_csrf_token()) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="read"
                                        >

                                        <input
                                            type="hidden"
                                            name="notification_id"
                                            value="<?= (int) $notification['id'] ?>"
                                        >

                                        <button type="submit" class="teacher-notification-mark">
                                            Marquer comme lu
                                        </button>

                                    </form>

                                <?php else: ?>

                                    <span class="teacher-notification-read-label">
                                        ✓ Lu
                                    </span>

                                <?php endif; ?>

                            </div>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

</div>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
