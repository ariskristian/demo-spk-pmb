
<?php

require_once __DIR__ . '/../includes/auth.php';

require_guest();

$error = $_GET['error'] ?? '';

$errorMessages = [
    'invalid' => 'Username atau password yang kamu masukkan salah.',
    'empty' => 'Username dan password wajib diisi.',
    'csrf' => 'Sesi formulir tidak valid. Silakan coba kembali.'
];

$errorMessage = $errorMessages[$error] ?? '';

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login - <?= e(APP_NAME) ?></title>

    <link rel="stylesheet" href="../assets/css/login.css">
</head>
<body>

<div class="login-container">

    <div class="login-card">

        <div class="login-logo">
            <div class="logo-placeholder">M</div>
        </div>

        <div class="login-heading">
            <h1>SPK Penerimaan Mahasiswa Baru</h1>
            <p><?= e(APP_UNIVERSITY) ?></p>
        </div>

        <?php if ($errorMessage): ?>
            <div class="alert-error">
                <?= e($errorMessage) ?>
            </div>
        <?php endif; ?>

        <form action="../actions/login_process.php" method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>"
            >

            <div class="form-group">
                <label for="username">Username</label>

                <input
                    type="text"
                    id="username"
                    name="username"
                    placeholder="Masukkan username"
                    autocomplete="username"
                    required
                    autofocus
                >
            </div>

            <div class="form-group">
                <label for="password">Password</label>

                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Masukkan password"
                    autocomplete="current-password"
                    required
                >
            </div>

            <div class="form-options">
                <label class="remember-label">
                    <input
                        type="checkbox"
                        name="remember_me"
                        value="1"
                    >
                    <span>Remember me</span>
                </label>
            </div>

            <button type="submit" class="btn-login">
                Sign In
            </button>

        </form>

        <div class="login-footer">
            &copy; Universitas Milkyway - <?= e(APP_YEAR) ?>
        </div>

    </div>

</div>

</body>
</html>
