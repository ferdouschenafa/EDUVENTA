
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('admin');

$pdo = auth_db();

$pageTitle = 'Journal d’activité';
$activePage = 'logs';

/* =========================================
   FILTRES
========================================= */

$search = trim($_GET['search'] ?? '');
$actionFilter = trim($_GET['action'] ?? '');
$entityFilter = trim($_GET['entity'] ?? '');
$dateFrom = trim($_GET['date_from'] ?? '');
$dateTo = trim($_GET['date_to'] ?? '');

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 30;

/* Vérifier le format des dates */

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $dateFrom = '';
}

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $dateTo = '';
}

/* =========================================
   CONSTRUCTION DE LA REQUÊTE
========================================= */

$where = [];
$params = [];

if ($search !== '') {
    $where[] = "(
        l.action LIKE ?
        OR l.entity_type LIKE ?
        OR l.details LIKE ?
        OR u.first_name LIKE ?
        OR u.last_name LIKE ?
        OR u.email LIKE ?
        OR l.ip_address LIKE ?
    )";

    $term = '%' . $search . '%';

    for ($i = 0; $i < 7; $i++) {
        $params[] = $term;
    }
}

if ($actionFilter !== '') {
    $where[] = "l.action = ?";
    $params[] = $actionFilter;
}

if ($entityFilter !== '') {
    $where[] = "l.entity_type = ?";
    $params[] = $entityFilter;
}

if ($dateFrom !== '') {
    $where[] = "DATE(l.created_at) >= ?";
    $params[] = $dateFrom;
}

if ($dateTo !== '') {
    $where[] = "DATE(l.created_at) <= ?";
    $params[] = $dateTo;
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

/* =========================================
   STATISTIQUES
========================================= */

$totalLogs = (int) $pdo->query("
    SELECT COUNT(*) FROM audit_logs
")->fetchColumn();

$todayLogs = (int) $pdo->query("
    SELECT COUNT(*)
    FROM audit_logs
    WHERE DATE(created_at) = CURDATE()
")->fetchColumn();

$weekLogs = (int) $pdo->query("
    SELECT COUNT(*)
    FROM audit_logs
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
")->fetchColumn();

$activeUsers = (int) $pdo->query("
    SELECT COUNT(DISTINCT user_id)
    FROM audit_logs
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
      AND user_id IS NOT NULL
")->fetchColumn();

/* =========================================
   LISTE DES ACTIONS ET ÉLÉMENTS
========================================= */

$availableActions = $pdo->query("
    SELECT DISTINCT action
    FROM audit_logs
    WHERE action IS NOT NULL AND action <> ''
    ORDER BY action ASC
")->fetchAll(PDO::FETCH_COLUMN);

$availableEntities = $pdo->query("
    SELECT DISTINCT entity_type
    FROM audit_logs
    WHERE entity_type IS NOT NULL AND entity_type <> ''
    ORDER BY entity_type ASC
")->fetchAll(PDO::FETCH_COLUMN);

/* =========================================
   NOMBRE DE RÉSULTATS FILTRÉS
========================================= */

$countSql = "
    SELECT COUNT(*)
    FROM audit_logs l
    LEFT JOIN users u ON u.id = l.user_id
    $whereSql
";

$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);

$filteredTotal = (int) $countStmt->fetchColumn();

$totalPages = max(1, (int) ceil($filteredTotal / $perPage));

if ($page > $totalPages) {
    $page = $totalPages;
}

$offset = ($page - 1) * $perPage;

/* =========================================
   RÉCUPÉRER LES JOURNAUX
========================================= */

$sql = "
    SELECT
        l.id,
        l.action,
        l.entity_type,
        l.entity_id,
        l.details,
        l.ip_address,
        l.created_at,
        u.first_name,
        u.last_name,
        u.email,
        u.role
    FROM audit_logs l
    LEFT JOIN users u ON u.id = l.user_id
    $whereSql
    ORDER BY l.created_at DESC, l.id DESC
    LIMIT $perPage OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   URL DE PAGINATION
========================================= */

function logPageUrl($pageNumber)
{
    $filters = $_GET;
    $filters['page'] = $pageNumber;

    return '?' . http_build_query($filters);
}

/* =========================================
   LIBELLÉS DES ACTIONS
========================================= */

function logActionLabel($action)
{
    $labels = [
        'login' => 'Connexion',
        'logout' => 'Déconnexion',
        'create' => 'Création',
        'update' => 'Modification',
        'delete' => 'Suppression',
        'approve' => 'Approbation',
        'reject' => 'Refus',
        'publish' => 'Publication',
        'archive' => 'Archivage'
    ];

    return $labels[strtolower($action)] ?? $action;
}

function logActionClass($action)
{
    $action = strtolower($action);

    if (str_contains($action, 'delete') || str_contains($action, 'reject')) {
        return 'danger';
    }

    if (str_contains($action, 'create') || str_contains($action, 'approve') || str_contains($action, 'publish')) {
        return 'success';
    }

    if (str_contains($action, 'update')) {
        return 'warning';
    }

    if (str_contains($action, 'login')) {
        return 'info';
    }

    return 'default';
}

require dirname(__DIR__) . '/_header.php';
?>

<div class="admin-page admin-logs-page">

    <!-- INTRODUCTION -->

    <div class="logs-intro">
        <div>
            <h2>Historique des activités</h2>
            <p>
                Suivez les actions effectuées par les utilisateurs
                sur la plateforme EDUVENTA.
            </p>
        </div>

        <div class="logs-intro-icon">
            <span>H</span>
        </div>
    </div>

    <!-- STATISTIQUES -->

    <div class="logs-stats-grid">

        <div class="logs-stat-card">
            <span class="logs-stat-icon purple">T</span>
            <div>
                <p>Total des actions</p>
                <strong><?= $totalLogs ?></strong>
                <small>Depuis la création de la plateforme</small>
            </div>
        </div>

        <div class="logs-stat-card">
            <span class="logs-stat-icon blue">J</span>
            <div>
                <p>Actions aujourd'hui</p>
                <strong><?= $todayLogs ?></strong>
                <small>Depuis minuit</small>
            </div>
        </div>

        <div class="logs-stat-card">
            <span class="logs-stat-icon green">7</span>
            <div>
                <p>Activité récente</p>
                <strong><?= $weekLogs ?></strong>
                <small>Sur les 7 derniers jours</small>
            </div>
        </div>

        <div class="logs-stat-card">
            <span class="logs-stat-icon orange">U</span>
            <div>
                <p>Utilisateurs actifs</p>
                <strong><?= $activeUsers ?></strong>
                <small>Ayant effectué une action en 7 jours</small>
            </div>
        </div>

    </div>

    <!-- HISTORIQUE -->

    <div class="admin-panel logs-panel">

        <div class="admin-panel-header logs-panel-header">
            <div>
                <h2>Journal des actions</h2>
                <p>
                    <?= $filteredTotal ?> résultat(s) correspondant aux filtres.
                </p>
            </div>
        </div>

        <!-- FILTRES -->

        <form method="GET" class="logs-filter-form">

            <div class="logs-search-field">
                <label for="logs-search">Recherche</label>
                <input
                    type="search"
                    id="logs-search"
                    name="search"
                    placeholder="Utilisateur, action, IP, détails..."
                    value="<?= e($search) ?>"
                >
            </div>

            <div>
                <label for="logs-action">Action</label>
                <select id="logs-action" name="action">
                    <option value="">Toutes les actions</option>

                    <?php foreach ($availableActions as $action): ?>
                        <option
                            value="<?= e($action) ?>"
                            <?= $actionFilter === $action ? 'selected' : '' ?>
                        >
                            <?= e(logActionLabel($action)) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div>
                <label for="logs-entity">Élément concerné</label>
                <select id="logs-entity" name="entity">
                    <option value="">Tous les éléments</option>

                    <?php foreach ($availableEntities as $entity): ?>
                        <option
                            value="<?= e($entity) ?>"
                            <?= $entityFilter === $entity ? 'selected' : '' ?>
                        >
                            <?= e($entity) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div>
                <label for="logs-date-from">Du</label>
                <input
                    type="date"
                    id="logs-date-from"
                    name="date_from"
                    value="<?= e($dateFrom) ?>"
                >
            </div>

            <div>
                <label for="logs-date-to">Au</label>
                <input
                    type="date"
                    id="logs-date-to"
                    name="date_to"
                    value="<?= e($dateTo) ?>"
                >
            </div>

            <div class="logs-filter-actions">
                <button type="submit" class="admin-btn admin-btn-primary">
                    Rechercher
                </button>

                <a
                    href="<?= e(url('admin/logs/index.php')) ?>"
                    class="admin-btn"
                >
                    Réinitialiser
                </a>
            </div>

        </form>

        <!-- TABLEAU -->

        <div class="admin-table-wrapper logs-table-wrapper">

            <table class="admin-table logs-table">

                <thead>
                    <tr>
                        <th>Utilisateur</th>
                        <th>Action</th>
                        <th>Élément concerné</th>
                        <th>Détails</th>
                        <th>Adresse IP</th>
                        <th>Date et heure</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (!$logs): ?>

                        <tr>
                            <td colspan="6" class="logs-empty">
                                <div class="logs-empty-content">
                                    <strong>Aucune activité trouvée</strong>
                                    <span>
                                        Modifiez les filtres ou réinitialisez la recherche.
                                    </span>
                                </div>
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($logs as $log): ?>

                            <tr>

                                <td>
                                    <div class="logs-user-cell">

                                        <span class="logs-user-avatar">
                                            <?= e(strtoupper(substr($log['first_name'] ?? '?', 0, 1))) ?>
                                        </span>

                                        <div>
                                            <strong>
                                                <?php if ($log['first_name']): ?>
                                                    <?= e($log['first_name'] . ' ' . $log['last_name']) ?>
                                                <?php else: ?>
                                                    Utilisateur inconnu
                                                <?php endif; ?>
                                            </strong>

                                            <small>
                                                <?= e($log['email'] ?? 'Compte supprimé') ?>
                                            </small>
                                        </div>

                                    </div>
                                </td>

                                <td>
                                    <span class="logs-action-badge <?= e(logActionClass($log['action'])) ?>">
                                        <?= e(logActionLabel($log['action'])) ?>
                                    </span>
                                    <small class="logs-raw-action">
                                        <?= e($log['action']) ?>
                                    </small>
                                </td>

                                <td>
                                    <strong>
                                        <?= e($log['entity_type'] ?: '—') ?>
                                    </strong>

                                    <?php if ($log['entity_id'] !== null): ?>
                                        <small>ID : <?= (int) $log['entity_id'] ?></small>
                                    <?php endif; ?>
                                </td>

                                <td class="logs-details-cell">
                                    <?php if ($log['details']): ?>
                                        <?= e(mb_strimwidth($log['details'], 0, 110, '...')) ?>
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <span class="logs-ip">
                                        <?= e($log['ip_address'] ?: '—') ?>
                                    </span>
                                </td>

                                <td>
                                    <strong class="logs-date">
                                        <?= e(date('d/m/Y', strtotime($log['created_at']))) ?>
                                    </strong>
                                    <small>
                                        <?= e(date('H:i:s', strtotime($log['created_at']))) ?>
                                    </small>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

        <!-- PAGINATION -->

        <?php if ($totalPages > 1): ?>

            <div class="logs-pagination">

                <span>
                    Page <?= $page ?> sur <?= $totalPages ?>
                </span>

                <div class="logs-pagination-buttons">

                    <?php if ($page > 1): ?>
                        <a href="<?= e(logPageUrl($page - 1)) ?>">
                            Précédent
                        </a>
                    <?php else: ?>
                        <span class="disabled">Précédent</span>
                    <?php endif; ?>

                    <?php if ($page < $totalPages): ?>
                        <a href="<?= e(logPageUrl($page + 1)) ?>">
                            Suivant
                        </a>
                    <?php else: ?>
                        <span class="disabled">Suivant</span>
                    <?php endif; ?>

                </div>

            </div>

        <?php endif; ?>

    </div>

</div>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
