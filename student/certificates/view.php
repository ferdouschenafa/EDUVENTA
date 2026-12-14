
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('student');

$pdo = auth_db();

$student = current_user();
$studentId = (int) $student['id'];

/*
|--------------------------------------------------------------------------
| Vérifier l'identifiant du certificat
|--------------------------------------------------------------------------
*/

$certificateId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$certificateId || $certificateId <= 0) {
    auth_redirect('student/certificates/index.php');
}

/*
|--------------------------------------------------------------------------
| Récupérer le certificat
| Vérifier qu'il appartient à l'étudiant connecté
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        cert.id,
        cert.certificate_code,
        cert.issued_at,

        c.title AS course_title,

        teacher.first_name AS teacher_first_name,
        teacher.last_name AS teacher_last_name,

        student.first_name AS student_first_name,
        student.last_name AS student_last_name

    FROM certificates cert

    INNER JOIN enrollments e
        ON e.id = cert.enrollment_id

    INNER JOIN courses c
        ON c.id = e.course_id

    INNER JOIN users teacher
        ON teacher.id = c.teacher_id

    INNER JOIN users student
        ON student.id = e.student_id

    WHERE cert.id = ?
      AND e.student_id = ?

    LIMIT 1
");

$stmt->execute([
    $certificateId,
    $studentId
]);

$certificate = $stmt->fetch(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Refuser l'accès si le certificat n'existe pas
| ou ne appartient pas à l'étudiant connecté
|--------------------------------------------------------------------------
*/

if (!$certificate) {

    auth_flash(
        'error',
        'Certificat introuvable ou accès non autorisé.'
    );

    auth_redirect('student/certificates/index.php');
}

/*
|--------------------------------------------------------------------------
| Préparer les informations du certificat
|--------------------------------------------------------------------------
*/

$studentName = trim(
    $certificate['student_first_name'] . ' ' .
    $certificate['student_last_name']
);

$teacherName = trim(
    $certificate['teacher_first_name'] . ' ' .
    $certificate['teacher_last_name']
);

$issuedDate = date(
    'd/m/Y',
    strtotime($certificate['issued_at'])
);

?>

<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Certificat - EDUVENTA</title>

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 30px;
            background: #f3f4f8;
            font-family: Georgia, serif;
            color: #263047;
        }

        .certificate-actions {
            max-width: 1000px;
            margin: 0 auto 20px;
            display: flex;
            justify-content: space-between;
            gap: 12px;
        }

        .certificate-actions a,
        .certificate-actions button {
            padding: 12px 20px;
            border: none;
            border-radius: 8px;
            background: #6d5ce8;
            color: white;
            text-decoration: none;
            font-size: 14px;
            cursor: pointer;
        }

        .certificate-actions a:hover,
        .certificate-actions button:hover {
            background: #5544cf;
        }

        .certificate {
            max-width: 1000px;
            min-height: 680px;
            margin: auto;
            padding: 55px;
            background: white;
            border: 12px double #8c76db;
            text-align: center;
            position: relative;
        }

        .certificate-inner {
            border: 1px solid #e1d9f5;
            min-height: 540px;
            padding: 40px 25px;
        }

        .certificate-logo {
            font-family: Arial, sans-serif;
            color: #6d5ce8;
            font-size: 30px;
            font-weight: bold;
            letter-spacing: 3px;
        }

        .certificate-label {
            margin-top: 35px;
            color: #8b78c9;
            font-size: 13px;
            letter-spacing: 5px;
        }

        .certificate h1 {
            margin: 15px 0;
            font-size: 42px;
            color: #31304a;
        }

        .certificate-description {
            margin-top: 35px;
            font-size: 17px;
            line-height: 1.8;
        }

        .student-name {
            margin: 25px 0;
            font-size: 34px;
            color: #6d5ce8;
            font-weight: bold;
        }

        .course-name {
            margin: 25px auto;
            max-width: 700px;
            font-size: 25px;
            font-weight: bold;
            color: #303044;
        }

        .certificate-footer {
            margin-top: 55px;
            display: flex;
            justify-content: space-between;
            gap: 20px;
            font-size: 13px;
        }

        .certificate-code {
            margin-top: 35px;
            color: #777;
            font-family: Arial, sans-serif;
            font-size: 12px;
        }

      
@media print {

    @page {
        size: A4 landscape;
        margin: 5mm;
    }

    html,
    body {
        width: 287mm;
        height: 200mm;
        margin: 0 !important;
        padding: 0 !important;
        background: white;
        overflow: hidden;
    }

    .certificate-actions {
        display: none !important;
    }

    .certificate {
        width: 287mm;
        height: 200mm;
        min-height: 0;
        max-width: none;
        margin: 0;
        padding: 8mm;
        border: 8px double #8c76db;
        box-sizing: border-box;
        overflow: hidden;
        page-break-inside: avoid;
        break-inside: avoid;
    }

    .certificate-inner {
        width: 100%;
        height: 100%;
        min-height: 0;
        padding: 8mm 10mm;
        box-sizing: border-box;
        overflow: hidden;
    }

    .certificate-label {
        margin-top: 15px;
    }

    .certificate-description {
        margin-top: 15px;
        line-height: 1.4;
    }

    .student-name {
        margin: 15px 0;
        font-size: 30px;
    }

    .course-name {
        margin: 15px auto;
        font-size: 23px;
    }

    .certificate-footer {
        margin-top: 25px;
    }

    .certificate-code {
        margin-top: 18px;
    }

}


    </style>

</head>

<body>

    <div class="certificate-actions">

        <a href="<?= e(url('student/certificates/index.php')) ?>">
            <i class="fa-solid fa-arrow-left"></i>
            Retour aux certificats
        </a>

        <button type="button" onclick="window.print()">
            <i class="fa-solid fa-download"></i>
            Imprimer / Enregistrer en PDF
        </button>

    </div>

    <main class="certificate">

        <div class="certificate-inner">

            <div class="certificate-logo">
                EDUVENTA
            </div>

            <div class="certificate-label">
                CERTIFICAT DE RÉUSSITE
            </div>

            <h1>Certificat de formation</h1>

            <p class="certificate-description">
                Nous certifions que
            </p>

            <div class="student-name">
                <?= e($studentName) ?>
            </div>

            <p class="certificate-description">
                a terminé avec succès la formation :
            </p>

            <div class="course-name">
                <?= e($certificate['course_title']) ?>
            </div>

            <p class="certificate-description">
                Cette formation a été dispensée par
                <?= e($teacherName) ?>.
            </p>

            <div class="certificate-footer">

                <div>
                    <strong>Date de délivrance</strong>

                    <p>
                        <?= e($issuedDate) ?>
                    </p>
                </div>

                <div>
                    <strong>Enseignant</strong>

                    <p>
                        <?= e($teacherName) ?>
                    </p>
                </div>

            </div>

            <div class="certificate-code">

                Code de vérification :
                <?= e($certificate['certificate_code']) ?>

            </div>

        </div>

    </main>

</body>

</html>
