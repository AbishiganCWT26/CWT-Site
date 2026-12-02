<?php
session_start();
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/insight-layout.php';
$devArticle = null;
$devId = null;
if (isset($_GET['dev'])) {
    $devId = filter_var($_GET['dev'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($devId === false) renderSiteError(404);

    require_once __DIR__ . '/includes/dev-community.php';
    [$status, $devArticle] = requestDevApi('https://dev.to/api/articles/' . $devId);
    if ($status === 404 || $status === 410) renderSiteError(404);
    if ($status !== 200 || !is_array($devArticle) || ($devArticle['id'] ?? null) !== $devId
        || !is_string($devArticle['url'] ?? null) || !str_starts_with($devArticle['url'], 'https://dev.to/')
        || empty($devArticle['title'])) {
        renderSiteError(503, 'Preview temporarily unavailable', 'Please try again in a moment.');
    }

    $title = $devArticle['title'];
    $description = trim(strip_tags($devArticle['description'] ?? ''));
    $published = $devArticle['published_at'] ?? '';
    $tags = $devArticle['tags'] ?? [];
    $readMinutes = max(0, (int) ($devArticle['reading_time_minutes'] ?? 0));
    $featuredUrl = devCoverImage($devArticle);
    $articleUrl = SITE_URL . '/insight-detail?dev=' . $devId;
} else {
    $slug = is_string($_GET['slug'] ?? null) ? trim($_GET['slug']) : '';
    if ($slug === '') { header('Location: ' . SITE_URL . '/insights'); exit; }
    $blog = getBlogBySlug($pdo, $slug);
    if (!$blog) renderSiteError(404);

    $title = $blog['topic'];
    $published = $blog['publish_date'] ?? '';
    $featuredUrl = imgUrl($blog['featured_image']);
    $tags = parseHashtags($blog['hashtags'] ?? '');
    $renderedContent = renderBlogContent($blog['content'] ?? '');
    $description = strip_tags($renderedContent);
    $readMinutes = max(1, (int) ceil(str_word_count($description) / 220));
    $articleContent = renderInsightEditorial($renderedContent, $featuredUrl, $title);
    $articleUrl = SITE_URL . '/insight-detail?slug=' . rawurlencode($blog['slug']);
}
$publishedAt = strtotime($published);
$shareUrl = urlencode($articleUrl);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> — CWT Insights</title>
    <meta name="description" content="<?= e(mb_substr($description, 0, 160)) ?>">
    <meta property="og:title" content="<?= e($title) ?>">
    <meta property="og:type" content="article">
    <meta property="og:url" content="<?= e($articleUrl) ?>">
    <?php if ($featuredUrl): ?><meta property="og:image" content="<?= e($featuredUrl) ?>"><?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@600&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="<?= SITE_URL ?>/assets/css/insight-detail.css?v=<?= filemtime(__DIR__ . '/assets/css/insight-detail.css') ?>">
    <link rel="stylesheet" href="<?= SITE_URL ?>/assets/css/modern.css?v=<?= filemtime(__DIR__ . '/assets/css/modern.css') ?>">
    <link rel="stylesheet" href="<?= SITE_URL ?>/assets/css/design.css?v=<?= filemtime(__DIR__ . '/assets/css/design.css') ?>">
    <?php require_once __DIR__ . '/includes/theme.php'; ?>
    <link rel="stylesheet" href="<?= SITE_URL ?>/assets/css/insight-editorial.css?v=<?= filemtime(__DIR__ . '/assets/css/insight-editorial.css') ?>">
</head>
<body class="ind-page cwt-public ind-editorial-page">
<?php require_once __DIR__ . '/includes/navbar.php'; ?>
<main id="main-content" tabindex="-1">
<article class="ind-article" itemscope itemtype="https://schema.org/Article">
    <header class="ind-editorial-header ind-container">
        <a href="<?= SITE_URL ?>/insights<?= $devArticle ? '#community-articles' : '' ?>" class="ind-editorial-back"><span aria-hidden="true">←</span> Back to Insights</a>
        <div class="ind-editorial-kicker"><?= $devArticle ? 'DEV COMMUNITY PREVIEW' : 'CWT INSIGHTS' ?></div>
        <h1 class="ind-editorial-title" itemprop="headline"><?= e($title) ?></h1>
        <div class="ind-editorial-meta">
            <?php if ($devArticle && !empty($devArticle['user']['name'])): ?><span>By <?= e($devArticle['user']['name']) ?></span><?php endif; ?>
            <?php if ($publishedAt !== false): ?>
            <time datetime="<?= e(date('Y-m-d', $publishedAt)) ?>" itemprop="datePublished"><?= e(date('F j, Y', $publishedAt)) ?></time>
            <span aria-hidden="true">·</span>
            <?php endif; ?>
            <?php if ($readMinutes > 0): ?><span><?= $readMinutes ?> min read</span><?php endif; ?>
            <?php foreach ($tags as $tag): ?><span class="ind-editorial-tag">#<?= e(ltrim($tag, '#')) ?></span><?php endforeach; ?>
        </div>
    </header>
    <div class="ind-container">
        <?php if ($devArticle): ?>
        <div class="ind-content ind-editorial-content ind-dev-preview">
            <?php if ($featuredUrl): ?>
                <figure class="ind-editorial-wide ind-dev-cover">
                    <img src="<?= e($featuredUrl) ?>" alt="" decoding="async" referrerpolicy="no-referrer" itemprop="image"
                         data-fallback-src="./dev-cover?id=<?= $devId ?>">
                </figure>
            <?php endif; ?>
            <?php if ($description !== ''): ?><p><?= e($description) ?></p><?php endif; ?>
            <a class="ind-dev-original" href="<?= e($devArticle['url']) ?>">Read full article on DEV <span aria-hidden="true">&nearr;</span></a>
        </div>
        <?php else: ?>
        <div class="ind-content blog-post ind-editorial-content" itemprop="articleBody"><?= $articleContent ?></div>
        <?php endif; ?>
        <div class="ind-share">
            <span class="ind-share-label">Share this article</span>
            <div class="ind-share-buttons">
                <a href="https://www.linkedin.com/shareArticle?mini=true&amp;url=<?= $shareUrl ?>" target="_blank" rel="noopener" class="ind-share-btn" aria-label="Share on LinkedIn"><i class="fa-brands fa-linkedin-in" aria-hidden="true"></i><span>LinkedIn</span></a>
                <a href="https://twitter.com/intent/tweet?url=<?= $shareUrl ?>&amp;text=<?= urlencode($title) ?>" target="_blank" rel="noopener" class="ind-share-btn" aria-label="Share on X"><i class="fa-brands fa-x-twitter" aria-hidden="true"></i><span>X</span></a>
                <a href="https://www.facebook.com/sharer/sharer.php?u=<?= $shareUrl ?>" target="_blank" rel="noopener" class="ind-share-btn" aria-label="Share on Facebook"><i class="fa-brands fa-facebook-f" aria-hidden="true"></i><span>Facebook</span></a>
                <button type="button" class="ind-share-btn ind-share-copy" id="indCopyLink" aria-label="Copy article link"><i class="fa-solid fa-link" aria-hidden="true"></i><span class="ind-copy-text">Copy Link</span></button>
            </div>
        </div>
    </div>
</article>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
<script src="<?= SITE_URL ?>/assets/js/insight-detail.js?v=<?= filemtime(__DIR__ . '/assets/js/insight-detail.js') ?>" defer></script>
</body>
</html>