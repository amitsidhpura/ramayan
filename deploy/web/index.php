<?php
// Entry point: login page, then the reading plan (or the cross-reference with ?page=xref).
require __DIR__ . '/auth.php';
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

if (isset($_GET['logout'])) {
    set_login_cookie(false);
    header('Location: ./');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['password'])) {
    if (password_verify((string) $_POST['password'], PASSWORD_HASH)) {
        set_login_cookie(true);
        header('Location: ./');
        exit;
    }
    sleep(2);   // slow down guessing
    $error = 'Wrong password.';
}

// Installed app (both pages): manifest, icons, theme colour, service worker.
const APP_HEAD = '<link rel="manifest" href="manifest.webmanifest">
<meta name="theme-color" content="#faf6f0" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#1b1714" media="(prefers-color-scheme: dark)">
<link rel="icon" href="icons/icon-192.png" sizes="192x192">
<link rel="apple-touch-icon" href="icons/apple-touch-icon.png">
<script>if ("serviceWorker" in navigator) navigator.serviceWorker.register("sw.js");</script>
';
// In the installed app, a PDF link opens in the app's own viewer (viewer.php) instead of a browser tab;
// coming back, the plan returns to where it was scrolled.
const APP_PLAN = '<script>(function () {
  if (!(matchMedia("(display-mode: standalone)").matches || navigator.standalone)) return;
  document.addEventListener("click", function (e) {
    var a = e.target.closest && e.target.closest("a[href]"); if (!a) return;
    var h = a.getAttribute("href"), m = h.match(/^file\\.php\\?f=([^#]+\\.pdf)(?:#page=(\\d+))?$/); if (!m) return;
    e.preventDefault();
    sessionStorage.setItem("plan-back", JSON.stringify({ p: location.pathname + location.search, h: h, top: a.getBoundingClientRect().top }));
    location.href = "viewer.php?f=" + encodeURIComponent(m[1]) + (m[2] ? "#page=" + m[2] : "");
  }, true);
  var back = JSON.parse(sessionStorage.getItem("plan-back") || "null"), n = 0;
  if (!back || back.p !== location.pathname + location.search) return;
  sessionStorage.removeItem("plan-back");
  (function find() {   // the plan is drawn after its progress loads: wait for the link, unfold its book card, put it back where it was
    var a = [].find.call(document.querySelectorAll("a[href]"), function (x) { return x.getAttribute("href") === back.h; });
    if (!a) { if (++n < 60) setTimeout(find, 50); return; }
    for (var d = a.closest("details"); d; d = d.parentElement && d.parentElement.closest("details")) d.open = true;
    scrollTo(0, scrollY + a.getBoundingClientRect().top - back.top);
  })();
})();</script>
';

if (!is_logged_in()) { ob_start(); ?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow"><title>Rāmāyaṇa — sign in</title>
<style>
  body { margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center; background:#fbf8f2; color:#2b2620; font:16px/1.5 Georgia, serif; }
  form { background:#fff; border:1px solid #e6ddcf; border-radius:12px; padding:28px 30px; width:min(320px, 86vw); }
  h1 { font-size:1.4rem; font-weight:normal; color:#9a3f12; margin:0 0 16px; }
  input { width:100%; box-sizing:border-box; font:inherit; padding:8px 10px; border:1px solid #d9cdb9; border-radius:6px; }
  button { margin-top:12px; width:100%; font:inherit; padding:8px; border:0; border-radius:6px; background:#b4541f; color:#fff; cursor:pointer; }
  .err { color:#b4541f; font-size:.9rem; margin-top:10px; }
</style></head><body>
<form method="post"><h1>Rāmāyaṇa</h1>
  <input type="password" name="password" placeholder="Password" autofocus autocomplete="current-password">
  <button type="submit">Sign in</button>
  <?php if ($error) echo '<div class="err">' . htmlspecialchars($error) . '</div>'; ?>
</form></body></html>
<?php echo str_replace('</head>', APP_HEAD . '</head>', ob_get_clean()); exit; }

$page = ($_GET['page'] ?? '') === 'xref' ? 'cross-reference.html' : 'reading-plan.html';
$html = file_get_contents(__DIR__ . '/' . $page);
if ($page === 'cross-reference.html') {
    $html = str_replace(['href="sources/', 'href="reading-plan.html"'], ['href="file.php?f=sources/', 'href="./"'], $html);
} else {
    // tell the page it runs on the server: progress via api.php, files via file.php
    $html = str_replace('<script>', "<script>window.RAMAYANA_SERVER = true;</script>\n<script>", $html);
    $html = str_replace('</main>', '<p class="note" style="margin-top:8px"><a href="?logout=1">Sign out</a></p></main>', $html);
}
$html = str_replace('</head>', APP_HEAD . APP_PLAN . '</head>', $html);
header('Content-Type: text/html; charset=utf-8');
echo $html;
