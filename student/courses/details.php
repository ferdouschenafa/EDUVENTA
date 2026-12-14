<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('student');

$pdo = auth_db();
$studentId = (int) current_user()['id'];

$pageTitle = 'Détails de la formation';
$activePage = 'courses';

$courseId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$courseId) {
    auth_redirect('student/courses/index.php');
}

/*
|--------------------------------------------------------------------------
| Récupérer la formation
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        c.*,
        cat.name AS category_name,
        u.first_name,
        u.last_name,
        u.profile_photo AS teacher_photo
    FROM courses c
    INNER JOIN users u
        ON u.id = c.teacher_id
    LEFT JOIN categories cat
        ON cat.id = c.category_id
    WHERE c.id = ?
      AND c.status IN ('published', 'archived')
    LIMIT 1
");

$stmt->execute([$courseId]);
$course = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$course) {
    auth_flash('error', 'Cette formation est introuvable ou indisponible.');
    auth_redirect('student/courses/index.php');
}

/*
|--------------------------------------------------------------------------
| Vérifier l'inscription
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT id, status
    FROM enrollments
    WHERE student_id = ?
      AND course_id = ?
      AND status IN ('active', 'completed')
    LIMIT 1
");

$stmt->execute([$studentId, $courseId]);

$enrollment = $stmt->fetch(PDO::FETCH_ASSOC);

$isEnrolled = (bool) $enrollment;

// Un cours archivé reste consultable par ses anciens inscrits,
// mais il n'est plus accessible aux nouvelles inscriptions.
if ($course['status'] === 'archived' && !$isEnrolled) {
    auth_flash('error', 'Cette formation est archivée et n’accepte plus de nouvelles inscriptions.');
    auth_redirect('student/courses/index.php');
}


/*
|--------------------------------------------------------------------------
| Inscription à la formation
|--------------------------------------------------------------------------
*/

$error = '';

$reviewError = '';

/*
|--------------------------------------------------------------------------
| Ajouter ou modifier un avis
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'review'
) {

    if (!hash_equals(
        auth_csrf_token(),
        $_POST['csrf_token'] ?? ''
    )) {

        $reviewError = 'Session expirée. Veuillez réessayer.';

    } elseif (
        !$isEnrolled ||
        $enrollment['status'] !== 'completed'
    ) {

        $reviewError = 'Vous devez terminer cette formation avant de donner un avis.';

    } else {

        $rating = filter_input(
            INPUT_POST,
            'rating',
            FILTER_VALIDATE_INT
        );

        $comment = trim($_POST['comment'] ?? '');

        if (!$rating || $rating < 1 || $rating > 5) {

            $reviewError = 'Veuillez choisir une note entre 1 et 5.';

        } elseif (mb_strlen($comment) > 2000) {

            $reviewError = 'Votre commentaire ne doit pas dépasser 2000 caractères.';

        } else {

            $saveReview = $pdo->prepare("
                INSERT INTO reviews
                    (course_id, student_id, rating, comment, status)
                VALUES (?, ?, ?, ?, 'visible')

                ON DUPLICATE KEY UPDATE
                    rating = VALUES(rating),
                    comment = VALUES(comment),
                    status = 'visible'
            ");

            $saveReview->execute([
                $courseId,
                $studentId,
                $rating,
                $comment !== '' ? $comment : null
            ]);

            auth_flash(
                'success',
                'Votre avis a été enregistré.'
            );

            auth_redirect(
                'student/courses/details.php?id=' . $courseId
            );
        }
    }
}

/*
|--------------------------------------------------------------------------
| Note moyenne et avis de l'étudiant
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_reviews,
        COALESCE(AVG(rating), 0) AS average_rating
    FROM reviews
    WHERE course_id = ?
      AND status = 'visible'
");

$stmt->execute([$courseId]);

$reviewStats = $stmt->fetch(PDO::FETCH_ASSOC);


$stmt = $pdo->prepare("
    SELECT rating, comment
    FROM reviews
    WHERE course_id = ?
      AND student_id = ?
    LIMIT 1
");

$stmt->execute([
    $courseId,
    $studentId
]);

$myReview = $stmt->fetch(PDO::FETCH_ASSOC);

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') !== 'review'
) {

    if (!hash_equals(auth_csrf_token(), $_POST['csrf_token'] ?? '')) {

        $error = 'Session expirée. Veuillez réessayer.';

    } elseif ($isEnrolled) {

        $error = 'Vous êtes déjà inscrit à cette formation.';

    } elseif (!(int) $course['is_free']) {

        $error = 'Cette formation est payante. Le paiement en ligne n’est pas encore disponible.';

    } else {

        $check = $pdo->prepare("
            SELECT id
            FROM enrollments
            WHERE student_id = ?
              AND course_id = ?
            LIMIT 1
        ");

        $check->execute([$studentId, $courseId]);
        $oldEnrollment = $check->fetch(PDO::FETCH_ASSOC);

        if ($oldEnrollment) {

            $insert = $pdo->prepare("
                UPDATE enrollments
                SET status = 'active',
                    enrolled_at = CURRENT_TIMESTAMP,
                    completed_at = NULL
                WHERE id = ?
            ");

            $insert->execute([$oldEnrollment['id']]);

        } else {

            $insert = $pdo->prepare("
                INSERT INTO enrollments
                    (student_id, course_id, status)
                VALUES (?, ?, 'active')
            ");

            $insert->execute([$studentId, $courseId]);
        }

        auth_flash('success', 'Vous êtes maintenant inscrit à cette formation.');

        auth_redirect(
            'student/courses/details.php?id=' . $courseId
        );
    }
}

/*
|--------------------------------------------------------------------------
| Sections et leçons
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        cs.id,
        cs.title,
        cs.description,
        cs.sort_order,
        COUNT(l.id) AS lessons_count,
        COALESCE(SUM(l.duration_minutes), 0) AS total_duration
    FROM course_sections cs
    LEFT JOIN lessons l
        ON l.section_id = cs.id
       AND l.status = 'published'
    WHERE cs.course_id = ?
    GROUP BY cs.id
    ORDER BY cs.sort_order ASC, cs.id ASC
");

$stmt->execute([$courseId]);

$sections = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Statistiques
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        COUNT(l.id) AS total_lessons,
        COALESCE(SUM(l.duration_minutes), 0) AS total_duration
    FROM course_sections cs
    INNER JOIN lessons l
        ON l.section_id = cs.id
    WHERE cs.course_id = ?
      AND l.status = 'published'
");

$stmt->execute([$courseId]);

$courseStats = $stmt->fetch(PDO::FETCH_ASSOC);

$totalLessons = (int) $courseStats['total_lessons'];
$totalDuration = (int) $courseStats['total_duration'];

/*
|--------------------------------------------------------------------------
| Progression de l'étudiant
|--------------------------------------------------------------------------
*/

$completedLessons = 0;

if ($isEnrolled) {

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM lesson_progress lp
        INNER JOIN lessons l
            ON l.id = lp.lesson_id
        INNER JOIN course_sections cs
            ON cs.id = l.section_id
        WHERE cs.course_id = ?
          AND lp.enrollment_id = ?
          AND lp.is_completed = 1
          AND l.status = 'published'
    ");

    $stmt->execute([$courseId, $enrollment['id']]);

    $completedLessons = (int) $stmt->fetchColumn();
}

$progress = $totalLessons > 0
    ? (int) round(($completedLessons / $totalLessons) * 100)
    : 0;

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
        <h2>Détails de la formation</h2>
        <p>Découvrez le programme et le contenu de cette formation.</p>
    </div>

    <a
        href="<?= e(url('student/courses/index.php')) ?>"
        class="teacher-btn teacher-btn-secondary"
    >
        <i class="fa-solid fa-arrow-left"></i>
        Retour aux formations
    </a>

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

<?php if ($course['status'] === 'archived'): ?>
    <div class="teacher-alert teacher-alert-error">
        Cette formation est archivée. Les inscriptions sont fermées, mais vous conservez votre accès en tant qu'ancien inscrit.
    </div>
<?php endif; ?>

<!-- Présentation -->
<section class="student-course-detail-hero">

    <div class="student-course-detail-image">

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

    </div>

    <div class="student-course-detail-content">

        <div class="student-course-meta">

            <span><?= e($course['category_name'] ?? 'Formation') ?></span>

            <span>
                <?= e($levelLabels[$course['level']] ?? $course['level']) ?>
            </span>

        </div>

        <h1><?= e($course['title']) ?></h1>

        <p>
            <?= e($course['short_description'] ?? '') ?>
        </p>

        <div class="student-course-detail-teacher">

            <i class="fa-solid fa-user-tie"></i>

            <span>
                Par
                <?= e($course['first_name'] . ' ' . $course['last_name']) ?>
            </span>

        </div>

        <div class="student-course-detail-stats">

            <span>
                <i class="fa-solid fa-play-circle"></i>
                <?= $totalLessons ?> leçon(s)
            </span>

            <span>
                <i class="fa-solid fa-clock"></i>
                <?= $totalDuration ?> minute(s)
            </span>

            <span>
                <i class="fa-solid fa-globe"></i>
                <?= e($course['language']) ?>
            </span>

        </div>

        <?php if ($isEnrolled): ?>

            <div class="student-detail-enrolled">

                <div class="student-course-progress-info">
                    <span>Votre progression</span>
                    <strong><?= $progress ?>%</strong>
                </div>

                <div class="learning-progress">
                    <span style="width: <?= $progress ?>%"></span>
                </div>

                <a
                    href="<?= e(url('student/courses/learn.php?id=' . $courseId)) ?>"
                    class="teacher-btn teacher-btn-primary"
                >
                    <i class="fa-solid fa-play"></i>
                    Continuer la formation
                </a>

            </div>

        <?php else: ?>

            <div class="student-course-detail-enroll">

                <?php if ((int) $course['is_free']): ?>

                    <strong class="student-free-price">Formation gratuite</strong>

                    <form method="POST">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e(auth_csrf_token()) ?>"
                        >

                        <button
                            type="submit"
                            class="teacher-btn teacher-btn-primary"
                        >
                            <i class="fa-solid fa-user-plus"></i>
                            S'inscrire gratuitement
                        </button>

                    </form>

                <?php else: ?>

                    <strong>
                        <?= e(number_format((float) $course['price'], 2, ',', ' ')) ?>
                    </strong>

                    <p>Le paiement en ligne n'est pas encore disponible.</p>

                <?php endif; ?>

            </div>

        <?php endif; ?>

    </div>

</section>

<!-- Description -->
<section class="teacher-panel student-course-description">

    <div class="teacher-panel-header">
        <div>
            <h2>À propos de cette formation</h2>
            <p>Présentation générale du contenu.</p>
        </div>
    </div>

    <div class="student-course-description-content">
        <?= nl2br(e($course['description'] ?: $course['short_description'])) ?>
    </div>

</section>

<!-- Programme -->
<section class="student-course-program">

    <div class="student-section-heading">

        <div>
            <h2>Programme de la formation</h2>
            <p>
                <?= count($sections) ?> section(s)
                ·
                <?= $totalLessons ?> leçon(s)
            </p>
        </div>

    </div>

    <?php if (!$sections): ?>

        <div class="student-empty-state">

            <i class="fa-solid fa-book"></i>

            <h3>Le programme n'est pas encore disponible</h3>

            <p>L'enseignant ajoutera bientôt le contenu de cette formation.</p>

        </div>

    <?php else: ?>

        <div class="student-program-list">

            <?php foreach ($sections as $index => $section): ?>

                <article class="student-program-section">

                    <div class="student-program-section-heading">

                        <span class="student-program-number">
                            <?= $index + 1 ?>
                        </span>

                        <div>
                            <h3><?= e($section['title']) ?></h3>

                            <p>
                                <?= (int) $section['lessons_count'] ?>
                                leçon(s)
                                ·
                                <?= (int) $section['total_duration'] ?>
                                minute(s)
                            </p>
                        </div>

                        <i class="fa-solid fa-book-open"></i>

                    </div>

                    <?php if (!empty($section['description'])): ?>

                        <p class="student-program-description">
                            <?= e($section['description']) ?>
                        </p>

                    <?php endif; ?>

                    <?php if ($isEnrolled): ?>

                        <a
                            href="<?= e(url('student/courses/learn.php?id=' . $courseId . '&section=' . (int) $section['id'])) ?>"
                            class="student-program-link"
                        >
                            Consulter cette section
                            <i class="fa-solid fa-arrow-right"></i>
                        </a>

                    <?php endif; ?>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</section>

<!-- ÉVALUATION DE LA FORMATION -->

<section class="teacher-panel student-reviews-panel">

    <div class="teacher-panel-header">

        <div>
            <h2>Avis et évaluations</h2>
            <p>Découvrez les évaluations de cette formation.</p>
        </div>

    </div>


    <div class="student-review-summary">

        <strong>
            <?= number_format(
                (float) $reviewStats['average_rating'],
                1,
                ',',
                ' '
            ) ?>
            / 5
        </strong>

        <span class="student-review-stars">
            <?php for ($i = 1; $i <= 5; $i++): ?>

                <i class="fa-solid fa-star"
                   style="opacity: <?= $i <= round((float) $reviewStats['average_rating']) ? '1' : '.25' ?>">
                </i>

            <?php endfor; ?>
        </span>

        <small>
            <?= (int) $reviewStats['total_reviews'] ?>
            avis
        </small>

    </div>


    <?php if ($isEnrolled && $enrollment['status'] === 'completed'): ?>

        <div class="student-review-form">

            <h3>
                <?= $myReview ? 'Modifier mon avis' : 'Donner mon avis' ?>
            </h3>

            <?php if ($reviewError !== ''): ?>

                <p class="student-review-error">
                    <?= e($reviewError) ?>
                </p>

            <?php endif; ?>

            <form method="POST">

                <input type="hidden" name="action" value="review">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(auth_csrf_token()) ?>"
                >

                <label for="rating">
                    Votre note
                </label>

                <select name="rating" id="rating" required>

                    <option value="">Choisir une note</option>

                    <?php for ($i = 5; $i >= 1; $i--): ?>

                        <option
                            value="<?= $i ?>"
                            <?= (
                                isset($myReview['rating'])
                                && (int) $myReview['rating'] === $i
                            ) ? 'selected' : '' ?>
                        >
                            <?= $i ?> / 5 étoiles
                        </option>

                    <?php endfor; ?>

                </select>


                <label for="comment">
                    Votre commentaire
                </label>

                <textarea
                    name="comment"
                    id="comment"
                    rows="4"
                    maxlength="2000"
                    placeholder="Partagez votre expérience avec cette formation..."
                ><?= e($myReview['comment'] ?? '') ?></textarea>


                <button
                    type="submit"
                    class="teacher-btn teacher-btn-primary"
                >
                    <i class="fa-solid fa-star"></i>
                    Enregistrer mon avis
                </button>

            </form>

        </div>

    <?php elseif (!$isEnrolled): ?>

        <p class="student-review-info">
            Inscrivez-vous à cette formation pour pouvoir l'évaluer
            après l'avoir terminée.
        </p>

    <?php else: ?>

        <p class="student-review-info">
            Terminez toutes les leçons pour pouvoir donner votre avis.
        </p>

    <?php endif; ?>

</section>

<?php require __DIR__ . '/../_footer.php'; ?>

