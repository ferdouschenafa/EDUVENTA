
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('admin');

$pdo = auth_db();

$pageTitle = 'Gestion des inscriptions';
$activePage = 'enrollments';

$error = '';

/*
|--------------------------------------------------------------------------
| Modifier le statut d'une inscription
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals(auth_csrf_token(), $token)) {

        $error = 'Session expirée. Veuillez réessayer.';

    } else {

        $id = (int) ($_POST['enrollment_id'] ?? 0);
        $status = $_POST['status'] ?? '';

        $allowedStatuses = ['active', 'completed', 'cancelled'];

        if ($id <= 0 || !in_array($status, $allowedStatuses, true)) {

            $error = 'Données invalides.';

        } else {

            try {

                $stmt = $pdo->prepare("
                    UPDATE enrollments
                    SET
                        status = :status,
                        completed_at = CASE
                            WHEN :completed_status = 'completed'
                            THEN COALESCE(completed_at, NOW())
                            ELSE NULL
                        END
                    WHERE id = :id
                ");

                $stmt->execute([
                    ':status' => $status,
                    ':completed_status' => $status,
                    ':id' => $id
                ]);

                header(
                    'Location: ' . url('admin/enrollments/index.php?updated=1')
                );
                exit;

            } catch (Throwable $e) {

                error_log('Erreur inscription admin : ' . $e->getMessage());

                $error = 'Impossible de modifier cette inscription.';
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| Recherche et filtres
|--------------------------------------------------------------------------
*/

$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';

$sql = "
    SELECT
        e.id,
        e.status,
        e.enrolled_at,
        e.completed_at,

        u.first_name,
        u.last_name,
        u.email,

        c.title AS course_title

    FROM enrollments e

    INNER JOIN users u ON u.id = e.student_id
    INNER JOIN courses c ON c.id = e.course_id

    WHERE 1 = 1
";

$params = [];

if ($search !== '') {

    $sql .= "
        AND (
            u.first_name LIKE ?
            OR u.last_name LIKE ?
            OR u.email LIKE ?
            OR c.title LIKE ?
        )
    ";

    $term = '%' . $search . '%';

    $params = [$term, $term, $term, $term];
}

if (in_array($statusFilter, ['active', 'completed', 'cancelled'], true)) {

    $sql .= " AND e.status = ?";
    $params[] = $statusFilter;
}

$sql .= " ORDER BY e.enrolled_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$enrollments = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Statistiques
|--------------------------------------------------------------------------
*/

$stats = $pdo->query("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'active'), 0) AS active,
        COALESCE(SUM(status = 'completed'), 0) AS completed,
        COALESCE(SUM(status = 'cancelled'), 0) AS cancelled
    FROM enrollments
")->fetch(PDO::FETCH_ASSOC);

$statusLabels = [
    'active' => 'Active',
    'completed' => 'Terminée',
    'cancelled' => 'Annulée'
];

require dirname(__DIR__) . '/_header.php';
?>

<div class="admin-page">

    <section class="admin-page-intro">
        <div>
            <h2>Gestion des inscriptions</h2>
            <p>
                Consultez les étudiants inscrits aux cours et suivez
                leur progression.
            </p>
        </div>
    </section>

    <?php if ($error): ?>
        <div class="admin-alert admin-alert-error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['updated'])): ?>
        <div class="admin-alert admin-alert-success">
            Le statut de l'inscription a été mis à jour.
        </div>
    <?php endif; ?>

    <!-- Statistiques -->

    <div class="admin-stats-grid enrollment-stats-grid">

        <div class="admin-stat-card">
            <div class="stat-icon">▤</div>
            <p>Total des inscriptions</p>
            <strong><?= (int) $stats['total'] ?></strong>
        </div>

        <div class="admin-stat-card">
            <div class="stat-icon">✓</div>
            <p>Inscriptions actives</p>
            <strong><?= (int) $stats['active'] ?></strong>
        </div>

        <div class="admin-stat-card">
            <div class="stat-icon">★</div>
            <p>Inscriptions terminées</p>
            <strong><?= (int) $stats['completed'] ?></strong>
        </div>

        <div class="admin-stat-card">
            <div class="stat-icon">×</div>
            <p>Inscriptions annulées</p>
            <strong><?= (int) $stats['cancelled'] ?></strong>
        </div>

    </div>

    <!-- Liste des inscriptions -->

    <section class="admin-panel enrollment-list-panel">

        <div class="admin-panel-header">
            <div>
                <h2>Liste des inscriptions</h2>
                <p>
                    <?= count($enrollments) ?>
                    résultat(s) trouvé(s).
                </p>
            </div>
        </div>

        <!-- Recherche -->

        <form method="GET" class="admin-filter-form enrollment-filter-form">

            <input
                type="text"
                name="search"
                placeholder="Étudiant, adresse e-mail ou cours..."
                value="<?= e($search) ?>"
            >

            <select name="status">
                <option value="">Tous les statuts</option>

                <?php foreach ($statusLabels as $value => $label): ?>
                    <option
                        value="<?= e($value) ?>"
                        <?= $statusFilter === $value ? 'selected' : '' ?>
                    >
                        <?= e($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="admin-btn admin-btn-primary">
                Rechercher
            </button>

            <a
                href="<?= e(url('admin/enrollments/index.php')) ?>"
                class="admin-btn"
            >
                Réinitialiser
            </a>

        </form>

        <!-- Tableau -->

        <div class="admin-table-wrapper">

            <table class="admin-table enrollment-table">

                <thead>
                    <tr>
                        <th>Étudiant</th>
                        <th>Cours</th>
                        <th>Date d'inscription</th>
                        <th>Statut</th>
                        <th>Modifier le statut</th>
                        <th>Détails</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (!$enrollments): ?>

                        <tr>
                            <td colspan="6" class="enrollment-empty-cell">
                                Aucune inscription trouvée.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($enrollments as $enrollment): ?>

                            <tr>

                                <td>
                                    <strong>
                                        <?= e(
                                            $enrollment['first_name'] . ' '
                                            . $enrollment['last_name']
                                        ) ?>
                                    </strong>

                                    <small>
                                        <?= e($enrollment['email']) ?>
                                    </small>
                                </td>

                                <td>
                                    <?= e($enrollment['course_title']) ?>
                                </td>

                                <td>
                                    <?= e(
                                        date(
                                            'd/m/Y',
                                            strtotime($enrollment['enrolled_at'])
                                        )
                                    ) ?>
                                </td>

                                <td>
                                    <span class="enrollment-status status-<?= e($enrollment['status']) ?>">
                                        <?= e(
                                            $statusLabels[$enrollment['status']]
                                            ?? $enrollment['status']
                                        ) ?>
                                    </span>
                                </td>

                                <td>
                                    <form method="POST" class="admin-inline-form">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e(auth_csrf_token()) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="enrollment_id"
                                            value="<?= (int) $enrollment['id'] ?>"
                                        >

                                        <select name="status">
                                            <?php foreach ($statusLabels as $value => $label): ?>
                                                <option
                                                    value="<?= e($value) ?>"
                                                    <?= $enrollment['status'] === $value ? 'selected' : '' ?>
                                                >
                                                    <?= e($label) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>

                                        <button
                                            type="submit"
                                            class="admin-btn admin-btn-small"
                                        >
                                            Enregistrer
                                        </button>

                                    </form>
                                </td>

                                <td>
                                    <a
                                        class="enrollment-details-link"
                                        href="<?= e(url(
                                            'admin/enrollments/details.php?id='
                                            . (int) $enrollment['id']
                                        )) ?>"
                                    >
                                        Voir détails
                                    </a>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</div>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
