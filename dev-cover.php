<?php
require_once __DIR__ . '/includes/dev-community.php';

function coverUnavailable(int $status = 404): never
{
    http_response_code($status);
    header('Cache-Control: no-store');
    exit;
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) coverUnavailable();

[$status, $post] = requestDevApi('https://dev.to/api/articles/' . $id);
if ($status !== 200 || !is_array($post)) coverUnavailable($status === 404 ? 404 : 503);

$url = devCoverImage($post);
$host = parse_url($url, PHP_URL_HOST);
$port = parse_url($url, PHP_URL_PORT);
if (!in_array($host, ['media.dev.to', 'media2.dev.to', 'res.cloudinary.com'], true)
    || ($port !== null && $port !== 443)) {
    coverUnavailable();
}

$bytes = '';
$request = curl_init($url);
curl_setopt_array($request, [
    CURLOPT_CONNECTTIMEOUT => 2,
    CURLOPT_TIMEOUT => 5,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_WRITEFUNCTION => static function ($request, string $chunk) use (&$bytes): int {
        if (strlen($bytes) + strlen($chunk) > 3 * 1024 * 1024) return 0;
        $bytes .= $chunk;
        return strlen($chunk);
    },
]);
$ok = curl_exec($request);
if (!$ok || curl_getinfo($request, CURLINFO_RESPONSE_CODE) !== 200) coverUnavailable(503);

$image = @getimagesizefromstring($bytes);
$mime = $image['mime'] ?? '';
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'], true)) coverUnavailable();

header('Content-Type: ' . $mime);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=3600');
echo $bytes;
