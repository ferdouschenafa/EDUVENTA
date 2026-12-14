<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_course_rules.php';

auth_require_role('teacher');

$pdo = auth_db();
$teacherId = (int) current_user()['id'];

$pageTitle = 'Gestion des leçons';
$activePage = 'lessons';

$error = '';

/*
|--------------------------------------------------------------------------
| Récupérer les cours de l'enseignant
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT id, title, status
    FROM courses
    WHERE teacher_id = ?
    ORDER BY title
");

$stmt->execute([$teacherId]);
$courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Sélection du cours
|--------------------------------------------------------------------------
*/

$courseId = filter_input(INPUT_GET, 'course_id', FILTER_VALIDATE_INT);

if (!$courseId && !empty($courses)) {
    $courseId = (int) $courses[0]['id'];
}

$selectedCourse = null;

if ($courseId) {

    $stmt = $pdo->prepare("
        SELECT id, title, status
        FROM courses
        WHERE id = ? AND teacher_id = ?
        LIMIT 1
    ");

    $stmt->execute([$courseId, $teacherId]);
    $selectedCourse = $stmt->fetch(PDO::FETCH_ASSOC);
}

if (!$selectedCourse) {
    $courseId = null;
}

/*
|--------------------------------------------------------------------------
| Créer une section
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_section'])) {

    if (!hash_equals(auth_csrf_token(), $_POST['csrf_token'] ?? '')) {

        $error = 'Session expirée. Veuillez réessayer.';

    } else {

        $postedCourseId = filter_input(
            INPUT_POST,
            'course_id',
            FILTER_VALIDATE_INT
        );

        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');

        $check = $pdo->prepare("
            SELECT id, status
            FROM courses
            WHERE id = ? AND teacher_id = ?
            LIMIT 1
        ");

        $check->execute([$postedCourseId, $teacherId]);

        $checkedCourse = $check->fetch(PDO::FETCH_ASSOC);

        if (!$checkedCourse) {

            $error = 'Cours invalide.';

        } elseif (!teacher_course_can_add_content($checkedCourse['status'])) {

            $error = 'Le cours est en attente de validation : son programme est temporairement verrouillé.';

        } elseif ($title === '') {

            $error = 'Le titre de la section est obligatoire.';

        } else {

            $orderStmt = $pdo->prepare("
                SELECT COALESCE(MAX(sort_order), 0) + 1
                FROM course_sections
                WHERE course_id = ?
            ");

            $orderStmt->execute([$postedCourseId]);

            $nextOrder = (int) $orderStmt->fetchColumn();

            $insert = $pdo->prepare("
                INSERT INTO course_sections
                    (course_id, title, description, sort_order, is_archive_addition)
                VALUES (?, ?, ?, ?, ?)
            ");

            $insert->execute([
                $postedCourseId,
                $title,
                $description ?: null,
                $nextOrder,
                $checkedCourse['status'] === 'archived' ? 1 : 0
            ]);

            auth_redirect(
                'teacher/lessons/index.php?course_id=' .
                $postedCourseId . '&section_created=1'
            );
        }
    }
}

/*
|--------------------------------------------------------------------------
| Récupérer les sections et leurs leçons
|--------------------------------------------------------------------------
*/

$sections = [];

$totalLessons = 0;
$publishedLessons = 0;
$draftLessons = 0;

if ($selectedCourse) {

    $stmt = $pdo->prepare("
        SELECT
            s.id,
            s.title,
            s.description,
            s.sort_order,
            s.is_archive_addition,
            COUNT(l.id) AS lessons_count
        FROM course_sections s
        LEFT JOIN lessons l ON l.section_id = s.id
        WHERE s.course_id = ?
        GROUP BY s.id, s.title, s.description, s.sort_order, s.is_archive_addition
        ORDER BY s.sort_order, s.id
    ");

    $stmt->execute([$courseId]);
    $sections = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $lessonStmt = $pdo->prepare("
        SELECT
            id,
            section_id,
            title,
            duration_minutes,
            status,
            is_preview,
            sort_order,
            is_archive_addition
        FROM lessons
        WHERE section_id = ?
        ORDER BY sort_order, id
    ");

    foreach ($sections as &$section) {

        $lessonStmt->execute([$section['id']]);

        $section['lessons'] = $lessonStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($section['lessons'] as $lesson) {

            $totalLessons++;

            if ($lesson['status'] === 'published') {
                $publishedLessons++;
            } else {
                $draftLessons++;
            }
        }
    }

    unset($section);
}

require dirname(__DIR__) . '/_header.php';

?>

<div class="teacher-lessons-page">

    <!-- Introduction -->

    <section class="teacher-page-intro">

        <div>
            <span class="teacher-lessons-eyebrow">
                ESPACE PÉDAGOGIQUE
            </span>

            <h2>Gestion des leçons</h2>

            <p>
                Construisez le programme de vos cours en organisant
                vos contenus par sections et leçons.
            </p>
        </div>

        <?php if ($selectedCourse && teacher_course_can_add_content($selectedCourse['status'])): ?>

            <a href="<?= e(url('teacher/lessons/add.php?course_id=' . $courseId)) ?>"
               class="teacher-btn teacher-btn-primary">
                + Nouvelle leçon
            </a>

        <?php endif; ?>

    </section>

    <!-- Messages -->

    <?php if ($error): ?>

        <div class="teacher-alert teacher-alert-error">
            <?= e($error) ?>
        </div>

    <?php endif; ?>

    <?php if ($selectedCourse && $selectedCourse['status'] === 'pending'): ?>
        <div class="teacher-alert teacher-alert-error">Cours en attente de validation : toutes les modifications du programme sont bloquées.</div>
    <?php elseif ($selectedCourse && $selectedCourse['status'] === 'archived'): ?>
        <div class="teacher-alert teacher-alert-success">Cours archivé : seuls les sections et leçons créées pendant l'archivage peuvent être modifiées ou supprimées. Vous pouvez ajouter de nouveaux éléments.</div>
    <?php endif; ?>

    <?php if (isset($_GET['section_created'])): ?>

        <div class="teacher-alert teacher-alert-success">
            La section a été créée avec succès.
        </div>

    <?php endif; ?>
    <?php if (isset($_GET['created'])): ?>

    <div class="teacher-alert teacher-alert-success">
        La leçon a été créée avec succès.
    </div>

<?php endif; ?>

    <?php if (isset($_GET['lesson_updated'])): ?>

        <div class="teacher-alert teacher-alert-success">
            La leçon a été modifiée avec succès.
        </div>

    <?php endif; ?>

    <!-- Sélection du cours -->

    <section class="teacher-lessons-course">

        <div class="teacher-lessons-course-info">

            <div class="teacher-lessons-course-icon">
                ▤
            </div>

            <div>
                <span>COURS SÉLECTIONNÉ</span>
                <strong>
                    <?= $selectedCourse
                        ? e($selectedCourse['title'])
                        : 'Aucun cours disponible' ?>
                </strong>
            </div>

        </div>

        <?php if (!empty($courses)): ?>

            <form method="GET" class="teacher-lessons-course-select">

                <label for="course_id">Changer de cours</label>

                <select
                    name="course_id"
                    id="course_id"
                    onchange="this.form.submit()"
                >

                    <?php foreach ($courses as $course): ?>

                        <option
                            value="<?= (int) $course['id'] ?>"
                            <?= $courseId == $course['id'] ? 'selected' : '' ?>
                        >
                            <?= e($course['title']) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </form>

        <?php endif; ?>

    </section>

    <?php if (empty($courses)): ?>

        <section class="teacher-lessons-empty">

            <div class="teacher-lessons-empty-icon">▤</div>

            <h3>Vous n'avez pas encore de cours</h3>

            <p>
                Créez d'abord un cours pour pouvoir organiser
                ses sections et ses leçons.
            </p>

            <a href="<?= e(url('teacher/courses/add.php')) ?>"
               class="teacher-btn teacher-btn-primary">
                Créer mon premier cours
            </a>

        </section>

    <?php elseif ($selectedCourse): ?>

        <!-- Statistiques -->

        <section class="teacher-lessons-stats">

            <div class="teacher-lessons-stat-card">
                <span class="teacher-lessons-stat-icon">▤</span>
                <div>
                    <small>Sections</small>
                    <strong><?= count($sections) ?></strong>
                </div>
            </div>

            <div class="teacher-lessons-stat-card">
                <span class="teacher-lessons-stat-icon">▣</span>
                <div>
                    <small>Total des leçons</small>
                    <strong><?= $totalLessons ?></strong>
                </div>
            </div>

            <div class="teacher-lessons-stat-card">
                <span class="teacher-lessons-stat-icon published">✓</span>
                <div>
                    <small>Leçons publiées</small>
                    <strong><?= $publishedLessons ?></strong>
                </div>
            </div>

            <div class="teacher-lessons-stat-card">
                <span class="teacher-lessons-stat-icon draft">◷</span>
                <div>
                    <small>Brouillons</small>
                    <strong><?= $draftLessons ?></strong>
                </div>
            </div>

        </section>

        <!-- Organisation du programme -->

        <div class="teacher-lessons-layout">

            <!-- Liste des sections -->

            <section class="teacher-lessons-program">

                <div class="teacher-lessons-section-heading">

                    <div>
                        <h3>Programme du cours</h3>
                        <p>
                            <?= count($sections) ?> section(s)
                            · <?= $totalLessons ?> leçon(s)
                        </p>
                    </div>

                    <span class="teacher-lessons-heading-icon">▤</span>

                </div>

                <?php if (empty($sections)): ?>

                    <div class="teacher-lessons-empty-small">

                        <span>▣</span>

                        <h3>Aucune section créée</h3>

                        <p>
                            Commencez par créer votre première section
                            pour organiser votre programme.
                        </p>

                    </div>

                <?php else: ?>

                    <div class="teacher-lessons-sections">

                        <?php foreach ($sections as $index => $section): ?>

                            <article class="teacher-lesson-section">

                                <div class="teacher-lesson-section-header">

                                    <div class="teacher-lesson-section-number">
                                        <?= str_pad($index + 1, 2, '0', STR_PAD_LEFT) ?>
                                    </div>

                                    <div class="teacher-lesson-section-info">

                                        <h4><?= e($section['title']) ?></h4>

                                        <?php if (!empty($section['description'])): ?>

                                            <p>
                                                <?= e($section['description']) ?>
                                            </p>

                                        <?php else: ?>

                                            <p>Aucune description</p>

                                        <?php endif; ?>

                                        <span>
                                            <?= (int) $section['lessons_count'] ?>
                                            leçon(s)
                                        </span>

                                    </div>

                                    <?php if (teacher_course_can_edit_section($selectedCourse, $section)): ?>
                                        <a class="teacher-lesson-edit" href="<?= e(url('teacher/lessons/section_edit.php?id=' . (int)$section['id'])) ?>">Modifier section</a>
                                    <?php endif; ?>
                                    <?php if (teacher_course_can_delete_section($selectedCourse, $section)): ?>
                                        <form method="POST" action="<?= e(url('teacher/lessons/section_delete.php')) ?>" onsubmit="return confirm('Supprimer cette section et toutes ses leçons ?');">
                                            <input type="hidden" name="csrf_token" value="<?= e(auth_csrf_token()) ?>">
                                            <input type="hidden" name="section_id" value="<?= (int)$section['id'] ?>">
                                            <button type="submit" class="teacher-lesson-edit">Supprimer</button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if (teacher_course_can_add_content($selectedCourse['status'])): ?>
                                    <a
                                        href="<?= e(url(
                                            'teacher/lessons/add.php?course_id=' .
                                            $courseId . '&section_id=' .
                                            $section['id']
                                        )) ?>"
                                        class="teacher-lesson-add-link"
                                    >
                                        + Ajouter
                                    </a>
                                    <?php endif; ?>

                                </div>

                                <?php if (!empty($section['lessons'])): ?>

                                    <div class="teacher-lesson-list">

                                        <?php foreach ($section['lessons'] as $lesson): ?>

                                            <div class="teacher-lesson-row">

                                                <div class="teacher-lesson-row-icon">
                                                    ▷
                                                </div>

                                                <div class="teacher-lesson-row-info">

                                                    <strong>
                                                        <?= e($lesson['title']) ?>
                                                    </strong>

                                                    <div class="teacher-lesson-meta">

                                                        <span>
                                                            <?= (int) $lesson['duration_minutes'] ?>
                                                            min
                                                        </span>

                                                        <span class="teacher-status teacher-status-<?= e($lesson['status']) ?>">
                                                            <?= $lesson['status'] === 'published'
                                                                ? 'Publié'
                                                                : 'Brouillon' ?>
                                                        </span>

                                                        <?php if ($lesson['is_preview']): ?>

                                                            <span class="teacher-lesson-preview">
                                                                Aperçu gratuit
                                                            </span>

                                                        <?php endif; ?>

                                                    </div>

                                                </div>

                                                <?php if (teacher_course_can_edit_lesson($selectedCourse, $lesson)): ?>
                                                    <a href="<?= e(url('teacher/lessons/edit.php?id=' . (int)$lesson['id'])) ?>" class="teacher-lesson-edit">Modifier</a>
                                                <?php endif; ?>
                                                <?php if (teacher_course_can_delete_lesson($selectedCourse, $lesson)): ?>
                                                    <form method="POST" action="<?= e(url('teacher/lessons/delete.php')) ?>" onsubmit="return confirm('Supprimer définitivement cette leçon ?');">
                                                        <input type="hidden" name="csrf_token" value="<?= e(auth_csrf_token()) ?>">
                                                        <input type="hidden" name="lesson_id" value="<?= (int)$lesson['id'] ?>">
                                                        <button type="submit" class="teacher-lesson-edit">Supprimer</button>
                                                    </form>
                                                <?php endif; ?>

                                            </div>

                                        <?php endforeach; ?>

                                    </div>

                                <?php else: ?>

                                    <div class="teacher-lesson-no-content">
                                        Aucune leçon dans cette section.
                                    </div>

                                <?php endif; ?>

                            </article>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

            </section>

            <!-- Formulaire nouvelle section -->

            <?php if (teacher_course_can_add_content($selectedCourse['status'])): ?>
            <aside class="teacher-lessons-sidebar">

                <div class="teacher-lessons-create-card">

                    <div class="teacher-lessons-create-icon">
                        +
                    </div>

                    <h3>Nouvelle section</h3>

                    <p>
                        Divisez votre cours en chapitres
                        pour faciliter l'apprentissage.
                    </p>

                    <form method="POST">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e(auth_csrf_token()) ?>"
                        >

                        <input
                            type="hidden"
                            name="course_id"
                            value="<?= (int) $courseId ?>"
                        >

                        <div class="teacher-form-group">

                            <label for="section_title">
                                Titre de la section *
                            </label>

                            <input
                                type="text"
                                id="section_title"
                                name="title"
                                maxlength="200"
                                required
                                placeholder="Ex. : Les bases de PHP"
                            >

                        </div>

                        <div class="teacher-form-group">

                            <label for="section_description">
                                Description
                            </label>

                            <textarea
                                id="section_description"
                                name="description"
                                rows="4"
                                placeholder="Décrivez brièvement cette section..."
                            ></textarea>

                        </div>

                        <button
                            type="submit"
                            name="create_section"
                            class="teacher-btn teacher-btn-primary"
                        >
                            + Créer la section
                        </button>

                    </form>

                </div>

            </aside>
            <?php endif; ?>

        </div>

    <?php endif; ?>

</div>

<?php require dirname(__DIR__) . '/_footer.php'; ?>

