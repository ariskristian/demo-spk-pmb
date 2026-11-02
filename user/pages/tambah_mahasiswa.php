
<?php
// Menentukan mode tambah atau edit
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$modeEdit = $id > 0;

$data = [
    'nim' => '',
    'nama_mahasiswa' => '',
    'program_studi' => '',
    'jenis_kelamin' => '',
    'tempat_lahir' => '',
    'tanggal_lahir' => '',
    'alamat' => ''
];

$errors = [];

// Mengambil data mahasiswa jika mode edit
if ($modeEdit) {
    $stmt = $pdo->prepare("
        SELECT *
        FROM mahasiswa
        WHERE id_mahasiswa = :id
    ");
    $stmt->execute([':id' => $id]);
    $mahasiswa = $stmt->fetch();

    if (!$mahasiswa) {
        $_SESSION['flash_mahasiswa'] = 'Data mahasiswa tidak ditemukan.';
        redirect('index.php?page=DataMahasiswa');
        exit;
    }

    $data = $mahasiswa;
}

// Memproses form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        die('Token keamanan tidak valid. Silakan muat ulang halaman.');
    }

    $data = [
        'nim' => trim($_POST['nim'] ?? ''),
        'nama_mahasiswa' => trim($_POST['nama_mahasiswa'] ?? ''),
        'program_studi' => trim($_POST['program_studi'] ?? ''),
        'jenis_kelamin' => trim($_POST['jenis_kelamin'] ?? ''),
        'tempat_lahir' => trim($_POST['tempat_lahir'] ?? ''),
        'tanggal_lahir' => trim($_POST['tanggal_lahir'] ?? ''),
        'alamat' => trim($_POST['alamat'] ?? '')
    ];

    // Validasi input wajib
    if ($data['nim'] === '') {
        $errors[] = 'NIM wajib diisi.';
    }

    if ($data['nama_mahasiswa'] === '') {
        $errors[] = 'Nama mahasiswa wajib diisi.';
    }

    if ($data['program_studi'] === '') {
        $errors[] = 'Program studi wajib dipilih.';
    }

    if (!in_array($data['jenis_kelamin'], ['Laki-laki', 'Perempuan'], true)) {
        $errors[] = 'Jenis kelamin wajib dipilih.';
    }

    // Validasi format tanggal
    if ($data['tanggal_lahir'] !== '') {
        $tanggal = DateTime::createFromFormat('!Y-m-d', $data['tanggal_lahir']);

        if (!$tanggal || $tanggal->format('Y-m-d') !== $data['tanggal_lahir']) {
            $errors[] = 'Format tanggal lahir tidak valid.';
        }
    }

    // Validasi NIM duplikat
    if ($data['nim'] !== '') {
        $sql = "
            SELECT COUNT(*)
            FROM mahasiswa
            WHERE nim = :nim
        ";

        $params = [':nim' => $data['nim']];

        // Saat edit, abaikan data mahasiswa yang sedang diedit
        if ($modeEdit) {
            $sql .= " AND id_mahasiswa != :id";
            $params[':id'] = $id;
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        if ((int) $stmt->fetchColumn() > 0) {
            $errors[] = 'NIM sudah digunakan oleh mahasiswa lain.';
        }
    }

    // Simpan jika tidak ada kesalahan validasi
    if (empty($errors)) {
        try {
            if ($modeEdit) {
                $stmt = $pdo->prepare("
                    UPDATE mahasiswa SET
                        nim = :nim,
                        nama_mahasiswa = :nama_mahasiswa,
                        program_studi = :program_studi,
                        jenis_kelamin = :jenis_kelamin,
                        tempat_lahir = :tempat_lahir,
                        tanggal_lahir = :tanggal_lahir,
                        alamat = :alamat,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id_mahasiswa = :id
                ");

                $stmt->execute([
                    ':nim' => $data['nim'],
                    ':nama_mahasiswa' => $data['nama_mahasiswa'],
                    ':program_studi' => $data['program_studi'],
                    ':jenis_kelamin' => $data['jenis_kelamin'],
                    ':tempat_lahir' => $data['tempat_lahir'] ?: null,
                    ':tanggal_lahir' => $data['tanggal_lahir'] ?: null,
                    ':alamat' => $data['alamat'] ?: null,
                    ':id' => $id
                ]);

                $_SESSION['flash_mahasiswa'] = 'Data mahasiswa berhasil diperbarui.';
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO mahasiswa (
                        nim,
                        nama_mahasiswa,
                        program_studi,
                        jenis_kelamin,
                        tempat_lahir,
                        tanggal_lahir,
                        alamat
                    ) VALUES (
                        :nim,
                        :nama_mahasiswa,
                        :program_studi,
                        :jenis_kelamin,
                        :tempat_lahir,
                        :tanggal_lahir,
                        :alamat
                    )
                ");

                $stmt->execute([
                    ':nim' => $data['nim'],
                    ':nama_mahasiswa' => $data['nama_mahasiswa'],
                    ':program_studi' => $data['program_studi'],
                    ':jenis_kelamin' => $data['jenis_kelamin'],
                    ':tempat_lahir' => $data['tempat_lahir'] ?: null,
                    ':tanggal_lahir' => $data['tanggal_lahir'] ?: null,
                    ':alamat' => $data['alamat'] ?: null
                ]);

                $_SESSION['flash_mahasiswa'] = 'Data mahasiswa berhasil ditambahkan.';
            }

            redirect('index.php?page=DataMahasiswa');
            exit;

        } catch (PDOException $e) {
            if (str_contains($e->getMessage(), 'UNIQUE')) {
                $errors[] = 'NIM sudah digunakan oleh mahasiswa lain.';
            } else {
                $errors[] = 'Terjadi kesalahan saat menyimpan data mahasiswa.';
            }
        }
    }
}
?>

<div class="content-card">
    <div class="card-header">
        <h3><?= $modeEdit ? 'Edit Mahasiswa' : 'Tambah Mahasiswa' ?></h3>

        <a href="index.php?page=DataMahasiswa" class="btn-small">
            <i class="fas fa-arrow-left"></i> Kembali
        </a>
    </div>

    <div style="padding: 20px;">

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger">
                <ul style="margin: 0; padding-left: 20px;">
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <div class="form-group">
                <label for="nim">NIM <span style="color:red;">*</span></label>
                <input
                    type="text"
                    id="nim"
                    name="nim"
                    value="<?= e($data['nim']) ?>"
                    placeholder="Masukkan NIM mahasiswa"
                    required
                >
            </div>

            <div class="form-group">
                <label for="nama_mahasiswa">Nama Mahasiswa <span style="color:red;">*</span></label>
                <input
                    type="text"
                    id="nama_mahasiswa"
                    name="nama_mahasiswa"
                    value="<?= e($data['nama_mahasiswa']) ?>"
                    placeholder="Masukkan nama lengkap"
                    required
                >
            </div>

            <div class="form-group">
                <label for="program_studi">Program Studi <span style="color:red;">*</span></label>
                <input
                    type="text"
                    id="program_studi"
                    name="program_studi"
                    value="<?= e($data['program_studi']) ?>"
                    placeholder="Masukkan program studi"
                    required
                >
            </div>

            <div class="form-group">
                <label for="jenis_kelamin">Jenis Kelamin <span style="color:red;">*</span></label>
                <select id="jenis_kelamin" name="jenis_kelamin" required>
                    <option value="">-- Pilih Jenis Kelamin --</option>
                    <option value="Laki-laki" <?= $data['jenis_kelamin'] === 'Laki-laki' ? 'selected' : '' ?>>
                        Laki-laki
                    </option>
                    <option value="Perempuan" <?= $data['jenis_kelamin'] === 'Perempuan' ? 'selected' : '' ?>>
                        Perempuan
                    </option>
                </select>
            </div>

            <div class="form-group">
                <label for="tempat_lahir">Tempat Lahir</label>
                <input
                    type="text"
                    id="tempat_lahir"
                    name="tempat_lahir"
                    value="<?= e($data['tempat_lahir'] ?? '') ?>"
                    placeholder="Masukkan tempat lahir"
                >
            </div>

            <div class="form-group">
                <label for="tanggal_lahir">Tanggal Lahir</label>
                <input
                    type="date"
                    id="tanggal_lahir"
                    name="tanggal_lahir"
                    value="<?= e($data['tanggal_lahir'] ?? '') ?>"
                >
            </div>

            <div class="form-group">
                <label for="alamat">Alamat</label>
                <textarea
                    id="alamat"
                    name="alamat"
                    rows="4"
                    placeholder="Masukkan alamat mahasiswa"
                ><?= e($data['alamat'] ?? '') ?></textarea>
            </div>

            <div class="form-actions">
                <button type="reset" class="btn-reset">
                    Reset
                </button>

                <button type="submit" class="btn-save">
                    <?= $modeEdit ? 'Simpan Perubahan' : 'Simpan' ?>
                </button>
            </div>
        </form>
    </div>
</div>
