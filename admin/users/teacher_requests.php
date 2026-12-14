
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('admin');

$pdo = auth_db();

$pageTitle = 'Demandes enseignants';
$activePage = 'teacher_requests';

$stmt = $pdo->query(
    "SELECT id, first_name, last_name, email,
            phone, specialty, bio, created_at
     FROM users
     WHERE role = 'teacher'
       AND status = 'pending'
     ORDER BY created_at ASC"
);

$requests = $stmt->fetchAll();

require dirname(__DIR__) . '/_header.php';

?>

<section class="admin-page-intro">
    <div>
        <h2>Demandes d'inscription des enseignants</h2>
        <p>
            Examinez les candidatures avant d'autoriser l'accès à l'espace enseignant.
        </p>
    </div>

    <span class="result-count">
        <?= count($requests) ?> demande(s)
    </span>
</section>


<section class="admin-panel">

    <?php if ($requests): ?>

        <div class="teacher-request-list">

            <?php foreach ($requests as $request): ?>

                <article class="teacher-request-card">

                    <div class="request-avatar">
                        <?= e(strtoupper(substr($request['first_name'], 0, 1))) ?>
                    </div>

                    <div class="request-main">

                        <div class="request-heading">
                            <div>
                                <h3>
                                    <?= e($request['first_name'] . ' ' . $request['last_name']) ?>
                                </h3>

                                <p><?= e($request['email']) ?></p>
                            </div>

                            <span class="status-badge status-pending">
                                En attente
                            </span>
                        </div>

                        <div class="request-information">

                            <div>
                                <span>Spécialité</span>
                                <strong>
                                    <?= e($request['specialty'] ?: 'Non renseignée') ?>
                                </strong>
                            </div>

                            <div>
                                <span>Téléphone</span>
                                <strong>
                                    <?= e($request['phone'] ?: 'Non renseigné') ?>
                                </strong>
                            </div>

                            <div>
                                <span>Date de demande</span>
                                <strong>
                                    <?= e(date('d/m/Y', strtotime($request['created_at']))) ?>
                                </strong>
                            </div>

                        </div>

                        <?php if (!empty($request['bio'])): ?>
                            <div class="request-bio">
                                <strong>Présentation</strong>
                                <p><?= nl2br(e($request['bio'])) ?></p>
                            </div>
                        <?php endif; ?>

                        <div class="request-actions">

                            <form method="POST"
                                  action="<?= e(url('admin/users/approve_teacher.php')) ?>">

                                <input type="hidden" name="_csrf"
                                       value="<?= e(auth_csrf_token()) ?>">

                                <input type="hidden" name="user_id"
                                       value="<?= (int) $request['id'] ?>">

                                <button type="submit"
                                        class="admin-btn admin-btn-primary"
                                        onclick="return confirm('Approuver cette demande enseignant ?')">
                                    Approuver
                                </button>

                            </form>

                            <form method="POST"
                                  action="<?= e(url('admin/users/reject_teacher.php')) ?>">

                                <input type="hidden" name="_csrf"
                                       value="<?= e(auth_csrf_token()) ?>">

                                <input type="hidden" name="user_id"
                                       value="<?= (int) $request['id'] ?>">

                                <button type="submit"
                                        class="admin-btn admin-btn-danger"
                                        onclick="return confirm('Refuser cette demande ?')">
                                    Refuser
                                </button>

                            </form>

                        </div>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <div class="empty-state empty-state-large">
            <h3>Aucune demande en attente</h3>
            <p>Les nouvelles candidatures apparaîtront ici.</p>
        </div>

    <?php endif; ?>

</section>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
