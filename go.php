<?php
/**
 * Tiny URL shortener. Everything that isn't a real file or directory is
 * rewritten here by .htaccess; we look the slug up in links.txt and bounce.
 */

require __DIR__ . '/shortener.php';

$target = lookupLink(isset($_GET['slug']) ? $_GET['slug'] : '');

if ($target !== null) {
  // 302, explicitly uncached: these are temporary and hand-edited, so a typo'd
  // destination must never stick in anyone's browser.
  header('Cache-Control: no-store, no-cache, must-revalidate');
  header('Pragma: no-cache');
  header('Location: ' . $target, true, 302);
  exit();
}

http_response_code(404);
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Pez.io - link not found</title>
    <link href="/assets/css/bootstrap.css" rel="stylesheet" />
    <link href="/assets/css/style.css" rel="stylesheet" />
  </head>

  <body>
    <div id="wrapper">
      <div class="container">
        <div class="row">
          <div class="col-sm-12">
            <h1>Pez.io</h1>
            <h2 class="subtitle">No short link here.</h2>
            <h3 class="subtitle"><a href="/">Back to pez.io</a></h3>
          </div>
        </div>
      </div>
    </div>
  </body>
</html>
