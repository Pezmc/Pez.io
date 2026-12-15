<?php
/**
 * Shared link-list handling for go.php (read) and admin.php (read/write).
 *
 * links.txt is the source of truth. Writes preserve comments and ordering so
 * the file stays hand-editable in git.
 */

define('LINKS_FILE', __DIR__ . '/links.txt');

function normaliseSlug($slug)
{
  return strtolower(trim(rawurldecode($slug), '/'));
}

function readLinkLines()
{
  if (!is_readable(LINKS_FILE)) {
    return [];
  }

  return file(LINKS_FILE, FILE_IGNORE_NEW_LINES);
}

/** Returns [slug => url], in file order. */
function parseLinks(?array $lines = null)
{
  $lines = $lines === null ? readLinkLines() : $lines;
  $links = [];

  foreach ($lines as $line) {
    $entry = parseLinkLine($line);
    if ($entry !== null) {
      $links[$entry[0]] = $entry[1];
    }
  }

  return $links;
}

/** [slug, url] for a data line, or null for blanks and comments. */
function parseLinkLine($line)
{
  $line = trim($line);
  if ($line === '' || $line[0] === '#') {
    return null;
  }

  $parts = preg_split('/\s+/', $line, 2);
  if (count($parts) < 2) {
    return null;
  }

  return [normaliseSlug($parts[0]), trim($parts[1])];
}

function lookupLink($slug)
{
  $slug = normaliseSlug($slug);
  if ($slug === '') {
    return null;
  }

  $links = parseLinks();

  return isset($links[$slug]) ? $links[$slug] : null;
}

function writeLinkLines(array $lines)
{
  $body = implode("\n", $lines);
  if (substr($body, -1) !== "\n") {
    $body .= "\n";
  }

  return file_put_contents(LINKS_FILE, $body, LOCK_EX) !== false;
}

/** Add a new link, or update the destination of an existing one. */
function saveLink($slug, $url)
{
  $slug = normaliseSlug($slug);
  $lines = readLinkLines();

  foreach ($lines as $i => $line) {
    $entry = parseLinkLine($line);
    if ($entry !== null && $entry[0] === $slug) {
      $lines[$i] = $slug . '  ' . $url;

      return writeLinkLines($lines);
    }
  }

  $lines[] = $slug . '  ' . $url;

  return writeLinkLines($lines);
}

function deleteLink($slug)
{
  $slug = normaliseSlug($slug);
  $lines = readLinkLines();
  $kept = [];

  foreach ($lines as $line) {
    $entry = parseLinkLine($line);
    if ($entry !== null && $entry[0] === $slug) {
      continue;
    }
    $kept[] = $line;
  }

  return writeLinkLines($kept);
}

/**
 * Slugs must be URL-safe, and must not shadow a real file or directory —
 * .htaccess only routes to go.php when neither exists, so those never resolve.
 */
function slugProblem($slug)
{
  if ($slug === '') {
    return 'Slug is required.';
  }

  if (!preg_match('/^[a-z0-9][a-z0-9._-]*$/', $slug)) {
    return 'Slug may only contain letters, numbers, dot, dash and underscore.';
  }

  if (file_exists(__DIR__ . '/' . $slug)) {
    return 'That name is taken by a real file on the site, so it would never redirect.';
  }

  // /admin is routed to the panel by .htaccess before the short-link catch-all.
  if (in_array($slug, ['admin'], true)) {
    return 'That name is reserved by the site, so it would never redirect.';
  }

  return null;
}

function urlProblem($url)
{
  if ($url === '') {
    return 'Destination URL is required.';
  }

  // One link per line, so a URL containing whitespace would write a second
  // entry into links.txt rather than the link you asked for.
  if (preg_match('/\s/', $url)) {
    return 'Destination URL must not contain spaces or line breaks.';
  }

  $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
  if (!in_array($scheme, ['http', 'https'], true) || parse_url($url, PHP_URL_HOST) === null) {
    return 'Destination must be a full http:// or https:// URL.';
  }

  return null;
}
