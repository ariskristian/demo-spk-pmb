
<?php

// Mengamankan output HTML
function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Membuat token CSRF
function csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

// Memvalidasi token CSRF
function verify_csrf_token($token)
{
    return isset($_SESSION['csrf_token'])
        && is_string($token)
        && hash_equals($_SESSION['csrf_token'], $token);
}

// Redirect ke halaman tertentu
function redirect($url)
{
    header('Location: ' . $url);
    exit;
}


function kode_kriteria_tampilan($kode)
{
    if (preg_match('/^KRI(\\d+)$/i', (string) $kode, $match)) {
        return 'C' . (int) $match[1];
    }

    return $kode;
}
