
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('student');

$pdo = auth_db();
$studentId = (int) current_user()['id'];

$pageTitle = 'Mes certificats';
$activePage = 'certificates';

/*
|--------------------------------------------------------------------------
| Récupérer les certificats de l'étudiant connecté
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        cert.id,
        cert.certificate_code,
        cert.issued_at,
        cert.file_path,
        c.id AS course_id,
        c.title AS course_title,
        u.first_name AS teacher_first_name,
        u.last_name AS teacher_last_name
    FROM certificates cert
    INNER JOIN enrollments e
        ON e.id = cert.enrollment_id
    INNER JOIN courses c
        ON c.id = e.course_id
    INNER JOIN users u
        ON u.id = c.teacher_id
    WHERE e.student_id = ?
    ORDER BY cert.issued_at DESC
");

$stmt->execute([$studentId]);

$certificates = $stmt->fetchAll(PDO::FETCH_ASSOC);

require __DIR__ . '/../_header.php';

?>

<div class="student-page-intro">

    <div>
        <h2>Mes certificats</h2>

        <p>
            Retrouvez les certificats obtenus après avoir terminé vos formations.
        </p>
    </div>

</div>

<section class="student-stats-grid">

    <article class="student-stat-card">

        <div class="student-stat-icon purple">
            <i class="fa-solid fa-award"></i>
        </div>

        <div>
            <span>Total des certificats</span>
            <strong><?= count($certificates) ?></strong>
            <small>Certificats obtenus</small>
        </div>

    </article>

</section>

<section class="student-catalog-section">

    <div class="student-section-heading">

        <div>
            <h2>Mes récompenses</h2>
            <p>Vos formations validées et leurs certificats.</p>
        </div>

    </div>

    <?php if (!$certificates): ?>

        <div class="student-empty-state">

            <i class="fa-solid fa-award"></i>

            <h3>Vous n'avez pas encore de certificat</h3>

            <p>
                Terminez vos formations pour pouvoir obtenir vos certificats
                lorsque ceux-ci seront délivrés.
            </p>

            <a
                href="<?= e(url('student/progress/index.php')) ?>"
                class="teacher-btn teacher-btn-primary"
            >
                Voir ma progression
            </a>

        </div>

    <?php else: ?>

        <div class="student-certificate-grid">

            <?php foreach ($certificates as $certificate): ?>

                <article class="student-certificate-card">

                    <div class="student-certificate-decoration">
                        <i class="fa-solid fa-award"></i>
                    </div>

                    <div class="student-certificate-content">

                        <span class="student-certificate-label">
                            CERTIFICAT DE RÉUSSITE
                        </span>

                        <h3>
                            <?= e($certificate['course_title']) ?>
                        </h3>

                        <p>
                            Délivré par
                            <?= e(
                                $certificate['teacher_first_name'] . ' ' .
                                $certificate['teacher_last_name']
                            ) ?>
                        </p>

                        <div class="student-certificate-code">

                            <small>Code du certificat</small>

                            <strong>
                                <?= e($certificate['certificate_code']) ?>
                            </strong>

                        </div>

                        <div class="student-certificate-date">

                            Délivré le
                            <?= e(date(
                                'd/m/Y',
                                strtotime($certificate['issued_at'])
                            )) ?>

                        </div>

                        <!--
                        Le certificat est généré directement par view.php.
                        Il n'est donc pas nécessaire d'avoir un fichier PDF
                        enregistré dans file_path.
                        -->

                        <a
                            href="<?= e(url(
                                'student/certificates/view.php?id=' .
                                (int) $certificate['id']
                            )) ?>"
                            target="_blank"
                            class="teacher-btn teacher-btn-primary"
                        >
                            <i class="fa-solid fa-download"></i>
                            Voir et télécharger le certificat
                        </a>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</section>

<?php require __DIR__ . '/../_footer.php'; ?>
