
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('teacher');

$pdo = auth_db();
$teacherId = (int) current_user()['id'];

$courseId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$courseId) {
    auth_redirect('teacher/courses/index.php');
}

$stmt = $pdo->prepare("
    SELECT c.*, cat.name AS category_name
    FROM courses c
    LEFT JOIN categories cat ON cat.id = c.category_id
    WHERE c.id = ? AND c.teacher_id = ?
    LIMIT 1
");
$stmt->execute([$courseId, $teacherId]);
$course = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$course) {
    auth_flash('error', 'Cours introuvable.');
    auth_redirect('teacher/courses/index.php');
}

$stmt = $pdo->prepare("
    SELECT s.id, s.title AS section_title,
           s.description AS section_description,
           l.id AS lesson_id,
           l.title AS lesson_title,
           l.description AS lesson_description,
           l.duration_minutes,
           l.is_preview,
           l.status AS lesson_status
    FROM course_sections s
    LEFT JOIN lessons l ON l.section_id = s.id
    WHERE s.course_id = ?
    ORDER BY s.sort_order, s.id, l.sort_order, l.id
");
$stmt->execute([$courseId]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$sections = [];

foreach ($rows as $row) {
    $sectionId = $row['id'];

    if (!isset($sections[$sectionId])) {
        $sections[$sectionId] = [
            'title' => $row['section_title'],
            'description' => $row['section_description'],
            'lessons' => []
        ];
    }

    if ($row['lesson_id']) {
        $sections[$sectionId]['lessons'][] = $row;
    }
}

$pageTitle = 'Prévisualisation du cours';
$activePage = 'courses';

require dirname(__DIR__) . '/_header.php';

?>

<div class="teacher-page-intro">
    <div>
        <h2>Prévisualisation</h2>
        <p>Aperçu de votre formation avant sa publication.</p>
    </div>

    <a href="<?= e(url('teacher/courses/details.php?id=' . $courseId)) ?>"
       class="teacher-btn teacher-btn-light">
        Retour au cours
    </a>
</div>

<section class="teacher-panel">

    <?php if (!empty($course['cover_image'])): ?>
        <img src="<?= e(url($course['cover_image'])) ?>"
             alt="Couverture du cours"
             style="width:100%;max-height:320px;object-fit:cover;border-radius:12px;margin-bottom:24px;">
    <?php endif; ?>

    <span class="teacher-status teacher-status-<?= e($course['status']) ?>">
        <?= e(ucfirst($course['status'])) ?>
    </span>

    <h2><?= e($course['title']) ?></h2>

    <p><?= e($course['short_description'] ?? '') ?></p>

    <p><?= nl2br(e($course['description'] ?? 'Aucune description disponible.')) ?></p>

    <div class="teacher-info-grid">
        <p><strong>Catégorie :</strong> <?= e($course['category_name'] ?? 'Sans catégorie') ?></p>
        <p><strong>Niveau :</strong> <?= e($course['level']) ?></p>
        <p><strong>Langue :</strong> <?= e($course['language']) ?></p>
        <p><strong>Tarif :</strong> <?= $course['is_free'] ? 'Gratuit' : e($course['price']) . ' DA' ?></p>
    </div>

</section>

<section class="teacher-panel">

    <div class="teacher-panel-header">
        <div>
            <h2>Programme du cours</h2>
            <p>Sections et leçons enregistrées.</p>
        </div>
    </div>

    <?php if (!$sections): ?>

        <div class="teacher-empty">
            Le programme de ce cours est encore vide.
        </div>

    <?php else: ?>

        <?php foreach ($sections as $section): ?>

            <div style="padding:20px;margin-bottom:15px;border:1px solid #eaecf0;border-radius:11px;">

                <h3><?= e($section['title']) ?></h3>

                <p><?= e($section['description'] ?? '') ?></p>

                <?php if (!$section['lessons']): ?>

                    <div class="teacher-empty">Aucune leçon dans cette section.</div>

                <?php else: ?>

                    <?php foreach ($section['lessons'] as $lesson): ?>
                        <div style="display:flex;justify-content:space-between;gap:15px;padding:13px 0;border-top:1px solid #f0f1f5;">
                            <div>
                                <strong><?= e($lesson['lesson_title']) ?></strong>
                                <p><?= e($lesson['lesson_description'] ?? '') ?></p>
                            </div>

                            <small>
                                <?= (int) $lesson['duration_minutes'] ?> min
                                <?= $lesson['is_preview'] ? ' · Aperçu gratuit' : '' ?>
                            </small>
                        </div>
                    <?php endforeach; ?>

                <?php endif; ?>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</section>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
