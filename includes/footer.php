<?php

$currentYear = date('Y');

require_once __DIR__ . '/site_settings.php';

$siteName = site_setting('site_name', APP_NAME);
$contactEmail = site_setting('contact_email', '');

?>

    </main>

    <footer class="site-footer">

        <div class="container footer-inner">

            <span>
                &copy; <?= e($currentYear) ?>
                <?= e($siteName) ?>
            </span>

            <span>
                Apprendre. Progresser. Réussir.
            </span>

            <?php if ($contactEmail !== ''): ?>
                <a href="mailto:<?= e($contactEmail) ?>">
                    <?= e($contactEmail) ?>
                </a>
            <?php endif; ?>

        </div>

    </footer>

    <script src="<?= e(url('assets/js/main.js')) ?>"></script>

    <?php if (isset($extraJs) && is_array($extraJs)): ?>
        <?php foreach ($extraJs as $js): ?>
            <script src="<?= e(url($js)) ?>"></script>
        <?php endforeach; ?>
    <?php endif; ?>

</body>
</html>