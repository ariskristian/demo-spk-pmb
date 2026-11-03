<?php
$moduleTitle = 'Hasil TOPSIS';
$moduleDescription = 'Perhitungan dan perangkingan calon mahasiswa menggunakan metode TOPSIS.';

require __DIR__ . '/../includes/page_header.php';
?>

<section class="content-card">
    <div class="card-header">
        <div>
            <h3>Rumus Metode TOPSIS</h3>
            <p>Tahapan perhitungan yang digunakan pada sistem.</p>
        </div>
    </div>
    <div class="topsis-formula">
        <p><strong>1. Normalisasi matriks keputusan</strong></p>
        <p>rᵢⱼ = xᵢⱼ / √Σxᵢⱼ²</p>

        <p><strong>2. Normalisasi terbobot</strong></p>
        <p>yᵢⱼ = wⱼ × rᵢⱼ</p>

        <p><strong>3. Solusi ideal positif dan negatif</strong></p>
        <p>A+ = nilai maksimum untuk benefit dan minimum untuk cost.</p>
        <p>A- = nilai minimum untuk benefit dan maksimum untuk cost.</p>

        <p><strong>4. Jarak terhadap solusi ideal</strong></p>
        <p>Dᵢ+ = √Σ(yᵢⱼ − Aⱼ+)²</p>
        <p>Dᵢ- = √Σ(yᵢⱼ − Aⱼ-)²</p>

        <p><strong>5. Nilai preferensi</strong></p>
        <p>Vᵢ = Dᵢ- / (Dᵢ+ + Dᵢ-)</p>

        <small>
            Alternatif dengan nilai preferensi terbesar memperoleh ranking tertinggi.
            Nilai preferensi berada pada rentang 0 sampai 1.
            Hasil perhitungan tidak otomatis menentukan status penerimaan.
        </small>
    </div>
</section>

<?php
$kriteria = $pdo->query("
    SELECT id_kriteria, kode_kriteria, nama_kriteria, bobot, atribut
    FROM kriteria
    ORDER BY id_kriteria
")->fetchAll();

$totalBobot = array_sum(array_column($kriteria, 'bobot'));
$jumlahKriteria = count($kriteria);

$alternatif = [];
$mahasiswa = [];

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
}

$alternatif = array_values($mahasiswa);

$pesanError = '';
$hasilPerhitungan = [];
$hasilTersimpan = [];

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
        }
    }
}

if (!$pesanError) {
    // Normalisasi bobot dan matriks keputusan.
    $bobotNormal = [];
    $pembagi = [];

    foreach ($kriteria as $k) {
        $idKriteria = (int) $k['id_kriteria'];
        $bobotNormal[$idKriteria] = (float) $k['bobot'] / $totalBobot;
        $pembagi[$idKriteria] = 0;

        foreach ($alternatif as $alt) {
            $nilai = $alt['nilai'][$idKriteria]['nilai'];
            $pembagi[$idKriteria] += $nilai ** 2;
        }

        $pembagi[$idKriteria] = sqrt($pembagi[$idKriteria]);

        if ($pembagi[$idKriteria] <= 0) {
            $pesanError = 'Pembagi normalisasi bernilai nol pada kriteria ' . $k['nama_kriteria'] . '.';
            break;
        }
    }

    if (!$pesanError) {
        // Matriks normalisasi dan matriks normalisasi terbobot.
        foreach ($alternatif as $alt) {
            $id = $alt['id_mahasiswa'];

            $hasilPerhitungan[$id] = [
                'id_mahasiswa' => $id,
                'nim' => $alt['nim'],
                'nama' => $alt['nama'],
                'keputusan' => [],
                'normalisasi' => [],
                'terbobot' => [],
                'jarak_positif' => 0,
                'jarak_negatif' => 0,
                'preferensi' => 0,
                'ranking' => 0
            ];

            foreach ($kriteria as $k) {
                $idKriteria = (int) $k['id_kriteria'];
                $nilai = $alt['nilai'][$idKriteria]['nilai'];
                $normal = $nilai / $pembagi[$idKriteria];
                $terbobot = $normal * $bobotNormal[$idKriteria];

                $hasilPerhitungan[$id]['keputusan'][$idKriteria] = $alt['nilai'][$idKriteria];
                $hasilPerhitungan[$id]['normalisasi'][$idKriteria] = $normal;
                $hasilPerhitungan[$id]['terbobot'][$idKriteria] = $terbobot;
            }
        }

        // Menentukan solusi ideal positif dan negatif.
        $idealPositif = [];
        $idealNegatif = [];

        foreach ($kriteria as $k) {
            $idKriteria = (int) $k['id_kriteria'];
            $kolom = [];

            foreach ($hasilPerhitungan as $hasil) {
                $kolom[] = $hasil['terbobot'][$idKriteria];
            }

            if ($k['atribut'] === 'benefit') {
                $idealPositif[$idKriteria] = max($kolom);
                $idealNegatif[$idKriteria] = min($kolom);
            } else {
                $idealPositif[$idKriteria] = min($kolom);
                $idealNegatif[$idKriteria] = max($kolom);
            }
        }

        // Menghitung jarak ke solusi ideal dan nilai preferensi.
        foreach ($hasilPerhitungan as &$hasil) {
            $jumlahKuadratPositif = 0;
            $jumlahKuadratNegatif = 0;

            foreach ($kriteria as $k) {
                $idKriteria = (int) $k['id_kriteria'];
                $nilai = $hasil['terbobot'][$idKriteria];

                $jumlahKuadratPositif += ($nilai - $idealPositif[$idKriteria]) ** 2;
                $jumlahKuadratNegatif += ($nilai - $idealNegatif[$idKriteria]) ** 2;
            }

            $hasil['jarak_positif'] = sqrt($jumlahKuadratPositif);
            $hasil['jarak_negatif'] = sqrt($jumlahKuadratNegatif);

            $totalJarak = $hasil['jarak_positif'] + $hasil['jarak_negatif'];
            $hasil['preferensi'] = $totalJarak > 0
                ? $hasil['jarak_negatif'] / $totalJarak
                : 0;
        }
        unset($hasil);

        // Perankingan berdasarkan nilai preferensi terbesar.
        usort($hasilPerhitungan, function ($a, $b) {
            return $b['preferensi'] <=> $a['preferensi'];
        });

        foreach ($hasilPerhitungan as $index => &$hasil) {
            $hasil['ranking'] = $index + 1;
        }
        unset($hasil);
    }
}

// Simpan hasil perhitungan TOPSIS.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'hitung_topsis') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $pesanError = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
    } elseif ($pesanError || !$hasilPerhitungan) {
        $pesanError = $pesanError ?: 'Perhitungan TOPSIS belum dapat dilakukan.';
    } else {
        try {
            $pdo->beginTransaction();

            $stmtHasil = $pdo->prepare("
                INSERT INTO hasil_seleksi
                    (id_periode, id_mahasiswa, metode, nilai_akhir, ranking, status, tanggal_perhitungan)
                VALUES
                    (:periode, :mahasiswa, 'TOPSIS', :nilai, :ranking, 'belum_ditentukan', CURRENT_TIMESTAMP)
                ON CONFLICT(id_periode, id_mahasiswa, metode)
                DO UPDATE SET
                    nilai_akhir = excluded.nilai_akhir,
                    ranking = excluded.ranking,
                    status = 'belum_ditentukan',
                    tanggal_perhitungan = CURRENT_TIMESTAMP
            ");

            $stmtCariHasil = $pdo->prepare("
                SELECT id_hasil
                FROM hasil_seleksi
                WHERE id_periode = :periode
                  AND id_mahasiswa = :mahasiswa
                  AND metode = 'TOPSIS'
            ");

            $stmtHapusDetail = $pdo->prepare("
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

                $stmtCariHasil->execute([
                    'periode' => $periodId,
                    'mahasiswa' => $hasil['id_mahasiswa']
                ]);
                $idHasil = (int) $stmtCariHasil->fetchColumn();

                $stmtHapusDetail->execute(['hasil' => $idHasil]);

                foreach ($kriteria as $k) {
                    $idKriteria = (int) $k['id_kriteria'];
                    $rincian = $hasil['keputusan'][$idKriteria];

                    $stmtDetail->execute([
                        'hasil' => $idHasil,
                        'kriteria' => $idKriteria,
                        'awal' => $rincian['nilai'],
                        'normalisasi' => $hasil['normalisasi'][$idKriteria],
                        'terbobot' => $hasil['terbobot'][$idKriteria],
                        'keterangan' => $rincian['subkriteria']
                    ]);
                }
            }

            $pdo->commit();
            redirect('index.php?page=HasilTS&tersimpan=1');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $pesanError = 'Gagal menyimpan hasil TOPSIS: ' . $e->getMessage();
        }
    }
}

// Ambil hasil TOPSIS yang sudah tersimpan.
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
          AND hs.metode = 'TOPSIS'
        ORDER BY hs.ranking ASC
    ");
    $stmt->execute(['periode' => $periodId]);
    $hasilTersimpan = $stmt->fetchAll();
}
?>

<?php if (isset($_GET['tersimpan'])): ?>
    <div class="alert alert-success">Hasil perhitungan TOPSIS berhasil disimpan.</div>
<?php endif; ?>

<?php if ($pesanError): ?>
    <div class="alert alert-danger"><?= e($pesanError) ?></div>
<?php endif; ?>

<section class="content-card">
    <div class="card-header">
        <div>
            <h3>Bobot Kriteria</h3>
            <p>Bobot dinormalisasi berdasarkan jumlah seluruh bobot kriteria.</p>
        </div>
    </div>
    <div class="table-responsive">
        <table class="topsis-table">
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
            <table class="topsis-table">
                <thead>
                    <tr>
                        <th>NIM</th>
                        <th>Nama Mahasiswa</th>
                        <?php foreach ($kriteria as $k): ?>
                            <th><?= e(kode_kriteria_tampilan($k['kode_kriteria'])) ?></th>
                        <?php endforeach; ?>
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
                <h3>Matriks Normalisasi (R)</h3>
                <p>Setiap nilai dibagi dengan akar jumlah kuadrat nilai pada kolom kriteria.</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="topsis-table">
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
                                <td><?= number_format($hasil['normalisasi'][(int) $k['id_kriteria']], 4) ?></td>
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
                <h3>Matriks Normalisasi Terbobot (Y)</h3>
                <p>Nilai normalisasi dikalikan dengan bobot normalisasi setiap kriteria.</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="topsis-table">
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
                                <td><?= number_format($hasil['terbobot'][(int) $k['id_kriteria']], 4) ?></td>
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
                <h3>Solusi Ideal Positif dan Negatif</h3>
                <p>Solusi ideal ditentukan berdasarkan atribut benefit atau cost.</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="topsis-table topsis-ideal-table">
                <thead>
                    <tr>
                        <th>Solusi</th>
                        <?php foreach ($kriteria as $k): ?><th><?= e(kode_kriteria_tampilan($k['kode_kriteria'])) ?></th><?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Ideal Positif (A+)</td>
                        <?php foreach ($kriteria as $k): ?><td><?= number_format($idealPositif[(int) $k['id_kriteria']], 4) ?></td><?php endforeach; ?>
                    </tr>
                    <tr>
                        <td>Ideal Negatif (A-)</td>
                        <?php foreach ($kriteria as $k): ?><td><?= number_format($idealNegatif[(int) $k['id_kriteria']], 4) ?></td><?php endforeach; ?>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="content-card">
        <div class="card-header topsis-ranking-header">
            <div>
                <h3>Jarak Solusi Ideal dan Nilai Preferensi</h3>
                <p>Nilai preferensi digunakan sebagai dasar perangkingan TOPSIS.</p>
            </div>
            <?php if ($isAdmin): ?>
                <button
                    type="submit"
                    form="topsis-calculation-form"
                    class="btn-primary topsis-calculation-button"
                    onclick="return confirm('Hitung dan simpan hasil TOPSIS untuk periode aktif?')"
                >
                    Hitung TOPSIS
                </button>
            <?php endif; ?>
        </div>
        <div class="table-responsive">
            <table class="topsis-table">
                <thead>
                    <tr>
                        <th>NIM</th>
                        <th>Nama Mahasiswa</th>
                        <th>D+</th>
                        <th>D-</th>
                        <th>Nilai TS</th>
                        <th>Ranking</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($hasilPerhitungan as $hasil): ?>
                        <tr>
                            <td><?= e($hasil['nim']) ?></td>
                            <td><?= e($hasil['nama']) ?></td>
                            <td><?= number_format($hasil['jarak_positif'], 6) ?></td>
                            <td><?= number_format($hasil['jarak_negatif'], 6) ?></td>
                            <td><?= number_format($hasil['preferensi'], 6) ?></td>
                            <td><?= (int) $hasil['ranking'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <form method="POST" id="topsis-calculation-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="aksi" value="hitung_topsis">
        </form>
    </section>
<?php endif; ?>




