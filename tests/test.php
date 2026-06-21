<?php

require __DIR__ . '/../lib/bootstrap.php';

system('php ' . escapeshellarg(__DIR__ . '/../seed.php') . ' > /dev/null', $rc);
if ($rc !== 0) {
    fwrite(STDERR, "seed failed\n");
    exit(1);
}

$pass = 0;
$fail = 0;

function test(string $name, callable $fn): void {
    global $pass, $fail;
    try {
        $fn();
        echo "  [ok] {$name}\n";
        $pass++;
    } catch (Throwable $e) {
        echo "  [FAIL] {$name}: " . $e->getMessage() . "\n";
        $fail++;
    }
}

function assert_true($cond, string $msg = ''): void {
    if (!$cond) {
        throw new RuntimeException($msg !== '' ? $msg : 'expected true');
    }
}

echo "\nRunning tests:\n";

test('seeded share link resolves to the seeded document', function () {
    $stmt = db()->prepare('
        SELECT d.title
        FROM shares s
        JOIN documents d ON d.id = s.document_id
        LIMIT 1
    ');
    $stmt->execute();
    $row = $stmt->fetch();
    assert_true($row !== false, 'expected the seeded share to resolve');
    assert_true(
        $row['title'] === 'Q1 Kickoff Brief',
        'unexpected title: ' . var_export($row['title'], true)
    );
});

test('document availability allows already-live documents', function () {
    $doc = [
        'available_at' => '2026-01-01 12:00:00',
    ];
    $now = new DateTimeImmutable('2026-01-01 12:00:00', new DateTimeZone('UTC'));

    assert_true(document_is_available($doc, $now), 'expected document to be visible at go-live time');
});

test('document availability blocks future documents', function () {
    $doc = [
        'available_at' => '2026-01-01 12:01:00',
    ];
    $now = new DateTimeImmutable('2026-01-01 12:00:00', new DateTimeZone('UTC'));

    assert_true(!document_is_available($doc, $now), 'expected future document to be hidden');
});

test('document creation can store a future go-live time', function () {
    $availableAt = parse_schedule_input('2026-06-01T09:30');
    $publicId = generate_document_public_id(db(), 'Scheduled Launch');
    $stmt = db()->prepare('
        INSERT INTO documents (title, body, created_by, available_at, public_id)
        VALUES (:title, :body, :created_by, :available_at, :public_id)
    ');
    $stmt->execute([
        ':title'        => 'Scheduled Launch',
        ':body'         => 'Future document',
        ':created_by'   => 1,
        ':available_at' => $availableAt,
        ':public_id'    => $publicId,
    ]);

    $docId = (int) db()->lastInsertId();
    $stmt = db()->prepare('SELECT available_at FROM documents WHERE id = :id');
    $stmt->execute([':id' => $docId]);
    $row = $stmt->fetch();

    assert_true($row !== false, 'expected scheduled document to be saved');
    assert_true($row['available_at'] === $availableAt, 'expected saved go-live time to match input');
});

test('document public IDs are short title-based identifiers', function () {
    $publicId = generate_document_public_id(db(), 'Welcome Packet 2026!');

    assert_true(
        str_starts_with($publicId, 'welcome-packet-2026-'),
        'expected title-based public id, got ' . $publicId
    );
    assert_true(strlen($publicId) <= 33, 'expected short public id');
});

test('documents can be found by public id', function () {
    $publicId = generate_document_public_id(db(), 'Customer Launch Plan');
    $stmt = db()->prepare('
        INSERT INTO documents (title, body, created_by, available_at, public_id)
        VALUES (:title, :body, :created_by, :available_at, :public_id)
    ');
    $stmt->execute([
        ':title'        => 'Customer Launch Plan',
        ':body'         => 'Launch details',
        ':created_by'   => 1,
        ':available_at' => storage_now(),
        ':public_id'    => $publicId,
    ]);

    $doc = find_document_by_identifier($publicId);

    assert_true($doc !== null, 'expected public id lookup to find document');
    assert_true($doc['title'] === 'Customer Launch Plan', 'expected matching document title');
});

test('documents can be searched by title substring', function () {
    $publicId = generate_document_public_id(db(), 'North Region Dispatch Plan');
    $stmt = db()->prepare('
        INSERT INTO documents (title, body, created_by, available_at, public_id)
        VALUES (:title, :body, :created_by, :available_at, :public_id)
    ');
    $stmt->execute([
        ':title'        => 'North Region Dispatch Plan',
        ':body'         => 'Dispatch details',
        ':created_by'   => 1,
        ':available_at' => storage_now(),
        ':public_id'    => $publicId,
    ]);

    $results = list_documents('region');
    $titles = array_column($results, 'title');

    assert_true(
        in_array('North Region Dispatch Plan', $titles, true),
        'expected substring title search to find matching document'
    );
});

test('document title search is case-insensitive', function () {
    $publicId = generate_document_public_id(db(), 'Carrier Onboarding Packet');
    $stmt = db()->prepare('
        INSERT INTO documents (title, body, created_by, available_at, public_id)
        VALUES (:title, :body, :created_by, :available_at, :public_id)
    ');
    $stmt->execute([
        ':title'        => 'Carrier Onboarding Packet',
        ':body'         => 'Onboarding details',
        ':created_by'   => 1,
        ':available_at' => storage_now(),
        ':public_id'    => $publicId,
    ]);

    $results = list_documents('CARRIER');
    $titles = array_column($results, 'title');

    assert_true(
        in_array('Carrier Onboarding Packet', $titles, true),
        'expected case-insensitive title search to find matching document'
    );
});

echo "\n{$pass} passed, {$fail} failed.\n";
exit($fail > 0 ? 1 : 0);
