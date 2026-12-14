
<?php

require_once dirname(__DIR__) . '/includes/site_settings.php';

$siteName = site_setting('site_name', APP_NAME);

?>

        </main>

        <footer class="admin-footer">

            <span>
                &copy; <?= date('Y') ?> <?= e($siteName) ?>
            </span>

            <span>
                Administration de la plateforme
            </span>

        </footer>

    </div>

</div>

<script src="<?= e(url('assets/js/main.js')) ?>"></script>
<script src="<?= e(url('assets/js/admin.js')) ?>"></script>

</body>
</html>
