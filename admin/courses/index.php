
<?php
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('admin');

$pdo = auth_db();

$pageTitle = 'Gestion des cours';
$activePage = 'courses';

$search = trim($_GET['search'] ?? '');
$status = $_GET['status'] ?? '';
$category = $_GET['category'] ?? '';

$sql = "
    SELECT
        c.id,
        c.title,
        c.level,
        c.language,
        c.price,
        c.is_free,
        c.status,
        c.created_at,
        u.first_name,
        u.last_name,
        cat.name AS category_name
    FROM courses c
    INNER JOIN users u ON u.id = c.teacher_id
    LEFT JOIN categories cat ON cat.id = c.category_id
    WHERE 1 = 1
";

$params = [];

if ($search !== '') {
    $sql .= " AND (c.title LIKE :search OR u.first_name LIKE :search2 OR u.last_name LIKE :search3)";
    $keyword = '%' . $search . '%';
    $params['search'] = $keyword;
    $params['search2'] = $keyword;
    $params['search3'] = $keyword;
}

$allowedStatuses = ['draft', 'pending', 'published', 'rejected', 'archived'];

if (in_array($status, $allowedStatuses, true)) {
    $sql .= " AND c.status = :status";
    $params['status'] = $status;
}

if (ctype_digit($category) && $category !== '') {
    $sql .= " AND c.category_id = :category";
    $params['category'] = (int) $category;
}

$sql .= " ORDER BY c.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$courses = $stmt->fetchAll();

$categories = $pdo->query("
    SELECT id, name
    FROM categories
    WHERE status = 'active'
    ORDER BY name
")->fetchAll();

$stats = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'published') AS published,
        SUM(status = 'pending') AS pending,
        SUM(status = 'rejected') AS rejected
    FROM courses
")->fetch();

require dirname(__DIR__) . '/_header.php';
?>

<section class="admin-page-intro">
    <div>
        <h2>Gestion des cours</h2>
        <p>Consultez, recherchez et gérez les cours proposés sur EDUVENTA.</p>
    </div>
</section>

<section class="admin-stats-grid course-stats">
    <article class="admin-stat-card">
        <span class="stat-label">Total des cours</span>
        <strong><?= (int) $stats['total'] ?></strong>
    </article>
    <article class="admin-stat-card">
        <span class="stat-label">Publiés</span>
        <strong><?= (int) $stats['published'] ?></strong>
    </article>
    <article class="admin-stat-card">
        <span class="stat-label">En attente</span>
        <strong><?= (int) $stats['pending'] ?></strong>
    </article>
    <article class="admin-stat-card">
        <span class="stat-label">Rejetés</span>
        <strong><?= (int) $stats['rejected'] ?></strong>
    </article>
</section>

<section class="admin-panel">
    <div class="panel-heading">
        <div>
            <h2>Tous les cours</h2>
            <p><?= count($courses) ?> résultat(s)</p>
        </div>
    </div>

    <form method="GET" class="admin-filter-form">
        <input
            type="search"
            name="search"
            placeholder="Rechercher un cours ou un enseignant..."
            value="<?= e($search) ?>"
        >

        <select name="status">
            <option value="">Tous les statuts</option>
            <option value="draft" <?= $status === 'draft' ? 'selected' : '' ?>>Brouillon</option>
            <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>En attente</option>
            <option value="published" <?= $status === 'published' ? 'selected' : '' ?>>Publié</option>
            <option value="rejected" <?= $status === 'rejected' ? 'selected' : '' ?>>Rejeté</option>
            <option value="archived" <?= $status === 'archived' ? 'selected' : '' ?>>Archivé</option>
        </select>

        <select name="category">
            <option value="">Toutes les catégories</option>
            <?php foreach ($categories as $cat): ?>
                <option value="<?= (int) $cat['id'] ?>"
                    <?= (string) $category === (string) $cat['id'] ? 'selected' : '' ?>>
                    <?= e($cat['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button class="admin-btn admin-btn-primary" type="submit">Filtrer</button>
        <a class="admin-btn admin-btn-light" href="<?= e(url('admin/courses/index.php')) ?>">
            Réinitialiser
        </a>
    </form>

    <div class="admin-table-wrapper">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Cours</th>
                    <th>Enseignant</th>
                    <th>Catégorie</th>
                    <th>Niveau</th>
                    <th>Prix</th>
                    <th>Statut</th>
                    <th>Créé le</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($courses): ?>
                <?php foreach ($courses as $course): ?>
                    <?php
                    $statusLabels = [
                        'draft' => 'Brouillon',
                        'pending' => 'En attente',
                        'published' => 'Publié',
                        'rejected' => 'Rejeté',
                        'archived' => 'Archivé'
                    ];

                    $levelLabels = [
                        'beginner' => 'Débutant',
                        'intermediate' => 'Intermédiaire',
                        'advanced' => 'Avancé',
                        'all_levels' => 'Tous niveaux'
                    ];
                    ?>
                    <tr>
                        <td>
                            <strong><?= e($course['title']) ?></strong>
                            <small>#<?= (int) $course['id'] ?></small>
                        </td>
                        <td><?= e($course['first_name'] . ' ' . $course['last_name']) ?></td>
                        <td><?= e($course['category_name'] ?? 'Sans catégorie') ?></td>
                        <td><?= e($levelLabels[$course['level']] ?? $course['level']) ?></td>
                        <td>
                            <?= (int) $course['is_free'] === 1
                                ? 'Gratuit'
                                : number_format((float) $course['price'], 2, ',', ' ') . ' DA' ?>
                        </td>
                        <td>
                            <span class="status-badge status-<?= e($course['status']) ?>">
                                <?= e($statusLabels[$course['status']] ?? $course['status']) ?>
                            </span>
                        </td>
                        <td><?= e(date('d/m/Y', strtotime($course['created_at']))) ?></td>
                        <td>
                            <div class="table-actions">
                                <a class="table-action"
                                   href="<?= e(url('admin/courses/details.php?id=' . $course['id'])) ?>">
                                    Détails
                                </a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="8" class="empty-state">
                        Aucun cours ne correspond à votre recherche.
                    </td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
