
<?php
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('admin');
$pdo = auth_db();

$pageTitle = 'Cours en attente';
$activePage = 'pending_courses';

$stmt = $pdo->query("
    SELECT c.id, c.title, c.short_description, c.level, c.price,
           c.is_free, c.created_at,
           u.first_name, u.last_name, u.email,
           cat.name AS category_name
    FROM courses c
    INNER JOIN users u ON u.id = c.teacher_id
    LEFT JOIN categories cat ON cat.id = c.category_id
    WHERE c.status = 'pending'
    ORDER BY c.created_at ASC
");

$courses = $stmt->fetchAll();

require dirname(__DIR__) . '/_header.php';
?>

<section class="admin-page-intro">
    <div>
        <h2>Validation des cours</h2>
        <p>Examinez les cours soumis par les enseignants avant leur publication.</p>
    </div>
    <span class="result-count"><?= count($courses) ?> en attente</span>
</section>

<section class="admin-panel">
    <div class="admin-table-wrapper">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Cours</th>
                    <th>Enseignant</th>
                    <th>Catégorie</th>
                    <th>Prix</th>
                    <th>Date de soumission</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($courses): ?>
                <?php foreach ($courses as $course): ?>
                    <tr>
                        <td>
                            <strong><?= e($course['title']) ?></strong>
                            <small><?= e($course['short_description'] ?? '') ?></small>
                        </td>
                        <td>
                            <?= e($course['first_name'] . ' ' . $course['last_name']) ?>
                            <small><?= e($course['email']) ?></small>
                        </td>
                        <td><?= e($course['category_name'] ?? 'Sans catégorie') ?></td>
                        <td>
                            <?= (int) $course['is_free'] === 1
                                ? 'Gratuit'
                                : number_format((float) $course['price'], 2, ',', ' ') . ' DA' ?>
                        </td>
                        <td><?= e(date('d/m/Y', strtotime($course['created_at']))) ?></td>
                        <td>
                            <a class="admin-btn admin-btn-primary"
                               href="<?= e(url('admin/courses/details.php?id=' . $course['id'])) ?>">
                                Examiner
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="6" class="empty-state">
                        <strong>Aucun cours à examiner</strong>
                        <p>Les nouveaux cours soumis apparaîtront ici.</p>
                    </td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
