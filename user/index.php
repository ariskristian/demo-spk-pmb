
<?php

require_once __DIR__ . '/../includes/auth.php';

require_login();

$user = $_SESSION['user'];

// Mengambil halaman yang sedang dibuka
$page = $_GET['page'] ?? 'dashboard';

// Daftar halaman yang diizinkan
$pageTitles = [
    'dashboard' => 'Dashboard',
    'Kriteria' => 'Data Kriteria',
    'TambahKriteria' => 'Tambah Kriteria',
    'Subkriteria' => '',
    'TambahSubk' => 'Tambah Sub Kriteria',
    'DataUser' => 'Data User',
    'DataMahasiswa' => 'Data Mahasiswa',
    'TambahMahasiswa' => 'Tambah Mahasiswa',
    'SetAlternatif' => 'Set Data Alternatif',
    'HasilNB' => 'Hasil Naive Bayes',
    'HasilST' => 'Hasil SMART',
    'HasilSW' => 'Hasil SAW',
    'HasilTS' => 'Hasil TOPSIS',
    'HasilWP' => 'Hasil WP'
];

if (!array_key_exists($page, $pageTitles)) {
    $page = 'dashboard';
}

$pageTitle = $pageTitles[$page];

// Pemeriksaan hak akses
$isAdmin = ($user['role'] === 'admin');

// Halaman yang hanya boleh dibuka admin
$adminOnlyPages = [
    'TambahKriteria',
    'TambahSubk',
    'TambahMahasiswa',
    'DataUser'
];

// Blokir halaman khusus admin untuk dosen
if (!$isAdmin && in_array($page, $adminOnlyPages, true)) {
    http_response_code(403);
    exit('Akses ditolak. Halaman ini hanya dapat diakses oleh Admin.');
}

// Blokir seluruh permintaan perubahan data dari dosen
if (!$isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST') {
    http_response_code(403);
    exit('Akses ditolak. Akun Dosen hanya memiliki izin melihat data.');
}

// Mengambil periode seleksi aktif
$activePeriod = $pdo->query(
    "SELECT id_periode, nama_periode, tahun, kuota
     FROM periode_seleksi
     WHERE status = 'aktif'
     ORDER BY id_periode DESC
     LIMIT 1"
)->fetch();

$periodId = $activePeriod['id_periode'] ?? 0;

// Statistik mahasiswa
$totalMahasiswa = (int) $pdo->query(
    "SELECT COUNT(*) FROM mahasiswa"
)->fetchColumn();

// Statistik kriteria
$totalKriteria = (int) $pdo->query(
    "SELECT COUNT(*) FROM kriteria"
)->fetchColumn();

// Statistik alternatif periode aktif
$stmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM alternatif
     WHERE id_periode = :periode"
);

$stmt->execute(['periode' => $periodId]);

$totalAlternatif = (int) $stmt->fetchColumn();

// Data mahasiswa dan nilai NB
$stmt = $pdo->prepare(
    "SELECT
        m.id_mahasiswa,
        m.nim,
        m.nama_mahasiswa,
        m.program_studi,
        m.jenis_kelamin,
        m.tempat_lahir,
        m.tanggal_lahir,
        m.alamat,
        hs.nilai_nb,
        hs.nilai_smart,
        hs.nilai_saw,
        hs.nilai_topsis,
        hs.nilai_wp
     FROM mahasiswa m
     INNER JOIN (
        SELECT id_mahasiswa
        FROM alternatif
        WHERE id_periode = :periode_alternatif
        GROUP BY id_mahasiswa
        HAVING COUNT(DISTINCT id_kriteria) = (
            SELECT COUNT(*) FROM kriteria
        )
     ) peserta ON peserta.id_mahasiswa = m.id_mahasiswa
     LEFT JOIN (
        SELECT
            id_mahasiswa,
            MAX(CASE WHEN metode = 'NB' THEN nilai_akhir END) AS nilai_nb,
            MAX(CASE WHEN metode = 'SMART' THEN nilai_akhir END) AS nilai_smart,
            MAX(CASE WHEN metode = 'SAW' THEN nilai_akhir END) AS nilai_saw,
            MAX(CASE WHEN metode = 'TOPSIS' THEN nilai_akhir END) AS nilai_topsis,
            MAX(CASE WHEN metode = 'WP' THEN nilai_akhir END) AS nilai_wp
        FROM hasil_seleksi
        WHERE id_periode = :periode_hasil
        GROUP BY id_mahasiswa
     ) hs ON hs.id_mahasiswa = m.id_mahasiswa
     ORDER BY m.id_mahasiswa DESC
     LIMIT 10"
);

$stmt->execute([
    'periode_alternatif' => $periodId,
    'periode_hasil' => $periodId
]);

$mahasiswaList = $stmt->fetchAll();

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title><?= e($pageTitle) ?> - <?= e(APP_UNIVERSITY) ?></title>

    <link rel="stylesheet" href="../assets/css/dashboard.css">
</head>

<body>

<!-- HEADER -->
<header class="navbar">

    <div class="brand">
        <div class="brand-logo">M</div>

        <div class="brand-text">
            <h2>Universitas Milkyway</h2>
            <p>SPK Penerimaan Mahasiswa Baru</p>
        </div>
    </div>

    <!-- NAVIGATION -->
    <ul class="nav-menu">

        <li class="nav-item">
            <a href="index.php?page=dashboard"
               class="nav-link <?= $page === 'dashboard' ? 'active' : '' ?>">
                <span>⌂</span>
                Home
            </a>
        </li>

        <!-- MASTER DATA -->
        <li class="nav-item">

            <a href="#" class="nav-link">
                Master Data
                <span class="dropdown-arrow">▼</span>
            </a>

            <ul class="dropdown-menu">

                <li class="dropdown-heading">Master Data</li>
                <?php if ($isAdmin): ?>
                    <li>
                        <a href="index.php?page=DataUser">
                            Data User
                        </a>
                    </li>
                <?php endif; ?>
                <li>
                    <a href="index.php?page=Kriteria">
                        Data Kriteria
                    </a>
                </li>

                <li>
                    <a href="index.php?page=DataMahasiswa">
                        Data Mahasiswa
                    </a>
                </li>

                <li>
                    <a href="index.php?page=SetAlternatif">
                        Set Data Alternatif
                    </a>
                </li>

            </ul>

        </li>

        <!-- ANALISA -->
        <li class="nav-item">

            <a href="#" class="nav-link">
                Analisa
                <span class="dropdown-arrow">▼</span>
            </a>

            <ul class="dropdown-menu">

                <li class="dropdown-heading">Metode SPK</li>

                <li>
                    <a href="index.php?page=HasilNB">
                        Hasil Naive Bayes
                    </a>
                </li>

                <li>
                    <a href="index.php?page=HasilST">
                        Hasil SMART
                    </a>
                </li>

                <li>
                    <a href="index.php?page=HasilSW">
                        Hasil SAW
                    </a>
                </li>

                <li>
                    <a href="index.php?page=HasilTS">
                        Hasil TOPSIS
                    </a>
                </li>

                <li>
                    <a href="index.php?page=HasilWP">
                        Hasil WP
                    </a>
                </li>

            </ul>

        </li>

    </ul>

    <!-- USER -->
    <div class="nav-user">

        <div class="user-info">
            <strong><?= e($user['nama_lengkap']) ?></strong>
            <span><?= $isAdmin ? 'Admin' : 'User' ?></span>
        </div>

        <form action="../actions/logout.php" method="POST">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e(csrf_token()) ?>">

            <button type="submit" class="logout-button">
                Logout
            </button>

        </form>

    </div>

</header>


<!-- MAIN CONTENT -->
<main class="main-content">

    <?php if ($page === 'dashboard'): ?>

        <!-- PAGE HEADING -->
        <section class="page-heading">

            <div>
                <h1>Dashboard</h1>

                <p>
                    Selamat datang di Sistem Pendukung Keputusan
                    Penerimaan Mahasiswa Baru Universitas Milkyway.
                </p>
            </div>

        </section>


        <!-- STATISTICS -->
        <section class="stats-grid">

            <div class="stat-card">

                <div class="stat-info">
                    <p>Jumlah Mahasiswa</p>
                    <h2><?= number_format($totalMahasiswa) ?></h2>
                </div>

                <div class="stat-icon icon-student">
                    ♟
                </div>

            </div>


            <div class="stat-card">

                <div class="stat-info">
                    <p>Jumlah Kriteria</p>
                    <h2><?= number_format($totalKriteria) ?></h2>
                </div>

                <div class="stat-icon icon-criteria">
                    ☷
                </div>

            </div>


            <div class="stat-card">

                <div class="stat-info">
                    <p>Data Alternatif</p>
                    <h2><?= number_format($totalAlternatif) ?></h2>
                </div>

                <div class="stat-icon icon-alternative">
                    ◈
                </div>

            </div>

        </section>


        <!-- MAHASISWA TABLE -->
        <section class="content-card">

            <div class="card-header">

                <div>
                    <h2>Data Mahasiswa</h2>

                    <p>
                        Daftar mahasiswa yang terdaftar dalam sistem.
                    </p>
                </div>

                <span class="badge-role">
                    <?= $activePeriod
                        ? 'Periode ' . e($activePeriod['tahun'])
                        : 'Belum ada periode aktif' ?>
                </span>

            </div>


            <div class="table-responsive" id="home-student-table">

                <table>

                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>NIM</th>
                            <th>Nama Mahasiswa</th>
                            <th>Program Studi</th>
                            <th>Gender</th>
                            <th>Tempat Lahir</th>
                            <th>Tanggal Lahir</th>
                            <th>Alamat</th>
                            <th>Nilai NB</th>
                            <th>Nilai SMART</th>
                            <th>Nilai SAW</th>
                            <th>Nilai TOPSIS</th>
                            <th>Nilai WP</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (count($mahasiswaList) > 0): ?>

                            <?php foreach ($mahasiswaList as $index => $m): ?>

                                <tr>

                                    <td><?= $index + 1 ?></td>

                                    <td><?= e($m['nim']) ?></td>

                                    <td>
                                        <?= e($m['nama_mahasiswa']) ?>
                                    </td>

                                    <td>
                                        <?= e($m['program_studi']) ?>
                                    </td>

                                    <td>
                                        <?= e($m['jenis_kelamin']) ?>
                                    </td>

                                    <td>
                                        <?= e($m['tempat_lahir']) ?>
                                    </td>

                                    <td>
                                        <?= !empty($m['tanggal_lahir'])
                                            ? date(
                                                'd-m-Y',
                                                strtotime($m['tanggal_lahir'])
                                            )
                                            : '-' ?>
                                    </td>

                                    <td>
                                        <?= e($m['alamat']) ?>
                                    </td>

                                    <?php foreach (
                                        ['nilai_nb', 'nilai_smart', 'nilai_saw', 'nilai_topsis', 'nilai_wp']
                                        as $kolomNilai
                                    ): ?>
                                        <td>
                                            <?= $m[$kolomNilai] !== null
                                                ? number_format(
                                                    (float) $m[$kolomNilai],
                                                    2,
                                                    '.',
                                                    ''
                                                )
                                                : '-' ?>
                                        </td>
                                    <?php endforeach; ?>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="13" class="empty-data">
                                    Belum ada data mahasiswa.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

    <?php elseif ($page === 'Kriteria'): ?>

        <?php require __DIR__ . '/pages/kriteria.php'; ?>

    <?php elseif ($page === 'TambahKriteria'): ?>

        <?php require __DIR__ . '/pages/tambah_kriteria.php'; ?>

    <?php elseif ($page === 'Subkriteria'): ?>

        <?php require __DIR__ . '/pages/subkriteria.php'; ?>

    <?php elseif ($page === 'TambahSubk'): ?>

        <?php require __DIR__ . '/pages/tambah_subkriteria.php'; ?>

    <?php elseif ($page === 'DataMahasiswa'): ?>

        <?php require __DIR__ . '/pages/mahasiswa.php'; ?>

    <?php elseif ($page === 'TambahMahasiswa'): ?>

        <?php require __DIR__ . '/pages/tambah_mahasiswa.php'; ?>

    <?php elseif ($page === 'SetAlternatif'): ?>

        <?php require __DIR__ . '/pages/alternatif.php'; ?>


    <?php elseif ($page === 'HasilNB'): ?>

        <?php require __DIR__ . '/pages/hasil_nb.php'; ?>

    <?php elseif ($page === 'HasilST'): ?>
        
        <?php require __DIR__ . '/pages/hasil_smart.php'; ?>

    <?php elseif ($page === 'HasilSW'): ?>
        <?php require __DIR__ . '/pages/hasil_saw.php'; ?>

    <?php elseif ($page === 'HasilTS'): ?>
        <?php require __DIR__ . '/pages/hasil_topsis.php'; ?>

    <?php elseif ($page === 'HasilWP'): ?>
        <?php require __DIR__ . '/pages/hasil_wp.php'; ?>


    <?php else: ?>

        <!-- TEMPORARY MODULE PLACEHOLDER -->
        <?php if ($page === 'DataUser'): ?>
            <?php
            $moduleTitle = 'Data User';
            $moduleDescription = 'Daftar pengguna yang terdaftar dalam sistem.';
            require __DIR__ . '/includes/page_header.php';
            ?>
        <?php else: ?>
            <section class="page-heading">
                <div>
                    <h1><?= e($pageTitle) ?></h1>
                    <p>Modul SPK Penerimaan Mahasiswa Baru.</p>
                </div>
            </section>
        <?php endif; ?>

        <section class="placeholder-card">

            <h2><?= e($pageTitle) ?></h2>

            <p>
                Modul ini belum dikembangkan.
                Fitur akan tersedia setelah tahap pengembangan
                dashboard selesai.
            </p>

        </section>

    <?php endif; ?>

</main>


<footer class="footer">
    &copy; Universitas Milkyway - <?= e(APP_YEAR) ?>
</footer>

</body>
</html>
