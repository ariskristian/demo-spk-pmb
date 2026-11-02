<?php
// Mengambil kode kriteria dari URL
$kodeKriteria = trim($_GET['id'] ?? '');

if ($kodeKriteria === '') {
    echo '<div class="alert alert-danger">Kode kriteria tidak ditemukan.</div>';
    return;
}

// Mengambil data kriteria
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

// Mode tambah atau edit
$subId = (int) ($_GET['sub_id'] ?? $_POST['sub_id'] ?? 0);
$isEdit = $subId > 0;

$namaSubkriteria = '';
$nilai = '';
$errors = [];

// Mengambil data sub kriteria jika edit
if ($isEdit) {
    $stmt = $pdo->prepare(
        "SELECT * FROM subkriteria
         WHERE id_subkriteria = ? AND id_kriteria = ?"
    );
    $stmt->execute([$subId, $idKriteria]);
    $dataSub = $stmt->fetch();

    if (!$dataSub) {
        echo '<div class="alert alert-danger">Data sub kriteria tidak ditemukan.</div>';
        return;
    }

    $namaSubkriteria = $dataSub['nama_subkriteria'];
    $nilai = $dataSub['nilai'];
}

// Proses penyimpanan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Permintaan tidak valid. Silakan muat ulang halaman.';
    }

    $namaSubkriteria = trim($_POST['nama_subkriteria'] ?? '');
    $nilai = trim($_POST['nilai'] ?? '');

    if ($namaSubkriteria === '') {
        $errors[] = 'Nama sub kriteria wajib diisi.';
    }

    if ($nilai === '' || !is_numeric($nilai)) {
        $errors[] = 'Nilai harus berupa angka.';
    } elseif ((float) $nilai < 0 || (float) $nilai > 1) {
        $errors[] = 'Nilai harus berada di antara 0 sampai 1.';
    }

    // Periksa nama duplikat
    if (empty($errors)) {
        $sql = "SELECT COUNT(*) FROM subkriteria
                WHERE id_kriteria = ?
                AND LOWER(nama_subkriteria) = LOWER(?)";

        $params = [$idKriteria, $namaSubkriteria];

        if ($isEdit) {
            $sql .= " AND id_subkriteria != ?";
            $params[] = $subId;
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        if ((int) $stmt->fetchColumn() > 0) {
            $errors[] = 'Nama sub kriteria sudah digunakan.';
        }
    }

    // Simpan atau perbarui data
    if (empty($errors)) {
        try {
            if ($isEdit) {
                $stmt = $pdo->prepare(
                    "UPDATE subkriteria
                     SET nama_subkriteria = ?,
                         nilai = ?,
                         updated_at = CURRENT_TIMESTAMP
                     WHERE id_subkriteria = ?
                     AND id_kriteria = ?"
                );

                $stmt->execute([
                    $namaSubkriteria,
                    (float) $nilai,
                    $subId,
                    $idKriteria
                ]);

                $_SESSION['flash_subkriteria'] =
                    'Sub kriteria berhasil diperbarui.';

            } else {
                // Membuat kode sub kriteria otomatis
                $stmt = $pdo->query(
                    "SELECT MAX(CAST(SUBSTR(kode_subkriteria, 4) AS INTEGER))
                     FROM subkriteria
                     WHERE kode_subkriteria LIKE 'SUB%'"
                );

                $nomorBerikutnya = ((int) $stmt->fetchColumn()) + 1;

                $kodeSub = 'SUB' . str_pad(
                    $nomorBerikutnya,
                    3,
                    '0',
                    STR_PAD_LEFT
                );

                $stmt = $pdo->prepare(
                    "INSERT INTO subkriteria
                     (kode_subkriteria, id_kriteria, nama_subkriteria, nilai)
                     VALUES (?, ?, ?, ?)"
                );

                $stmt->execute([
                    $kodeSub,
                    $idKriteria,
                    $namaSubkriteria,
                    (float) $nilai
                ]);

                $_SESSION['flash_subkriteria'] =
                    'Sub kriteria berhasil ditambahkan.';
            }

            header(
                'Location: index.php?page=Subkriteria&id=' .
                urlencode($kodeKriteria)
            );
            exit;

        } catch (PDOException $e) {
            $errors[] = 'Gagal menyimpan data sub kriteria. Silakan periksa kembali.';
        }
    }
}
?>

<div class="content-card">

    <div class="card-header">
        <h2><?= ($isEdit ? 'Edit Sub Kriteria: ' : 'Tambah Sub Kriteria: ') . e($namaKriteria); ?></h2>

        <a href="index.php?page=Subkriteria&id=<?= urlencode($kodeKriteria); ?>"
           class="btn-small">
            <i class="fas fa-arrow-left"></i> Kembali
        </a>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= e($error); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST">

        <input type="hidden"
               name="csrf_token"
               value="<?= e(csrf_token()); ?>">

        <input type="hidden"
               name="sub_id"
               value="<?= $subId; ?>">

        <div class="form-group">
            <label for="nama_subkriteria">Nama Sub Kriteria</label>

            <input
                type="text"
                id="nama_subkriteria"
                name="nama_subkriteria"
                value="<?= e($namaSubkriteria); ?>"
                placeholder="Masukkan nama sub kriteria"
                required
            >
        </div>

        <div class="form-group">
            <label for="nilai">Nilai</label>

            <input
                type="number"
                id="nilai"
                name="nilai"
                value="<?= e((string) $nilai); ?>"
                placeholder="Contoh: 0.25"
                min="0"
                max="1"
                step="0.01"
                required
            >

            <small>Masukkan nilai dalam desimal, misalnya 0.25.</small>
        </div>

        <div class="form-actions">
            <button type="reset" class="btn-reset">
                Reset
            </button>

            <button type="submit" class="btn-save">
                <?= $isEdit ? 'Update' : 'Simpan'; ?>
            </button>
        </div>

    </form>
</div>