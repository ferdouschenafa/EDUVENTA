
<?php

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/includes/auth.php';

auth_require_role('admin');

$pdo = auth_db();

$pageTitle = 'Tableau de bord';
$activePage = 'dashboard';

$stats = [
    'users' => 0,
    'students' => 0,
    'teachers' => 0,
    'pending_teachers' => 0,
    'courses' => 0,
    'pending_courses' => 0,
    'enrollments' => 0,
];

$stats['users'] = (int) $pdo->query(
    "SELECT COUNT(*) FROM users"
)->fetchColumn();

$stats['students'] = (int) $pdo->query(
    "SELECT COUNT(*) FROM users WHERE role = 'student'"
)->fetchColumn();

$stats['teachers'] = (int) $pdo->query(
    "SELECT COUNT(*) FROM users WHERE role = 'teacher' AND status = 'active'"
)->fetchColumn();

$stats['pending_teachers'] = (int) $pdo->query(
    "SELECT COUNT(*) FROM users WHERE role = 'teacher' AND status = 'pending'"
)->fetchColumn();

$stats['courses'] = (int) $pdo->query(
    "SELECT COUNT(*) FROM courses"
)->fetchColumn();

$stats['pending_courses'] = (int) $pdo->query(
    "SELECT COUNT(*) FROM courses WHERE status = 'pending'"
)->fetchColumn();

$stats['enrollments'] = (int) $pdo->query(
    "SELECT COUNT(*) FROM enrollments"
)->fetchColumn();

$recentUsers = $pdo->query(
    "SELECT id, first_name, last_name, email, role, status, created_at
     FROM users
     ORDER BY created_at DESC
     LIMIT 6"
)->fetchAll();

$pendingCourses = $pdo->query(
    "SELECT c.id, c.title, c.created_at,
            u.first_name, u.last_name
     FROM courses c
     INNER JOIN users u ON u.id = c.teacher_id
     WHERE c.status = 'pending'
     ORDER BY c.created_at DESC
     LIMIT 5"
)->fetchAll();

require __DIR__ . '/_header.php';

?>

<section class="welcome-panel">
    <div>
        <span class="welcome-label">Bienvenue dans votre espace</span>
        <h2>Bonjour, <?= e($admin['first_name'] ?? 'Administrateur') ?> !</h2>
        <p>
            Voici un aperçu de l'activité de votre plateforme EDUVENTA.
        </p>
    </div>

    <div class="welcome-decoration">E</div>
</section>


<section class="admin-stats-grid">

    <article class="admin-stat-card">
        <div class="stat-icon">U</div>
        <p>Utilisateurs</p>
        <strong><?= number_format($stats['users'], 0, ',', ' ') ?></strong>
        <span>Comptes enregistrés</span>
    </article>

    <article class="admin-stat-card">
        <div class="stat-icon">É</div>
        <p>Étudiants</p>
        <strong><?= number_format($stats['students'], 0, ',', ' ') ?></strong>
        <span>Comptes étudiants</span>
    </article>

    <article class="admin-stat-card">
        <div class="stat-icon">E</div>
        <p>Enseignants actifs</p>
        <strong><?= number_format($stats['teachers'], 0, ',', ' ') ?></strong>
        <span>Enseignants approuvés</span>
    </article>

    <article class="admin-stat-card">
        <div class="stat-icon">C</div>
        <p>Cours</p>
        <strong><?= number_format($stats['courses'], 0, ',', ' ') ?></strong>
        <span>Cours enregistrés</span>
    </article>

    <article class="admin-stat-card">
        <div class="stat-icon">I</div>
        <p>Inscriptions</p>
        <strong><?= number_format($stats['enrollments'], 0, ',', ' ') ?></strong>
        <span>Inscriptions aux cours</span>
    </article>

    <article class="admin-stat-card stat-warning">
        <div class="stat-icon">!</div>
        <p>Demandes enseignants</p>
        <strong><?= number_format($stats['pending_teachers'], 0, ',', ' ') ?></strong>
        <span>En attente de validation</span>
    </article>

</section>


<section class="admin-dashboard-grid">

    <div class="admin-panel">

        <div class="panel-heading">
            <div>
                <h2>Derniers utilisateurs</h2>
                <p>Les comptes récemment créés sur EDUVENTA.</p>
            </div>

            <a href="<?= e(url('admin/users/index.php')) ?>">
                Voir tout
            </a>
        </div>

        <div class="admin-table-wrapper">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Utilisateur</th>
                        <th>Rôle</th>
                        <th>Statut</th>
                        <th>Date</th>
                    </tr>
                </thead>

                <tbody>
                <?php if ($recentUsers): ?>

                    <?php foreach ($recentUsers as $person): ?>

                        <tr>
                            <td>
                                <strong>
                                    <?= e($person['first_name'] . ' ' . $person['last_name']) ?>
                                </strong>
                                <small><?= e($person['email']) ?></small>
                            </td>

                            <td><?= e(ucfirst($person['role'])) ?></td>

                            <td>
                                <span class="status-badge status-<?= e($person['status']) ?>">
                                    <?= e(ucfirst($person['status'])) ?>
                                </span>
                            </td>

                            <td>
                                <?= e(date('d/m/Y', strtotime($person['created_at']))) ?>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="4" class="empty-state">
                            Aucun utilisateur enregistré.
                        </td>
                    </tr>

                <?php endif; ?>
                </tbody>
            </table>
        </div>

    </div>


    <div class="admin-panel">

        <div class="panel-heading">
            <div>
                <h2>À traiter</h2>
                <p>Les éléments qui nécessitent votre attention.</p>
            </div>
        </div>

        <a class="action-notice"
           href="<?= e(url('admin/users/teacher_requests.php')) ?>">
            <span class="notice-icon">E</span>
            <span>
                <strong>Demandes enseignants</strong>
                <small><?= $stats['pending_teachers'] ?> demande(s) en attente</small>
            </span>
            <b>→</b>
        </a>

        <a class="action-notice"
           href="<?= e(url('admin/courses/pending.php')) ?>">
            <span class="notice-icon">C</span>
            <span>
                <strong>Cours à examiner</strong>
                <small><?= $stats['pending_courses'] ?> cours en attente</small>
            </span>
            <b>→</b>
        </a>

    </div>

</section>


<section class="admin-panel section-spacing">

    <div class="panel-heading">
        <div>
            <h2>Cours en attente de validation</h2>
            <p>Les dernières propositions envoyées par les enseignants.</p>
        </div>

        <a href="<?= e(url('admin/courses/pending.php')) ?>">
            Examiner les cours
        </a>
    </div>

    <?php if ($pendingCourses): ?>

        <div class="pending-course-list">

            <?php foreach ($pendingCourses as $course): ?>

                <div class="pending-course-item">
                    <div>
                        <strong><?= e($course['title']) ?></strong>
                        <small>
                            Par <?= e($course['first_name'] . ' ' . $course['last_name']) ?>
                        </small>
                    </div>

                    <span class="status-badge status-pending">
                        En attente
                    </span>
                </div>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <p class="empty-state">
            Aucun cours en attente de validation.
        </p>

    <?php endif; ?>

</section>

<?php require __DIR__ . '/_footer.php'; ?>
