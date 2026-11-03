
<?php
// Mengambil kode kriteria dari URL
$kodeKriteria = trim($_GET['id'] ?? '');

if ($kodeKriteria === '') {
    echo '<div class="alert alert-danger">Kode kriteria tidak ditemukan.</div>';
    return;
}

// Mengambil informasi kriteria
$stmt = $pdo->prepare(
    "SELECT * FROM kriteria WHERE kode_kriteria = ?"
);
$stmt->execute([$kodeKriteria]);
$dataKriteria = $stmt->fetch();

if (!$dataKriteria) {
    echo '<div class="alert alert-danger">Data kriteria tidak ditemukan.</div>';
    return;
}

$idKriteria = (int) $dataKriteria['id_kriteria'];
$namaKriteria = $dataKriteria['nama_kriteria'];

// Proses hapus subkriteria
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hapus_subkriteria'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $_SESSION['flash_subkriteria'] = 'Permintaan tidak valid.';
    } else {
        $idSubkriteria = (int) ($_POST['id_subkriteria'] ?? 0);

        try {
            $stmt = $pdo->prepare(
                "DELETE FROM subkriteria
                 WHERE id_subkriteria = ? AND id_kriteria = ?"
            );
            $stmt->execute([$idSubkriteria, $idKriteria]);

            $_SESSION['flash_subkriteria'] = $stmt->rowCount() > 0
                ? 'Sub kriteria berhasil dihapus.'
                : 'Data sub kriteria tidak ditemukan.';
        } catch (PDOException $e) {
            $_SESSION['flash_subkriteria'] =
                'Sub kriteria tidak dapat dihapus karena sedang digunakan oleh data alternatif.';
        }
    }

    header('Location: index.php?page=Subkriteria&id=' . urlencode($kodeKriteria));
    exit;
}

// Pesan notifikasi
$flash = $_SESSION['flash_subkriteria'] ?? '';
unset($_SESSION['flash_subkriteria']);

// Pengaturan pencarian dan pagination
$search = trim($_GET['search'] ?? '');
$entries = (int) ($_GET['entries'] ?? 10);

if (!in_array($entries, [5, 10, 25, 50, 100], true)) {
    $entries = 10;
}

$halaman = max(1, (int) ($_GET['halaman'] ?? 1));

// Menghitung jumlah data
$sqlCount = "SELECT COUNT(*) FROM subkriteria
             WHERE id_kriteria = :id_kriteria";

$params = [':id_kriteria' => $idKriteria];

if ($search !== '') {
    $sqlCount .= " AND nama_subkriteria LIKE :search";
    $params[':search'] = '%' . $search . '%';
}

$stmt = $pdo->prepare($sqlCount);
$stmt->execute($params);
$totalData = (int) $stmt->fetchColumn();

$totalHalaman = max(1, (int) ceil($totalData / $entries));
$halaman = min($halaman, $totalHalaman);
$offset = ($halaman - 1) * $entries;

// Mengambil data subkriteria
$sql = "SELECT *
        FROM subkriteria
        WHERE id_kriteria = :id_kriteria";

if ($search !== '') {
    $sql .= " AND nama_subkriteria LIKE :search";
}

$sql .= " ORDER BY id_subkriteria ASC
          LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);
$stmt->bindValue(':id_kriteria', $idKriteria, PDO::PARAM_INT);

if ($search !== '') {
    $stmt->bindValue(':search', '%' . $search . '%', PDO::PARAM_STR);
}

$stmt->bindValue(':limit', $entries, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();

$subkriteria = $stmt->fetchAll();

$mulai = $totalData > 0 ? $offset + 1 : 0;
$akhir = min($offset + $entries, $totalData);
?>

<?php
$moduleTitle = 'Sub Kriteria: ' . $namaKriteria;
$moduleDescription = 'Kelola subkriteria berdasarkan kriteria yang dipilih.';
require __DIR__ . '/../includes/page_header.php';
?>

<div class="content-card">

    <div class="card-header">
        <a href="index.php?page=TambahSubk&id=<?= urlencode($kodeKriteria); ?>"
           class="btn-primary">
            + Tambah Data
        </a>

        <a href="index.php?page=Kriteria"
           class="btn-small">
            <i class="fas fa-arrow-left"></i> Kembali
        </a>
    </div>

    <?php if ($flash !== ''): ?>
        <div class="alert">
            <?= e($flash); ?>
        </div>
    <?php endif; ?>

    <div class="table-toolbar">

        <form method="GET">
            <input type="hidden" name="page" value="Subkriteria">
            <input type="hidden" name="id" value="<?= e($kodeKriteria); ?>">

            <label>
                Show
                <select name="entries" onchange="this.form.submit()">
                    <?php foreach ([5, 10, 25, 50, 100] as $jumlah): ?>
                        <option value="<?= $jumlah; ?>"
                            <?= $entries === $jumlah ? 'selected' : ''; ?>>
                            <?= $jumlah; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                entries
            </label>
        </form>

        <form method="GET">
            <input type="hidden" name="page" value="Subkriteria">
            <input type="hidden" name="id" value="<?= e($kodeKriteria); ?>">
            <input type="hidden" name="entries" value="<?= $entries; ?>">

            <label>
                Search:
                <input type="search" name="search"
                       value="<?= e($search); ?>"
                       placeholder="Cari sub kriteria...">
            </label>

            <button type="submit" class="btn-small btn-sub">
                Cari
            </button>
        </form>

    </div>

    <div class="table-responsive subkriteria-table-responsive">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Sub Kriteria</th>
                    <th>Kriteria</th>
                    <th>Nilai</th>
                    <th>Aksi</th>
                </tr>
            </thead>

            <tbody>
                <?php if (count($subkriteria) > 0): ?>

                    <?php foreach ($subkriteria as $i => $s): ?>
                        <tr>
                            <td><?= $offset + $i + 1; ?></td>

                            <td><?= e($s['nama_subkriteria']); ?></td>

                            <td><?= e($namaKriteria); ?></td>

                            <td><?= e((string) $s['nilai']); ?></td>

                            <td>
                                <div class="subkriteria-actions">
                                    <a class="btn-small btn-edit"
                                       href="index.php?page=TambahSubk&id=<?= urlencode($kodeKriteria); ?>&sub_id=<?= (int) $s['id_subkriteria']; ?>">
                                    Update
                                </a>

                                <form method="POST"
                                      class="inline-form"
                                      onsubmit="return confirm('Yakin ingin menghapus sub kriteria ini?')">

                                    <input type="hidden"
                                           name="csrf_token"
                                           value="<?= e(csrf_token()); ?>">

                                    <input type="hidden"
                                           name="id_subkriteria"
                                           value="<?= (int) $s['id_subkriteria']; ?>">

                                    <button type="submit"
                                            name="hapus_subkriteria"
                                            class="btn-small btn-delete">
                                        Hapus
                                    </button>
                                </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5" style="text-align:center;">
                            Belum ada data sub kriteria.
                        </td>
                    </tr>

                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="table-footer">

        <div>
            Showing <?= $mulai; ?> to <?= $akhir; ?>
            of <?= $totalData; ?> entries
        </div>

        <div class="pagination">

            <?php
            $queryPagination = [
                'page' => 'Subkriteria',
                'id' => $kodeKriteria,
                'entries' => $entries,
                'search' => $search
            ];
            ?>

            <?php if ($halaman > 1): ?>
                <a href="?<?= e(http_build_query($queryPagination + ['halaman' => $halaman - 1])); ?>">
                    Previous
                </a>
            <?php else: ?>
                <span>Previous</span>
            <?php endif; ?>

            <span><?= $halaman; ?> / <?= $totalHalaman; ?></span>

            <?php if ($halaman < $totalHalaman): ?>
                <a href="?<?= e(http_build_query($queryPagination + ['halaman' => $halaman + 1])); ?>">
                    Next
                </a>
            <?php else: ?>
                <span>Next</span>
            <?php endif; ?>

        </div>
    </div>

</div>
