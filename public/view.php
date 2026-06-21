<?php

require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/layout.php';

$token = (string) ($_GET['token'] ?? '');
$publicId = trim((string) ($_GET['id'] ?? ''));

$stmt = db()->prepare("
    SELECT d.*, s.recipient_email
    FROM shares s
    JOIN documents d ON d.id = s.document_id
    WHERE s.token = :token
      AND (:public_id = '' OR d.public_id = :public_id)
");
$stmt->execute([
    ':token'     => $token,
    ':public_id' => $publicId,
]);
$doc = $stmt->fetch();

if (!$doc) {
    http_response_code(404);
    render_header('Not found');
    ?>
    <div class="centered-message">
        <h1>Share link not found</h1>
        <p>The link you used is invalid or has been removed.</p>
    </div>
    <?php
    render_footer();
    exit;
}

if (!document_is_available($doc)) {
    http_response_code(403);
    render_header('Not yet available');
    ?>
    <div class="centered-message">
        <h1>Document not yet available</h1>
        <p>This document will be available on <?= h(readable_datetime($doc['available_at'])) ?>.</p>
    </div>
    <?php
    render_footer();
    exit;
}

render_header($doc['title']);
?>

<h1 class="page-title"><?= h($doc['title']) ?></h1>
<p class="meta">Document <?= h($doc['public_id']) ?> · Shared with <?= h($doc['recipient_email']) ?></p>

<pre class="doc-body"><?= h($doc['body']) ?></pre>

<?php render_footer(); ?>
