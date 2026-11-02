
<?php

$dbPath = __DIR__ . '/../database/spk_pmb.sqlite';

try {
    $pdo = new PDO('sqlite:' . $dbPath);

    $pdo->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    $pdo->setAttribute(
        PDO::ATTR_DEFAULT_FETCH_MODE,
        PDO::FETCH_ASSOC
    );

    // Mengaktifkan foreign key SQLite
    $pdo->exec('PRAGMA foreign_keys = ON');

} catch (PDOException $e) {
    die('Koneksi database gagal: ' . $e->getMessage());
}
