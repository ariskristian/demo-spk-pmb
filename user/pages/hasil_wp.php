<?php
$moduleTitle = 'Hasil WP';
$moduleDescription = 'Perhitungan dan perangkingan calon mahasiswa menggunakan metode Weighted Product (WP).';

require __DIR__ . '/../includes/page_header.php';

$kriteria = $pdo->query("
    SELECT id_kriteria, kode_kriteria, nama_kriteria, bobot, atribut
    FROM kriteria
    ORDER BY id_kriteria
")->fetchAll();

$totalBobot = array_sum(array_column($kriteria, 'bobot'));
$jumlahKriteria = count($kriteria);

$mahasiswa = [];
$alternatif = [];
$hasilPerhitungan = [];
$hasilTersimpan = [];
$pesanError = '';

if ($activePeriod) {
    $stmt = $pdo->prepare("
        SELECT
            m.id_mahasiswa,
            m.nim,
            m.nama_mahasiswa,
            k.id_kriteria,
            s.nama_subkriteria,
            s.nilai
        FROM alternatif a
        JOIN mahasiswa m ON m.id_mahasiswa = a.id_mahasiswa
        JOIN kriteria k ON k.id_kriteria = a.id_kriteria
        JOIN subkriteria s ON s.id_subkriteria = a.id_subkriteria
        WHERE a.id_periode = :periode
        ORDER BY m.nama_mahasiswa, k.id_kriteria
    ");
    $stmt->execute(['periode' => $periodId]);

    foreach ($stmt->fetchAll() as $row) {
        $id = (int) $row['id_mahasiswa'];

        if (!isset($mahasiswa[$id])) {
            $mahasiswa[$id] = [
                'id_mahasiswa' => $id,
                'nim' => $row['nim'],
                'nama' => $row['nama_mahasiswa'],
                'nilai' => []
            ];
        }

        $mahasiswa[$id]['nilai'][(int) $row['id_kriteria']] = [
            'nilai' => (float) $row['nilai'],
            'subkriteria' => $row['nama_subkriteria']
        ];
    }

    $alternatif = array_values($mahasiswa);
}

if (!$activePeriod) {
    $pesanError = 'Belum ada periode seleksi yang aktif.';
} elseif (!$kriteria || $totalBobot <= 0) {
    $pesanError = 'Data kriteria atau total bobot belum valid.';
} elseif (!$alternatif) {
    $pesanError = 'Belum ada data alternatif pada periode aktif.';
} else {
    foreach ($alternatif as $alt) {
        if (count($alt['nilai']) !== $jumlahKriteria) {
            $pesanError = 'Terdapat mahasiswa yang belum memiliki nilai untuk seluruh kriteria.';
            break;
        }

        foreach ($kriteria as $k) {
            $idKriteria = (int) $k['id_kriteria'];

            if (!isset($alt['nilai'][$idKriteria])) {
                $pesanError = 'Matriks keputusan belum lengkap untuk seluruh mahasiswa.';
                break 2;
            }

            if ($alt['nilai'][$idKriteria]['nilai'] <= 0) {
                $pesanError = 'Metode WP membutuhkan nilai subkriteria lebih besar dari nol. Periksa kriteria ' . $k['nama_kriteria'] . '.';
                break 2;
            }

            if ((float) $k['bobot'] < 0) {
                $pesanError = 'Bobot kriteria tidak boleh negatif.';
                break 2;
            }
        }
    }
}

if (!$pesanError) {
    $bobotNormal = [];

    foreach ($kriteria as $k) {
        $idKriteria = (int) $k['id_kriteria'];
        $bobotNormal[$idKriteria] = (float) $k['bobot'] / $totalBobot;
    }

    // Menghitung nilai vektor S untuk setiap alternatif.
    foreach ($alternatif as $alt) {
        $id = $alt['id_mahasiswa'];
        $nilaiS = 1;
        $faktor = [];

        foreach ($kriteria as $k) {
            $idKriteria = (int) $k['id_kriteria'];
            $nilai = $alt['nilai'][$idKriteria]['nilai'];
            $bobot = $bobotNormal[$idKriteria];

            // Bobot benefit positif, cost negatif.
            $pangkat = $k['atribut'] === 'cost' ? -$bobot : $bobot;
            $nilaiFaktor = $nilai ** $pangkat;

            $faktor[$idKriteria] = $nilaiFaktor;
            $nilaiS *= $nilaiFaktor;
        }

        $hasilPerhitungan[$id] = [
            'id_mahasiswa' => $id,
            'nim' => $alt['nim'],
            'nama' => $alt['nama'],
            'keputusan' => $alt['nilai'],
            'faktor' => $faktor,
            'nilai_s' => $nilaiS,
            'preferensi' => 0,
            'ranking' => 0
        ];
    }

    // Menghitung jumlah seluruh nilai vektor S.
    $totalS = array_sum(array_column($hasilPerhitungan, 'nilai_s'));

    if ($totalS <= 0 || !is_finite($totalS)) {
        $pesanError = 'Total nilai vektor S tidak valid sehingga preferensi tidak dapat dihitung.';
        $hasilPerhitungan = [];
    } else {
        // Menghitung nilai preferensi relatif V.
        foreach ($hasilPerhitungan as &$hasil) {
            $hasil['preferensi'] = $hasil['nilai_s'] / $totalS;
        }
        unset($hasil);

        // Ranking berdasarkan nilai preferensi terbesar.
        usort($hasilPerhitungan, function ($a, $b) {
            return $b['preferensi'] <=> $a['preferensi'];
        });

        foreach ($hasilPerhitungan as $index => &$hasil) {
            $hasil['ranking'] = $index + 1;
        }
        unset($hasil);
    }
}

// Menyimpan hasil perhitungan WP.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'hitung_wp') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $pesanError = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
    } elseif ($pesanError || !$hasilPerhitungan) {
        $pesanError = $pesanError ?: 'Perhitungan WP belum dapat dilakukan.';
    } else {
        try {
            $pdo->beginTransaction();

            $stmtHasil = $pdo->prepare("
                INSERT INTO hasil_seleksi
                    (id_periode, id_mahasiswa, metode, nilai_akhir, ranking, status, tanggal_perhitungan)
                VALUES
                    (:periode, :mahasiswa, 'WP', :nilai, :ranking, 'belum_ditentukan', CURRENT_TIMESTAMP)
                ON CONFLICT(id_periode, id_mahasiswa, metode)
                DO UPDATE SET
                    nilai_akhir = excluded.nilai_akhir,
                    ranking = excluded.ranking,
                    status = 'belum_ditentukan',
                    tanggal_perhitungan = CURRENT_TIMESTAMP
            ");

            $stmtCari = $pdo->prepare("
                SELECT id_hasil
                FROM hasil_seleksi
                WHERE id_periode = :periode
                  AND id_mahasiswa = :mahasiswa
                  AND metode = 'WP'
            ");

            $stmtHapus = $pdo->prepare("
                DELETE FROM detail_hasil WHERE id_hasil = :hasil
            ");

            $stmtDetail = $pdo->prepare("
                INSERT INTO detail_hasil
                    (id_hasil, id_kriteria, nilai_awal, nilai_normalisasi, nilai_terbobot, keterangan)
                VALUES
                    (:hasil, :kriteria, :awal, :normalisasi, :terbobot, :keterangan)
            ");

            foreach ($hasilPerhitungan as $hasil) {
                $stmtHasil->execute([
                    'periode' => $periodId,
                    'mahasiswa' => $hasil['id_mahasiswa'],
                    'nilai' => $hasil['preferensi'],
                    'ranking' => $hasil['ranking']
                ]);

                $stmtCari->execute([
                    'periode' => $periodId,
                    'mahasiswa' => $hasil['id_mahasiswa']
                ]);

                $idHasil = (int) $stmtCari->fetchColumn();
                $stmtHapus->execute(['hasil' => $idHasil]);

                foreach ($kriteria as $k) {
                    $idKriteria = (int) $k['id_kriteria'];
                    $rincian = $hasil['keputusan'][$idKriteria];

                    $stmtDetail->execute([
                        'hasil' => $idHasil,
                        'kriteria' => $idKriteria,
                        'awal' => $rincian['nilai'],
                        'normalisasi' => $bobotNormal[$idKriteria],
                        'terbobot' => $hasil['faktor'][$idKriteria],
                        'keterangan' => $rincian['subkriteria']
                    ]);
                }
            }

            $pdo->commit();
            redirect('index.php?page=HasilWP&tersimpan=1');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $pesanError = 'Gagal menyimpan hasil WP: ' . $e->getMessage();
        }
    }
}

// Mengambil hasil WP yang telah tersimpan.
if ($activePeriod) {
    $stmt = $pdo->prepare("
        SELECT
            hs.nilai_akhir,
            hs.ranking,
            hs.status,
            hs.tanggal_perhitungan,
            m.nim,
            m.nama_mahasiswa
        FROM hasil_seleksi hs
        JOIN mahasiswa m ON m.id_mahasiswa = hs.id_mahasiswa
        WHERE hs.id_periode = :periode
          AND hs.metode = 'WP'
        ORDER BY hs.ranking ASC
    ");
    $stmt->execute(['periode' => $periodId]);
    $hasilTersimpan = $stmt->fetchAll();
}
?>

<?php if (isset($_GET['tersimpan'])): ?>
    <div class="alert alert-success">Hasil perhitungan WP berhasil disimpan.</div>
<?php endif; ?>

<?php if ($pesanError): ?>
    <div class="alert alert-danger"><?= e($pesanError) ?></div>
<?php endif; ?>

<section class="content-card">
    <div class="card-header">
        <div>
            <h3>Rumus Metode Weighted Product (WP)</h3>
            <p>Tahapan perhitungan yang digunakan pada sistem.</p>
        </div>
    </div>
    <div class="wp-formula">
        <p><strong>1. Normalisasi bobot</strong></p>
        <p>wⱼ = bobotⱼ / Σ bobot</p>

        <p><strong>2. Menghitung vektor S</strong></p>
        <p>Sᵢ = ∏ xᵢⱼʷʲ</p>
        <p>Untuk atribut cost, bobot menggunakan pangkat negatif.</p>

        <p><strong>3. Menghitung nilai preferensi</strong></p>
        <p>Vᵢ = Sᵢ / Σ Sᵢ</p>

        <small>
            Alternatif dengan nilai preferensi terbesar memperoleh ranking tertinggi.
            Nilai preferensi berada pada rentang 0 sampai 1.
            Nilai subkriteria harus positif. Hasil perhitungan tidak otomatis menentukan status penerimaan.
        </small>
    </div>
</section>

<section class="content-card">
    <div class="card-header">
        <div>
            <h3>Bobot Kriteria</h3>
            <p>Bobot dinormalisasi berdasarkan jumlah seluruh bobot kriteria.</p>
        </div>
    </div>
    <div class="table-responsive">
        <table class="wp-table">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Kriteria</th>
                    <th>Atribut</th>
                    <th>Bobot Awal</th>
                    <th>Bobot Normalisasi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($kriteria as $k): ?>
                    <tr>
                        <td><?= e(kode_kriteria_tampilan($k['kode_kriteria'])) ?></td>
                        <td><?= e($k['nama_kriteria']) ?></td>
                        <td><?= e(ucfirst($k['atribut'])) ?></td>
                        <td><?= number_format((float) $k['bobot'], 0, '.', '') ?></td>
                        <td><?= $totalBobot > 0 ? number_format((float) $k['bobot'] / $totalBobot, 4) : '-' ?></td>
                    </tr>
                <?php endforeach; ?>

                <tr>
                    <td><strong>Total</strong></td>
                    <td></td>
                    <td></td>
                    <td>
                        <strong><?= abs($totalBobot - round($totalBobot)) < 0.0000001
                            ? number_format($totalBobot, 0, '.', '')
                            : number_format($totalBobot, 4, '.', '') ?></strong>
                    </td>
                    <td>
                        <strong><?= number_format(
                            $totalBobot > 0 ? array_sum(array_map(
                                fn($k) => (float) $k['bobot'] / $totalBobot,
                                $kriteria
                            )) : 0,
                            4, '.', ''
                        ) ?></strong>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</section>

<?php if (!$pesanError && $hasilPerhitungan): ?>
    <section class="content-card">
        <div class="card-header">
            <div>
                <h3>Matriks Keputusan Alternatif (X)</h3>
                <p>Nilai awal berdasarkan subkriteria yang dipilih setiap mahasiswa.</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="wp-table">
                <thead>
                    <tr>
                        <th>NIM</th>
                        <th>Nama Mahasiswa</th>
                        <?php foreach ($kriteria as $k): ?><th><?= e(kode_kriteria_tampilan($k['kode_kriteria'])) ?></th><?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($hasilPerhitungan as $hasil): ?>
                        <tr>
                            <td><?= e($hasil['nim']) ?></td>
                            <td><?= e($hasil['nama']) ?></td>
                            <?php foreach ($kriteria as $k): ?>
                                <td><?= number_format((float) $hasil['keputusan'][(int) $k['id_kriteria']]['nilai'], 2, '.', '') ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="content-card">
        <div class="card-header">
            <div>
                <h3>Perhitungan Faktor Pangkat WP</h3>
                <p>Setiap nilai alternatif dipangkatkan dengan bobot normalisasi. Atribut cost menggunakan pangkat negatif.</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="wp-table">
                <thead>
                    <tr>
                        <th>NIM</th>
                        <th>Nama Mahasiswa</th>
                        <?php foreach ($kriteria as $k): ?><th><?= e(kode_kriteria_tampilan($k['kode_kriteria'])) ?></th><?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($hasilPerhitungan as $hasil): ?>
                        <tr>
                            <td><?= e($hasil['nim']) ?></td>
                            <td><?= e($hasil['nama']) ?></td>
                            <?php foreach ($kriteria as $k): ?>
                                <td><?= number_format($hasil['faktor'][(int) $k['id_kriteria']], 6) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="content-card">
        <div class="card-header wp-ranking-header">
            <div>
                <h3>Hasil Perankingan WP</h3>
                <p>Nilai vektor S dan preferensi relatif V setiap mahasiswa.</p>
            </div>
            <?php if ($isAdmin): ?>
                <button
                    type="submit"
                    form="wp-calculation-form"
                    class="btn-primary wp-calculation-button"
                    onclick="return confirm('Hitung dan simpan hasil WP untuk periode aktif?')"
                >
                    Hitung WP
                </button>
            <?php endif; ?>
        </div>
        <div class="table-responsive">
            <table class="wp-table">
                <thead>
                    <tr>
                        <th>NIM</th>
                        <th>Nama Mahasiswa</th>
                        <th>Vektor S</th>
                        <th>Nilai Preferensi (V)</th>
                        <th>Ranking</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($hasilPerhitungan as $hasil): ?>
                        <tr>
                            <td><?= e($hasil['nim']) ?></td>
                            <td><?= e($hasil['nama']) ?></td>
                            <td><?= number_format($hasil['nilai_s'], 8) ?></td>
                            <td><?= number_format($hasil['preferensi'], 6) ?></td>
                            <td><?= (int) $hasil['ranking'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <form method="POST" id="wp-calculation-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="aksi" value="hitung_wp">
        </form>
    </section>
<?php endif; ?>




