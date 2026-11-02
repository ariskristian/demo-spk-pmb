
<?php
$idMahasiswa = (int) ($_GET['id'] ?? 0);
$modeEdit = $idMahasiswa > 0;

$errors = [];
$data = [];
$selectedSubcriteria = [];

// Pastikan terdapat periode seleksi aktif.
if ($periodId <= 0) {
    $errors[] = 'Tidak ada periode seleksi aktif. Aktifkan periode terlebih dahulu.';
}

// Ambil seluruh kriteria.
$criteria = $pdo->query("
    SELECT id_kriteria, kode_kriteria, nama_kriteria
    FROM kriteria
    ORDER BY id_kriteria ASC
")->fetchAll();

// Ambil seluruh subkriteria.
$subcriteria = $pdo->query("
    SELECT
        id_subkriteria,
        id_kriteria,
        nama_subkriteria,
        nilai
    FROM subkriteria
    ORDER BY id_kriteria ASC, id_subkriteria ASC
")->fetchAll();

// Kelompokkan subkriteria berdasarkan kriteria.
$subcriteriaByCriteria = [];
$validSubcriteria = [];

foreach ($subcriteria as $item) {
    $criterionId = (int) $item['id_kriteria'];
    $subId = (int) $item['id_subkriteria'];

    $subcriteriaByCriteria[$criterionId][] = $item;
    $validSubcriteria[$criterionId][$subId] = true;
}

// Pastikan jumlah kriteria sesuai kebutuhan PMB.
if (count($criteria) !== 5) {
    $errors[] = 'Jumlah kriteria harus tepat 5 sebelum data alternatif dapat ditambahkan.';
}

// Ambil data mahasiswa jika sedang edit.
if ($modeEdit) {
    $stmt = $pdo->prepare("
        SELECT id_mahasiswa, nim, nama_mahasiswa, program_studi
        FROM mahasiswa
        WHERE id_mahasiswa = ?
    ");
    $stmt->execute([$idMahasiswa]);
    $data = $stmt->fetch() ?: [];

    if (empty($data)) {
        $errors[] = 'Data mahasiswa tidak ditemukan.';
    } else {
        // Ambil nilai alternatif yang sudah tersimpan.
        $stmt = $pdo->prepare("
            SELECT id_kriteria, id_subkriteria
            FROM alternatif
            WHERE id_mahasiswa = ?
            AND id_periode = ?
        ");
        $stmt->execute([$idMahasiswa, $periodId]);

        foreach ($stmt->fetchAll() as $item) {
            $selectedSubcriteria[(int) $item['id_kriteria']] =
                (int) $item['id_subkriteria'];
        }
    }
}

// Proses penyimpanan formulir.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Permintaan tidak valid. Silakan muat ulang halaman.';
    }

    if ($periodId <= 0) {
        $errors[] = 'Tidak ada periode seleksi aktif.';
    }

    if (count($criteria) !== 5) {
        $errors[] = 'Data harus memiliki tepat 5 kriteria.';
    }

    $idMahasiswaPost = (int) ($_POST['id_mahasiswa'] ?? 0);
    $submittedSubcriteria = $_POST['subkriteria'] ?? [];

    if (!is_array($submittedSubcriteria)) {
        $submittedSubcriteria = [];
    }

    // Validasi mahasiswa.
    $stmt = $pdo->prepare("
        SELECT id_mahasiswa, nim, nama_mahasiswa, program_studi
        FROM mahasiswa
        WHERE id_mahasiswa = ?
    ");
    $stmt->execute([$idMahasiswaPost]);
    $mahasiswaPost = $stmt->fetch();

    if (!$mahasiswaPost) {
        $errors[] = 'Silakan pilih mahasiswa yang valid.';
    }

    // Pada mode edit, mahasiswa tidak boleh diganti.
    if ($modeEdit && $idMahasiswaPost !== $idMahasiswa) {
        $errors[] = 'Mahasiswa yang diedit tidak sesuai.';
    }

    // Validasi kelima pilihan subkriteria.
    $validatedSelections = [];

    foreach ($criteria as $criterion) {
        $criterionId = (int) $criterion['id_kriteria'];

        $subId = filter_var(
            $submittedSubcriteria[$criterionId] ?? null,
            FILTER_VALIDATE_INT
        );

        if (
            $subId === false
            || $subId === null
            || !isset($validSubcriteria[$criterionId][$subId])
        ) {
            $errors[] = 'Silakan pilih subkriteria yang valid untuk '
                . $criterion['nama_kriteria'] . '.';
        } else {
            $validatedSelections[$criterionId] = $subId;
        }

        // Pertahankan pilihan jika validasi gagal.
        $selectedSubcriteria[$criterionId] = $subId ?: 0;
    }

    // Simpan data jika semua validasi berhasil.
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // Mode tambah: pastikan mahasiswa belum terdaftar.
            if (!$modeEdit) {
                $stmt = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM alternatif
                    WHERE id_mahasiswa = ?
                    AND id_periode = ?
                ");
                $stmt->execute([$idMahasiswaPost, $periodId]);

                if ((int) $stmt->fetchColumn() > 0) {
                    throw new RuntimeException(
                        'Mahasiswa sudah terdaftar sebagai alternatif pada periode ini.'
                    );
                }
            }

            // Simpan atau perbarui setiap nilai kriteria.
            $stmt = $pdo->prepare("
                INSERT INTO alternatif (
                    id_periode,
                    id_mahasiswa,
                    id_kriteria,
                    id_subkriteria
                )
                VALUES (?, ?, ?, ?)

                ON CONFLICT (
                    id_periode,
                    id_mahasiswa,
                    id_kriteria
                )
                DO UPDATE SET
                    id_subkriteria = excluded.id_subkriteria,
                    updated_at = CURRENT_TIMESTAMP
            ");

            foreach ($validatedSelections as $criterionId => $subId) {
                $stmt->execute([
                    $periodId,
                    $idMahasiswaPost,
                    $criterionId,
                    $subId
                ]);
            }

            $pdo->commit();

            $_SESSION['flash_alternatif'] = $modeEdit
                ? 'Data alternatif berhasil diperbarui.'
                : 'Data alternatif berhasil ditambahkan.';

            redirect('index.php?page=SetAlternatif');

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Data alternatif gagal disimpan. Seluruh perubahan telah dibatalkan.';
        }
    }

    // Pertahankan pilihan mahasiswa setelah validasi gagal.
    if ($mahasiswaPost) {
        $data = $mahasiswaPost;
    }
}

// Ambil daftar mahasiswa yang belum menjadi alternatif.
// Pada mode edit, mahasiswa yang sedang diedit tetap ditampilkan.
if (!$modeEdit) {
    $mahasiswaList = $pdo->prepare("
        SELECT
            m.id_mahasiswa,
            m.nim,
            m.nama_mahasiswa,
            m.program_studi
        FROM mahasiswa m
        WHERE NOT EXISTS (
            SELECT 1
            FROM alternatif a
            WHERE a.id_mahasiswa = m.id_mahasiswa
            AND a.id_periode = ?
        )
        ORDER BY m.nama_mahasiswa ASC
    ");
    $mahasiswaList->execute([$periodId]);
    $mahasiswaList = $mahasiswaList->fetchAll();
}
?>

<div class="content-card">

    <div class="card-header">
        <h3><?= $modeEdit ? 'Edit Data Alternatif' : 'Tambah Data Alternatif' ?></h3>

        <a href="index.php?page=SetAlternatif" class="btn-small">
            <i class="fas fa-arrow-left"></i> Kembali
        </a>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($periodId > 0 && count($criteria) === 5): ?>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>"
            >

            <div class="form-group">
                <label>Periode Seleksi</label>
                <input
                    type="text"
                    value="<?= e($activePeriod['nama_periode'] ?? '') ?>"
                    readonly
                >
            </div>

            <div class="form-group">
                <label>Mahasiswa</label>

                <?php if ($modeEdit): ?>

                    <input
                        type="hidden"
                        name="id_mahasiswa"
                        value="<?= (int) $idMahasiswa ?>"
                    >

                    <input
                        type="text"
                        value="<?= e(
                            ($data['nim'] ?? '') . ' - ' .
                            ($data['nama_mahasiswa'] ?? '') . ' (' .
                            ($data['program_studi'] ?? '') . ')'
                        ) ?>"
                        readonly
                    >

                <?php else: ?>

                    <select name="id_mahasiswa" required>
                        <option value="">-- Pilih Mahasiswa --</option>

                        <?php foreach ($mahasiswaList as $mahasiswa): ?>
                            <option
                                value="<?= (int) $mahasiswa['id_mahasiswa'] ?>"
                                <?= (int) ($data['id_mahasiswa'] ?? 0) === (int) $mahasiswa['id_mahasiswa'] ? 'selected' : '' ?>
                            >
                                <?= e(
                                    $mahasiswa['nim'] . ' - ' .
                                    $mahasiswa['nama_mahasiswa'] . ' (' .
                                    $mahasiswa['program_studi'] . ')'
                                ) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>

                    <?php if (empty($mahasiswaList)): ?>
                        <small>Semua mahasiswa sudah terdaftar sebagai alternatif pada periode ini.</small>
                    <?php endif; ?>

                <?php endif; ?>
            </div>

            <div class="form-group">
                <h3>Penilaian Kriteria</h3>
                <p>Pilih satu subkriteria untuk setiap kriteria mahasiswa.</p>
            </div>

            <?php foreach ($criteria as $index => $criterion): ?>
                <?php
                    $criterionId = (int) $criterion['id_kriteria'];
                    $options = $subcriteriaByCriteria[$criterionId] ?? [];
                ?>

                <div class="form-group">
                    <label>
                        <?= $index + 1 ?>.
                        <?= e(kode_kriteria_tampilan($criterion['kode_kriteria'])) ?> -
                        <?= e($criterion['nama_kriteria']) ?>
                    </label>

                    <select
                        name="subkriteria[<?= $criterionId ?>]"
                        required
                    >
                        <option value="">-- Pilih Subkriteria --</option>

                        <?php foreach ($options as $option): ?>
                            <option
                                value="<?= (int) $option['id_subkriteria'] ?>"
                                <?= (int) ($selectedSubcriteria[$criterionId] ?? 0) === (int) $option['id_subkriteria'] ? 'selected' : '' ?>
                            >
                                <?= e($option['nama_subkriteria']) ?>
                                (Nilai: <?= e($option['nilai']) ?>)
                            </option>
                        <?php endforeach; ?>

                    </select>

                    <?php if (empty($options)): ?>
                        <small>Belum ada subkriteria untuk kriteria ini.</small>
                    <?php endif; ?>
                </div>

            <?php endforeach; ?>

            <div class="form-actions">
                <button
                    type="reset"
                    class="btn-reset"
                    onclick="return confirm('Reset seluruh pilihan formulir?')"
                >
                    Reset
                </button>

                <button
                    type="submit"
                    class="btn-save"
                    <?= (!$modeEdit && empty($mahasiswaList)) ? 'disabled' : '' ?>
                >
                    <i class="fas fa-save"></i>
                    <?= $modeEdit ? 'Simpan Perubahan' : 'Simpan Data' ?>
                </button>
            </div>

        </form>

    <?php endif; ?>

</div>
