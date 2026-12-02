<?php
require_once __DIR__ . '/insight-layout.php';

function renderAdminInsightCanvas(string $title, string $content, string $featuredUrl): void
{
    $sectionLinks = [];
    $articleContent = renderInsightEditorial(renderBlogContent($content), $featuredUrl, $title, $sectionLinks);
    ?>
<!doctype html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src http: https: data: blob:; style-src 'unsafe-inline' http: https:; font-src https: data:; base-uri 'none'; form-action 'none'">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editable article body</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&amp;family=Poppins:wght@600&amp;display=swap">
    <?php foreach (['insight-detail', 'modern', 'design', 'theme', 'insight-editorial'] as $style): ?>
        <link rel="stylesheet" href="<?= e(SITE_URL . '/assets/css/' . $style . '.css') ?>?v=<?= filemtime(__DIR__ . '/../assets/css/' . $style . '.css') ?>">
    <?php endforeach; ?>
    <style>
        .ind-editorial-page .ind-editorial-story { margin-block: 24px; }
        .ind-editorial-page .ind-editorial-story--body-only { grid-template-columns: minmax(0, 1fr); }
        .ind-editorial-page .ind-editorial-sidebar { top: 24px; max-height: calc(100dvh - 48px); }
        .ind-editorial-page .ind-editorial-content [id] { scroll-margin-top: 24px; }
        .ind-editorial-content[data-editing] { min-height: 300px; outline: none; }
        .ind-editorial-content[data-editing] img { cursor: grab; pointer-events: auto; }
        .ind-editorial-content[data-editing] img[data-selected] { outline: 3px solid #79aaff; outline-offset: 3px; }
        .ind-editorial-content [data-drop-side="before"] { box-shadow: 0 -3px #5792ff; }
        .ind-editorial-content [data-drop-side="after"] { box-shadow: 0 3px #5792ff; }
    </style>
</head>
<body class="ind-page cwt-public ind-editorial-page">
<main class="ind-container ind-editorial-story<?= $sectionLinks ? '' : ' ind-editorial-story--body-only' ?>">
        <aside class="ind-editorial-sidebar"<?= $sectionLinks ? '' : ' hidden' ?>>
            <nav class="ind-editorial-toc" aria-labelledby="insight-toc-heading">
                <span id="insight-toc-heading">In this article</span>
                <?php foreach ($sectionLinks as $link): ?>
                    <a href="#<?= e($link['id']) ?>" data-heading-level="<?= $link['level'] ?>"><?= e($link['label']) ?></a>
                <?php endforeach; ?>
            </nav>
        </aside>
    <div class="ind-editorial-card">
        <div class="ind-content blog-post ind-editorial-content">
            <?= $articleContent !== '' ? $articleContent : '<p><br></p>' ?>
        </div>
    </div>
</main>
</body>
</html>
    <?php
}
