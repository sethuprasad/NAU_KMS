<?php

declare(strict_types=1);

use App\Helpers\Csrf;

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?= Csrf::metaTag() ?>

<title><?= htmlspecialchars($pageTitle ?? 'Dashboard', ENT_QUOTES, 'UTF-8') ?> — NAU KMS</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/kms.css">

<!--
  Loaded here (not in footer.php) deliberately: every data-driven page has
  its own inline <script> block at the bottom of <body> that calls the
  global API object immediately on load (e.g. loadKeys(1) in inventory.php).
  If api.js/app.js were only included in the footer, they'd be parsed AFTER
  those inline page scripts, so `API` would be undefined on first paint —
  the page would only start working once something (like the browser re-
  running the script after a filter change) gave api.js time to load. Both
  files only declare functions/globals and defer all DOM access to
  DOMContentLoaded, so loading them this early is safe.
-->
<script>const APP_URL = <?= json_encode(APP_URL) ?>;</script>
<script src="<?= APP_URL ?>/assets/js/app.js"></script>
<script src="<?= APP_URL ?>/assets/js/api.js"></script>
</head>
<body>
<div class="app-wrapper">
