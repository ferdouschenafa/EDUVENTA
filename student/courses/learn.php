<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('student');

$pdo = auth_db();

$studentId = (int) current_user()['id'];

$pageTitle = 'Apprentissage';
$activePage = 'courses';

$courseId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$lessonId = filter_input(INPUT_GET, 'lesson', FILTER_VALIDATE_INT);
$sectionId = filter_input(INPUT_GET, 'section', FILTER_VALIDATE_INT);

if (!$courseId) {
    auth_redirect('student/courses/index.php');
}


/*
|--------------------------------------------------------------------------
| Vérifier l'inscription
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        e.id AS enrollment_id,
        e.status AS enrollment_status,
        c.id AS course_id,
        c.title AS course_title

    FROM enrollments e

    INNER JOIN courses c
        ON c.id = e.course_id

    WHERE e.student_id = ?
      AND e.course_id = ?
      AND e.status IN ('active', 'completed')
      AND c.status IN ('published', 'archived')

    LIMIT 1
");

$stmt->execute([
    $studentId,
    $courseId
]);

$enrollment = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$enrollment) {

    auth_flash(
        'error',
        'Vous devez être inscrit à cette formation pour accéder aux leçons.'
    );

    auth_redirect(
        'student/courses/details.php?id=' . $courseId
    );
}

$enrollmentId = (int) $enrollment['enrollment_id'];


/*
|--------------------------------------------------------------------------
| Marquer une leçon comme terminée
|--------------------------------------------------------------------------
*/

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals(
        auth_csrf_token(),
        $_POST['csrf_token'] ?? ''
    )) {

        $error = 'Session expirée. Veuillez réessayer.';

    } else {

        $postedLessonId = filter_input(
            INPUT_POST,
            'lesson_id',
            FILTER_VALIDATE_INT
        );

        if (!$postedLessonId) {

            $error = 'Leçon invalide.';

        } else {

            /*
             * Vérifier que la leçon appartient à cette formation
             * et qu'elle est publiée.
             */

            $check = $pdo->prepare("
                SELECT l.id

                FROM lessons l

                INNER JOIN course_sections cs
                    ON cs.id = l.section_id

                WHERE l.id = ?
                  AND cs.course_id = ?
                  AND l.status = 'published'

                LIMIT 1
            ");

            $check->execute([
                $postedLessonId,
                $courseId
            ]);

            if (!$check->fetch()) {

                $error = 'Cette leçon n’est pas disponible.';

            } else {

                /*
                 * Vérifier si une progression existe déjà
                 */

                $checkProgress = $pdo->prepare("
                    SELECT id

                    FROM lesson_progress

                    WHERE enrollment_id = ?
                      AND lesson_id = ?

                    LIMIT 1
                ");

                $checkProgress->execute([
                    $enrollmentId,
                    $postedLessonId
                ]);

                $progressRow = $checkProgress->fetch(PDO::FETCH_ASSOC);


                if ($progressRow) {

                    /*
                     * Mettre à jour la progression existante
                     */

                    $update = $pdo->prepare("
                        UPDATE lesson_progress

                        SET is_completed = 1,
                            completed_at = COALESCE(
                                completed_at,
                                NOW()
                            )

                        WHERE id = ?
                    ");

                    $update->execute([
                        $progressRow['id']
                    ]);

                } else {

                    /*
                     * Créer une nouvelle progression
                     */

                    $insert = $pdo->prepare("
                        INSERT INTO lesson_progress
                        (
                            enrollment_id,
                            lesson_id,
                            is_completed,
                            completed_at
                        )

                        VALUES (?, ?, 1, NOW())
                    ");

                    $insert->execute([
                        $enrollmentId,
                        $postedLessonId
                    ]);
                }


                /*
                |--------------------------------------------------------------------------
                | Vérifier si toutes les leçons sont terminées
                |--------------------------------------------------------------------------
                */

                $checkTotal = $pdo->prepare("
                    SELECT COUNT(*)

                    FROM lessons l

                    INNER JOIN course_sections cs
                        ON cs.id = l.section_id

                    WHERE cs.course_id = ?
                      AND l.status = 'published'
                ");

                $checkTotal->execute([$courseId]);

                $total = (int) $checkTotal->fetchColumn();


                $checkCompleted = $pdo->prepare("
                    SELECT COUNT(DISTINCT lp.lesson_id)

                    FROM lesson_progress lp

                    INNER JOIN lessons l
                        ON l.id = lp.lesson_id

                    INNER JOIN course_sections cs
                        ON cs.id = l.section_id

                    WHERE lp.enrollment_id = ?
                      AND cs.course_id = ?
                      AND lp.is_completed = 1
                      AND l.status = 'published'
                ");

                $checkCompleted->execute([
                    $enrollmentId,
                    $courseId
                ]);

                $completed = (int) $checkCompleted->fetchColumn();


                /*
                 * Si toutes les leçons sont terminées,
                 * marquer la formation comme terminée.
                 */

               
if ($total > 0 && $completed >= $total) {

    // Marquer la formation comme terminée

    $updateEnrollment = $pdo->prepare("
        UPDATE enrollments

        SET status = 'completed',
            completed_at = COALESCE(
                completed_at,
                NOW()
            )

        WHERE id = ?
    ");

    $updateEnrollment->execute([
        $enrollmentId
    ]);


    // Vérifier si un certificat existe déjà

    $checkCertificate = $pdo->prepare("
        SELECT id
        FROM certificates
        WHERE enrollment_id = ?
        LIMIT 1
    ");

    $checkCertificate->execute([$enrollmentId]);

    $existingCertificate = $checkCertificate->fetchColumn();


    // Créer un certificat si nécessaire

    if (!$existingCertificate) {

        $certificateCode = 'EDU-' .
            strtoupper(bin2hex(random_bytes(6)));

        $insertCertificate = $pdo->prepare("
            INSERT IGNORE INTO certificates
                (enrollment_id, certificate_code)
            VALUES (?, ?)
        ");

        $insertCertificate->execute([
            $enrollmentId,
            $certificateCode
        ]);

        // Informer l'étudiant si le certificat a été créé

        if ($insertCertificate->rowCount() > 0) {

            $notification = $pdo->prepare("
                INSERT INTO notifications
                    (user_id, title, message, type, related_url)
                VALUES (?, ?, ?, ?, ?)
            ");

            $notification->execute([
                $studentId,
                'Félicitations !',
                'Vous avez terminé la formation ' .
                    $enrollment['course_title'] .
                    '. Votre certificat est disponible.',
                'success',
                'student/certificates/index.php'
            ]);
        }
    }
}


                auth_flash(
                    'success',
                    'Leçon marquée comme terminée.'
                );

                auth_redirect(
                    'student/courses/learn.php?id=' .
                    $courseId .
                    '&lesson=' .
                    $postedLessonId
                );
            }
        }
    }
}


/*
|--------------------------------------------------------------------------
| Récupérer les sections et les leçons
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        cs.id AS section_id,
        cs.title AS section_title,
        cs.description AS section_description,
        cs.sort_order AS section_order,

        l.id AS lesson_id,
        l.title AS lesson_title,
        l.description AS lesson_description,
        l.duration_minutes,
        l.sort_order AS lesson_order,

        COALESCE(lp.is_completed, 0) AS is_completed

    FROM course_sections cs

    LEFT JOIN lessons l
        ON l.section_id = cs.id
       AND l.status = 'published'

    LEFT JOIN lesson_progress lp
        ON lp.lesson_id = l.id
       AND lp.enrollment_id = ?

    WHERE cs.course_id = ?

    ORDER BY
        cs.sort_order ASC,
        cs.id ASC,
        l.sort_order ASC,
        l.id ASC
");

$stmt->execute([
    $enrollmentId,
    $courseId
]);

$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);


$sections = [];
$allLessons = [];


foreach ($rows as $row) {

    $sid = (int) $row['section_id'];

    if (!isset($sections[$sid])) {

        $sections[$sid] = [
            'id' => $sid,
            'title' => $row['section_title'],
            'description' => $row['section_description'],
            'lessons' => []
        ];
    }


    if (!empty($row['lesson_id'])) {

        $lesson = [
            'id' => (int) $row['lesson_id'],
            'title' => $row['lesson_title'],
            'description' => $row['lesson_description'],
            'duration_minutes' => (int) $row['duration_minutes'],
            'section_id' => $sid,
            'is_completed' => (int) $row['is_completed']
        ];

        $sections[$sid]['lessons'][] = $lesson;

        $allLessons[] = $lesson;
    }
}


/*
|--------------------------------------------------------------------------
| Sélectionner la leçon
|--------------------------------------------------------------------------
*/

$selectedLesson = null;


/* Si une leçon est demandée dans l'URL */

if ($lessonId) {

    foreach ($allLessons as $lesson) {

        if ($lesson['id'] === (int) $lessonId) {

            $selectedLesson = $lesson;

            break;
        }
    }
}


/* Sinon, sélectionner la première leçon de la section demandée */

if (
    !$selectedLesson &&
    $sectionId &&
    isset($sections[$sectionId])
) {

    if (!empty($sections[$sectionId]['lessons'])) {

        $selectedLesson = $sections[$sectionId]['lessons'][0];
    }
}


/* Sinon, sélectionner la première leçon disponible */

if (!$selectedLesson && !empty($allLessons)) {

    $selectedLesson = $allLessons[0];
}


if (!$selectedLesson) {

    $error = 'Aucune leçon publiée n’est disponible dans cette formation.';
}


/*
|--------------------------------------------------------------------------
| Contenu et ressources de la leçon
|--------------------------------------------------------------------------
*/

$resources = [];

$lessonCompleted = false;

$videoUrl = '';
$videoSource = '';

$videoExtension = '';

$lessonDetails = null;


if ($selectedLesson) {

    $stmt = $pdo->prepare("
        SELECT
            l.*,
            cs.title AS section_title

        FROM lessons l

        INNER JOIN course_sections cs
            ON cs.id = l.section_id

        WHERE l.id = ?
          AND cs.course_id = ?
          AND l.status = 'published'

        LIMIT 1
    ");

    $stmt->execute([
        $selectedLesson['id'],
        $courseId
    ]);

    $lessonDetails = $stmt->fetch(PDO::FETCH_ASSOC);


    if ($lessonDetails) {

        /*
         * Récupérer la vidéo
         */

        $videoUrl = trim($lessonDetails['video_url'] ?? '');

        if ($videoUrl !== '') {

            /*
             * Déterminer si le lien est externe ou local
             */

            $isExternalVideo = preg_match(
                '/^https?:\/\//i',
                $videoUrl
            );

            if ($isExternalVideo) {

                $videoSource = $videoUrl;

            } else {

                $videoSource = url($videoUrl);
            }


            /*
             * Récupérer l'extension du fichier
             */

            $videoPath = parse_url(
                $videoUrl,
                PHP_URL_PATH
            );

            $videoExtension = strtolower(
                pathinfo(
                    $videoPath ?? '',
                    PATHINFO_EXTENSION
                )
            );
        }


        /*
         * Récupérer les ressources PDF
         */

        $stmt = $pdo->prepare("
            SELECT
                id,
                title,
                file_path,
                file_type,
                file_size_bytes

            FROM lesson_resources

            WHERE lesson_id = ?

            ORDER BY id ASC
        ");

        $stmt->execute([
            $selectedLesson['id']
        ]);

        $resources = $stmt->fetchAll(PDO::FETCH_ASSOC);


        /*
         * Récupérer l'état de la leçon
         */

        $lessonCompleted = (
            (int) $selectedLesson['is_completed'] === 1
        );

    } else {

        $selectedLesson = null;
    }
}


/*
|--------------------------------------------------------------------------
| Progression de la formation
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        COUNT(l.id) AS total_lessons,

        COALESCE(
            SUM(
                CASE
                    WHEN lp.is_completed = 1 THEN 1
                    ELSE 0
                END
            ),
            0
        ) AS completed_lessons

    FROM course_sections cs

    INNER JOIN lessons l
        ON l.section_id = cs.id

    LEFT JOIN lesson_progress lp
        ON lp.lesson_id = l.id
       AND lp.enrollment_id = ?

    WHERE cs.course_id = ?
      AND l.status = 'published'
");

$stmt->execute([
    $enrollmentId,
    $courseId
]);

$progressStats = $stmt->fetch(PDO::FETCH_ASSOC);

$totalLessons = (int) ($progressStats['total_lessons'] ?? 0);

$completedLessons = (int) ($progressStats['completed_lessons'] ?? 0);

$progress = $totalLessons > 0
    ? (int) round(($completedLessons / $totalLessons) * 100)
    : 0;


/*
|--------------------------------------------------------------------------
| Leçon précédente et suivante
|--------------------------------------------------------------------------
*/

$previousLesson = null;
$nextLesson = null;

if ($selectedLesson) {

    foreach ($allLessons as $index => $lesson) {

        if ($lesson['id'] === $selectedLesson['id']) {

            $previousLesson = $allLessons[$index - 1] ?? null;

            $nextLesson = $allLessons[$index + 1] ?? null;

            break;
        }
    }
}


require __DIR__ . '/../_header.php';

?>


<div class="student-learning-layout">


    <!-- Contenu principal -->
    <div class="student-learning-main">


        <div class="student-learning-top">

            <a
                href="<?= e(url(
                    'student/courses/details.php?id=' . $courseId
                )) ?>"
                class="student-back-link"
            >

                <i class="fa-solid fa-arrow-left"></i>

                <?= e($enrollment['course_title']) ?>

            </a>


            <div class="student-learning-progress">

                <span>
                    Progression :
                    <?= $completedLessons ?>/<?= $totalLessons ?> leçons
                </span>

                <strong><?= $progress ?>%</strong>


                <div class="learning-progress">

                    <span style="width: <?= $progress ?>%"></span>

                </div>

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


        <?php if ($selectedLesson && $lessonDetails): ?>

            <section class="student-lesson-content">


                <!-- Titre de la leçon -->
                <div class="student-lesson-heading">

                    <span>
                        <?= e($lessonDetails['section_title']) ?>
                    </span>

                    <h1>
                        <?= e($lessonDetails['title']) ?>
                    </h1>

                    <p>

                        <i class="fa-regular fa-clock"></i>

                        <?= (int) $lessonDetails['duration_minutes'] ?>
                        minutes

                    </p>

                </div>


                <!-- Vidéo -->
                <?php if ($videoSource !== ''): ?>

                    <div class="student-lesson-video">

                        <?php
                        $videoExtensions = [
                            'mp4',
                            'webm',
                            'ogg'
                        ];
                        ?>


                        <?php if (in_array($videoExtension, $videoExtensions, true)): ?>

                            <?php
                            $videoMimeTypes = [
                                'mp4' => 'video/mp4',
                                'webm' => 'video/webm',
                                'ogg' => 'video/ogg'
                            ];
                            ?>

                            <video controls preload="metadata">

                                <source
                                    src="<?= e($videoSource) ?>"
                                    type="<?= e($videoMimeTypes[$videoExtension]) ?>"
                                >

                                Votre navigateur ne prend pas en charge la lecture vidéo.

                            </video>


                        <?php else: ?>

                            <a
                                href="<?= e($videoSource) ?>"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="student-video-external-link"
                            >

                                <i class="fa-solid fa-circle-play"></i>

                                Ouvrir la vidéo

                            </a>

                        <?php endif; ?>

                    </div>

                <?php endif; ?>


                <!-- Description -->
                <?php if (!empty($lessonDetails['description'])): ?>

                    <div class="student-lesson-description">

                        <h2>Description</h2>

                        <p>
                            <?= nl2br(e($lessonDetails['description'])) ?>
                        </p>

                    </div>

                <?php endif; ?>


                <!-- Contenu -->
                <?php if (!empty($lessonDetails['content'])): ?>

                    <div class="student-lesson-text">

                        <h2>Contenu de la leçon</h2>

                        <div>
                            <?= nl2br(e($lessonDetails['content'])) ?>
                        </div>

                    </div>

                <?php endif; ?>


                <!-- Ressources -->
                <?php if ($resources): ?>

                    <div class="student-lesson-resources">

                        <h2>Ressources complémentaires</h2>


                        <?php foreach ($resources as $resource): ?>

                            <a
                                href="<?= e(url($resource['file_path'])) ?>"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="student-resource-item"
                            >

                                <span>

                                    <i class="fa-solid fa-file-pdf"></i>

                                </span>


                                <span>

                                    <strong>
                                        <?= e($resource['title']) ?>
                                    </strong>

                                    <small>
                                        <?= e($resource['file_type'] ?? 'Document') ?>
                                    </small>

                                </span>


                                <i class="fa-solid fa-download"></i>

                            </a>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>


                <!-- Marquer comme terminée -->
                <div class="student-lesson-completion">

                    <?php if ($lessonCompleted): ?>

                        <span class="student-completed-label">

                            <i class="fa-solid fa-circle-check"></i>

                            Leçon terminée

                        </span>

                    <?php else: ?>

                        <form method="POST">

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e(auth_csrf_token()) ?>"
                            >

                            <input
                                type="hidden"
                                name="lesson_id"
                                value="<?= (int) $selectedLesson['id'] ?>"
                            >

                            <button
                                type="submit"
                                class="teacher-btn teacher-btn-primary"
                            >

                                <i class="fa-solid fa-check"></i>

                                Marquer comme terminée

                            </button>

                        </form>

                    <?php endif; ?>

                </div>


                <!-- Navigation des leçons -->
                <div class="student-lesson-navigation">

                    <?php if ($previousLesson): ?>

                        <a
                            href="<?= e(url(
                                'student/courses/learn.php?id=' .
                                $courseId .
                                '&lesson=' .
                                $previousLesson['id']
                            )) ?>"
                            class="teacher-btn teacher-btn-secondary"
                        >

                            <i class="fa-solid fa-arrow-left"></i>

                            Leçon précédente

                        </a>

                    <?php else: ?>

                        <span></span>

                    <?php endif; ?>


                    <?php if ($nextLesson): ?>

                        <a
                            href="<?= e(url(
                                'student/courses/learn.php?id=' .
                                $courseId .
                                '&lesson=' .
                                $nextLesson['id']
                            )) ?>"
                            class="teacher-btn teacher-btn-primary"
                        >

                            Leçon suivante

                            <i class="fa-solid fa-arrow-right"></i>

                        </a>

                    <?php endif; ?>

                </div>

            </section>

        <?php endif; ?>

    </div>


    <!-- Programme latéral -->
    <aside class="student-learning-sidebar">


        <div class="student-learning-sidebar-heading">

            <h2>Programme</h2>

            <span><?= $totalLessons ?> leçon(s)</span>

        </div>


        <?php foreach ($sections as $section): ?>

            <div class="student-learning-section">

                <h3><?= e($section['title']) ?></h3>


                <?php foreach ($section['lessons'] as $lesson): ?>

                    <?php

                    $done = (int) $lesson['is_completed'] === 1;

                    $isCurrent = $selectedLesson
                        && $selectedLesson['id'] === $lesson['id'];

                    ?>


                    <a
                        href="<?= e(url(
                            'student/courses/learn.php?id=' .
                            $courseId .
                            '&lesson=' .
                            $lesson['id']
                        )) ?>"
                        class="student-learning-lesson <?= $isCurrent ? 'active' : '' ?>"
                    >

                        <span class="student-learning-lesson-icon">

                            <?php if ($done): ?>

                                <i class="fa-solid fa-circle-check"></i>

                            <?php else: ?>

                                <i class="fa-regular fa-circle-play"></i>

                            <?php endif; ?>

                        </span>


                        <span class="student-learning-lesson-info">

                            <strong>
                                <?= e($lesson['title']) ?>
                            </strong>

                            <small>
                                <?= (int) $lesson['duration_minutes'] ?> min
                            </small>

                        </span>

                    </a>

                <?php endforeach; ?>

            </div>

        <?php endforeach; ?>

    </aside>

</div>


<?php require __DIR__ . '/../_footer.php'; ?>
