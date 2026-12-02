<?php
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
if (!defined('ADMIN_URL')) define('ADMIN_URL', SITE_URL . '/admin');
requireAuth();

$blogId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$blog = [];

if ($blogId) {
	$stmt = $pdo->prepare("SELECT * FROM blog_details WHERE id = ?");
	$stmt->execute([$blogId]);
	$blog = $stmt->fetch() ?: [];
    if (!$blog) renderSiteError(404);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

	$topic     = trim($_POST['topic'] ?? '');
	$slug      = trim($_POST['slug'] ?? '');
	$content   = $_POST['content'] ?? '';
	$hashtags  = trim($_POST['hashtags'] ?? '');
	$published = isset($_POST['is_published']) ? 1 : 0;

	if (empty($slug)) $slug = slugify($topic);

	$oldImage = $blog['featured_image'] ?? '';
	$featuredImage = $oldImage;
	$newImageUploaded = false;

	if (!empty($_FILES['featured_image']['name'])) {
		$newImg = uploadFile($_FILES['featured_image'], 'insights');
		if ($newImg) {
			$featuredImage = $newImg;
			$newImageUploaded = true;
		} else {
			setFlash('error', 'Featured image could not be uploaded. Please ensure it is a valid image under 5MB.');
			header('Location: ' . ADMIN_URL . '/insight-edit.php' . ($blogId ? '?id=' . $blogId : ''));
			exit;
		}
	}

	$tagsArray = array_filter(array_map('trim', explode(',', $hashtags)));

	if ($topic === '' || $featuredImage === '' || count($tagsArray) < 2) {
		if ($newImageUploaded && $featuredImage !== '') {
			deleteUploadedFile($pdo, $featuredImage, 'insights');
		}
		setFlash('warning', 'Title, Featured Image and at least 2 Hashtags are required.');
		header('Location: ' . ADMIN_URL . '/insight-edit.php' . ($blogId ? '?id=' . $blogId : ''));
		exit;
	}

	try {
        if ($content !== ($blog['content'] ?? '')) $content = storeProjectContentImages($content, 'insights');
		if ($blogId && !empty($blog)) {
			$stmt = $pdo->prepare("UPDATE blog_details SET topic=?, slug=?, content=?, hashtags=?, featured_image=?, is_published=? WHERE id=?");
			$ok = $stmt->execute([$topic, $slug, $content, $hashtags, $featuredImage, $published, $blogId]);
			if ($ok) {
				if ($newImageUploaded && $oldImage !== '' && $oldImage !== $featuredImage) {
					deleteUploadedFile($pdo, $oldImage, 'insights');
				}
				setFlash('success', 'Post updated successfully.');
			} else {
				if ($newImageUploaded && $featuredImage !== '') {
					deleteUploadedFile($pdo, $featuredImage, 'insights');
				}
				setFlash('error', 'Failed to update post in database.');
			}
		} else {
			$stmt = $pdo->prepare("INSERT INTO blog_details (topic, slug, content, hashtags, featured_image, is_published, publish_date) VALUES (?,?,?,?,?,?,?)");
			$ok = $stmt->execute([$topic, $slug, $content, $hashtags, $featuredImage, $published, date('Y-m-d')]);
			if ($ok) {
				$blogId = (int)$pdo->lastInsertId();
				setFlash('success', 'Post saved successfully.');
			} else {
				if ($newImageUploaded && $featuredImage !== '') {
					deleteUploadedFile($pdo, $featuredImage, 'insights');
				}
				setFlash('error', 'Failed to save post in database.');
			}
		}
	} catch (Throwable $e) {
		error_log('[insight-edit.php] ' . $e->getMessage());
        if ($newImageUploaded) deleteUploadedFile($pdo, $featuredImage, 'insights');
        setFlash('error', $e instanceof ProjectContentImageException ? $e->getMessage() : 'An error occurred while saving the post.');
	}

	header('Location: ' . ADMIN_URL . '/insight-edit' . ($blogId ? '?id=' . $blogId : ''));
	exit;
}

$pageTitle = $blogId ? 'Edit Post' : 'New Post';
$savedContent = $blog['content'] ?? '';
require_once __DIR__ . '/../includes/insight-preview.php';
ob_start();
renderAdminInsightCanvas($blog['topic'] ?? '', $savedContent, imgUrl($blog['featured_image'] ?? ''));
$canvasHtml = ob_get_clean();
include __DIR__ . '/layout_top.php';
?>

<link rel="stylesheet" href="<?= SITE_URL ?>/assets/css/admin-insight-edit.css?v=<?= filemtime(__DIR__ . '/../assets/css/admin-insight-edit.css') ?>">

<div class="page-header">
	<div>
		<h1><?= $blogId ? 'Edit Post' : 'Write New Post' ?></h1>
		<p>Click the article text to edit it. Drop an image next to a paragraph or select one to align it.</p>
	</div>
	<a href="insights.php" class="btn btn-secondary btn-sm">← Back to Posts</a>
</div>

<div class="admin-card">
	<div class="admin-card-body">
		<form id="postForm" method="POST" action="<?= e(ADMIN_URL . '/insight-edit' . ($blogId ? '?id=' . $blogId : '')) ?>" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">

			<div class="form-row">
				<div class="form-group" style="flex:2;">
					<label class="form-label">Post Title (Topic) <span class="req">*</span></label>
					<input type="text" name="topic" id="insight_topic" class="form-control" value="<?= e($blog['topic'] ?? '') ?>" required>
				</div>
				<div class="form-group" style="flex:1;">
					<label class="form-label">URL Slug</label>
					<input type="text" name="slug" id="insight_slug" class="form-control" value="<?= e($blog['slug'] ?? '') ?>" placeholder="auto-generated">
				</div>
			</div>

			<div class="form-row">
				<div class="form-group">
					<label class="form-label">Featured Image <?= $blogId ? '' : '<span class="req">*</span>' ?></label>
					<input type="file" name="featured_image" class="form-control-file" accept="image/*" data-preview="postImg" <?= $blogId ? '' : 'required' ?>>
					<img id="postImg" src="<?= imgUrl($blog['featured_image'] ?? '') ?>" class="img-preview" style="<?= empty($blog['featured_image']) ? 'display:none;' : '' ?>">
				</div>
				<div class="form-group">
					<label class="form-label">Hashtags (Tags) <span class="req">*</span></label>
					<div id="tag_container"></div>
					<input type="text" id="hashtag_input" class="form-control" placeholder="Type a tag and press Enter...">
					<input type="hidden" name="hashtags" id="hashtags_hidden" value="<?= e($blog['hashtags'] ?? '') ?>">
					<div class="form-hint">Minimum 2 hashtags required. Press Enter or comma to add.</div>
				</div>
			</div>

			<div class="form-group">
				<label class="form-label">Content <span class="req">*</span></label>
				<div class="insight-editor-switch" aria-label="Article editing tools" role="group">
                    <select class="form-control" id="insightBlockFormat" aria-label="Text style">
                        <option value="p">Paragraph</option>
                        <option value="h1">Heading 1</option>
                        <option value="h2">Heading 2</option>
                        <option value="h3">Heading 3</option>
                        <option value="pre">Code block</option>
                    </select>
                    <button type="button" class="btn btn-secondary btn-sm" data-insight-command="bold"><strong>Bold</strong></button>
                    <button type="button" class="btn btn-secondary btn-sm" data-insight-command="italic"><em>Italic</em></button>
                    <button type="button" class="btn btn-secondary btn-sm" data-insight-command="underline">Underline</button>
                    <button type="button" class="btn btn-secondary btn-sm" data-insight-command="insertUnorderedList">Bullets</button>
                    <button type="button" class="btn btn-secondary btn-sm" data-insight-command="insertOrderedList">Numbered list</button>
                    <button type="button" class="btn btn-secondary btn-sm" data-insight-command="createLink">Link</button>
                    <button type="button" class="btn btn-secondary btn-sm" id="insightAddImage">Add image</button>
                    <input type="file" id="insightInlineImage" accept="image/jpeg,image/png,image/gif,image/webp,image/avif" hidden>
                </div>
                <div class="insight-editor-switch" id="insightImageTools" aria-label="Selected image" role="group" hidden>
                    <button type="button" class="btn btn-secondary btn-sm" data-insight-align="left">Align left</button>
                    <button type="button" class="btn btn-secondary btn-sm" data-insight-align="center">Center</button>
                    <button type="button" class="btn btn-secondary btn-sm" data-insight-align="right">Align right</button>
                    <label class="insight-image-size" for="insightImageWidth">
                        Width
                        <input type="range" id="insightImageWidth" min="10" max="100" value="100">
                        <output id="insightImageWidthValue" for="insightImageWidth">100%</output>
                    </label>
                    <button type="button" class="btn btn-secondary btn-sm" id="insightCropImage">Crop image</button>
                    <button type="button" class="btn btn-secondary btn-sm" id="insightRemoveImage">Remove image</button>
                </div>
                <p class="form-hint" id="insightEditorStatus" role="status"></p>
                <div class="insight-preview-panel">
                    <iframe id="insightEditorFrame" title="Editable article body" sandbox="allow-same-origin" srcdoc="<?= e($canvasHtml) ?>"></iframe>
                </div>
                <textarea name="content" id="insightContent" hidden><?= e($savedContent) ?></textarea>
			</div>

			<div class="form-group" style="padding-top:14px;border-top:1px solid var(--border);">
				<label class="form-check">
					<input type="checkbox" name="is_published" value="1" <?= (!isset($blog['is_published']) || $blog['is_published']) ? 'checked' : '' ?>>
					<span>Publish Immediately</span>
				</label>
			</div>

			<button type="submit" class="btn btn-primary btn-lg" style="width:100%;justify-content:center;margin-top:10px;">💾 Save Post</button>
		</form>
	</div>
</div>

<dialog class="insight-crop-dialog" id="insightCropDialog" aria-labelledby="insightCropTitle">
    <h2 id="insightCropTitle">Crop image</h2>
    <p>Drag a rectangle over the part you want to keep, or enter crop percentages below.</p>
    <canvas id="insightCropCanvas" aria-hidden="true" hidden></canvas>
    <div class="insight-crop-fields">
        <label>Left (%) <input class="form-control" type="number" data-crop="x" min="0" max="99" value="0"></label>
        <label>Top (%) <input class="form-control" type="number" data-crop="y" min="0" max="99" value="0"></label>
        <label>Width (%) <input class="form-control" type="number" data-crop="width" min="1" max="100" value="100"></label>
        <label>Height (%) <input class="form-control" type="number" data-crop="height" min="1" max="100" value="100"></label>
    </div>
    <p id="insightCropStatus" role="status"></p>
    <form method="dialog" class="insight-crop-actions">
        <button class="btn btn-secondary" value="cancel">Cancel</button>
        <button type="button" class="btn btn-primary" id="insightApplyCrop" disabled>Apply crop</button>
    </form>
</dialog>

<script>window.INITIAL_HASHTAGS = <?= json_encode($blog['hashtags'] ?? '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="<?= SITE_URL ?>/assets/js/admin-insight-edit.js?v=<?= filemtime(__DIR__ . '/../assets/js/admin-insight-edit.js') ?>"></script>
<?php include __DIR__ . '/layout_bottom.php'; ?>
