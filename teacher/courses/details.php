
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

/* Sections et nombre de leçons */
$stmt = $pdo->prepare("
    SELECT s.*,
           COUNT(l.id) AS lessons_count
    FROM course_sections s
    LEFT JOIN lessons l ON l.section_id = s.id
    WHERE s.course_id = ?
    GROUP BY s.id
    ORDER BY s.sort_order, s.id
");

$stmt->execute([$courseId]);
$sections = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* Statistiques des évaluations */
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

/* Liste des évaluations des étudiants */
$stmt = $pdo->prepare("
    SELECT
        r.rating,
        r.comment,
        r.created_at,
        u.first_name,
        u.last_name
    FROM reviews r
    INNER JOIN users u ON u.id = r.student_id
    WHERE r.course_id = ?
      AND r.status = 'visible'
    ORDER BY r.created_at DESC
");

$stmt->execute([$courseId]);
$reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Détails du cours';
$activePage = 'courses';

require dirname(__DIR__) . '/_header.php';

?>

<div class="teacher-page-intro">
    <div>
        <h2><?= e($course['title']) ?></h2>
        <p>Consultez et gérez le contenu de cette formation.</p>
    </div>

    <a href="<?= e(url('teacher/courses/index.php')) ?>"
       class="teacher-btn teacher-btn-light">
        Retour aux cours
    </a>
</div>

<?php if (isset($_GET['created'])): ?>
    <div class="teacher-alert teacher-alert-success">
        Le cours a été créé avec succès.
    </div>
<?php endif; ?>

<?php if (isset($_GET['updated'])): ?>
    <div class="teacher-alert teacher-alert-success">
        Les informations du cours ont été mises à jour.
    </div>
<?php endif; ?>

<!-- Informations du cours -->
<section class="teacher-panel">

    <div class="teacher-panel-header">
        <div>
            <h2>Informations du cours</h2>
            <p>Informations générales de votre formation.</p>
        </div>

        <?php if (in_array($course['status'], ['draft', 'rejected'], true)): ?>
            <a href="<?= e(url('teacher/courses/edit.php?id=' . $courseId)) ?>"
               class="teacher-btn teacher-btn-primary">
                Modifier le cours
            </a>
        <?php endif; ?>
    </div>

    <?php if (!empty($course['cover_image'])): ?>
        <img src="<?= e(url($course['cover_image'])) ?>"
             alt="Couverture du cours"
             style="width:100%;max-height:260px;object-fit:cover;border-radius:10px;margin-bottom:20px;">
    <?php endif; ?>

    <h2><?= e($course['title']) ?></h2>

    <p><?= nl2br(e($course['description'] ?? 'Aucune description.')) ?></p>

    <div class="teacher-info-grid">

        <p>
            <strong>Catégorie :</strong>
            <?= e($course['category_name'] ?? 'Sans catégorie') ?>
        </p>

        <p>
            <strong>Niveau :</strong>
            <?= e($course['level']) ?>
        </p>

        <p>
            <strong>Langue :</strong>
            <?= e($course['language']) ?>
        </p>

        <p>
            <strong>Prix :</strong>
            <?= $course['is_free'] ? 'Gratuit' : e($course['price']) . ' DA' ?>
        </p>

        <p>
            <strong>Statut :</strong>
            <?= e($course['status']) ?>
        </p>

    </div>

    <a href="<?= e(url('teacher/courses/preview.php?id=' . $courseId)) ?>"
       class="teacher-btn teacher-btn-light">
        Prévisualiser le cours
    </a>

</section>

<!-- Évaluations des étudiants -->
<section class="teacher-panel">

    <div class="teacher-panel-header">
        <div>
            <h2>
                <i class="fa-solid fa-star" style="color:#f5a623;"></i>
                Évaluations des étudiants
            </h2>

            <p>Consultez les notes et les commentaires laissés par vos étudiants.</p>
        </div>
    </div>

    <!-- Résumé des évaluations -->
    <div style="display:flex;align-items:center;gap:25px;flex-wrap:wrap;padding:20px;background:#f8f9fc;border-radius:12px;margin-bottom:20px;">

        <div>
            <div style="font-size:32px;font-weight:700;color:#344054;">
                <?= number_format((float) $reviewStats['average_rating'], 1, ',', ' ') ?>/5
            </div>

            <div style="color:#f5a623;font-size:18px;">
                <?php
                $roundedRating = (int) round((float) $reviewStats['average_rating']);
                ?>

                <?php for ($i = 1; $i <= 5; $i++): ?>
                    <i class="<?= $i <= $roundedRating ? 'fa-solid' : 'fa-regular' ?> fa-star"></i>
                <?php endfor; ?>
            </div>

            <small style="color:#667085;">Note moyenne</small>
        </div>

        <div>
            <strong style="font-size:24px;color:#344054;">
                <?= (int) $reviewStats['total_reviews'] ?>
            </strong>

            <p style="margin:4px 0 0;color:#667085;">
                Évaluation(s)
            </p>
        </div>

    </div>

    <?php if (empty($reviews)): ?>

        <div class="teacher-empty">
            <i class="fa-regular fa-comment"></i>
            <p>Aucun étudiant n'a encore évalué ce cours.</p>
        </div>

    <?php else: ?>

        <?php foreach ($reviews as $review): ?>

            <div style="padding:18px;border:1px solid #eaecf0;border-radius:12px;margin-bottom:14px;">

                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:15px;flex-wrap:wrap;">

                    <div>
                        <strong style="color:#344054;">
                            <?= e($review['first_name'] . ' ' . $review['last_name']) ?>
                        </strong>

                        <div style="color:#f5a623;margin-top:6px;">

                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <i class="<?= $i <= (int) $review['rating'] ? 'fa-solid' : 'fa-regular' ?> fa-star"></i>
                            <?php endfor; ?>

                            <span style="color:#667085;font-size:13px;margin-left:5px;">
                                <?= (int) $review['rating'] ?>/5
                            </span>

                        </div>
                    </div>

                    <small style="color:#98a2b3;">
                        <?= e(date('d/m/Y', strtotime($review['created_at']))) ?>
                    </small>

                </div>

                <?php if (!empty($review['comment'])): ?>

                    <p style="margin:14px 0 0;color:#475467;line-height:1.7;">
                        <?= nl2br(e($review['comment'])) ?>
                    </p>

                <?php else: ?>

                    <p style="margin:14px 0 0;color:#98a2b3;font-style:italic;">
                        Aucun commentaire écrit.
                    </p>

                <?php endif; ?>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</section>

<!-- Contenu du cours -->
<section class="teacher-panel">

    <div class="teacher-panel-header">
        <div>
            <h2>Contenu du cours</h2>
            <p><?= count($sections) ?> section(s)</p>
        </div>

        <a href="<?= e(url('teacher/lessons/index.php?course_id=' . $courseId)) ?>"
           class="teacher-btn teacher-btn-primary">
            Gérer les leçons
        </a>
    </div>

    <?php if (!$sections): ?>

        <div class="teacher-empty">
            Aucune section n'a encore été créée pour ce cours.
        </div>

    <?php else: ?>

        <?php foreach ($sections as $section): ?>

            <div style="padding:17px;border:1px solid #eaecf0;border-radius:10px;margin-bottom:12px;">

                <strong><?= e($section['title']) ?></strong>

                <p><?= e($section['description'] ?? '') ?></p>

                <small><?= (int) $section['lessons_count'] ?> leçon(s)</small>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</section>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
