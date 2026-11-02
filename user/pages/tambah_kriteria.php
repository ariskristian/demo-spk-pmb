<?php
// Mode halaman: tambah atau edit
$isEdit = isset($_GET['id']) && $_GET['id'] !== '';
$idKriteria = $isEdit ? (int) $_GET['id'] : null;

$errors = [];
$namaKriteria = '';
$bobot = '';
$atribut = 'benefit';

// Mengambil data kriteria jika mode edit
if ($isEdit) {
    $stmt = $pdo->prepare(
        "SELECT * FROM kriteria WHERE id_kriteria = ?"
    );
    $stmt->execute([$idKriteria]);
    $kriteria = $stmt->fetch();

    if (!$kriteria) {
        echo '<div class="alert alert-danger">Data kriteria tidak ditemukan.</div>';
        return;
    }

    $namaKriteria = $kriteria['nama_kriteria'];
    $bobot = $kriteria['bobot'];
    $atribut = $kriteria['atribut'];
}

// Proses penyimpanan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Permintaan tidak valid. Silakan muat ulang halaman.';
    }

    $namaKriteria = trim($_POST['nama_kriteria'] ?? '');
    $bobot = trim($_POST['bobot'] ?? '');
    $atribut = $_POST['atribut'] ?? '';

    if ($namaKriteria === '') {
        $errors[] = 'Nama kriteria wajib diisi.';
    }

    if (
        $bobot === ''
        || filter_var($bobot, FILTER_VALIDATE_INT) === false
        || (int) $bobot <= 0
    ) {
        $errors[] = 'Bobot harus berupa bilangan bulat positif.';
    }

    if (!in_array($atribut, ['benefit', 'cost'], true)) {
        $errors[] = 'Atribut harus Benefit atau Cost.';
    }

    // Periksa nama kriteria agar tidak duplikat
    if (empty($errors)) {
        $sql = "SELECT COUNT(*) FROM kriteria
                WHERE LOWER(nama_kriteria) = LOWER(?)";
        $params = [$namaKriteria];

        if ($isEdit) {
            $sql .= " AND id_kriteria != ?";
            $params[] = $idKriteria;
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        if ((int) $stmt->fetchColumn() > 0) {
            $errors[] = 'Nama kriteria sudah digunakan.';
        }
    }

    // Simpan atau perbarui data
    if (empty($errors)) {
        try {
            if ($isEdit) {
                $stmt = $pdo->prepare(
                    "UPDATE kriteria
                     SET nama_kriteria = ?,
                         bobot = ?,
                         atribut = ?,
                         updated_at = CURRENT_TIMESTAMP
                     WHERE id_kriteria = ?"
                );

                $stmt->execute([
                    $namaKriteria,
                    (float) $bobot,
                    $atribut,
                    $idKriteria
                ]);

                $_SESSION['flash_kriteria'] = 'Data kriteria berhasil diperbarui.';
            } else {
                // Membuat kode kriteria otomatis, misalnya KRI006
                $stmt = $pdo->query(
                    "SELECT MAX(CAST(SUBSTR(kode_kriteria, 4) AS INTEGER))
                     FROM kriteria
                     WHERE kode_kriteria LIKE 'KRI%'"
                );

                $nomorBerikutnya = ((int) $stmt->fetchColumn()) + 1;
                $kodeKriteria = 'KRI' . str_pad(
                    $nomorBerikutnya,
                    3,
                    '0',
                    STR_PAD_LEFT
                );

                $stmt = $pdo->prepare(
                    "INSERT INTO kriteria
                     (kode_kriteria, nama_kriteria, bobot, atribut)
                     VALUES (?, ?, ?, ?)"
                );

                $stmt->execute([
                    $kodeKriteria,
                    $namaKriteria,
                    (float) $bobot,
                    $atribut
                ]);

                $_SESSION['flash_kriteria'] = 'Kriteria berhasil ditambahkan.';
            }

            header('Location: index.php?page=Kriteria');
            exit;

        } catch (PDOException $e) {
            $errors[] = 'Gagal menyimpan data kriteria. Silakan periksa kembali data.';
        }
    }
}
?>

<div class="content-card">
    <div class="card-header">
        <h2><?= $isEdit ? 'Edit Kriteria' : 'Tambah Kriteria'; ?></h2>

        <a href="index.php?page=Kriteria" class="btn-small">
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
        <input
            type="hidden"
            name="csrf_token"
            value="<?= e(csrf_token()); ?>"
        >

        <div class="form-group">
            <label for="nama_kriteria">Nama Kriteria</label>
            <input
                type="text"
                id="nama_kriteria"
                name="nama_kriteria"
                value="<?= e($namaKriteria); ?>"
                placeholder="Masukkan nama kriteria"
                required
            >
        </div>

        <div class="form-group">
            <label for="bobot">Bobot</label>
            <input
                type="number"
                id="bobot"
                name="bobot"
                value="<?= e((string) $bobot); ?>"
                placeholder="Contoh: 25"
                min="1"
                step="1"
                required
            >
            <small>Masukkan bobot berupa bilangan bulat positif, misalnya 25.</small>
        </div>

        <div class="form-group">
            <label for="atribut">Atribut</label>
            <select id="atribut" name="atribut" required>
                <option value="benefit" <?= $atribut === 'benefit' ? 'selected' : ''; ?>>
                    Benefit
                </option>
                <option value="cost" <?= $atribut === 'cost' ? 'selected' : ''; ?>>
                    Cost
                </option>
            </select>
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