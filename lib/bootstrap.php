<?php

declare(strict_types=1);

date_default_timezone_set('America/Chicago');

const DB_PATH = __DIR__ . '/../db.sqlite';
const STORAGE_DATETIME_FORMAT = 'Y-m-d H:i:s';

/**
 * Lazily-built PDO singleton pointed at the local SQLite file.
 */
function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('sqlite:' . DB_PATH);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA foreign_keys = ON');
    }
    return $pdo;
}

/**
 * The "logged-in" staff member. There is no real auth in this exercise —
 * staff #1 is whoever the seed script created. Replace if you add real auth.
 */
function current_staff(): array {
    $row = db()
        ->query('SELECT * FROM staff WHERE id = 1')
        ->fetch();

    if (!$row) {
        throw new RuntimeException(
            'No staff row #1 found. Did the seed script run? (`php seed.php`)'
        );
    }
    return $row;
}

/**
 * Append a row to audit_log. `details` is JSON-encoded so callers can stash
 * arbitrary structured context (recipient email, prior value, etc.).
 */
function audit_log(
    string $action,
    string $entity_type,
    int $entity_id,
    array $details = []
): void {
    $staff = current_staff();
    $stmt = db()->prepare('
        INSERT INTO audit_log (staff_id, action, entity_type, entity_id, details)
        VALUES (:staff_id, :action, :entity_type, :entity_id, :details)
    ');
    $stmt->execute([
        ':staff_id'    => $staff['id'],
        ':action'      => $action,
        ':entity_type' => $entity_type,
        ':entity_id'   => $entity_id,
        ':details'     => json_encode($details, JSON_UNESCAPED_SLASHES),
    ]);
}

/** Cryptographically-random hex token, defaults to 32 chars (16 bytes). */
function random_token(int $bytes = 16): string {
    return bin2hex(random_bytes($bytes));
}

function document_id_slug(string $title): string {
    $slug = strtolower($title);
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
    $slug = trim($slug, '-');

    if ($slug === '') {
        $slug = 'document';
    }

    return substr($slug, 0, 28);
}

function random_short_suffix(): string {
    return str_pad(base_convert((string) random_int(0, 1679615), 10, 36), 4, '0', STR_PAD_LEFT);
}

function generate_document_public_id(PDO $pdo, string $title): string {
    $base = document_id_slug($title);
    $stmt = $pdo->prepare('SELECT 1 FROM documents WHERE public_id = :public_id LIMIT 1');

    for ($i = 0; $i < 10; $i++) {
        $candidate = $base . '-' . random_short_suffix();
        $stmt->execute([':public_id' => $candidate]);
        if ($stmt->fetch() === false) {
            return $candidate;
        }
    }

    return $base . '-' . random_token(3);
}

function find_document_by_identifier(string $identifier): ?array {
    $identifier = trim($identifier);
    if ($identifier === '') {
        return null;
    }

    if (ctype_digit($identifier)) {
        $stmt = db()->prepare('SELECT * FROM documents WHERE id = :id');
        $stmt->execute([':id' => (int) $identifier]);
    } else {
        $stmt = db()->prepare('SELECT * FROM documents WHERE public_id = :public_id');
        $stmt->execute([':public_id' => $identifier]);
    }

    $document = $stmt->fetch();
    return $document === false ? null : $document;
}

function list_documents(?string $titleSearch = null): array {
    $titleSearch = trim((string) $titleSearch);

    if ($titleSearch !== '') {
        $stmt = db()->prepare('
            SELECT d.*, s.name AS creator_name
            FROM documents d
            JOIN staff s ON s.id = d.created_by
            WHERE d.title LIKE :search COLLATE NOCASE
            ORDER BY d.created_at DESC
        ');
        $stmt->execute([':search' => '%' . $titleSearch . '%']);
        return $stmt->fetchAll();
    }

    return db()->query('
        SELECT d.*, s.name AS creator_name
        FROM documents d
        JOIN staff s ON s.id = d.created_by
        ORDER BY d.created_at DESC
    ')->fetchAll();
}

function storage_now(): string {
    return gmdate(STORAGE_DATETIME_FORMAT);
}

function parse_schedule_input(string $value): ?string {
    $value = trim($value);
    if ($value === '') {
        return null;
    }

    $timezone = new DateTimeZone(date_default_timezone_get());
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, $timezone);
    $errors = DateTimeImmutable::getLastErrors();

    if (
        $dt === false
        || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
    ) {
        throw new InvalidArgumentException('Enter the go-live date and time in the expected format.');
    }

    return $dt
        ->setTimezone(new DateTimeZone('UTC'))
        ->format(STORAGE_DATETIME_FORMAT);
}

function storage_datetime(?string $value): ?DateTimeImmutable {
    if ($value === null || trim($value) === '') {
        return null;
    }

    $dt = DateTimeImmutable::createFromFormat(
        '!' . STORAGE_DATETIME_FORMAT,
        $value,
        new DateTimeZone('UTC')
    );

    return $dt === false ? null : $dt;
}

function document_is_available(array $document, ?DateTimeImmutable $now = null): bool {
    $availableAt = storage_datetime((string) ($document['available_at'] ?? ''));
    if ($availableAt === null) {
        return true;
    }

    $now ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
    return $availableAt <= $now->setTimezone(new DateTimeZone('UTC'));
}

function datetime_local_value(?string $value): string {
    $dt = storage_datetime($value);
    if ($dt === null) {
        return '';
    }

    return $dt
        ->setTimezone(new DateTimeZone(date_default_timezone_get()))
        ->format('Y-m-d\TH:i');
}

function readable_datetime(?string $value): string {
    $dt = storage_datetime($value);
    if ($dt === null) {
        return 'Immediately';
    }

    return $dt
        ->setTimezone(new DateTimeZone(date_default_timezone_get()))
        ->format('M j, Y g:i A T');
}

/** HTML-escape helper for templates. */
function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}
