
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('teacher');

$pdo = auth_db();
$teacherId = (int) current_user()['id'];

$pageTitle = 'Mes étudiants';
$activePage = 'students';

$search = trim($_GET['search'] ?? '');
$courseFilter = filter_input(INPUT_GET, 'course_id', FILTER_VALIDATE_INT);

/*
|--------------------------------------------------------------------------
| Cours du professeur
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT id, title
    FROM courses
    WHERE teacher_id = ?
    ORDER BY title
");

$stmt->execute([$teacherId]);
$courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Liste des étudiants
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        u.id,
        u.first_name,
        u.last_name,
        u.email,
        u.profile_photo,
        COUNT(DISTINCT e.course_id) AS courses_count,
        MAX(e.enrolled_at) AS last_enrollment
    FROM enrollments e
    INNER JOIN courses c ON c.id = e.course_id
    INNER JOIN users u ON u.id = e.student_id
    WHERE c.teacher_id = ?
      AND e.status IN ('active', 'completed')
";

$params = [$teacherId];

if ($search !== '') {
    $sql .= "
        AND (
            u.first_name LIKE ?
            OR u.last_name LIKE ?
            OR u.email LIKE ?
        )
    ";

    $term = '%' . $search . '%';
    array_push($params, $term, $term, $term);
}

if ($courseFilter) {
    $sql .= " AND e.course_id = ? ";
    $params[] = $courseFilter;
}

$sql .= "
    GROUP BY
        u.id,
        u.first_name,
        u.last_name,
        u.email,
        u.profile_photo
    ORDER BY u.last_name, u.first_name
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

require dirname(__DIR__) . '/_header.php';

?>

<div class="teacher-page-intro">
    <div>
        <h2>Mes étudiants</h2>
        <p>Consultez les étudiants inscrits à vos formations et suivez leur activité.</p>
    </div>
</div>

<section class="teacher-panel">

    <form method="GET" class="teacher-student-filters">

        <div class="teacher-form-group">
            <label for="search">Rechercher un étudiant</label>

            <input
                type="text"
                id="search"
                name="search"
                value="<?= e($search) ?>"
                placeholder="Nom, prénom ou e-mail"
            >
        </div>

        <div class="teacher-form-group">
            <label for="course_id">Filtrer par cours</label>

            <select id="course_id" name="course_id">
                <option value="">Tous mes cours</option>

                <?php foreach ($courses as $course): ?>
                    <option
                        value="<?= (int) $course['id'] ?>"
                        <?= $courseFilter == $course['id'] ? 'selected' : '' ?>
                    >
                        <?= e($course['title']) ?>
                    </option>
                <?php endforeach; ?>

            </select>
        </div>

        <button type="submit" class="teacher-btn teacher-btn-primary">
            <i class="fa-solid fa-magnifying-glass"></i>
            Rechercher
        </button>

        <?php if ($search !== '' || $courseFilter): ?>
            <a
                href="<?= e(url('teacher/students/index.php')) ?>"
                class="teacher-btn teacher-btn-secondary"
            >
                Réinitialiser
            </a>
        <?php endif; ?>

    </form>

    <div class="teacher-panel-header">
        <div>
            <h2>Liste des étudiants</h2>
            <p><?= count($students) ?> étudiant(s) trouvé(s)</p>
        </div>
    </div>

    <?php if (!$students): ?>

        <div class="teacher-empty">
            <i class="fa-solid fa-user-graduate"></i>
            <p>Aucun étudiant trouvé pour cette recherche.</p>
        </div>

    <?php else: ?>

        <div class="teacher-table-wrapper">

            <table class="teacher-table">

                <thead>
                    <tr>
                        <th>Étudiant</th>
                        <th>E-mail</th>
                        <th>Nombre de cours</th>
                        <th>Dernière inscription</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($students as $student): ?>

                        <tr>

                            <td>
                                <div class="teacher-student-table-profile">

                                    <div class="teacher-student-table-avatar">

                                        <?php if (!empty($student['profile_photo'])): ?>

                                            <img
                                                src="<?= e(url($student['profile_photo'])) ?>"
                                                alt="Photo de profil"
                                            >

                                        <?php else: ?>

                                            <?= e(strtoupper(substr($student['first_name'], 0, 1))) ?>

                                        <?php endif; ?>

                                    </div>

                                    <strong>
                                        <?= e($student['first_name'] . ' ' . $student['last_name']) ?>
                                    </strong>

                                </div>
                            </td>

                            <td><?= e($student['email']) ?></td>

                            <td>
                                <span class="teacher-student-course-count">
                                    <?= (int) $student['courses_count'] ?>
                                    cours
                                </span>
                            </td>

                            <td>
                                <?= $student['last_enrollment']
                                    ? e(date('d/m/Y', strtotime($student['last_enrollment'])))
                                    : '—' ?>
                            </td>

                            <td>
                                <a
                                    href="<?= e(url('teacher/students/details.php?id=' . (int) $student['id'])) ?>"
                                    class="teacher-btn teacher-btn-primary teacher-student-details-button"
                                >
                                    <i class="fa-solid fa-eye"></i>
                                    Voir la fiche
                                </a>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    <?php endif; ?>

</section>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
