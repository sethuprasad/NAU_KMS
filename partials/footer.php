<?php

declare(strict_types=1);

?>
</div><!-- /app-wrapper -->
<div id="toastContainer"></div>

<!-- app.js / api.js now load in partials/head.php — see comment there. -->

<?php if (!empty($pageScripts)): ?>
  <?php foreach ($pageScripts as $script): ?>
    <script src="<?= APP_URL ?>/assets/js/<?= htmlspecialchars($script) ?>"></script>
  <?php endforeach; ?>
<?php endif; ?>

<?php if (!empty($inlineScript)): ?>
  <script><?= $inlineScript ?></script>
<?php endif; ?>
</body>
</html>
