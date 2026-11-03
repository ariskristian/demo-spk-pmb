<?php
$moduleTitle = 'Hasil SMART';
$moduleDescription = 'Perhitungan dan perankingan mahasiswa menggunakan metode Simple Multi Attribute Rating Technique (SMART).';

require __DIR__ . '/../includes/page_header.php';

$errors = [];
$success = '';

$kriteria = $pdo->query("
    SELECT id_kriteria, kode_kriteria, nama_kriteria, bobot, atribut
    FROM kriteria
    ORDER BY id_kriteria
")->fetchAll();

$totalBobot = array_sum(array_column($kriteria, 'bobot'));
$validKriteria = count($kriteria) > 0 && $totalBobot > 0;
$validBobot = $validKriteria;

$dataAlternatif = [];

if ($activePeriod) {
    $stmt = $pdo->prepare("
        SELECT
            a.id_mahasiswa,
            m.nim,
            m.nama_mahasiswa,
            a.id_kriteria,
            k.nama_kriteria,
            k.bobot,
            k.atribut,
            s.id_subkriteria,
            s.nama_subkriteria,
            s.nilai AS utility
        FROM alternatif a
        JOIN mahasiswa m ON m.id_mahasiswa = a.id_mahasiswa
        JOIN kriteria k ON k.id_kriteria = a.id_kriteria
        JOIN subkriteria s ON s.id_subkriteria = a.id_subkriteria
            AND s.id_kriteria = a.id_kriteria
        WHERE a.id_periode = :periode
        ORDER BY m.nama_mahasiswa, k.id_kriteria
    ");

    $stmt->execute(['periode' => $periodId]);

    foreach ($stmt->fetchAll() as $row) {
        $id = $row['id_mahasiswa'];

        if (!isset($dataAlternatif[$id])) {
            $dataAlternatif[$id] = [
                'id_mahasiswa' => $id,
                'nim' => $row['nim'],
                'nama' => $row['nama_mahasiswa'],
                'detail' => []
            ];
        }

        $dataAlternatif[$id]['detail'][$row['id_kriteria']] = $row;
    }
}

$validData = count($dataAlternatif) > 0;

foreach ($dataAlternatif as $alternatif) {
    if (count($alternatif['detail']) !== count($kriteria)) {
        $validData = false;
        break;
    }

    foreach ($kriteria as $k) {
        $detail = $alternatif['detail'][$k['id_kriteria']] ?? null;

        if (
            !$detail
            || !is_numeric($detail['utility'])
            || (float) $detail['utility'] < 0
            || (float) $detail['utility'] > 1
        ) {
            $validData = false;
            break 2;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'hitung_smart') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
    }

    if (!$activePeriod) {
        $errors[] = 'Tidak tersedia periode seleksi aktif.';
    }

    if (!$validKriteria) {
        $errors[] = 'Belum tersedia kriteria atau total bobot tidak valid.';
    }

    if (!$validData) {
        $errors[] = 'Data alternatif belum lengkap atau terdapat nilai utility di luar rentang 0 sampai 1.';
    }

    if (!$errors) {
        try {
            $hasilPerhitungan = [];

            foreach ($dataAlternatif as $alternatif) {
                $nilaiAkhir = 0;
                $rincian = [];

                foreach ($kriteria as $k) {
                    $detail = $alternatif['detail'][$k['id_kriteria']];
                    $bobotNormalisasi = (float) $k['bobot'] / $totalBobot;
                    $utility = (float) $detail['utility'];
                    $nilaiTerbobot = $bobotNormalisasi * $utility;

                    $nilaiAkhir += $nilaiTerbobot;

                    $rincian[] = [
                        'id_kriteria' => $k['id_kriteria'],
                        'nilai_awal' => $utility,
                        'nilai_normalisasi' => $utility,
                        'nilai_terbobot' => $nilaiTerbobot,
                        'keterangan' => $detail['nama_subkriteria']
                    ];
                }

                $hasilPerhitungan[] = [
                    'id_mahasiswa' => $alternatif['id_mahasiswa'],
                    'nilai_akhir' => $nilaiAkhir,
                    'rincian' => $rincian
                ];
            }

            usort($hasilPerhitungan, function ($a, $b) {
                return $b['nilai_akhir'] <=> $a['nilai_akhir'];
            });

            $pdo->beginTransaction();

            $delete = $pdo->prepare("
                DELETE FROM hasil_seleksi
                WHERE id_periode = :periode AND metode = 'SMART'
            ");
            $delete->execute(['periode' => $periodId]);

            $insertHasil = $pdo->prepare("
                INSERT INTO hasil_seleksi
                    (id_periode, id_mahasiswa, metode, nilai_akhir, ranking, status)
                VALUES
                    (:periode, :mahasiswa, 'SMART', :nilai, :ranking, 'belum_ditentukan')
            ");

            $insertDetail = $pdo->prepare("
                INSERT INTO detail_hasil
                    (id_hasil, id_kriteria, nilai_awal, nilai_normalisasi, nilai_terbobot, keterangan)
                VALUES
                    (:hasil, :kriteria, :awal, :normalisasi, :terbobot, :keterangan)
            ");

            foreach ($hasilPerhitungan as $index => $hasil) {
                $insertHasil->execute([
                    'periode' => $periodId,
                    'mahasiswa' => $hasil['id_mahasiswa'],
                    'nilai' => $hasil['nilai_akhir'],
                    'ranking' => $index + 1
                ]);

                $idHasil = $pdo->lastInsertId();

                foreach ($hasil['rincian'] as $detail) {
                    $insertDetail->execute([
                        'hasil' => $idHasil,
                        'kriteria' => $detail['id_kriteria'],
                        'awal' => $detail['nilai_awal'],
                        'normalisasi' => $detail['nilai_normalisasi'],
                        'terbobot' => $detail['nilai_terbobot'],
                        'keterangan' => $detail['keterangan']
                    ]);
                }
            }

            $pdo->commit();
            $success = 'Perhitungan SMART berhasil disimpan.';

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] = 'Perhitungan gagal disimpan: ' . $e->getMessage();
        }
    }
}

/* Menghitung data untuk tampilan */
$hasilPreview = [];

if ($validKriteria && $validData) {
    foreach ($dataAlternatif as $alternatif) {
        $nilaiAkhir = 0;
        $rincian = [];

        foreach ($kriteria as $k) {
            $detail = $alternatif['detail'][$k['id_kriteria']];
            $bobotNormalisasi = (float) $k['bobot'] / $totalBobot;
            $utility = (float) $detail['utility'];
            $nilaiTerbobot = $bobotNormalisasi * $utility;

            $nilaiAkhir += $nilaiTerbobot;

            $rincian[$k['id_kriteria']] = [
                'utility' => $utility,
                'bobot' => $bobotNormalisasi,
                'terbobot' => $nilaiTerbobot,
                'subkriteria' => $detail['nama_subkriteria']
            ];
        }

        $hasilPreview[] = [
            'id_mahasiswa' => $alternatif['id_mahasiswa'],
            'nim' => $alternatif['nim'],
            'nama' => $alternatif['nama'],
            'nilai_akhir' => $nilaiAkhir,
            'rincian' => $rincian
        ];
    }

    usort($hasilPreview, function ($a, $b) {
        return $b['nilai_akhir'] <=> $a['nilai_akhir'];
    });
}

/* Mengambil hasil SMART yang tersimpan */
$hasilTersimpan = [];

if ($activePeriod) {
    $stmt = $pdo->prepare("
        SELECT
            h.id_hasil,
            h.nilai_akhir,
            h.ranking,
            h.status,
            m.nim,
            m.nama_mahasiswa
        FROM hasil_seleksi h
        JOIN mahasiswa m ON m.id_mahasiswa = h.id_mahasiswa
        WHERE h.id_periode = :periode
          AND h.metode = 'SMART'
        ORDER BY h.ranking ASC
    ");

    $stmt->execute(['periode' => $periodId]);
    $hasilTersimpan = $stmt->fetchAll();
}
?>

<?php if ($success): ?>
    <div class="alert alert-success"><?= e($success) ?></div>
<?php endif; ?>

<?php foreach ($errors as $error): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endforeach; ?>

<section class="content-card">
    <div class="card-header">
        <div>
            <h3>Rumus Metode SMART</h3>
            <p>Tahapan perhitungan yang digunakan pada sistem.</p>
        </div>
    </div>
    <div class="topsis-formula">
        <p><strong>1. Normalisasi bobot kriteria</strong></p>
        <p>Wj = wj / Σwj</p>

        <p><strong>2. Penentuan nilai utility</strong></p>
        <p>Uij = nilai utility alternatif pada kriteria ke-j</p>

        <p><strong>3. Perhitungan nilai utility terbobot</strong></p>
        <p>Vij = Wj × Uij</p>

        <p><strong>4. Perhitungan nilai akhir SMART</strong></p>
        <p>Ui = Σ(Wj × Uij)</p>

        <p class="nb-subtitle-style">
            Nilai utility diperoleh dari nilai subkriteria pada skala 0 sampai 1, sedangkan bobot kriteria dinormalisasi berdasarkan total bobot seluruh kriteria. Nilai utility terbobot dihitung dari perkalian bobot normalisasi dengan nilai utility setiap mahasiswa. Nilai akhir SMART diperoleh dari penjumlahan seluruh utility terbobot, kemudian digunakan untuk menentukan ranking alternatif. Alternatif dengan nilai akhir terbesar memperoleh ranking tertinggi.
        </p>

        
    </div>
</section>

<section class="content-card">
    <div class="card-header">
        <div>
            <h3>Bobot Kriteria</h3>
            <p>Bobot awal dan bobot yang dinormalisasi.</p>
        </div>
    </div>

    <div class="table-responsive">
        <table class="smart-table">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama Kriteria</th>
                    <th>Atribut</th>
                    <th>Bobot</th>
                    <th>Bobot Normalisasi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($kriteria as $k): ?>
                    <tr>
                        <td><?= e(kode_kriteria_tampilan($k['kode_kriteria'])) ?></td>
                        <td><?= e($k['nama_kriteria']) ?></td>
                        <td><?= e(ucfirst($k['atribut'])) ?></td>
                        <td>
                            <?= number_format((float) $k['bobot'], 0, '.', '') ?>
                        </td>
                        <td>
                            <?= number_format(
                                $totalBobot > 0
                                    ? (float) $k['bobot'] / $totalBobot
                                    : 0,
                                4, '.', ''
                            ) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <tr>
                    <td><strong>Total</strong></td>
                    <td></td>
                    <td></td>
                    <td><strong><?= (
    abs($totalBobot - round($totalBobot)) < 0.0000001
        ? number_format($totalBobot, 0, '.', '')
        : number_format($totalBobot, 4, '.', '')
) ?></strong></td>
                    <td><strong><?= number_format(
                        $totalBobot > 0 ? array_sum(array_map(
                            fn($k) => (float) $k['bobot'] / $totalBobot,
                            $kriteria
                        )) : 0,
                        4, '.', ''
                    ) ?></strong></td>
                </tr>
            </tbody>
        </table>
    </div>
</section>

<section class="content-card">
    <div class="card-header">
        <div>
            <h3>Matriks Keputusan Alternatif</h3>
            <p>Nilai awal setiap mahasiswa berdasarkan subkriteria yang dipilih pada masing-masing kriteria.</p>
        </div>
    </div>

    <div class="table-responsive">
        <table class="smart-table">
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
                <?php if ($hasilPreview): ?>
                    <?php foreach ($hasilPreview as $hasil): ?>
                        <tr>
                            <td><?= e($hasil['nim']) ?></td>
                            <td><?= e($hasil['nama']) ?></td>
                            <?php foreach ($kriteria as $k): ?>
                                <td>
                                    <?= number_format(
                                        (float) $hasil['rincian'][$k['id_kriteria']]['utility'],
                                        4, '.', ''
                                    ) ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="<?= count($kriteria) + 2 ?>">
                            Belum tersedia data alternatif yang lengkap.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="content-card">
    <div class="card-header">
        <div>
            <h3>Matriks Nilai Utility Alternatif</h3>
            <p>Nilai utility setiap mahasiswa berdasarkan kriteria yang digunakan.</p>
        </div>
    </div>

    <div class="table-responsive">
        <table class="smart-table">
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
                <?php if ($hasilPreview): ?>
                    <?php foreach ($hasilPreview as $hasil): ?>
                        <tr>
                            <td><?= e($hasil['nim']) ?></td>
                            <td><?= e($hasil['nama']) ?></td>
                            <?php foreach ($kriteria as $k): ?>
                                <td>
                                    <?= number_format(
                                        $hasil['rincian'][$k['id_kriteria']]['utility'],
                                        4
                                    ) ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="<?= count($kriteria) + 2 ?>">
                            Belum tersedia data alternatif yang lengkap.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="content-card">
    <div class="card-header smart-ranking-header">
        <div>
            <h3>Rincian Perhitungan SMART</h3>
            <p>Perhitungan nilai utility terbobot untuk setiap mahasiswa.</p>
        </div>
        <?php if ($isAdmin): ?>
            <form method="POST" class="smart-action">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="aksi" value="hitung_smart">

                <button
                    type="submit"
                    class="btn-primary"
                    <?= (!$validKriteria || !$validData || !$activePeriod) ? 'disabled' : '' ?>
                    onclick="return confirm('Hitung dan simpan hasil SMART untuk periode aktif? Hasil SMART sebelumnya akan diganti.')"
                >
                    Hitung SMART
                </button>
            </form>
        <?php endif; ?>
    </div>

    <div class="table-responsive">
        <table class="smart-table">
            <thead>
                <tr>
                    <th>NIM</th>
                    <th>Nama Mahasiswa</th>
                    <?php foreach ($kriteria as $k): ?>
                        <th><?= e(kode_kriteria_tampilan($k['kode_kriteria'])) ?> (W × U)</th>
                    <?php endforeach; ?>
                    <th>Nilai Akhir</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($hasilPreview): ?>
                    <?php foreach ($hasilPreview as $hasil): ?>
                        <tr>
                            <td><?= e($hasil['nim']) ?></td>
                            <td><?= e($hasil['nama']) ?></td>
                            <?php foreach ($kriteria as $k): ?>
                                <td>
                                    <?= number_format(
                                        $hasil['rincian'][$k['id_kriteria']]['terbobot'],
                                        4
                                    ) ?>
                                </td>
                            <?php endforeach; ?>
                            <td>
                                <strong><?= number_format($hasil['nilai_akhir'], 4) ?></strong>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="<?= count($kriteria) + 3 ?>">
                            Belum tersedia rincian perhitungan.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="content-card">
    <div class="card-header">
        <div>
            <h3>Hasil Perankingan SMART</h3>
            <p>Hasil perhitungan SMART yang telah disimpan ke database.</p>
        </div>
    </div>



    

    <div class="table-responsive">
        <table class="smart-table">
            <thead>
                <tr>
                    <th>NIM</th>
                    <th>Nama Mahasiswa</th>
                    <th>Nilai ST</th>
                    <th>Ranking</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($hasilTersimpan): ?>
                    <?php foreach ($hasilTersimpan as $hasil): ?>
                        <tr>
                            <td><?= e($hasil['nim']) ?></td>
                            <td><?= e($hasil['nama_mahasiswa']) ?></td>
                            <td><?= number_format((float) $hasil['nilai_akhir'], 4) ?></td>
                            <td><?= e($hasil['ranking']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="4">Belum ada hasil SMART yang disimpan. Silakan lakukan perhitungan.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<style>
.smart-formula,
.smart-formula p,
.smart-formula small,
.smart-formula strong,
.smart-formula dt,
.smart-formula dd {
    font-family: inherit;
    font-size: 14px;
    line-height: 1.6;
}

.smart-formula p {
    font-weight: 600;
    margin: 8px 0;
}

.smart-formula small {
    display: block;
    margin-top: 10px;
    color: #6b7280;
}

.smart-legend {
    margin-top: 18px;
    padding-top: 15px;
    border-top: 1px solid #e5e7eb;
}

.smart-legend > strong {
    display: block;
    margin-bottom: 12px;
}

.smart-legend dl {
    display: grid;
    grid-template-columns: minmax(120px, 0.6fr) 2fr;
    gap: 10px 20px;
    margin: 0;
}

.smart-legend dt {
    font-weight: 600;
}

.smart-legend dd {
    margin: 0;
    color: #6b7280;
}

.smart-validation {
    padding-left: 20px;
    line-height: 2;
}

.smart-action {
    margin-top: 18px;
}

.smart-action button:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.smart-table {
    min-width: 700px;
}

@media (max-width: 600px) {
    .smart-legend dl {
        grid-template-columns: 1fr;
        gap: 4px;
    }

    .smart-legend dd {
        margin-bottom: 10px;
    }
}


/* Penyeragaman tabel SMART dengan tabel Naive Bayes */
.smart-table {
    width: 100%;
    min-width: 1050px;
    table-layout: auto !important;
    border-collapse: collapse;
}

.smart-table th,
.smart-table td {
    padding: 10px 12px !important;
    text-align: left;
    vertical-align: middle;
    font-size: 13px;
    white-space: normal;
    overflow-wrap: break-word;
}

/* Kolom identitas */
.smart-table th:nth-child(1),
.smart-table td:nth-child(1) {
    min-width: 110px;
    white-space: nowrap;
}

.smart-table th:nth-child(2),
.smart-table td:nth-child(2) {
    min-width: 160px;
}

/* Kolom angka pada tabel perhitungan */
.smart-table th:nth-child(n+3),
.smart-table td:nth-child(n+3) {
    text-align: center;
}

</style>
