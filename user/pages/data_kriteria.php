
<?php
// File dimuat melalui user/index.php.
// Variabel $pdo, session, dan fungsi e() sudah tersedia.

function kembaliKriteria($id = null) {
    $url = 'index.php?page=DataKriteria';

    if ($id !== null) {
        $url .= '&id_kriteria=' . (int) $id;
    }

    header('Location: ' . $url);
    exit;
}

function pesanKriteria($pesan, $jenis = 'success') {
    $_SESSION['flash_kriteria'] = [
        'pesan' => $pesan,
        'jenis' => $jenis
    ];
}

$error = null;

// Proses CRUD
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        pesanKriteria('Token keamanan tidak valid. Silakan coba lagi.', 'danger');
        kembaliKriteria();
    }

    $aksi = $_POST['aksi'] ?? '';

    try {
        // CREATE KRITERIA
        if ($aksi === 'tambah_kriteria') {
            $kode = strtoupper(trim($_POST['kode_kriteria'] ?? ''));
            $nama = trim($_POST['nama_kriteria'] ?? '');
            $bobotInput = $_POST['bobot'] ?? '';
            $atribut = $_POST['atribut'] ?? '';
            $deskripsi = trim($_POST['deskripsi'] ?? '');

            if ($kode === '' || $nama === '' || !is_numeric($bobotInput)) {
                throw new Exception('Semua data wajib diisi dengan benar.');
            }

            $bobot = (float) $bobotInput;

            if ($bobot <= 0 || $bobot > 1) {
                throw new Exception('Bobot harus lebih besar dari 0 dan maksimal 1.');
            }

            if (!in_array($atribut, ['benefit', 'cost'], true)) {
                throw new Exception('Atribut kriteria tidak valid.');
            }

            $cek = $pdo->prepare(
                'SELECT COUNT(*) FROM kriteria WHERE kode_kriteria = ?'
            );
            $cek->execute([$kode]);

            if ($cek->fetchColumn() > 0) {
                throw new Exception('Kode kriteria sudah digunakan.');
            }

            $stmt = $pdo->prepare(
                'INSERT INTO kriteria
                (kode_kriteria, nama_kriteria, bobot, atribut, deskripsi)
                VALUES (?, ?, ?, ?, ?)'
            );

            $stmt->execute([$kode, $nama, $bobot, $atribut, $deskripsi]);

            pesanKriteria('Kriteria berhasil ditambahkan.');
        }

        // UPDATE KRITERIA
        elseif ($aksi === 'ubah_kriteria') {
            $id = (int) ($_POST['id_kriteria'] ?? 0);
            $kode = strtoupper(trim($_POST['kode_kriteria'] ?? ''));
            $nama = trim($_POST['nama_kriteria'] ?? '');
            $bobotInput = $_POST['bobot'] ?? '';
            $atribut = $_POST['atribut'] ?? '';
            $deskripsi = trim($_POST['deskripsi'] ?? '');

            if ($id <= 0 || $kode === '' || $nama === '' || !is_numeric($bobotInput)) {
                throw new Exception('Data kriteria tidak valid.');
            }

            $bobot = (float) $bobotInput;

            if ($bobot <= 0 || $bobot > 1) {
                throw new Exception('Bobot harus lebih besar dari 0 dan maksimal 1.');
            }

            if (!in_array($atribut, ['benefit', 'cost'], true)) {
                throw new Exception('Atribut kriteria tidak valid.');
            }

            $cek = $pdo->prepare(
                'SELECT COUNT(*) FROM kriteria
                 WHERE kode_kriteria = ? AND id_kriteria != ?'
            );
            $cek->execute([$kode, $id]);

            if ($cek->fetchColumn() > 0) {
                throw new Exception('Kode kriteria sudah digunakan.');
            }

            $stmt = $pdo->prepare(
                'UPDATE kriteria
                 SET kode_kriteria = ?, nama_kriteria = ?,
                     bobot = ?, atribut = ?, deskripsi = ?,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE id_kriteria = ?'
            );

            $stmt->execute([
                $kode, $nama, $bobot, $atribut, $deskripsi, $id
            ]);

            pesanKriteria('Kriteria berhasil diperbarui.');
            kembaliKriteria($id);
        }

        // DELETE KRITERIA
        elseif ($aksi === 'hapus_kriteria') {
            $id = (int) ($_POST['id_kriteria'] ?? 0);

            if ($id <= 0) {
                throw new Exception('ID kriteria tidak valid.');
            }

            $stmt = $pdo->prepare(
                'DELETE FROM kriteria WHERE id_kriteria = ?'
            );
            $stmt->execute([$id]);

            pesanKriteria('Kriteria berhasil dihapus.');
        }

        // CREATE SUBKRITERIA
        elseif ($aksi === 'tambah_subkriteria') {
            $idKriteria = (int) ($_POST['id_kriteria'] ?? 0);
            $kode = strtoupper(trim($_POST['kode_subkriteria'] ?? ''));
            $nama = trim($_POST['nama_subkriteria'] ?? '');
            $nilaiInput = $_POST['nilai'] ?? '';

            if ($idKriteria <= 0 || $kode === '' || $nama === '' || !is_numeric($nilaiInput)) {
                throw new Exception('Data subkriteria wajib diisi dengan benar.');
            }

            $nilai = (float) $nilaiInput;

            if ($nilai <= 0) {
                throw new Exception('Nilai subkriteria harus lebih besar dari 0.');
            }

            $cek = $pdo->prepare(
                'SELECT COUNT(*) FROM subkriteria
                 WHERE kode_subkriteria = ?'
            );
            $cek->execute([$kode]);

            if ($cek->fetchColumn() > 0) {
                throw new Exception('Kode subkriteria sudah digunakan.');
            }

            $cek = $pdo->prepare(
                'SELECT COUNT(*) FROM kriteria WHERE id_kriteria = ?'
            );
            $cek->execute([$idKriteria]);

            if (!$cek->fetchColumn()) {
                throw new Exception('Kriteria tidak ditemukan.');
            }

            $stmt = $pdo->prepare(
                'INSERT INTO subkriteria
                 (kode_subkriteria, id_kriteria, nama_subkriteria, nilai)
                 VALUES (?, ?, ?, ?)'
            );
            $stmt->execute([$kode, $idKriteria, $nama, $nilai]);

            pesanKriteria('Subkriteria berhasil ditambahkan.');
            kembaliKriteria($idKriteria);
        }

        // UPDATE SUBKRITERIA
        elseif ($aksi === 'ubah_subkriteria') {
            $id = (int) ($_POST['id_subkriteria'] ?? 0);
            $idKriteria = (int) ($_POST['id_kriteria'] ?? 0);
            $kode = strtoupper(trim($_POST['kode_subkriteria'] ?? ''));
            $nama = trim($_POST['nama_subkriteria'] ?? '');
            $nilaiInput = $_POST['nilai'] ?? '';

            if ($id <= 0 || $idKriteria <= 0 || $kode === '' ||
                $nama === '' || !is_numeric($nilaiInput)) {
                throw new Exception('Data subkriteria tidak valid.');
            }

            $nilai = (float) $nilaiInput;

            if ($nilai <= 0) {
                throw new Exception('Nilai subkriteria harus lebih besar dari 0.');
            }

            $cek = $pdo->prepare(
                'SELECT COUNT(*) FROM subkriteria
                 WHERE kode_subkriteria = ? AND id_subkriteria != ?'
            );
            $cek->execute([$kode, $id]);

            if ($cek->fetchColumn() > 0) {
                throw new Exception('Kode subkriteria sudah digunakan.');
            }

            $stmt = $pdo->prepare(
                'UPDATE subkriteria
                 SET kode_subkriteria = ?, nama_subkriteria = ?,
                     nilai = ?, updated_at = CURRENT_TIMESTAMP
                 WHERE id_subkriteria = ? AND id_kriteria = ?'
            );

            $stmt->execute([$kode, $nama, $nilai, $id, $idKriteria]);

            pesanKriteria('Subkriteria berhasil diperbarui.');
            kembaliKriteria($idKriteria);
        }

        // DELETE SUBKRITERIA
        elseif ($aksi === 'hapus_subkriteria') {
            $id = (int) ($_POST['id_subkriteria'] ?? 0);
            $idKriteria = (int) ($_POST['id_kriteria'] ?? 0);

            if ($id <= 0 || $idKriteria <= 0) {
                throw new Exception('Data subkriteria tidak valid.');
            }

            $stmt = $pdo->prepare(
                'DELETE FROM subkriteria
                 WHERE id_subkriteria = ? AND id_kriteria = ?'
            );
            $stmt->execute([$id, $idKriteria]);

            pesanKriteria('Subkriteria berhasil dihapus.');
            kembaliKriteria($idKriteria);
        }

        else {
            throw new Exception('Aksi tidak dikenali.');
        }

    } catch (PDOException $e) {
        if (str_contains($e->getMessage(), 'FOREIGN KEY constraint failed')) {
            pesanKriteria(
                'Data tidak dapat dihapus karena masih digunakan oleh data lain.',
                'danger'
            );
        } else {
            pesanKriteria('Terjadi kesalahan database: ' . $e->getMessage(), 'danger');
        }
    } catch (Exception $e) {
        pesanKriteria($e->getMessage(), 'danger');
    }

    kembaliKriteria();
}

// Ambil pesan notifikasi
$flash = $_SESSION['flash_kriteria'] ?? null;
unset($_SESSION['flash_kriteria']);

// Ambil seluruh kriteria
$stmt = $pdo->query(
    'SELECT * FROM kriteria ORDER BY kode_kriteria ASC'
);
$daftarKriteria = $stmt->fetchAll();

// Hitung total bobot
$totalBobot = array_sum(array_column($daftarKriteria, 'bobot'));
$bobotValid = abs($totalBobot - 1.0) < 0.000001;

// Pilih kriteria untuk menampilkan subkriteria
$idTerpilih = (int) ($_GET['id_kriteria'] ?? 0);

if ($idTerpilih <= 0 && !empty($daftarKriteria)) {
    $idTerpilih = (int) $daftarKriteria[0]['id_kriteria'];
}

$kriteriaTerpilih = null;
$daftarSubkriteria = [];

foreach ($daftarKriteria as $item) {
    if ((int) $item['id_kriteria'] === $idTerpilih) {
        $kriteriaTerpilih = $item;
        break;
    }
}

if ($kriteriaTerpilih) {
    $stmt = $pdo->prepare(
        'SELECT * FROM subkriteria
         WHERE id_kriteria = ?
         ORDER BY kode_subkriteria ASC'
    );
    $stmt->execute([$idTerpilih]);
    $daftarSubkriteria = $stmt->fetchAll();
}

?>

<div class="page-heading">
    <div>
        <h2>Data Kriteria dan Subkriteria</h2>
        <p>Kelola kriteria, bobot, atribut, dan nilai subkriteria seleksi PMB.</p>
    </div>
</div>

<?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['jenis']) ?>">
        <?= e($flash['pesan']) ?>
    </div>
<?php endif; ?>

<div class="content-card">
    <div class="card-header">
        <div>
            <h3>Daftar Kriteria</h3>
            <p>Bobot menggunakan angka desimal dengan total wajib 1.</p>
        </div>
    </div>

    <div class="weight-status <?= $bobotValid ? 'valid' : 'invalid' ?>">
        <strong>Total Bobot: <?= number_format($totalBobot, 2) ?></strong>
        <span>
            <?= $bobotValid
                ? 'Total bobot sudah valid.'
                : 'Total bobot harus tepat 1.00 sebelum analisis dijalankan.' ?>
        </span>
    </div>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama Kriteria</th>
                    <th>Bobot</th>
                    <th>Atribut</th>
                    <th>Deskripsi</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($daftarKriteria as $k): ?>
                    <tr>
                        <td><?= e(kode_kriteria_tampilan($k['kode_kriteria'])) ?></td>
                        <td><?= e($k['nama_kriteria']) ?></td>
                        <td><?= number_format((float) $k['bobot'], 2) ?></td>
                        <td><?= e(ucfirst($k['atribut'])) ?></td>
                        <td><?= e($k['deskripsi']) ?></td>
                        <td>
                            <a href="index.php?page=DataKriteria&id_kriteria=<?= (int) $k['id_kriteria'] ?>#subkriteria">
                                Subkriteria
                            </a>
                            <button type="button"
                                class="btn-small"
                                onclick="isiFormKriteria(
                                    <?= (int) $k['id_kriteria'] ?>,
                                    '<?= e(kode_kriteria_tampilan($k['kode_kriteria'])) ?>',
                                    '<?= e($k['nama_kriteria']) ?>',
                                    '<?= e($k['bobot']) ?>',
                                    '<?= e($k['atribut']) ?>',
                                    '<?= e($k['deskripsi']) ?>'
                                )">
                                Edit
                            </button>
                            <form method="POST" class="inline-form"
                                onsubmit="return confirm('Hapus kriteria ini?')">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="aksi" value="hapus_kriteria">
                                <input type="hidden" name="id_kriteria" value="<?= (int) $k['id_kriteria'] ?>">
                                <button type="submit" class="btn-small btn-danger">Hapus</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (empty($daftarKriteria)): ?>
                    <tr>
                        <td colspan="6">Belum ada data kriteria.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="form-section">
        <h3 id="form-kriteria-title">Tambah Kriteria</h3>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="aksi" id="aksi-kriteria" value="tambah_kriteria">
            <input type="hidden" name="id_kriteria" id="id-kriteria">

            <div class="form-grid">
                <div>
                    <label>Kode Kriteria</label>
                    <input type="text" name="kode_kriteria" id="kode-kriteria"
                        placeholder="Contoh: KRI006" required>
                </div>

                <div>
                    <label>Nama Kriteria</label>
                    <input type="text" name="nama_kriteria" id="nama-kriteria"
                        placeholder="Nama kriteria" required>
                </div>

                <div>
                    <label>Bobot (desimal)</label>
                    <input type="number" name="bobot" id="bobot-kriteria"
                        min="0.000001" max="1" step="any" placeholder="0.25" required>
                </div>

                <div>
                    <label>Atribut</label>
                    <select name="atribut" id="atribut-kriteria" required>
                        <option value="benefit">Benefit</option>
                        <option value="cost">Cost</option>
                    </select>
                </div>

                <div class="full-width">
                    <label>Deskripsi</label>
                    <textarea name="deskripsi" id="deskripsi-kriteria"
                        rows="2" placeholder="Deskripsi kriteria"></textarea>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn-primary" id="tombol-kriteria">
                    Simpan Kriteria
                </button>
                <button type="button" class="btn-secondary" onclick="resetFormKriteria()">
                    Reset
                </button>
            </div>
        </form>
    </div>
</div>

<div class="content-card" id="subkriteria">
    <div class="card-header">
        <div>
            <h3>Daftar Subkriteria</h3>
            <p>Pilih kriteria untuk melihat dan mengelola subkriterianya.</p>
        </div>
    </div>

    <?php if ($kriteriaTerpilih): ?>
        <form method="GET" class="filter-form">
            <input type="hidden" name="page" value="DataKriteria">
            <label>Pilih Kriteria</label>
            <select name="id_kriteria" onchange="this.form.submit()">
                <?php foreach ($daftarKriteria as $k): ?>
                    <option value="<?= (int) $k['id_kriteria'] ?>"
                        <?= (int) $k['id_kriteria'] === $idTerpilih ? 'selected' : '' ?>>
                        <?= e(kode_kriteria_tampilan($k['kode_kriteria']) . ' - ' . $k['nama_kriteria']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>

        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Nama Subkriteria</th>
                        <th>Nilai</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($daftarSubkriteria as $s): ?>
                        <tr>
                            <td><?= e($s['kode_subkriteria']) ?></td>
                            <td><?= e($s['nama_subkriteria']) ?></td>
                            <td><?= number_format((float) $s['nilai'], 2) ?></td>
                            <td>
                                <button type="button" class="btn-small"
                                    onclick="isiFormSubkriteria(
                                        <?= (int) $s['id_subkriteria'] ?>,
                                        '<?= e($s['kode_subkriteria']) ?>',
                                        '<?= e($s['nama_subkriteria']) ?>',
                                        '<?= e($s['nilai']) ?>'
                                    )">
                                    Edit
                                </button>

                                <form method="POST" class="inline-form"
                                    onsubmit="return confirm('Hapus subkriteria ini?')">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="aksi" value="hapus_subkriteria">
                                    <input type="hidden" name="id_subkriteria" value="<?= (int) $s['id_subkriteria'] ?>">
                                    <input type="hidden" name="id_kriteria" value="<?= $idTerpilih ?>">
                                    <button type="submit" class="btn-small btn-danger">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                    <?php if (empty($daftarSubkriteria)): ?>
                        <tr>
                            <td colspan="4">Belum ada subkriteria untuk kriteria ini.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="form-section">
            <h3 id="form-subkriteria-title">Tambah Subkriteria</h3>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="aksi" id="aksi-subkriteria" value="tambah_subkriteria">
                <input type="hidden" name="id_subkriteria" id="id-subkriteria">
                <input type="hidden" name="id_kriteria" value="<?= $idTerpilih ?>">

                <div class="form-grid">
                    <div>
                        <label>Kode Subkriteria</label>
                        <input type="text" name="kode_subkriteria" id="kode-subkriteria"
                            placeholder="Contoh: SUB016" required>
                    </div>

                    <div>
                        <label>Nama Subkriteria</label>
                        <input type="text" name="nama_subkriteria" id="nama-subkriteria"
                            placeholder="Nama atau rentang nilai" required>
                    </div>

                    <div>
                        <label>Nilai Subkriteria</label>
                        <input type="number" name="nilai" id="nilai-subkriteria"
                            min="0.000001" step="any" placeholder="0.25" required>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn-primary" id="tombol-subkriteria">
                        Simpan Subkriteria
                    </button>
                    <button type="button" class="btn-secondary" onclick="resetFormSubkriteria()">
                        Reset
                    </button>
                </div>
            </form>
        </div>

    <?php else: ?>
        <p>Tambahkan kriteria terlebih dahulu untuk mengelola subkriteria.</p>
    <?php endif; ?>
</div>

<script>
function isiFormKriteria(id, kode, nama, bobot, atribut, deskripsi) {
    document.getElementById('form-kriteria-title').textContent = 'Edit Kriteria';
    document.getElementById('aksi-kriteria').value = 'ubah_kriteria';
    document.getElementById('id-kriteria').value = id;
    document.getElementById('kode-kriteria').value = kode;
    document.getElementById('nama-kriteria').value = nama;
    document.getElementById('bobot-kriteria').value = bobot;
    document.getElementById('atribut-kriteria').value = atribut;
    document.getElementById('deskripsi-kriteria').value = deskripsi;
    document.getElementById('tombol-kriteria').textContent = 'Perbarui Kriteria';

    document.getElementById('form-kriteria-title').scrollIntoView({
        behavior: 'smooth'
    });
}

function resetFormKriteria() {
    document.getElementById('form-kriteria-title').textContent = 'Tambah Kriteria';
    document.getElementById('aksi-kriteria').value = 'tambah_kriteria';
    document.getElementById('id-kriteria').value = '';
    document.getElementById('kode-kriteria').value = '';
    document.getElementById('nama-kriteria').value = '';
    document.getElementById('bobot-kriteria').value = '';
    document.getElementById('atribut-kriteria').value = 'benefit';
    document.getElementById('deskripsi-kriteria').value = '';
    document.getElementById('tombol-kriteria').textContent = 'Simpan Kriteria';
}

function isiFormSubkriteria(id, kode, nama, nilai) {
    document.getElementById('form-subkriteria-title').textContent = 'Edit Subkriteria';
    document.getElementById('aksi-subkriteria').value = 'ubah_subkriteria';
    document.getElementById('id-subkriteria').value = id;
    document.getElementById('kode-subkriteria').value = kode;
    document.getElementById('nama-subkriteria').value = nama;
    document.getElementById('nilai-subkriteria').value = nilai;
    document.getElementById('tombol-subkriteria').textContent = 'Perbarui Subkriteria';

    document.getElementById('form-subkriteria-title').scrollIntoView({
        behavior: 'smooth'
    });
}

function resetFormSubkriteria() {
    document.getElementById('form-subkriteria-title').textContent = 'Tambah Subkriteria';
    document.getElementById('aksi-subkriteria').value = 'tambah_subkriteria';
    document.getElementById('id-subkriteria').value = '';
    document.getElementById('kode-subkriteria').value = '';
    document.getElementById('nama-subkriteria').value = '';
    document.getElementById('nilai-subkriteria').value = '';
    document.getElementById('tombol-subkriteria').textContent = 'Simpan Subkriteria';
}
</script>
