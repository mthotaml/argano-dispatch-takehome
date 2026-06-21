<?php

require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/layout.php';

$staff = current_staff();

$docIdentifier = (string) ($_GET['doc'] ?? '');
$doc = find_document_by_identifier($docIdentifier);

if (!$doc) {
    http_response_code(404);
    render_header('Not found', $staff);
    ?>
    <div class="banner banner-error">That document doesn't exist (or no longer does).</div>
    <p><a href="/admin.php" class="back-link">← back to admin</a></p>
    <?php
    render_footer();
    exit;
}

$error         = null;
$created_token = null;
$created_email = null;
$scheduleSaved = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? 'share');

    if ($action === 'schedule') {
        try {
            $previousAvailableAt = $doc['available_at'];
            $availableAt = parse_schedule_input((string) ($_POST['available_at'] ?? '')) ?? storage_now();

            $stmt = db()->prepare('
                UPDATE documents
                SET available_at = :available_at
                WHERE id = :id
            ');
            $stmt->execute([
                ':available_at' => $availableAt,
                ':id'           => $doc['id'],
            ]);

            audit_log('schedule', 'document', (int) $doc['id'], [
                'previous_available_at' => $previousAvailableAt,
                'available_at'          => $availableAt,
            ]);

            $doc['available_at'] = $availableAt;
            $scheduleSaved = true;
        } catch (InvalidArgumentException $e) {
            $error = $e->getMessage();
        }
    } else {
        $email = trim((string) ($_POST['email'] ?? ''));

        if ($email === '') {
            $error = 'Recipient email is required.';
        } else {
            $token = random_token();
            $stmt = db()->prepare('
                INSERT INTO shares (document_id, token, recipient_email)
                VALUES (:document_id, :token, :recipient_email)
            ');
            $stmt->execute([
                ':document_id'     => $doc['id'],
                ':token'           => $token,
                ':recipient_email' => $email,
            ]);
            $shareId = (int) db()->lastInsertId();

            audit_log('create', 'share', $shareId, [
                'document_id'     => $doc['id'],
                'public_id'       => $doc['public_id'],
                'recipient_email' => $email,
            ]);
            $created_token = $token;
            $created_email = $email;
        }
    }
}

render_header('Share · ' . $doc['title'], $staff);
?>

<a href="/admin.php" class="back-link">← back to admin</a>

<h1 class="page-title">Share &ldquo;<?= h($doc['title']) ?>&rdquo;</h1>
<p class="page-subtitle">Generate one unique link per customer, preview it, then send it.</p>

<?php if ($error !== null): ?>
    <div class="banner banner-error"><?= h($error) ?></div>
<?php endif ?>

<section class="card">
    <h2 class="card-title">Delivery Options</h2>
    <p class="meta">
        Each customer gets their own secure link. To send this document to another customer,
        enter the next email and generate a new link.
    </p>
    <form method="post">
        <input type="hidden" name="action" value="share">

        <div class="form-field">
            <label for="email">Customer email</label>
            <input
                type="email"
                id="email"
                name="email"
                value="<?= h((string) $created_email) ?>"
                placeholder="customer@example.com"
                required
            >
        </div>

        <?php if ($created_token === null): ?>
            <div class="share-preview share-preview-empty">
                <span class="share-preview-label">No customer link generated yet</span>
                <span class="share-preview-text">Enter one customer email to create a unique share link.</span>
            </div>
            <button type="submit" class="btn">Generate unique link</button>
        <?php else: ?>
            <?php $shareUrl = 'http://' . $_SERVER['HTTP_HOST'] . '/view.php?id=' . rawurlencode($doc['public_id']) . '&token=' . $created_token; ?>
            <?php $emailSubject = 'Document shared: ' . $doc['title']; ?>
            <?php $emailBody = "Here is your document link:\n\n" . $shareUrl; ?>
            <div class="share-preview">
                <span class="share-preview-label">Unique link for <?= h((string) $created_email) ?></span>
                <code><?= h($shareUrl) ?></code>
            </div>
            <div class="delivery-actions">
                <a
                    href="<?= h($shareUrl) ?>"
                    class="btn"
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    Preview link
                </a>
                <a
                    href="mailto:<?= h((string) $created_email) ?>?subject=<?= h(rawurlencode($emailSubject)) ?>&body=<?= h(rawurlencode($emailBody)) ?>"
                    class="btn"
                >
                    Email individual
                </a>
                <button type="submit" class="btn btn-secondary">Generate another unique link</button>
            </div>
        <?php endif ?>
    </form>

    <div class="delivery-secondary">
        <p class="meta">Future delivery options. These would generate one unique link per recipient.</p>
        <div class="delivery-options">
            <label class="delivery-option delivery-option-active" for="email">
                <span class="delivery-option-title">Single customer email</span>
                <span class="delivery-option-note">Available today: one email creates one unique link.</span>
            </label>
            <label class="delivery-option delivery-option-disabled" for="group_email">
                <span class="delivery-option-title">Multiple email IDs</span>
                <span class="delivery-option-note">Future: generate separate links for each email.</span>
            </label>
            <label class="delivery-option delivery-option-disabled" for="email_list">
                <span class="delivery-option-title">Upload email ID file</span>
                <span class="delivery-option-note">Future: import XLS, PDF, CSV, or TXT lists.</span>
            </label>
        </div>

        <div class="form-field">
            <label for="group_email">Multiple email IDs</label>
            <textarea
                id="group_email"
                name="group_email"
                placeholder="customer-one@example.com, customer-two@example.com"
                aria-disabled="true"
                disabled
            ></textarea>
        </div>

        <div class="form-field">
            <label for="email_list">Upload email ID file</label>
            <input
                type="file"
                id="email_list"
                name="email_list"
                accept=".csv,.txt,.xls,.xlsx,.pdf"
                aria-disabled="true"
                disabled
            >
        </div>
    </div>
</section>

<?php if ($scheduleSaved): ?>
    <div class="banner banner-success">
        Go-live time updated to <?= h(readable_datetime($doc['available_at'])) ?>.
    </div>
<?php endif ?>

<section class="card">
    <h2 class="card-title">Availability</h2>
    <p class="meta">Current go-live time: <?= h(readable_datetime($doc['available_at'])) ?></p>
    <form method="post">
        <input type="hidden" name="action" value="schedule">
        <div class="form-field">
            <label for="available_at">Go live</label>
            <input
                type="datetime-local"
                id="available_at"
                name="available_at"
                value="<?= h(datetime_local_value($doc['available_at'])) ?>"
            >
        </div>
        <button type="submit" class="btn">Update availability</button>
    </form>
</section>

<section class="card">
    <h2 class="card-title">Document ID</h2>
    <p class="meta">Use this short ID when discussing or locating the document.</p>
    <p><code><?= h($doc['public_id']) ?></code></p>
</section>

<?php render_footer(); ?>
