
<?php
require_once __DIR__ . '/../../includes/perhitungan_metode.php';

$errors = [];
$flash = $_SESSION['flash_alternatif'] ?? '';
unset($_SESSION['flash_alternatif']);



// Ambil lima kriteria.
$criteria = $pdo->query("
    SELECT id_kriteria, kode_kriteria, nama_kriteria
    FROM kriteria
    ORDER BY id_kriteria ASC
")->fetchAll();

// Ambil seluruh subkriteria.
$subcriteria = $pdo->query("
    SELECT id_subkriteria, id_kriteria, nama_subkriteria, nilai
    FROM subkriteria
    ORDER BY id_kriteria, id_subkriteria
")->fetchAll();

$subcriteriaByCriteria = [];
$validSubcriteria = [];

foreach ($subcriteria as $item) {
    $criterionId = (int) $item['id_kriteria'];
    $subId = (int) $item['id_subkriteria'];

    $subcriteriaByCriteria[$criterionId][] = $item;
    $validSubcriteria[$criterionId][$subId] = true;
}

// Proses penyimpanan alternatif dan perhitungan otomatis.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Permintaan tidak valid. Silakan muat ulang halaman.';
    } elseif ($periodId <= 0) {
        $errors[] = 'Tidak ada periode seleksi aktif.';
    } elseif (count($criteria) !== 5) {
        $errors[] = 'Jumlah kriteria harus tepat 5.';
    } else {
        try {
            $selectedStudents = $_POST['mahasiswa'] ?? [];

            if (!is_array($selectedStudents)) {
                throw new RuntimeException('Pilihan mahasiswa tidak valid.');
            }

            $selectedIds = [];
            foreach ($selectedStudents as $studentId) {
                $validatedId = filter_var($studentId, FILTER_VALIDATE_INT);
                if ($validatedId === false || $validatedId <= 0) {
                    throw new RuntimeException('Ditemukan pilihan mahasiswa yang tidak valid.');
                }
                $selectedIds[] = (int) $validatedId;
            }
            $selectedIds = array_values(array_unique($selectedIds));

            if (empty($selectedIds)) {
                throw new RuntimeException('Pilih minimal satu mahasiswa sebagai alternatif.');
            }

            // Validasi semua data sebelum mengubah database.
            $studentCheck = $pdo->prepare('SELECT 1 FROM mahasiswa WHERE id_mahasiswa = ?');
            $validatedSelections = [];

            foreach ($selectedIds as $studentId) {
                $studentCheck->execute([$studentId]);
                if (!$studentCheck->fetchColumn()) {
                    throw new RuntimeException('Data mahasiswa tidak ditemukan.');
                }

                $studentSelections = $_POST['subkriteria'][$studentId] ?? [];
                if (!is_array($studentSelections)) {
                    throw new RuntimeException('Data subkriteria mahasiswa tidak valid.');
                }

                foreach ($criteria as $criterion) {
                    $criterionId = (int) $criterion['id_kriteria'];
                    $subId = filter_var(
                        $studentSelections[$criterionId] ?? null,
                        FILTER_VALIDATE_INT
                    );

                    if (
                        $subId === false || $subId === null ||
                        !isset($validSubcriteria[$criterionId][$subId])
                    ) {
                        throw new RuntimeException(
                            'Lengkapi subkriteria ' . $criterion['nama_kriteria'] .
                            ' untuk seluruh mahasiswa yang dipilih.'
                        );
                    }

                    $validatedSelections[$studentId][$criterionId] = (int) $subId;
                }
            }

            // Satu transaksi untuk alternatif, penghapusan, dan empat metode.
            $pdo->beginTransaction();

            $saveStmt = $pdo->prepare("
                INSERT INTO alternatif (
                    id_periode, id_mahasiswa, id_kriteria, id_subkriteria
                ) VALUES (?, ?, ?, ?)
                ON CONFLICT (id_periode, id_mahasiswa, id_kriteria)
                DO UPDATE SET
                    id_subkriteria = excluded.id_subkriteria,
                    updated_at = CURRENT_TIMESTAMP
            ");

            foreach ($validatedSelections as $studentId => $criteriaSelections) {
                foreach ($criteriaSelections as $criterionId => $subId) {
                    $saveStmt->execute([$periodId, $studentId, $criterionId, $subId]);
                }
            }

            // Hapus alternatif dan hasil empat metode milik mahasiswa yang tidak dicentang.
            $existingStudentStmt = $pdo->prepare("
                SELECT DISTINCT id_mahasiswa
                FROM alternatif
                WHERE id_periode = ?
            ");
            $existingStudentStmt->execute([$periodId]);
            $existingStudentIds = array_map('intval', $existingStudentStmt->fetchAll(PDO::FETCH_COLUMN));

            $deleteAlternative = $pdo->prepare(
                'DELETE FROM alternatif WHERE id_periode = ? AND id_mahasiswa = ?'
            );
            $deleteResults = $pdo->prepare("
                DELETE FROM hasil_seleksi
                WHERE id_periode = ?
                  AND id_mahasiswa = ?
                  AND metode IN ('SMART', 'SAW', 'TOPSIS', 'WP')
            ");

            foreach ($existingStudentIds as $existingStudentId) {
                if (!in_array($existingStudentId, $selectedIds, true)) {
                    $deleteResults->execute([$periodId, $existingStudentId]);
                    $deleteAlternative->execute([$periodId, $existingStudentId]);
                }
            }

            // Helper ini tidak membuka transaksi baru.
            hitung_dan_simpan_semua_metode($pdo, $periodId);

            $pdo->commit();

            $_SESSION['flash_alternatif'] =
                'Data alternatif berhasil disimpan. SMART, SAW, TOPSIS, dan WP telah dihitung ulang.';

            redirect('index.php?page=SetAlternatif');

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Data gagal disimpan. Seluruh perubahan telah dibatalkan.';
        }
    }
}

// Ambil seluruh mahasiswa.
$studentSql = "
    SELECT
        m.id_mahasiswa,
        m.nim,
        m.nama_mahasiswa,
        m.program_studi
    FROM mahasiswa m
    ORDER BY m.nama_mahasiswa ASC
";

$students = $pdo->query($studentSql)->fetchAll();

// Ambil alternatif yang sudah tersimpan pada periode aktif.
$existingAlternatives = [];

if ($periodId > 0) {
    $stmt = $pdo->prepare("
        SELECT id_mahasiswa, id_kriteria, id_subkriteria
        FROM alternatif
        WHERE id_periode = ?
    ");
    $stmt->execute([$periodId]);

    foreach ($stmt->fetchAll() as $item) {
        $studentId = (int) $item['id_mahasiswa'];
        $criterionId = (int) $item['id_kriteria'];

        $existingAlternatives[$studentId][$criterionId] =
            (int) $item['id_subkriteria'];
    }
}

$totalAlternatif = count($existingAlternatives);
?>

<?php
$moduleTitle = 'Data Alternatif';
$moduleDescription = 'Pilih mahasiswa dan tentukan nilai untuk setiap kriteria.';
require __DIR__ . '/../includes/page_header.php';
?>

<div class="content-card">


    <?php if ($flash): ?>
        <div class="alert alert-success">
            <?= e($flash) ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($periodId <= 0): ?>

        <div class="alert alert-danger">
            Tidak ada periode seleksi aktif.
        </div>

    <?php elseif (count($criteria) !== 5): ?>

        <div class="alert alert-danger">
            Sistem membutuhkan tepat 5 kriteria.
        </div>

    <?php else: ?>

        <div class="table-toolbar">

            <div>
                <strong>Total Alternatif: <?= $totalAlternatif ?></strong>
            </div>

        </div>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>"
            >

            <div class="table-responsive alternatif-table">
                <table>
                    <thead>
                        <tr>
                            <th>Mahasiswa</th>

                            <?php foreach ($criteria as $criterion): ?>
                                <th>
                                    <?= e($criterion['nama_kriteria']) ?>
                                </th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (empty($students)): ?>

                            <tr>
                                <td colspan="6" style="text-align:center;">
                                    Data mahasiswa tidak ditemukan.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($students as $student): ?>

                                <?php
                                    $studentId = (int) $student['id_mahasiswa'];

                                    $isSelected = isset(
                                        $existingAlternatives[$studentId]
                                    );

                                    $savedValues =
                                        $existingAlternatives[$studentId] ?? [];

                                    // Pertahankan pilihan jika penyimpanan gagal.
                                    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                                        $postedStudents = $_POST['mahasiswa'] ?? [];

                                        if (is_array($postedStudents)) {
                                            $isSelected = in_array(
                                                (string) $studentId,
                                                array_map('strval', $postedStudents),
                                                true
                                            );
                                        }

                                        if (isset($_POST['subkriteria'][$studentId])
                                            && is_array($_POST['subkriteria'][$studentId])) {
                                            foreach ($_POST['subkriteria'][$studentId] as $key => $value) {
                                                $savedValues[(int) $key] = (int) $value;
                                            }
                                        }
                                    }
                                ?>

                                <tr>
                                    <td>
                                        <label class="alternatif-student">
                                            <input
                                                type="checkbox"
                                                name="mahasiswa[]"
                                                value="<?= $studentId ?>"
                                                <?= $isSelected ? 'checked' : '' ?>
                                            >

                                            <span>
                                                <strong>
                                                    <?= e($student['nama_mahasiswa']) ?>
                                                </strong>
                                                <small>
                                                    <?= e($student['nim']) ?>
                                                    <br>
                                                    <?= e($student['program_studi']) ?>
                                                </small>
                                            </span>
                                        </label>
                                    </td>

                                    <?php foreach ($criteria as $criterion): ?>

                                        <?php
                                            $criterionId = (int) $criterion['id_kriteria'];
                                            $selectedId = $savedValues[$criterionId] ?? 0;
                                            $options = $subcriteriaByCriteria[$criterionId] ?? [];
                                        ?>

                                        <td>
                                            <select
                                                name="subkriteria[<?= $studentId ?>][<?= $criterionId ?>]"
                                            >
                                                <option value="">
                                                    -- Pilih --
                                                </option>

                                                <?php foreach ($options as $option): ?>
                                                    <option
                                                        value="<?= (int) $option['id_subkriteria'] ?>"
                                                        <?= $selectedId === (int) $option['id_subkriteria'] ? 'selected' : '' ?>
                                                    >
                                                        <?= e($option['nama_subkriteria']) ?>
                                                        (<?= e($option['nilai']) ?>)
                                                    </option>
                                                <?php endforeach; ?>

                                            </select>
                                        </td>

                                    <?php endforeach; ?>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>
                </table>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn-save">
                    <i class="fas fa-save"></i> Simpan
                </button>
            </div>

        </form>

    <?php endif; ?>

</div>
