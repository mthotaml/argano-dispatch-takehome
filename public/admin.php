<?php

require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/layout.php';

$staff = current_staff();
$error = null;
$search = trim((string) ($_GET['q'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim((string) ($_POST['title'] ?? ''));
    $body  = trim((string) ($_POST['body']  ?? ''));
    $availableAtInput = (string) ($_POST['available_at'] ?? '');

    if ($title === '' || $body === '') {
        $error = 'Title and body are both required.';
    } else {
        try {
            $availableAt = parse_schedule_input($availableAtInput) ?? storage_now();
            $publicId = generate_document_public_id(db(), $title);

            $stmt = db()->prepare('
                INSERT INTO documents (title, body, created_by, available_at, public_id)
                VALUES (:title, :body, :created_by, :available_at, :public_id)
            ');
            $stmt->execute([
                ':title'        => $title,
                ':body'         => $body,
                ':created_by'   => $staff['id'],
                ':available_at' => $availableAt,
                ':public_id'    => $publicId,
            ]);
            $docId = (int) db()->lastInsertId();

            audit_log('create', 'document', $docId, [
                'title'        => $title,
                'available_at' => $availableAt,
                'public_id'    => $publicId,
            ]);
            audit_log('schedule', 'document', $docId, [
                'available_at' => $availableAt,
            ]);

            header('Location: /admin.php?created=' . $docId);
            exit;
        } catch (InvalidArgumentException $e) {
            $error = $e->getMessage();
        }
    }
}

$createdDocTitle = null;
if (!empty($_GET['created'])) {
    $createdDoc = find_document_by_identifier((string) $_GET['created']);
    $createdDocTitle = $createdDoc['title'] ?? null;
}

$docs = list_documents($search);

render_header('Admin', $staff);
?>

<h1 class="page-title">Admin</h1>
<p class="page-subtitle">Create documents and generate share links for recipients.</p>

<?php if (!empty($_GET['created'])): ?>
    <div class="banner banner-success">
        <?php if ($createdDocTitle !== null): ?>
            Document “<?= h($createdDocTitle) ?>” was created.
        <?php else: ?>
            Document was created.
        <?php endif ?>
    </div>
<?php endif ?>

<?php if ($error !== null): ?>
    <div class="banner banner-error"><?= h($error) ?></div>
<?php endif ?>

<section class="card">
    <h2 class="card-title">New document</h2>
    <form method="post">
        <div class="form-field">
            <label for="title">Title</label>
            <input type="text" id="title" name="title" required>
        </div>
        <div class="form-field">
            <label for="body">Body</label>
            <textarea id="body" name="body" required></textarea>
        </div>
        <div class="form-field">
            <label for="available_at">Go live</label>
            <input type="datetime-local" id="available_at" name="available_at">
        </div>
        <button type="submit" class="btn">Create document</button>
    </form>
</section>

<section class="card">
    <h2 class="card-title">Documents</h2>
    <form method="get" class="search-form">
        <div class="form-field search-field">
            <label for="q">Find by title</label>
            <input
                type="search"
                id="q"
                name="q"
                value="<?= h($search) ?>"
                placeholder="Search document titles"
            >
        </div>
        <button type="submit" class="btn">Search</button>
        <?php if ($search !== ''): ?>
            <a href="/admin.php" class="btn-link search-clear">Clear</a>
        <?php endif ?>
    </form>
    <?php if ($search !== ''): ?>
        <p class="meta">Showing title matches for “<?= h($search) ?>”.</p>
    <?php endif ?>
    <?php if ($docs === []): ?>
        <p class="empty">
            <?= $search === '' ? 'No documents yet.' : 'No documents match that title.' ?>
        </p>
    <?php else: ?>
        <table class="data">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Title</th>
                    <th>Creator</th>
                    <th>Created</th>
                    <th>Goes live</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($docs as $d): ?>
                    <tr>
                        <td class="id"><?= h($d['public_id']) ?></td>
                        <td><?= h($d['title']) ?></td>
                        <td><?= h($d['creator_name']) ?></td>
                        <td><?= h($d['created_at']) ?></td>
                        <td><?= h(readable_datetime($d['available_at'])) ?></td>
                        <td>
                            <a href="/share.php?doc=<?= h($d['public_id']) ?>" class="btn-link">
                                Create share →
                            </a>
                        </td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    <?php endif ?>
</section>

<?php render_footer(); ?>
