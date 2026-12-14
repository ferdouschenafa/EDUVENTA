
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('student');

$pdo = auth_db();
$studentId = (int) current_user()['id'];

$pageTitle = 'Mes formations';
$activePage = 'courses';

$error = '';

/*
|--------------------------------------------------------------------------
| Inscription à une formation gratuite
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals(auth_csrf_token(), $_POST['csrf_token'] ?? '')) {

        $error = 'Session expirée. Veuillez réessayer.';

    } else {

        $courseId = filter_input(
            INPUT_POST,
            'course_id',
            FILTER_VALIDATE_INT
        );

        if (!$courseId) {

            $error = 'Formation invalide.';

        } else {

            $stmt = $pdo->prepare("
                SELECT id, title, is_free, status
                FROM courses
                WHERE id = ?
                  AND status = 'published'
                LIMIT 1
            ");

            $stmt->execute([$courseId]);
            $course = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$course) {

                $error = 'Cette formation n’est pas disponible.';

            } elseif (!(int) $course['is_free']) {

                $error = 'Cette formation est payante. Le paiement en ligne n’est pas encore disponible.';

            } else {

                $check = $pdo->prepare("
                    SELECT id, status
                    FROM enrollments
                    WHERE student_id = ?
                      AND course_id = ?
                    LIMIT 1
                ");

                $check->execute([$studentId, $courseId]);
                $enrollment = $check->fetch(PDO::FETCH_ASSOC);

                if ($enrollment && $enrollment['status'] !== 'cancelled') {

                    $error = 'Vous êtes déjà inscrit à cette formation.';

                } elseif ($enrollment) {

                    $update = $pdo->prepare("
                        UPDATE enrollments
                        SET status = 'active',
                            enrolled_at = CURRENT_TIMESTAMP,
                            completed_at = NULL
                        WHERE id = ?
                    ");

                    $update->execute([$enrollment['id']]);

                    auth_flash('success', 'Votre inscription a été réactivée.');
                    auth_redirect('student/courses/index.php');

                } else {

                    $insert = $pdo->prepare("
                        INSERT INTO enrollments
                            (student_id, course_id, status)
                        VALUES (?, ?, 'active')
                    ");

                    $insert->execute([$studentId, $courseId]);

                    auth_flash('success', 'Votre inscription a été effectuée avec succès.');
                    auth_redirect('student/courses/index.php');
                }
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| Filtres
|--------------------------------------------------------------------------
*/

$search = trim($_GET['search'] ?? '');

$categoryId = filter_input(
    INPUT_GET,
    'category',
    FILTER_VALIDATE_INT
);

$level = $_GET['level'] ?? '';

$allowedLevels = [
    'beginner',
    'intermediate',
    'advanced',
    'all_levels'
];

if (!in_array($level, $allowedLevels, true)) {
    $level = '';
}

/*
|--------------------------------------------------------------------------
| Catégories
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT id, name
    FROM categories
    WHERE status = 'active'
    ORDER BY name ASC
");

$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Catalogue des formations publiées
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        c.id,
        c.title,
        c.short_description,
        c.cover_image,
        c.level,
        c.price,
        c.is_free,
        c.language,
        c.teacher_id,
        u.first_name,
        u.last_name,
        cat.name AS category_name,

        (
            SELECT COUNT(*)
            FROM course_sections cs
            INNER JOIN lessons l
                ON l.section_id = cs.id
            WHERE cs.course_id = c.id
              AND l.status = 'published'
        ) AS lessons_count,

        (
            SELECT COUNT(*)
            FROM enrollments e
            WHERE e.course_id = c.id
              AND e.student_id = ?
              AND e.status IN ('active', 'completed')
        ) AS is_enrolled,

        COALESCE(review_stats.total_reviews, 0) AS total_reviews,
        COALESCE(review_stats.average_rating, 0) AS average_rating

    FROM courses c

    INNER JOIN users u
        ON u.id = c.teacher_id

    LEFT JOIN categories cat
        ON cat.id = c.category_id

    LEFT JOIN (
        SELECT
            course_id,
            COUNT(*) AS total_reviews,
            AVG(rating) AS average_rating
        FROM reviews
        WHERE status = 'visible'
        GROUP BY course_id
    ) review_stats
        ON review_stats.course_id = c.id

    WHERE c.status = 'published'
";

$params = [$studentId];

if ($search !== '') {

    $sql .= "
        AND (
            c.title LIKE ?
            OR c.short_description LIKE ?
            OR c.description LIKE ?
        )
    ";

    $term = '%' . $search . '%';

    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
}

if ($categoryId) {
    $sql .= " AND c.category_id = ?";
    $params[] = $categoryId;
}

if ($level !== '') {
    $sql .= " AND c.level = ?";
    $params[] = $level;
}

$sql .= " ORDER BY c.published_at DESC, c.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Mes formations
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        c.id,
        c.title,
        c.cover_image,
        c.level,
        e.status AS enrollment_status,
        e.enrolled_at,

        COALESCE(review_stats.total_reviews, 0) AS total_reviews,
        COALESCE(review_stats.average_rating, 0) AS average_rating

    FROM enrollments e

    INNER JOIN courses c
        ON c.id = e.course_id

    LEFT JOIN (
        SELECT
            course_id,
            COUNT(*) AS total_reviews,
            AVG(rating) AS average_rating
        FROM reviews
        WHERE status = 'visible'
        GROUP BY course_id
    ) review_stats
        ON review_stats.course_id = c.id

    WHERE e.student_id = ?
      AND e.status IN ('active', 'completed')

    ORDER BY e.enrolled_at DESC
");

$stmt->execute([$studentId]);

$myCourses = $stmt->fetchAll(PDO::FETCH_ASSOC);

$levelLabels = [
    'beginner' => 'Débutant',
    'intermediate' => 'Intermédiaire',
    'advanced' => 'Avancé',
    'all_levels' => 'Tous niveaux'
];

require __DIR__ . '/../_header.php';

?>

<div class="student-page-intro">

    <div>
        <h2>Mes formations</h2>
        <p>
            Découvrez de nouvelles formations et continuez votre apprentissage.
        </p>
    </div>

</div>

<?php if ($error !== ''): ?>

    <div class="teacher-alert teacher-alert-error">
        <?= e($error) ?>
    </div>

<?php endif; ?>

<?php if ($flash = get_flash()): ?>

    <div class="teacher-alert teacher-alert-<?= e($flash['type']) ?>">
        <?= e($flash['message']) ?>
    </div>

<?php endif; ?>

<!-- Mes formations inscrites -->
<section class="student-catalog-section">

    <div class="student-section-heading">

        <div>
            <h2>Mes formations suivies</h2>
            <p>Retrouvez les formations auxquelles vous êtes inscrit.</p>
        </div>

        <span class="student-result-count">
            <?= count($myCourses) ?> formation(s)
        </span>

    </div>

    <?php if (!$myCourses): ?>

        <div class="student-empty-state">

            <i class="fa-solid fa-book-open"></i>

            <h3>Aucune formation suivie</h3>

            <p>Inscrivez-vous à une formation pour commencer à apprendre.</p>

        </div>

    <?php else: ?>

        <div class="student-course-grid">

            <?php foreach ($myCourses as $course): ?>

                <?php
                $averageRating = (float) $course['average_rating'];
                $totalReviews = (int) $course['total_reviews'];
                ?>

                <article class="student-course-card">

                    <a
                        href="<?= e(url('student/courses/details.php?id=' . (int) $course['id'])) ?>"
                        class="student-course-image"
                    >

                        <?php if (!empty($course['cover_image'])): ?>

                            <img
                                src="<?= e(url($course['cover_image'])) ?>"
                                alt="<?= e($course['title']) ?>"
                            >

                        <?php else: ?>

                            <div class="student-course-placeholder">
                                <i class="fa-solid fa-book-open"></i>
                            </div>

                        <?php endif; ?>

                    </a>

                    <div class="student-course-body">

                        <div class="student-course-meta">

                            <span>
                                <?= e($levelLabels[$course['level']] ?? $course['level']) ?>
                            </span>

                            <?php if ($course['enrollment_status'] === 'completed'): ?>

                                <span class="student-course-completed">
                                    Terminée
                                </span>

                            <?php endif; ?>

                        </div>

                        <h3><?= e($course['title']) ?></h3>

                        <!-- Évaluations -->
                        <div class="student-course-rating"
                             style="display:flex;align-items:center;gap:8px;margin:12px 0;font-size:14px;">

                            <?php if ($totalReviews > 0): ?>

                                <span style="color:#f5a623;">
                                    <i class="fa-solid fa-star"></i>
                                    <strong><?= number_format($averageRating, 1, ',', ' ') ?>/5</strong>
                                </span>

                                <span style="color:#667085;">
                                    (<?= $totalReviews ?> avis)
                                </span>

                            <?php else: ?>

                                <span style="color:#98a2b3;">
                                    <i class="fa-regular fa-star"></i>
                                    Aucun avis pour le moment
                                </span>

                            <?php endif; ?>

                        </div>

                        <a
                            href="<?= e(url('student/courses/details.php?id=' . (int) $course['id'])) ?>"
                            class="student-course-action"
                        >
                            Accéder à la formation
                            <i class="fa-solid fa-arrow-right"></i>
                        </a>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</section>

<!-- Catalogue -->
<section class="student-catalog-section">

    <div class="student-section-heading">

        <div>
            <h2>Catalogue des formations</h2>
            <p>Choisissez une formation pour développer vos compétences.</p>
        </div>

        <span class="student-result-count">
            <?= count($courses) ?> résultat(s)
        </span>

    </div>

    <!-- Recherche et filtres -->
    <form method="GET" class="student-filter-form">

        <div class="student-filter-search">

            <i class="fa-solid fa-magnifying-glass"></i>

            <input
                type="search"
                name="search"
                placeholder="Rechercher une formation..."
                value="<?= e($search) ?>"
            >

        </div>

        <select name="category">

            <option value="">Toutes les catégories</option>

            <?php foreach ($categories as $category): ?>

                <option
                    value="<?= (int) $category['id'] ?>"
                    <?= $categoryId == $category['id'] ? 'selected' : '' ?>
                >
                    <?= e($category['name']) ?>
                </option>

            <?php endforeach; ?>

        </select>

        <select name="level">

            <option value="">Tous les niveaux</option>

            <?php foreach ($levelLabels as $value => $label): ?>

                <option
                    value="<?= e($value) ?>"
                    <?= $level === $value ? 'selected' : '' ?>
                >
                    <?= e($label) ?>
                </option>

            <?php endforeach; ?>

        </select>

        <button type="submit" class="teacher-btn teacher-btn-primary">
            <i class="fa-solid fa-filter"></i>
            Filtrer
        </button>

        <a
            href="<?= e(url('student/courses/index.php')) ?>"
            class="teacher-btn teacher-btn-secondary"
        >
            Réinitialiser
        </a>

    </form>

    <?php if (!$courses): ?>

        <div class="student-empty-state">

            <i class="fa-solid fa-magnifying-glass"></i>

            <h3>Aucune formation trouvée</h3>

            <p>Essayez de modifier vos critères de recherche.</p>

        </div>

    <?php else: ?>

        <div class="student-course-grid">

            <?php foreach ($courses as $course): ?>

                <?php
                $averageRating = (float) $course['average_rating'];
                $totalReviews = (int) $course['total_reviews'];
                ?>

                <article class="student-course-card">

                    <a
                        href="<?= e(url('student/courses/details.php?id=' . (int) $course['id'])) ?>"
                        class="student-course-image"
                    >

                        <?php if (!empty($course['cover_image'])): ?>

                            <img
                                src="<?= e(url($course['cover_image'])) ?>"
                                alt="<?= e($course['title']) ?>"
                            >

                        <?php else: ?>

                            <div class="student-course-placeholder">
                                <i class="fa-solid fa-book-open"></i>
                            </div>

                        <?php endif; ?>

                    </a>

                    <div class="student-course-body">

                        <div class="student-course-meta">

                            <span>
                                <?= e($course['category_name'] ?? 'Formation') ?>
                            </span>

                            <span>
                                <?= e($levelLabels[$course['level']] ?? $course['level']) ?>
                            </span>

                        </div>

                        <h3><?= e($course['title']) ?></h3>

                        <p>
                            <?= e(
                                $course['short_description']
                                ?: 'Découvrez le contenu de cette formation.'
                            ) ?>
                        </p>

                        <!-- Évaluations -->
                        <div class="student-course-rating"
                             style="display:flex;align-items:center;gap:8px;margin:12px 0;font-size:14px;">

                            <?php if ($totalReviews > 0): ?>

                                <span style="color:#f5a623;">
                                    <i class="fa-solid fa-star"></i>
                                    <strong><?= number_format($averageRating, 1, ',', ' ') ?>/5</strong>
                                </span>

                                <span style="color:#667085;">
                                    (<?= $totalReviews ?> avis)
                                </span>

                            <?php else: ?>

                                <span style="color:#98a2b3;">
                                    <i class="fa-regular fa-star"></i>
                                    Aucun avis pour le moment
                                </span>

                            <?php endif; ?>

                        </div>

                        <div class="student-course-extra">

                            <span>
                                <i class="fa-solid fa-user"></i>
                                <?= e($course['first_name'] . ' ' . $course['last_name']) ?>
                            </span>

                            <span>
                                <i class="fa-solid fa-play-circle"></i>
                                <?= (int) $course['lessons_count'] ?> leçon(s)
                            </span>

                        </div>

                        <div class="student-course-price">

                            <?php if ((int) $course['is_free']): ?>

                                <strong class="student-free-price">Gratuit</strong>

                            <?php else: ?>

                                <strong>
                                    <?= e(number_format((float) $course['price'], 2, ',', ' ')) ?>
                                </strong>

                            <?php endif; ?>

                        </div>

                        <?php if ((int) $course['is_enrolled'] > 0): ?>

                            <a
                                href="<?= e(url('student/courses/details.php?id=' . (int) $course['id'])) ?>"
                                class="teacher-btn teacher-btn-primary student-course-full-button"
                            >
                                Continuer
                                <i class="fa-solid fa-arrow-right"></i>
                            </a>

                        <?php else: ?>

                            <div class="student-course-card-actions">

                                <a
                                    href="<?= e(url('student/courses/details.php?id=' . (int) $course['id'])) ?>"
                                    class="teacher-btn teacher-btn-secondary"
                                >
                                    Détails
                                </a>

                                <?php if ((int) $course['is_free']): ?>

                                    <form method="POST">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e(auth_csrf_token()) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="course_id"
                                            value="<?= (int) $course['id'] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="teacher-btn teacher-btn-primary"
                                        >
                                            S'inscrire
                                        </button>

                                    </form>

                                <?php else: ?>

                                    <button
                                        type="button"
                                        class="teacher-btn teacher-btn-secondary"
                                        disabled
                                    >
                                        Paiement indisponible
                                    </button>

                                <?php endif; ?>

                            </div>

                        <?php endif; ?>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</section>

<?php require __DIR__ . '/../_footer.php'; ?>
