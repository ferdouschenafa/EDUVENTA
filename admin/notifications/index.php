<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('admin');

$pdo = auth_db();

$pageTitle = 'Gestion des notifications';
$activePage = 'notifications';

$error = '';

/* Actions sur les notifications */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals(auth_csrf_token(), $token)) {
        $error = 'Session expirée. Veuillez réessayer.';
    } else {
        $notificationId = (int) ($_POST['notification_id'] ?? 0);
        $action = $_POST['action'] ?? '';

        if ($notificationId > 0 && $action === 'read') {
            $stmt = $pdo->prepare("
                UPDATE notifications
                SET is_read = 1, read_at = NOW()
                WHERE id = ?
            ");

            $stmt->execute([$notificationId]);
        } elseif ($notificationId > 0 && $action === 'delete') {
            $stmt = $pdo->prepare("
                DELETE FROM notifications
                WHERE id = ?
            ");

            $stmt->execute([$notificationId]);
        } else {
            $error = 'Action invalide.';
        }

        if ($error === '') {
            header('Location: ' . url('admin/notifications/index.php?updated=1'));
            exit;
        }
    }
}

$search = trim($_GET['search'] ?? '');
$filter = $_GET['filter'] ?? '';

$sql = "
    SELECT
        n.id,
        n.title,
        n.message,
        n.type,
        n.related_url,
        n.is_read,
        n.created_at,
        u.first_name,
        u.last_name,
        u.email
    FROM notifications n
    INNER JOIN users u ON u.id = n.user_id
    WHERE 1 = 1
";

$params = [];

if ($search !== '') {
    $sql .= " AND (
        n.title LIKE ?
        OR n.message LIKE ?
        OR u.first_name LIKE ?
        OR u.last_name LIKE ?
        OR u.email LIKE ?
    )";

    $term = '%' . $search . '%';
    $params = [$term, $term, $term, $term, $term];
}

if ($filter === 'unread') {
    $sql .= " AND n.is_read = 0";
} elseif ($filter === 'read') {
    $sql .= " AND n.is_read = 1";
}

$sql .= " ORDER BY n.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stats = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(is_read = 0) AS unread,
        SUM(is_read = 1) AS read_count
    FROM notifications
")->fetch(PDO::FETCH_ASSOC);

require dirname(__DIR__) . '/_header.php';
?>

<div class="admin-page">

    <?php if ($error): ?>
        <div class="admin-alert admin-alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if (isset($_GET['updated'])): ?>
        <div class="admin-alert admin-alert-success">
            Notification mise à jour.
        </div>
    <?php endif; ?>

    <div class="admin-stats-grid">
        <div class="admin-stat-card">
            <span>Total</span>
            <strong><?= (int) $stats['total'] ?></strong>
        </div>

        <div class="admin-stat-card">
            <span>Non lues</span>
            <strong><?= (int) $stats['unread'] ?></strong>
        </div>

        <div class="admin-stat-card">
            <span>Lues</span>
            <strong><?= (int) $stats['read_count'] ?></strong>
        </div>
    </div>

    <div class="admin-panel">
        <div class="admin-panel-header">
            <div>
                <h2>Liste des notifications</h2>
                <p>Notifications envoyées aux utilisateurs de la plateforme.</p>
            </div>
        </div>

        <form method="GET" class="admin-filter-form">
            <input
                type="text"
                name="search"
                placeholder="Rechercher une notification..."
                value="<?= e($search) ?>"
            >

            <select name="filter">
                <option value="">Toutes</option>
                <option value="unread" <?= $filter === 'unread' ? 'selected' : '' ?>>Non lues</option>
                <option value="read" <?= $filter === 'read' ? 'selected' : '' ?>>Lues</option>
            </select>

            <button type="submit" class="admin-btn admin-btn-primary">
                Rechercher
            </button>
        </form>

        <div class="admin-table-wrapper">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Utilisateur</th>
                        <th>Titre</th>
                        <th>Message</th>
                        <th>Type</th>
                        <th>Date</th>
                        <th>État</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (!$notifications): ?>
                        <tr>
                            <td colspan="7">Aucune notification trouvée.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($notifications as $notification): ?>
                            <tr>
                                <td>
                                    <?= e($notification['first_name'] . ' ' . $notification['last_name']) ?>
                                    <small><?= e($notification['email']) ?></small>
                                </td>

                                <td><strong><?= e($notification['title']) ?></strong></td>

                                <td>
                                    <?= e(mb_strimwidth($notification['message'], 0, 75, '...')) ?>
                                </td>

                                <td><?= e($notification['type']) ?></td>

                                <td>
                                    <?= e(date('d/m/Y H:i', strtotime($notification['created_at']))) ?>
                                </td>

                                <td>
                                    <span class="admin-status <?= $notification['is_read'] ? 'admin-status-completed' : 'admin-status-pending' ?>">
                                        <?= $notification['is_read'] ? 'Lue' : 'Non lue' ?>
                                    </span>
                                </td>

                              
<td>
    <div class="admin-notification-actions">

        <?php if (!$notification['is_read']): ?>

            <form method="POST">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(auth_csrf_token()) ?>"
                >

                <input
                    type="hidden"
                    name="notification_id"
                    value="<?= (int) $notification['id'] ?>"
                >

                <input type="hidden" name="action" value="read">

                <button type="submit" class="admin-btn admin-btn-small">
                    Marquer lue
                </button>
            </form>

        <?php endif; ?>

        <form
            method="POST"
            onsubmit="return confirm('Supprimer cette notification ?');"
        >
            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(auth_csrf_token()) ?>"
            >

            <input
                type="hidden"
                name="notification_id"
                value="<?= (int) $notification['id'] ?>"
            >

            <input type="hidden" name="action" value="delete">

            <button type="submit" class="admin-btn admin-btn-danger admin-btn-small">
                Supprimer
            </button>
        </form>

    </div>
</td>

                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<?php require dirname(__DIR__) . '/_footer.php'; ?>