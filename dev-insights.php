<?php
// Public read-only feed. Keep upstream requests independent of the Insights page render.
header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/includes/dev-community.php';

function fetchDevArticles(string $tag): ?array
{
    $url = 'https://dev.to/api/articles?' . http_build_query([
        'tag' => $tag, 'state' => 'fresh', 'per_page' => 24,
    ]);
    [$status, $posts] = requestDevApi($url);
    if ($status !== 200) return null;
    if (!is_array($posts) || !array_is_list($posts)) return null;

    $articles = [];
    foreach ($posts as $post) {
        $url = $post['url'] ?? '';
        $title = $post['title'] ?? '';
        if (!is_string($url) || !str_starts_with($url, 'https://dev.to/') || !is_string($title) || trim($title) === '') continue;

        $articles[] = [
            'id' => (int) ($post['id'] ?? 0),
            'url' => $url,
            'title' => $title,
            'coverImage' => devCoverImage($post),
            'description' => (string) ($post['description'] ?? ''),
            'author' => (string) ($post['user']['name'] ?? ''),
            'date' => (string) ($post['published_at'] ?? ''),
            'tags' => (string) ($post['tags'] ?? $tag),
            'topic' => $tag === 'ai' ? 'AI' : 'Cybersecurity',
        ];
    }
    return $articles;
}

function cachedDevArticles(string $tag): ?array
{
    $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cwt-dev-' . hash('sha256', __DIR__ . ':v3:' . $tag);
    $file = @fopen($path, 'c+');
    if (!$file) return fetchDevArticles($tag);
    if (!flock($file, LOCK_EX)) {
        fclose($file);
        return null;
    }

    try {
        $cached = json_decode(stream_get_contents($file), true);
        if (($cached['refreshAt'] ?? 0) > time()) return $cached['articles'];

        $fresh = fetchDevArticles($tag);
        $articles = $fresh ?? ($cached['articles'] ?? null);
        $entry = json_encode([
            'refreshAt' => time() + ($fresh === null ? 300 : 3600),
            'articles' => $articles,
        ]);
        if ($entry !== false) {
            rewind($file);
            ftruncate($file, 0);
            fwrite($file, $entry);
        }
        return $articles;
    } finally {
        fclose($file);
    }
}

$ai = cachedDevArticles('ai');
$security = cachedDevArticles('cybersecurity');
if ($ai === null && $security === null) {
    http_response_code(503);
    header('Cache-Control: no-store');
    echo '{"articles":[]}';
    exit;
}

// Interleave topics so neither dominates the first six cards.
$articles = [];
for ($i = 0; $i < max(count($ai ?? []), count($security ?? [])); $i++) {
    foreach ([$ai[$i] ?? null, $security[$i] ?? null] as $article) {
        if ($article !== null) $articles[$article['url']] ??= $article;
    }
}
header('Cache-Control: public, max-age=300');
echo json_encode(['articles' => array_values($articles)], JSON_INVALID_UTF8_SUBSTITUTE);
