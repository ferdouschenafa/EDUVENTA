<?php
$sidebarUser = current_user();
?>
<aside class="sidebar" id="appSidebar">
    <a class="brand brand-sidebar" href="<?= e(url($sidebarRole . '/dashboard.php')) ?>">
        <span class="brand-mark">E</span>
        <span>EDUVENTA</span>
    </a>
    <div class="sidebar-caption"><?= e(ucfirst($sidebarRole)) ?> workspace</div>
    <nav class="sidebar-nav" aria-label="Navigation principale">
        <?php foreach ($sidebarItems as $item): ?>
            <a class="sidebar-link <?= ($activePage ?? '') === $item['path'] ? 'active' : '' ?>"
               href="<?= e(url($item['path'])) ?>">
                <span class="sidebar-icon"><?= e($item['icon']) ?></span>
                <span><?= e($item['label']) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
    <div class="sidebar-bottom">
        <div class="sidebar-user">
            <div class="avatar"><?= e(strtoupper(substr($sidebarUser['first_name'] ?? 'U', 0, 1))) ?></div>
            <div class="sidebar-user-info">
                <strong><?= e(full_name($sidebarUser ?? [])) ?></strong>
                <small><?= e(ucfirst($sidebarRole)) ?></small>
            </div>
        </div>
        <a class="sidebar-link logout-link" href="<?= e(url('auth/logout.php')) ?>">↪ <span>Déconnexion</span></a>
    </div>
</aside>
