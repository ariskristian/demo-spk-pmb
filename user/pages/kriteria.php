
<?php
// Hapus kriteria
if ($_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['aksi'] ?? '') === 'hapus_kriteria') {

    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $_SESSION['flash_kriteria'] = 'Token keamanan tidak valid.';
    } else {
        try {
            $stmt = $pdo->prepare(
                'DELETE FROM kriteria WHERE id_kriteria = ?'
            );
            $stmt->execute([(int) $_POST['id_kriteria']]);

            $_SESSION['flash_kriteria'] = 'Kriteria berhasil dihapus.';
        } catch (PDOException $e) {
            $_SESSION['flash_kriteria'] =
                'Kriteria tidak dapat dihapus karena masih digunakan.';
        }
    }

    header('Location: index.php?page=Kriteria');
    exit;
}

// Notifikasi
$pesan = $_SESSION['flash_kriteria'] ?? null;
unset($_SESSION['flash_kriteria']);

// Pencarian
$search = trim($_GET['search'] ?? '');

// Jumlah entries
$entries = (int) ($_GET['entries'] ?? 10);
$entries = in_array($entries, [5, 10, 25, 50, 100], true)
    ? $entries : 10;

// Pagination
$halaman = max(1, (int) ($_GET['halaman'] ?? 1));

$where = '';
$params = [];

if ($search !== '') {
    $where = 'WHERE nama_kriteria LIKE ? OR kode_kriteria LIKE ?';
    $params = ["%$search%", "%$search%"];
}

// Hitung total data
$stmt = $pdo->prepare("SELECT COUNT(*) FROM kriteria $where");
$stmt->execute($params);
$totalData = (int) $stmt->fetchColumn();

$totalHalaman = max(1, (int) ceil($totalData / $entries));
$halaman = min($halaman, $totalHalaman);
$offset = ($halaman - 1) * $entries;

// Ambil data
$stmt = $pdo->prepare(
    "SELECT * FROM kriteria
     $where
     ORDER BY id_kriteria ASC
     LIMIT :limit OFFSET :offset"
);

foreach ($params as $i => $value) {
    $stmt->bindValue($i + 1, $value, PDO::PARAM_STR);
}

$stmt->bindValue(':limit', $entries, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();

$kriteria = $stmt->fetchAll();

$mulai = $totalData > 0 ? $offset + 1 : 0;
$akhir = min($offset + $entries, $totalData);
?>

<?php
$moduleTitle = 'Kriteria';
$moduleDescription = 'Kelola kriteria penilaian penerimaan mahasiswa baru.';
require __DIR__ . '/../includes/page_header.php';
?>

<?php if ($pesan): ?>
    <div class="alert alert-success">
        <?= e($pesan) ?>
    </div>
<?php endif; ?>

<section class="content-card">

    <div class="card-header">
        <a href="index.php?page=TambahKriteria" class="btn-primary">
            + Tambah Data
        </a>
    </div>

    <div class="table-toolbar">
        <form method="GET">
            <input type="hidden" name="page" value="Kriteria">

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
            <input type="hidden" name="page" value="Kriteria">
            <input type="hidden" name="entries" value="<?= $entries ?>">

            <label>
                Search:
                <input type="search" name="search"
                    value="<?= e($search) ?>"
                    placeholder="Cari kriteria...">
            </label>

            <button type="submit" class="btn-small btn-sub">Cari</button>
        </form>
    </div>

    <div class="table-responsive kriteria-table-responsive">
        <table class="kriteria-table">
            <thead>
                <tr>
                    <th>No</th>
                    <th>Nama Kriteria</th>
                    <th>Bobot</th>
                    <th>Cost/Benefit</th>
                    <th>Aksi</th>
                </tr>
            </thead>

            <tbody>
                <?php if ($kriteria): ?>
                    <?php foreach ($kriteria as $i => $k): ?>
                        <tr>
                            <td><?= $mulai + $i ?></td>

                            <td><?= e($k['nama_kriteria']) ?></td>

                            <td>
                                <?= number_format((float) $k['bobot'], 0, '.', '') ?>
                            </td>

                            <td><?= e(ucfirst($k['atribut'])) ?></td>

                            <td>
                                <div class="kriteria-actions">
                                    <a class="btn-small btn-sub"
                                        href="index.php?page=Subkriteria&id=<?= urlencode($k['kode_kriteria']); ?>">
                                        Sub Kriteria
                                    </a>

                                    <a class="btn-small btn-edit"
                                        href="index.php?page=TambahKriteria&id=<?= (int) $k['id_kriteria']; ?>">
                                        Update
                                    </a>

                                    <form method="POST" class="inline-form"
                                    onsubmit="return confirm('Yakin ingin menghapus kriteria ini?')">

                                    <input type="hidden" name="csrf_token"
                                        value="<?= e(csrf_token()) ?>">

                                    <input type="hidden" name="aksi"
                                        value="hapus_kriteria">

                                    <input type="hidden" name="id_kriteria"
                                        value="<?= (int) $k['id_kriteria'] ?>">

                                    <button type="submit"
                                        class="btn-small btn-delete">
                                        Delete
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                <?php else: ?>
                    <tr>
                        <td colspan="5">Data kriteria tidak ditemukan.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="table-footer">
        <span>
            Showing <?= $mulai ?> to <?= $akhir ?>
            of <?= $totalData ?> entries
        </span>

        <div class="pagination">
            <?php
            $queryDasar = [
                'page' => 'Kriteria',
                'entries' => $entries,
                'search' => $search
            ];
            ?>

            <a href="?<?= e(http_build_query($queryDasar + [
                'halaman' => max(1, $halaman - 1)
            ])) ?>">Previous</a>

            <span><?= $halaman ?> / <?= $totalHalaman ?></span>

            <a href="?<?= e(http_build_query($queryDasar + [
                'halaman' => min($totalHalaman, $halaman + 1)
            ])) ?>">Next</a>
        </div>
    </div>

</section>
