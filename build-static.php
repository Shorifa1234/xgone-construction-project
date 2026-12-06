<?php
/*
 * Builds the HTML-only version of the site into docs/ for GitHub Pages.
 *   php build-static.php
 * The static version has no database, no emails and no admin page:
 *   - the demo form opens the visitor's email app (mailto)
 *   - the GPS demo only shows the visitor's own location, nothing is sent
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = __DIR__;
$out  = $root . '/docs';
if (!is_dir($out)) mkdir($out, 0755, true);

// Each page is rendered in its own PHP process so helper functions are not declared twice.
$pages = ['index.php' => 'index.html', 'privacy.php' => 'privacy.html'];
foreach ($pages as $src => $dest) {
  $code = 'define("XG_STATIC", true); $_SERVER["REQUEST_METHOD"] = "GET"; $_SERVER["SCRIPT_FILENAME"] = ' . var_export($src, true) . ';'
        . ' chdir(' . var_export($root, true) . '); require ' . var_export($root . '/' . $src, true) . ';';
  $proc = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
  $html = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]);
  fclose($pipes[1]); fclose($pipes[2]); proc_close($proc);
  if (trim($err) !== '') { fwrite(STDERR, "Errors while building $src:\n$err\n"); exit(1); }
  if (!$html || stripos($html, '</html>') === false) { fwrite(STDERR, "Failed to build $src\n"); exit(1); }
  if (preg_match('/(Warning|Notice|Fatal error|Deprecated):/', $html)) { fwrite(STDERR, "PHP error in $src output\n"); exit(1); }
  file_put_contents("$out/$dest", $html);
  echo "built docs/$dest (" . strlen($html) . " bytes)\n";
}
// Copy images used by the pages, and remove old copies of images that were renamed or deleted
$imgPattern = '/*.{png,jpg,jpeg,gif,svg,webp,ico}';
$current = array_map('basename', glob($root . $imgPattern, GLOB_BRACE));
foreach (glob($out . $imgPattern, GLOB_BRACE) as $old) {
  if (!in_array(basename($old), $current, true)) { unlink($old); echo 'removed docs/' . basename($old) . "\n"; }
}
foreach (glob($root . $imgPattern, GLOB_BRACE) as $img) {
  copy($img, $out . '/' . basename($img));
  echo 'copied docs/' . basename($img) . "\n";
}
file_put_contents("$out/.nojekyll", '');   // serve files as-is on GitHub Pages

// robots.txt and sitemap.xml for the custom domain set in site.php
require $root . '/site.php';
file_put_contents("$out/robots.txt", "User-agent: *\nAllow: /\n\nSitemap: {$siteUrl}sitemap.xml\n");
$today = date('Y-m-d');
$urls  = [$siteUrl => '1.0', $siteUrl . 'privacy.html' => '0.3'];
$xml   = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
foreach ($urls as $loc => $prio) {
  $xml .= "  <url><loc>" . htmlspecialchars($loc) . "</loc><lastmod>$today</lastmod><priority>$prio</priority></url>\n";
}
file_put_contents("$out/sitemap.xml", $xml . "</urlset>\n");
echo "built docs/robots.txt and docs/sitemap.xml\n";

// Same files for the live PHP site (Apache serves the project root, where pages end in .php)
file_put_contents("$root/robots.txt", "User-agent: *\nAllow: /\n\nSitemap: {$siteUrl}sitemap.xml\n");
$xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
foreach ([$siteUrl => '1.0', $siteUrl . 'privacy.php' => '0.3'] as $loc => $prio) {
  $xml .= "  <url><loc>" . htmlspecialchars($loc) . "</loc><lastmod>$today</lastmod><priority>$prio</priority></url>\n";
}
file_put_contents("$root/sitemap.xml", $xml . "</urlset>\n");
echo "built robots.txt and sitemap.xml (live site)\n";
echo "done\n";
