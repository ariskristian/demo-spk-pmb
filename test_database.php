
<?php

require_once __DIR__ . '/config/database.php';

try {
    $stmt = $pdo->query("SELECT COUNT(*) AS total FROM users");
    $result = $stmt->fetch();

    echo "Koneksi database berhasil!<br>";
    echo "Jumlah akun pengguna: " . $result['total'];

} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}