<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('admin');

$pdo = auth_db();
$pageTitle = 'Messages du formulaire de contact';
$activePage = 'contact_messages';
$errors = [];

// Mettre à jour le statut d'un message reçu depuis la page Contact.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();

        $messageId = (int) ($_POST['message_id'] ?? 0);
        $action = (string) ($_POST['action'] ?? '');

        if ($messageId <= 0) {
            throw new RuntimeException('Message introuvable.');
        }

        if ($action === 'mark_read') {
            $stmt = $pdo->prepare("UPDATE contact_messages SET status = 'read' WHERE id = ?");
            $stmt->execute([$messageId]);
            set_flash('success', 'Le message a été marqué comme lu.');
        } elseif ($action === 'close') {
            $stmt = $pdo->prepare("UPDATE contact_messages SET status = 'closed' WHERE id = ?");
            $stmt->execute([$messageId]);
            set_flash('success', 'Le message a été clôturé.');
        } elseif ($action === 'reopen') {
            $stmt = $pdo->prepare("UPDATE contact_messages SET status = 'new' WHERE id = ?");
            $stmt->execute([$messageId]);
            set_flash('success', 'Le message a été réouvert.');
        } else {
            throw new RuntimeException('Action invalide.');
        }

        redirect('admin/contact_messages/index.php?id=' . $messageId);
    } catch (Throwable $e) {
        $errors[] = $e instanceof RuntimeException ? $e->getMessage() : 'Une erreur est survenue. Réessaie.';
    }
}

$search = trim((string) ($_GET['search'] ?? ''));
$filter = (string) ($_GET['filter'] ?? 'all');
$selectedId = (int) ($_GET['id'] ?? 0);

$where = [];
$params = [];

if ($search !== '') {
    $where[] = '(full_name LIKE ? OR email LIKE ? OR subject LIKE ? OR message LIKE ?)';
    $term = '%' . $search . '%';
    $params = [$term, $term, $term, $term];
}

if (in_array($filter, ['new', 'read', 'closed'], true)) {
    $where[] = 'status = ?';
    $params[] = $filter;
}

$sql = 'SELECT id, full_name, email, subject, message, status, created_at FROM contact_messages';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY CASE WHEN status = \'new\' THEN 0 WHEN status = \'read\' THEN 1 ELSE 2 END, created_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$contactMessages = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stats = $pdo->query("SELECT COUNT(*) AS total, SUM(status = 'new') AS new_count, SUM(status = 'read') AS read_count, SUM(status = 'closed') AS closed_count FROM contact_messages")
    ->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'new_count' => 0, 'read_count' => 0, 'closed_count' => 0];

$selectedMessage = null;
if ($selectedId > 0) {
    $stmt = $pdo->prepare('SELECT id, full_name, email, subject, message, status, created_at FROM contact_messages WHERE id = ? LIMIT 1');
    $stmt->execute([$selectedId]);
    $selectedMessage = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    // Ouvrir un nouveau message le marque automatiquement comme lu.
    if ($selectedMessage && $selectedMessage['status'] === 'new') {
        $pdo->prepare("UPDATE contact_messages SET status = 'read' WHERE id = ?")->execute([$selectedId]);
        $selectedMessage['status'] = 'read';
        foreach ($contactMessages as &$item) {
            if ((int) $item['id'] === $selectedId) {
                $item['status'] = 'read';
                break;
            }
        }
        unset($item);
        $stats['new_count'] = max(0, (int) $stats['new_count'] - 1);
        $stats['read_count'] = (int) $stats['read_count'] + 1;
    }
}

$statusLabels = [
    'new' => 'Nouveau',
    'read' => 'Lu',
    'replied' => 'Répondu',
    'closed' => 'Clôturé',
];

require dirname(__DIR__) . '/_header.php';
?>

<div class="admin-page contact-inbox-page">
    <?php if ($errors): ?>
        <div class="admin-alert admin-alert-error">
            <?php foreach ($errors as $error): ?>
                <p><?= e($error) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="contact-inbox-intro">
        <div>
            <span class="contact-inbox-eyebrow">BOÎTE DE RÉCEPTION DU SITE</span>
            <h2>Messages des visiteurs</h2>
            <p>Retrouve ici les messages envoyés depuis le formulaire public de contact.</p>
        </div>
        <span class="contact-inbox-total"><?= (int) $stats['total'] ?> message(s)</span>
    </div>

    <div class="admin-stats-grid contact-inbox-stats">
        <div class="admin-stat-card"><p>Total des messages</p><strong><?= (int) $stats['total'] ?></strong><span>Tous les messages reçus</span></div>
        <div class="admin-stat-card"><p>Nouveaux</p><strong><?= (int) $stats['new_count'] ?></strong><span>À consulter</span></div>
        <div class="admin-stat-card"><p>Lus</p><strong><?= (int) $stats['read_count'] ?></strong><span>Déjà consultés</span></div>
        <div class="admin-stat-card"><p>Clôturés</p><strong><?= (int) $stats['closed_count'] ?></strong><span>Demandes terminées</span></div>
    </div>

    <form class="contact-inbox-filters" method="get" action="<?= e(url('admin/contact_messages/index.php')) ?>">
        <input type="search" name="search" value="<?= e($search) ?>" placeholder="Rechercher un nom, email, sujet...">
        <select name="filter" aria-label="Filtrer les messages">
            <option value="all" <?= $filter === 'all' ? 'selected' : '' ?>>Tous les messages</option>
            <option value="new" <?= $filter === 'new' ? 'selected' : '' ?>>Nouveaux</option>
            <option value="read" <?= $filter === 'read' ? 'selected' : '' ?>>Lus</option>
            <option value="closed" <?= $filter === 'closed' ? 'selected' : '' ?>>Clôturés</option>
        </select>
        <button class="admin-btn admin-btn-primary" type="submit">Filtrer</button>
        <a class="admin-btn" href="<?= e(url('admin/contact_messages/index.php')) ?>">Réinitialiser</a>
    </form>

    <div class="contact-inbox-layout">
        <section class="contact-inbox-list">
            <div class="contact-inbox-list-heading"><h3>Boîte de réception</h3><span><?= count($contactMessages) ?> résultat(s)</span></div>
            <?php if (!$contactMessages): ?>
                <div class="contact-inbox-empty"><strong>Aucun message trouvé</strong><p>Les nouveaux messages envoyés depuis la page Contact apparaîtront ici.</p></div>
            <?php else: ?>
                <?php foreach ($contactMessages as $item): ?>
                    <?php $isSelected = (int) $item['id'] === $selectedId; ?>
                    <a class="contact-inbox-item <?= $isSelected ? 'is-selected' : '' ?> <?= $item['status'] === 'new' ? 'is-new' : '' ?>" href="<?= e(url('admin/contact_messages/index.php?id=' . (int) $item['id'] . '&filter=' . urlencode($filter) . '&search=' . urlencode($search))) ?>">
                        <span class="contact-inbox-item-top"><strong><?= e($item['full_name']) ?></strong><small><?= e(date('d/m/Y à H:i', strtotime($item['created_at']))) ?></small></span>
                        <span class="contact-inbox-item-email"><?= e($item['email']) ?></span>
                        <span class="contact-inbox-item-subject"><?= e($item['subject']) ?></span>
                        <span class="contact-inbox-item-bottom"><span class="contact-status status-<?= e($item['status']) ?>"><?= e($statusLabels[$item['status']] ?? $item['status']) ?></span><span>Ouvrir →</span></span>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <section class="contact-inbox-detail">
            <?php if (!$selectedMessage): ?>
                <div class="contact-inbox-empty contact-inbox-empty-detail"><span class="contact-inbox-empty-icon">✉</span><strong>Sélectionne un message</strong><p>Choisis un message dans la liste pour lire son contenu.</p></div>
            <?php else: ?>
                <div class="contact-inbox-detail-header">
                    <div><span class="contact-inbox-eyebrow">MESSAGE REÇU</span><h3><?= e($selectedMessage['subject']) ?></h3></div>
                    <span class="contact-status status-<?= e($selectedMessage['status']) ?>"><?= e($statusLabels[$selectedMessage['status']] ?? $selectedMessage['status']) ?></span>
                </div>
                <div class="contact-sender-card"><div class="contact-sender-avatar"><?= e(mb_strtoupper(mb_substr($selectedMessage['full_name'], 0, 1))) ?></div><div><strong><?= e($selectedMessage['full_name']) ?></strong><a href="mailto:<?= e($selectedMessage['email']) ?>"><?= e($selectedMessage['email']) ?></a></div><a class="contact-reply-link" href="mailto:<?= e($selectedMessage['email']) ?>?subject=<?= rawurlencode('Re: ' . $selectedMessage['subject']) ?>">Répondre par e-mail ↗</a></div>
                <div class="contact-message-date">Reçu le <?= e(date('d/m/Y à H:i', strtotime($selectedMessage['created_at']))) ?></div>
                <div class="contact-message-content"><?= nl2br(e($selectedMessage['message'])) ?></div>
                <div class="contact-message-actions">
                    <?php if ($selectedMessage['status'] === 'new'): ?>
                        <form method="post"><?= csrf_field() ?><input type="hidden" name="message_id" value="<?= (int) $selectedMessage['id'] ?>"><input type="hidden" name="action" value="mark_read"><button class="admin-btn" type="submit">Marquer comme lu</button></form>
                    <?php endif; ?>
                    <?php if ($selectedMessage['status'] !== 'closed'): ?>
                        <form method="post" onsubmit="return confirm('Clôturer ce message ?');"><?= csrf_field() ?><input type="hidden" name="message_id" value="<?= (int) $selectedMessage['id'] ?>"><input type="hidden" name="action" value="close"><button class="admin-btn admin-btn-primary" type="submit">Clôturer le message</button></form>
                    <?php else: ?>
                        <form method="post"><?= csrf_field() ?><input type="hidden" name="message_id" value="<?= (int) $selectedMessage['id'] ?>"><input type="hidden" name="action" value="reopen"><button class="admin-btn admin-btn-primary" type="submit">Réouvrir le message</button></form>
                    <?php endif; ?>
                </div>
                <p class="contact-inbox-note">Pour répondre au visiteur, utilise le bouton « Répondre par e-mail ». La réponse s'ouvre dans ton logiciel de messagerie.</p>
            <?php endif; ?>
        </section>
    </div>
</div>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
