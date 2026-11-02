
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

// Deteksi apakah koneksi menggunakan HTTPS
$isSecure = (
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
);

// Konfigurasi session
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isSecure,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

// Membuat atau menghapus cookie Remember Me
function set_remember_cookie($token, $expires)
{
    global $isSecure;

    setcookie(REMEMBER_COOKIE, $token, [
        'expires' => $expires,
        'path' => '/',
        'secure' => $isSecure,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}

// Menghapus token Remember Me
function clear_remember_token($userId = null)
{
    global $pdo;

    if ($userId !== null) {
        $stmt = $pdo->prepare(
            "UPDATE users SET remember_token = NULL WHERE id_user = :id"
        );

        $stmt->execute(['id' => $userId]);
    }

    set_remember_cookie('', time() - 3600);
}

// Memulihkan login dari cookie Remember Me
function attempt_remember_login()
{
    global $pdo;

    if (!empty($_SESSION['user'])) {
        return;
    }

    $token = $_COOKIE[REMEMBER_COOKIE] ?? '';

    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) {
        return;
    }

    $stmt = $pdo->query(
        "SELECT id_user, nama_lengkap, username, role, remember_token
         FROM users
         WHERE remember_token IS NOT NULL"
    );

    while ($user = $stmt->fetch()) {
        $parts = explode('|', $user['remember_token'], 2);

        if (count($parts) !== 2) {
            continue;
        }

        [$storedHash, $expires] = $parts;

        if (
            ctype_digit($expires)
            && (int) $expires > time()
            && hash_equals($storedHash, hash('sha256', $token))
        ) {
            session_regenerate_id(true);

            $_SESSION['user'] = [
                'id_user' => $user['id_user'],
                'nama_lengkap' => $user['nama_lengkap'],
                'username' => $user['username'],
                'role' => $user['role']
            ];

            // Rotasi token agar token lama tidak dapat digunakan kembali
            $newToken = bin2hex(random_bytes(32));
            $newExpiry = time() + REMEMBER_DURATION;

            $newStoredToken = hash('sha256', $newToken) . '|' . $newExpiry;

            $update = $pdo->prepare(
                "UPDATE users SET remember_token = :token WHERE id_user = :id"
            );

            $update->execute([
                'token' => $newStoredToken,
                'id' => $user['id_user']
            ]);

            set_remember_cookie($newToken, $newExpiry);

            return;
        }
    }

    // Cookie tidak valid atau kedaluwarsa
    set_remember_cookie('', time() - 3600);
}

// Coba pulihkan session jika Remember Me aktif
attempt_remember_login();

// Memastikan pengguna sudah login
function require_login()
{
    if (empty($_SESSION['user'])) {
        redirect('login.php');
    }
}

// Memastikan pengguna belum login
function require_guest()
{
    if (!empty($_SESSION['user'])) {
        redirect('index.php');
    }
}
