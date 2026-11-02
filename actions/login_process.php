
<?php

require_once __DIR__ . '/../includes/auth.php';

// Hanya menerima POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('../user/login.php');
}

// Validasi CSRF
if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    redirect('../user/login.php?error=csrf');
}

$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';
$remember = isset($_POST['remember_me']);

// Validasi input
if ($username === '' || $password === '') {
    redirect('../user/login.php?error=empty');
}

// Cari akun berdasarkan username
$stmt = $pdo->prepare(
    "SELECT id_user, nama_lengkap, username, password, role
     FROM users
     WHERE username = :username
     LIMIT 1"
);

$stmt->execute(['username' => $username]);

$user = $stmt->fetch();

// Verifikasi password
if (!$user || !password_verify($password, $user['password'])) {
    redirect('../user/login.php?error=invalid');
}

// Regenerasi ID session setelah login
session_regenerate_id(true);

// Simpan data pengguna ke session
$_SESSION['user'] = [
    'id_user' => $user['id_user'],
    'nama_lengkap' => $user['nama_lengkap'],
    'username' => $user['username'],
    'role' => $user['role']
];

// Remember Me
if ($remember) {
    $token = bin2hex(random_bytes(32));
    $expires = time() + REMEMBER_DURATION;

    $storedToken = hash('sha256', $token) . '|' . $expires;

    $update = $pdo->prepare(
        "UPDATE users SET remember_token = :token WHERE id_user = :id"
    );

    $update->execute([
        'token' => $storedToken,
        'id' => $user['id_user']
    ]);

    set_remember_cookie($token, $expires);
} else {
    clear_remember_token($user['id_user']);
}

redirect('../user/index.php');
