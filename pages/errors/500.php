<?php
// Deliberately minimal: this page is included directly by config.php's
// global exception handler as a last resort (e.g. after a DB failure), so
// it avoids calling into Auth/DB/models that might themselves be the thing
// that just failed. No require_once config.php here on purpose — if we
// were reached via the exception handler, config.php already ran (however
// far it got); if reached some other way, APP_URL may be undefined, so a
// relative link is used instead of relying on the constant.
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>500 — Something Went Wrong — NAU KMS</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<style>
  body{margin:0;font-family:'Inter','Segoe UI',system-ui,sans-serif;background:linear-gradient(135deg,#002548 0%,#003865 55%,#004f8b 100%);min-height:100vh;display:flex;align-items:center;justify-content:center;}
  .card{background:rgba(255,255,255,.97);border-radius:20px;padding:48px 44px;max-width:440px;width:100%;text-align:center;box-shadow:0 25px 60px rgba(0,0,0,.25);}
  h2{margin:0 0 8px;color:#1a2533;font-size:1.35rem;}
  p{color:#64748b;font-size:.875rem;margin:0 0 24px;line-height:1.5;}
  a{display:inline-flex;align-items:center;gap:8px;justify-content:center;padding:13px 20px;background:#003865;color:#fff;border-radius:6px;font-size:.9rem;font-weight:600;text-decoration:none;}
  a:hover{background:#002548;}
</style>
</head>
<body>
<div class="card">
  <div style="font-size:3.2rem;color:#ef4444;margin-bottom:12px;"><i class="bi bi-exclamation-octagon-fill"></i></div>
  <h2>Something Went Wrong</h2>
  <p>An unexpected error occurred. It's been logged, and IT has been notified.
     Please try again in a moment.</p>
  <a href="/"><i class="bi bi-house-fill"></i> Return Home</a>
</div>
</body>
</html>
