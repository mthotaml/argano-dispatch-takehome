<?php

declare(strict_types=1);

function apply_migrations(PDO $pdo, string $dir): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS schema_migrations (
            migration  TEXT PRIMARY KEY,
            applied_at TEXT NOT NULL DEFAULT (datetime('now'))
        )
    ");

    $files = glob(rtrim($dir, '/') . '/*.sql') ?: [];
    sort($files, SORT_STRING);

    $alreadyApplied = $pdo
        ->query('SELECT migration FROM schema_migrations')
        ->fetchAll(PDO::FETCH_COLUMN);
    $alreadyApplied = array_flip($alreadyApplied);

    foreach ($files as $file) {
        $name = basename($file);
        if (isset($alreadyApplied[$name])) {
            continue;
        }

        $pdo->beginTransaction();
        try {
            $pdo->exec((string) file_get_contents($file));

            $stmt = $pdo->prepare('
                INSERT INTO schema_migrations (migration)
                VALUES (:migration)
            ');
            $stmt->execute([':migration' => $name]);

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
