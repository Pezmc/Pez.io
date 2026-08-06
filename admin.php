<?php
/**
 * Tiny admin panel for links.txt. Writes the file, then commits and pushes so
 * the server working tree stays clean and `git pull` keeps fast-forwarding.
 *
 * Auth is a single password hash in .admin-password (never committed). No
 * password file means no panel — it fails closed rather than open.
 */

require __DIR__ . '/shortener.php';

define('PASSWORD_FILE', __DIR__ . '/.admin-password');

session_set_cookie_params([
  'httponly' => true,
  'samesite' => 'Strict',
  'secure' => !empty($_SERVER['HTTPS']),
]);
session_start();

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

// Reached as /admin or /admin.php; redirect back to whichever was used so the
// address bar doesn't change under the user. Anything else redirects to the
// canonical path rather than echoing the request back into a Location header.
$requestPath = strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?');
$selfPath = preg_match('#^/admin(\.php)?/?$#', $requestPath) ? $requestPath : '/admin.php';

$passwordHash = is_readable(PASSWORD_FILE) ? trim(file_get_contents(PASSWORD_FILE)) : '';
$loggedIn = !empty($_SESSION['shortener_admin']);
$notice = null;
$error = null;
$gitOutput = null;

if ($passwordHash === '') {
  renderPage(
    'Setup needed',
    '<p>No <code>.admin-password</code> file on the server, so the panel is disabled.</p>' .
      '<p>Create one over SSH, from the site directory:</p>' .
      '<pre>php -r \'echo password_hash("your-password", PASSWORD_DEFAULT), "\n";\' > .admin-password</pre>',
  );
  exit();
}

// --- Auth ---------------------------------------------------------------

if (isset($_POST['action']) && $_POST['action'] === 'login') {
  if (password_verify(isset($_POST['password']) ? $_POST['password'] : '', $passwordHash)) {
    session_regenerate_id(true);
    $_SESSION['shortener_admin'] = true;
    header('Location: ' . $selfPath);
    exit();
  }

  sleep(1); // Token slowdown on a single-user panel.
  $error = 'Wrong password.';
}

if (isset($_GET['logout'])) {
  $_SESSION = [];
  session_destroy();
  header('Location: ' . $selfPath);
  exit();
}

if (!$loggedIn) {
  renderPage(
    'Sign in',
    ($error ? '<p class="error">' . htmlspecialchars($error) . '</p>' : '') .
      '<form method="post">' .
      '<input type="hidden" name="action" value="login" />' .
      '<p><input type="password" name="password" placeholder="Password" autofocus /></p>' .
      '<p><button type="submit">Sign in</button></p>' .
      '</form>',
  );
  exit();
}

// --- Writes -------------------------------------------------------------

if (!empty($_SESSION['csrf'])) {
  $csrf = $_SESSION['csrf'];
} else {
  $csrf = bin2hex(random_bytes(16));
  $_SESSION['csrf'] = $csrf;
}

$action = isset($_POST['action']) ? $_POST['action'] : '';

if ($action === 'save' || $action === 'delete') {
  if (!hash_equals($csrf, isset($_POST['csrf']) ? $_POST['csrf'] : '')) {
    $error = 'Session expired, please try again.';
  } else {
    $slug = normaliseSlug(isset($_POST['slug']) ? $_POST['slug'] : '');

    if ($action === 'delete') {
      if (deleteLink($slug)) {
        $notice = 'Deleted /' . $slug;
        $gitOutput = gitSync('🔗 Remove short link: ' . $slug);
      } else {
        $error = 'Could not write links.txt — check file permissions.';
      }
    } else {
      $url = trim(isset($_POST['url']) ? $_POST['url'] : '');
      $error = slugProblem($slug) ?: urlProblem($url);

      if ($error === null) {
        if (saveLink($slug, $url)) {
          $notice = 'Saved /' . $slug;
          $gitOutput = gitSync('🔗 Short link: ' . $slug);
        } else {
          $error = 'Could not write links.txt — check file permissions.';
        }
      }
    }
  }
}

// --- Git ----------------------------------------------------------------

/**
 * Commit and push links.txt. Best effort: the file is already saved and
 * serving by this point, so a git failure is reported, not fatal.
 */
function gitSync($message)
{
  if (!function_exists('exec')) {
    return 'exec() is disabled in PHP — links.txt was saved but not committed.';
  }

  $dir = escapeshellarg(__DIR__);
  $file = escapeshellarg(LINKS_FILE);
  $log = '';

  $run = function ($command) use (&$log) {
    $output = [];
    $status = 1;
    exec($command . ' 2>&1', $output, $status);
    $log .= implode("\n", $output) . "\n";

    return $status;
  };

  $failed = "\n\n(step failed: links.txt is saved and live, but not pushed)";

  if ($run("git -C $dir add $file") !== 0) {
    return trim($log) . $failed;
  }

  // Re-saving an unchanged link stages nothing, and `git commit` would then
  // exit non-zero. Ask git directly rather than matching its wording, which
  // varies by situation and locale.
  exec("git -C $dir diff --cached --quiet -- $file", $ignored, $hasStagedChanges);

  if ($hasStagedChanges !== 0 && $run("git -C $dir commit -m " . escapeshellarg($message)) !== 0) {
    return trim($log) . $failed;
  }

  if ($run("git -C $dir push") !== 0) {
    return trim($log) . $failed;
  }

  return trim($log);
}

// --- UI -----------------------------------------------------------------

$links = parseLinks();
$rows = '';

foreach ($links as $slug => $url) {
  $rows .=
    '<tr>' .
    '<td><a href="/' . rawurlencode($slug) . '">/' . htmlspecialchars($slug) . '</a></td>' .
    '<td class="target"><a href="' . htmlspecialchars($url) . '">' . htmlspecialchars($url) . '</a></td>' .
    '<td>' .
    '<form method="post" onsubmit="return confirm(\'Delete /' . htmlspecialchars($slug, ENT_QUOTES) . '?\')">' .
    '<input type="hidden" name="action" value="delete" />' .
    '<input type="hidden" name="csrf" value="' . htmlspecialchars($csrf) . '" />' .
    '<input type="hidden" name="slug" value="' . htmlspecialchars($slug) . '" />' .
    '<button type="submit">Delete</button>' .
    '</form>' .
    '</td>' .
    '</tr>';
}

if ($rows === '') {
  $rows = '<tr><td colspan="3">No links yet.</td></tr>';
}

$body = '';

if ($notice) {
  $body .= '<p class="notice">' . htmlspecialchars($notice) . '</p>';
}
if ($error) {
  $body .= '<p class="error">' . htmlspecialchars($error) . '</p>';
}
if ($gitOutput) {
  $body .= '<pre>' . htmlspecialchars($gitOutput) . '</pre>';
}

$body .=
  '<form method="post" class="add">' .
  '<input type="hidden" name="action" value="save" />' .
  '<input type="hidden" name="csrf" value="' . htmlspecialchars($csrf) . '" />' .
  '<p>' .
  '<span class="prefix">pez.io/</span>' .
  '<input type="text" name="slug" placeholder="slug" autofocus />' .
  '<input type="url" name="url" placeholder="https://destination" />' .
  '<button type="submit">Save</button>' .
  '</p>' .
  '<p class="hint">An existing slug is updated in place.</p>' .
  '</form>' .
  '<table><tr><th>Short</th><th>Goes to</th><th></th></tr>' . $rows . '</table>' .
  '<p class="hint"><a href="?logout=1">Sign out</a></p>';

renderPage('Short links', $body);

function renderPage($heading, $body)
{
  header('Content-Type: text/html; charset=utf-8');
  ?>
<!DOCTYPE html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="robots" content="noindex, nofollow" />
    <title>Pez.io - <?php echo htmlspecialchars($heading); ?></title>
    <style>
      body { font: 16px/1.5 -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
             margin: 0; padding: 2rem 1rem; background: #f7f7f7; color: #222; }
      main { max-width: 46rem; margin: 0 auto; background: #fff; padding: 1.5rem 2rem 2rem;
             border-radius: 6px; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1); }
      h1 { margin: 0 0 1.5rem; font-size: 1.4rem; }
      input, button { font: inherit; padding: 0.45rem 0.6rem; border: 1px solid #ccc;
                      border-radius: 4px; }
      input[type='text'] { width: 10rem; border-radius: 0 4px 4px 0; margin-left: -1px; }
      input[type='url'], input[type='password'] { width: 18rem; }
      button { background: #2d7ff9; border-color: #2d7ff9; color: #fff; cursor: pointer; }
      .add .prefix { color: #888; }
      .add p { display: flex; align-items: center; gap: 0.4rem; flex-wrap: wrap; }
      table { width: 100%; border-collapse: collapse; margin: 1.5rem 0; }
      th, td { text-align: left; padding: 0.5rem 0.5rem 0.5rem 0; border-bottom: 1px solid #eee;
               vertical-align: middle; }
      th { font-size: 0.8rem; text-transform: uppercase; color: #888; letter-spacing: 0.04em; }
      td form { margin: 0; }
      td button { background: none; border: none; color: #c0392b; padding: 0; }
      .target { word-break: break-all; font-size: 0.9rem; }
      .notice { background: #e8f5e9; border-left: 3px solid #43a047; padding: 0.6rem 0.8rem; }
      .error { background: #fdecea; border-left: 3px solid #c0392b; padding: 0.6rem 0.8rem; }
      .hint { color: #888; font-size: 0.85rem; }
      pre { background: #f4f4f4; padding: 0.8rem; border-radius: 4px; overflow-x: auto;
            font-size: 0.8rem; white-space: pre-wrap; }
      a { color: #2d7ff9; }
    </style>
  </head>

  <body>
    <main>
      <h1><?php echo htmlspecialchars($heading); ?></h1>
      <?php echo $body; ?>
    </main>
  </body>
</html>
<?php
}
