
<?php
// Proses hapus mahasiswa
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['aksi'] ?? '') === 'hapus_mahasiswa') {

    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $_SESSION['flash_mahasiswa'] = 'Permintaan tidak valid.';
    } else {
        $idMahasiswa = (int) ($_POST['id_mahasiswa'] ?? 0);

        try {
            $stmt = $pdo->prepare(
                "DELETE FROM mahasiswa WHERE id_mahasiswa = ?"
            );
            $stmt->execute([$idMahasiswa]);

            $_SESSION['flash_mahasiswa'] = $stmt->rowCount() > 0
                ? 'Data mahasiswa berhasil dihapus.'
                : 'Data mahasiswa tidak ditemukan.';

        } catch (PDOException $e) {
            $_SESSION['flash_mahasiswa'] =
                'Data mahasiswa tidak dapat dihapus karena sudah digunakan pada data alternatif atau proses seleksi.';
        }
    }

    header('Location: index.php?page=DataMahasiswa');
    exit;
}

// Notifikasi
$pesan = $_SESSION['flash_mahasiswa'] ?? null;
unset($_SESSION['flash_mahasiswa']);

// Pencarian
$search = trim($_GET['search'] ?? '');

// Jumlah entries
$entries = (int) ($_GET['entries'] ?? 10);
$entries = in_array($entries, [5, 10, 25, 50, 100], true)
    ? $entries : 10;

// Menghitung total data
$stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM mahasiswa
     WHERE nim LIKE ?
        OR nama_mahasiswa LIKE ?
        OR program_studi LIKE ?"
);

$keyword = '%' . $search . '%';
$stmt->execute([$keyword, $keyword, $keyword]);

$totalData = (int) $stmt->fetchColumn();

// Pagination
$totalHalaman = max(1, (int) ceil($totalData / $entries));
$halaman = max(1, min(
    (int) ($_GET['halaman'] ?? 1),
    $totalHalaman
));

$mulai = ($halaman - 1) * $entries;

// Mengambil data mahasiswa
$stmt = $pdo->prepare(
    "SELECT *
     FROM mahasiswa
     WHERE nim LIKE ?
        OR nama_mahasiswa LIKE ?
        OR program_studi LIKE ?
     ORDER BY id_mahasiswa DESC
     LIMIT ? OFFSET ?"
);

$stmt->bindValue(1, $keyword, PDO::PARAM_STR);
$stmt->bindValue(2, $keyword, PDO::PARAM_STR);
$stmt->bindValue(3, $keyword, PDO::PARAM_STR);
$stmt->bindValue(4, $entries, PDO::PARAM_INT);
$stmt->bindValue(5, $mulai, PDO::PARAM_INT);
$stmt->execute();

$mahasiswa = $stmt->fetchAll();

$nomorAwal = $totalData > 0 ? $mulai + 1 : 0;
$nomorAkhir = min($mulai + $entries, $totalData);
?>

<?php
$moduleTitle = 'Data Mahasiswa';
$moduleDescription = 'Daftar mahasiswa yang terdaftar dalam sistem.';
require __DIR__ . '/../includes/page_header.php';
?>

<section class="content-card">

    <div class="card-header">
        <a href="index.php?page=TambahMahasiswa" class="btn-primary">
            <i class="fas fa-plus"></i> Tambah Data
        </a>
    </div>

    <?php if ($pesan): ?>
        <div class="alert alert-success">
            <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <div class="table-toolbar">

        <form method="GET">
            <input type="hidden" name="page" value="DataMahasiswa">

            <label>
                Show
                <select name="entries" onchange="this.form.submit()">
                    <?php foreach ([5, 10, 25, 50, 100] as $jumlah): ?>
                        <option value="<?= $jumlah ?>"
                            <?= $entries === $jumlah ? 'selected' : '' ?>>
                            <?= $jumlah ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                entries
            </label>
        </form>

        <form method="GET">
            <input type="hidden" name="page" value="DataMahasiswa">
            <input type="hidden" name="entries" value="<?= $entries ?>">

            <label>
                Search:
                <input
                    type="search"
                    name="search"
                    value="<?= e($search) ?>"
                    placeholder="Cari NIM, nama, atau prodi..."
                >
            </label>

            <button type="submit" class="btn-small btn-sub">
                Cari
            </button>
        </form>

    </div>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>NIM</th>
                    <th>Nama Mahasiswa</th>
                    <th>Program Studi</th>
                    <th>Jenis Kelamin</th>
                    <th>Tempat Lahir</th>
                    <th>Tanggal Lahir</th>
                    <th>Alamat</th>
                    <th>Aksi</th>
                </tr>
            </thead>

            <tbody>
                <?php if ($mahasiswa): ?>

                    <?php foreach ($mahasiswa as $i => $m): ?>
                        <tr>
                            <td><?= $mulai + $i + 1 ?></td>
                            <td><?= e($m['nim']) ?></td>
                            <td><?= e($m['nama_mahasiswa']) ?></td>
                            <td><?= e($m['program_studi']) ?></td>
                            <td><?= e($m['jenis_kelamin']) ?></td>
                            <td><?= e($m['tempat_lahir'] ?? '-') ?></td>

                            <td>
                                <?php
                                echo !empty($m['tanggal_lahir'])
                                    ? date('d-m-Y', strtotime($m['tanggal_lahir']))
                                    : '-';
                                ?>
                            </td>

                            <td><?= e($m['alamat'] ?? '-') ?></td>

                            <td>

                                <a
                                    href="index.php?page=TambahMahasiswa&id=<?= (int) $m['id_mahasiswa'] ?>"
                                    class="btn-small btn-edit"
                                >
                                    Update
                                </a>

                                <form
                                    method="POST"
                                    class="inline-form"
                                    onsubmit="return confirm('Yakin ingin menghapus data mahasiswa ini?')"
                                >
                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= e(csrf_token()) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="aksi"
                                        value="hapus_mahasiswa"
                                    >

                                    <input
                                        type="hidden"
                                        name="id_mahasiswa"
                                        value="<?= (int) $m['id_mahasiswa'] ?>"
                                    >

                                    <button
                                        type="submit"
                                        class="btn-small btn-delete"
                                    >
                                        Delete
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="9">
                            Data mahasiswa tidak ditemukan.
                        </td>
                    </tr>

                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="table-footer">

        <span>
            Showing <?= $nomorAwal ?> to <?= $nomorAkhir ?>
            of <?= $totalData ?> entries
        </span>

        <div class="pagination">
            <?php
            $queryDasar = [
                'page' => 'DataMahasiswa',
                'entries' => $entries,
                'search' => $search
            ];
            ?>

            <a href="?<?= e(http_build_query($queryDasar + [
                'halaman' => max(1, $halaman - 1)
            ])) ?>">
                Previous
            </a>

            <span><?= $halaman ?> / <?= $totalHalaman ?></span>

            <a href="?<?= e(http_build_query($queryDasar + [
                'halaman' => min($totalHalaman, $halaman + 1)
            ])) ?>">
                Next
            </a>
        </div>

    </div>

</section>
