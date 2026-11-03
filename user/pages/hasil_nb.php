<?php
$moduleTitle = 'Hasil Naive Bayes';
$moduleDescription = 'Perhitungan probabilitas penerimaan mahasiswa berdasarkan evidence dari seluruh kriteria penilaian.';
require __DIR__ . '/../includes/page_header.php';

$priorH1Input = $_POST['prior_h1'] ?? '0.25';
$priorH2Input = $_POST['prior_h2'] ?? '0.75';

$priorH1 = is_numeric($priorH1Input) ? (float) $priorH1Input : -1;
$priorH2 = is_numeric($priorH2Input) ? (float) $priorH2Input : -1;

$validPrior = (
    $priorH1 >= 0 && $priorH1 <= 1
    && $priorH2 >= 0 && $priorH2 <= 1
    && abs(($priorH1 + $priorH2) - 1.0) < 0.000001
);

$pesan = '';
$jenisPesan = '';

// Ambil seluruh kriteria
$kriteria = $pdo->query(
    "SELECT id_kriteria, kode_kriteria, nama_kriteria, bobot, atribut
     FROM kriteria
     ORDER BY id_kriteria"
)->fetchAll();

$totalBobot = array_sum(array_column($kriteria, 'bobot'));
$validBobot = abs($totalBobot - 100.0) < 0.000001;
$validJumlahKriteria = count($kriteria) > 0;

// Ambil data alternatif dan belief dari subkriteria
$dataAlternatif = [];

if ($periodId > 0) {
    $stmt = $pdo->prepare(
        "SELECT
            m.id_mahasiswa,
            m.nim,
            m.nama_mahasiswa,
            a.id_kriteria,
            a.id_subkriteria,
            k.nama_kriteria,
            sk.nama_subkriteria,
            sk.nilai AS belief
         FROM alternatif a
         JOIN mahasiswa m
            ON m.id_mahasiswa = a.id_mahasiswa
         JOIN kriteria k
            ON k.id_kriteria = a.id_kriteria
         JOIN subkriteria sk
            ON sk.id_subkriteria = a.id_subkriteria
            AND sk.id_kriteria = a.id_kriteria
         WHERE a.id_periode = :periode
         ORDER BY m.nama_mahasiswa, k.id_kriteria"
    );

    $stmt->execute(['periode' => $periodId]);

    foreach ($stmt->fetchAll() as $row) {
        $id = $row['id_mahasiswa'];

        if (!isset($dataAlternatif[$id])) {
            $dataAlternatif[$id] = [
                'id_mahasiswa' => $id,
                'nim' => $row['nim'],
                'nama' => $row['nama_mahasiswa'],
                'beliefs' => [],
                'detail' => []
            ];
        }

        $dataAlternatif[$id]['beliefs'][] = (float) $row['belief'];
        $dataAlternatif[$id]['detail'][] = $row;
    }
}

// Validasi kelengkapan data
$alternatifTidakValid = [];

foreach ($dataAlternatif as $alternatif) {
    if (count($alternatif['beliefs']) !== count($kriteria)) {
        $alternatifTidakValid[] = $alternatif['nama'];
    }

    foreach ($alternatif['beliefs'] as $belief) {
        if ($belief < 0 || $belief > 1) {
            $alternatifTidakValid[] = $alternatif['nama'];
            break;
        }
    }
}

$validData = count($dataAlternatif) > 0
    && empty($alternatifTidakValid);

// Siapkan rincian perhitungan untuk ditampilkan pada halaman
$rincianNB = [];

foreach ($dataAlternatif as $alternatif) {
    $produkH1 = 1.0;
    $produkH2 = 1.0;
    $evidence = [];

    foreach ($alternatif['detail'] as $detail) {
        $belief = (float) $detail['belief'];

        $produkH1 *= $belief;
        $produkH2 *= (1 - $belief);

        $evidence[$detail['id_kriteria']] = $detail;
    }

    $pembilangH1 = $priorH1 * $produkH1;
    $pembilangH2 = $priorH2 * $produkH2;
    $penyebut = $pembilangH1 + $pembilangH2;

    $rincianNB[] = [
        'id_mahasiswa' => $alternatif['id_mahasiswa'],
        'nim' => $alternatif['nim'],
        'nama' => $alternatif['nama'],
        'evidence' => $evidence,
        'produk_h1' => $produkH1,
        'produk_h2' => $produkH2,
        'pembilang_h1' => $pembilangH1,
        'pembilang_h2' => $pembilangH2,
        'penyebut' => $penyebut,
        'posterior_h1' => $penyebut > 0 ? $pembilangH1 / $penyebut : 0,
        'posterior_h2' => $penyebut > 0 ? $pembilangH2 / $penyebut : 0
    ];
}

// Proses perhitungan dan penyimpanan
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['aksi'] ?? '') === 'hitung_nb'
) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $pesan = 'Permintaan tidak valid. Silakan muat ulang halaman.';
        $jenisPesan = 'error';
    } elseif (!$validPrior) {
        $pesan = 'Total Prior H1 dan H2 harus sama dengan 100 (100%). Pastikan kedua nilai berada antara 0 dan 1.';
        $jenisPesan = 'error';
    } elseif ($periodId <= 0) {
        $pesan = 'Tidak ada periode seleksi yang aktif.';
        $jenisPesan = 'error';
    } elseif (!$validJumlahKriteria) {
        $pesan = 'Belum ada kriteria yang tersedia. Tambahkan kriteria terlebih dahulu.';
        $jenisPesan = 'error';
    } elseif (!$validBobot) {
        $pesan = 'Total bobot kriteria harus sama dengan 100. Total saat ini: '
            . number_format($totalBobot, 4, '.', '');
        $jenisPesan = 'error';
    } elseif (!$validData) {
        $pesan = 'Data alternatif belum lengkap atau nilai belief tidak valid. '
            . 'Pastikan setiap mahasiswa memiliki evidence untuk seluruh kriteria dengan nilai 0 sampai 1.';
        $jenisPesan = 'error';
    } else {
        try {
            $hasilPerhitungan = [];

            foreach ($dataAlternatif as $alternatif) {
                $produkH1 = 1.0;
                $produkH2 = 1.0;

                foreach ($alternatif['beliefs'] as $belief) {
                    $produkH1 *= $belief;
                    $produkH2 *= (1 - $belief);
                }

                $nilaiH1 = $priorH1 * $produkH1;
                $nilaiH2 = $priorH2 * $produkH2;
                $pembagi = $nilaiH1 + $nilaiH2;

                if ($pembagi <= 0) {
                    throw new RuntimeException(
                        'Probabilitas tidak dapat dihitung untuk mahasiswa '
                        . $alternatif['nama']
                    );
                }

                $posteriorH1 = $nilaiH1 / $pembagi;
                $posteriorH2 = $nilaiH2 / $pembagi;

                $hasilPerhitungan[] = [
                    'id_mahasiswa' => $alternatif['id_mahasiswa'],
                    'nilai_h1' => $posteriorH1,
                    'nilai_h2' => $posteriorH2
                ];
            }

            // Urutkan berdasarkan probabilitas H1 tertinggi
            usort($hasilPerhitungan, function ($a, $b) {
                return $b['nilai_h1'] <=> $a['nilai_h1'];
            });

            $pdo->beginTransaction();

            // Hapus hasil NB sebelumnya pada periode aktif.
            // Detail hasil ikut terhapus melalui ON DELETE CASCADE.
            $hapus = $pdo->prepare(
                "DELETE FROM hasil_seleksi
                 WHERE id_periode = :periode AND metode = 'NB'"
            );
            $hapus->execute(['periode' => $periodId]);

            $insertHasil = $pdo->prepare(
                "INSERT INTO hasil_seleksi
                    (id_periode, id_mahasiswa, metode, nilai_akhir, ranking, status)
                 VALUES
                    (:periode, :mahasiswa, 'NB', :nilai, :ranking, 'belum_ditentukan')"
            );

            $insertDetail = $pdo->prepare(
                "INSERT INTO detail_hasil
                    (id_hasil, id_kriteria, nilai_awal, nilai_normalisasi,
                     nilai_terbobot, keterangan)
                 VALUES
                    (:hasil, :kriteria, :awal, :normalisasi, :terbobot, :keterangan)"
            );

            foreach ($hasilPerhitungan as $index => $hasil) {
                $alternatif = $dataAlternatif[$hasil['id_mahasiswa']];
                $ranking = $index + 1;

                $insertHasil->execute([
                    'periode' => $periodId,
                    'mahasiswa' => $hasil['id_mahasiswa'],
                    'nilai' => $hasil['nilai_h1'],
                    'ranking' => $ranking
                ]);

                $idHasil = $pdo->lastInsertId();

                foreach ($alternatif['detail'] as $detail) {
                    $insertDetail->execute([
                        'hasil' => $idHasil,
                        'kriteria' => $detail['id_kriteria'],
                        'awal' => $detail['belief'],
                        'normalisasi' => $detail['belief'],
                        'terbobot' => null,
                        'keterangan' => $detail['nama_subkriteria']
                    ]);
                }
            }

            $pdo->commit();

            $pesan = 'Perhitungan Naive Bayes berhasil disimpan.';
            $jenisPesan = 'success';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $pesan = 'Perhitungan gagal: ' . $e->getMessage();
            $jenisPesan = 'error';
        }
    }
}

// Ambil hasil tersimpan
$hasilTersimpan = [];

if ($periodId > 0) {
    $stmt = $pdo->prepare(
        "SELECT
            h.id_hasil,
            h.nilai_akhir,
            h.ranking,
            m.nim,
            m.nama_mahasiswa
         FROM hasil_seleksi h
         JOIN mahasiswa m ON m.id_mahasiswa = h.id_mahasiswa
         WHERE h.id_periode = :periode
           AND h.metode = 'NB'
         ORDER BY h.ranking ASC"
    );

    $stmt->execute(['periode' => $periodId]);
    $hasilTersimpan = $stmt->fetchAll();
}
?>

<?php if ($pesan !== ''): ?>
    <div class="alert <?= $jenisPesan === 'success' ? 'alert-success' : 'alert-danger' ?>">
        <?= e($pesan) ?>
    </div>
<?php endif; ?>

<section class="content-card">
    <div class="card-header">
        <div>
            <h3>Rumus Metode Naive Bayes</h3>
            <p>Tahapan perhitungan yang digunakan pada sistem.</p>
        </div>
    </div>
    <div class="topsis-formula">
        <p><strong>1. Penentuan probabilitas prior</strong></p>
        <p>P(H1) + P(H2) = 1</p>

        <p><strong>2. Perhitungan likelihood evidence</strong></p>
        <p>P(E|H1) = ∏ bi</p>
        <p>P(E|H2) = ∏ (1 − bi)</p>

        <p><strong>3. Perhitungan probabilitas posterior</strong></p>
        <p>
            P(H1|E) = [P(H1) × ∏ bi] /
            [P(H1) × ∏ bi + P(H2) × ∏ (1 − bi)]
        </p>
        <p>
            P(H2|E) = [P(H2) × ∏ (1 − bi)] /
            [P(H1) × ∏ bi + P(H2) × ∏ (1 − bi)]
        </p>

        <p><strong>4. Penentuan ranking</strong></p>
        <p class="nb-subtitle-style">Ranking ditentukan berdasarkan nilai posterior H1 tertinggi.</p>

        <p class="nb-method-note nb-subtitle-style">
            H1 merupakan hipotesis diterima dan H2 merupakan hipotesis tidak diterima. Nilai belief diperoleh dari nilai subkriteria, sedangkan prior ditentukan secara manual. Nilai belief dan komplemennya digunakan untuk menghitung probabilitas posterior kedua hipotesis tanpa mengalikan kembali bobot global kriteria.
        </p>
    </div>
</section>

<section class="content-card">
    <form method="POST" id="nb-calculation-form">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="aksi" value="hitung_nb">

        <div class="nb-prior-row">
            <div class="nb-prior-inputs">
            <div>
                <label for="prior_h1">Prior H1 (Diterima)</label>
                <input
                    type="number"
                    id="prior_h1"
                    name="prior_h1"
                    min="0"
                    max="1"
                    step="0.01"
                    value="<?= e($priorH1Input) ?>"
                    required
                >
            </div>

            <div>
                <label for="prior_h2">Prior H2 (Tidak Diterima)</label>
                <input
                    type="number"
                    id="prior_h2"
                    name="prior_h2"
                    min="0"
                    max="1"
                    step="0.01"
                    value="<?= e($priorH2Input) ?>"
                    required
                >
            </div>
            </div>


        </div>

        <p class="nb-prior-note">
            Total Prior H1 dan H2 harus sama dengan 100 (100%).
        </p>
    </form>
</section>

<section class="content-card">
    <div class="card-header">
        <div>
            <h3>Matriks Nilai Evidence</h3>
            <p>Nilai belief berdasarkan subkriteria yang dipilih setiap mahasiswa.</p>
        </div>
    </div>

    <div class="table-responsive">
        <table class="nb-table nb-evidence-table">
            <thead>
                <tr>
                    <th>NIM</th>
                    <th>Nama Mahasiswa</th>
                    <?php foreach ($kriteria as $item): ?>
                        <th>
                            <?= e($item['nama_kriteria']) ?>
                            <br>
                            <?= e(kode_kriteria_tampilan($item['kode_kriteria'])) ?>
                        </th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rincianNB)): ?>
                    <tr>
                        <td colspan="<?= 2 + count($kriteria) ?>">
                            Belum ada data evidence.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rincianNB as $rincian): ?>
                        <tr>
                            <td><?= e($rincian['nim']) ?></td>
                            <td><?= e($rincian['nama']) ?></td>

                            <?php foreach ($kriteria as $item): ?>
                                <?php $evidence = $rincian['evidence'][$item['id_kriteria']] ?? null; ?>
                                <td>
                                    <?php if ($evidence): ?>
                                        <?= number_format((float) $evidence['belief'], 2, '.', '') ?>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="content-card">
    <div class="card-header nb-calculation-header">
        <div>
            <h3>Perhitungan Probabilitas Naive Bayes</h3>
            <p>Rincian perkalian evidence dan probabilitas posterior untuk setiap mahasiswa.</p>
        </div>
        <?php if ($isAdmin): ?>
            <button
                    type="submit"
                    form="nb-calculation-form"
                    class="btn-primary nb-calculation-button"
                    <?= (!$validJumlahKriteria || !$validBobot || !$validData || !$validPrior) ? 'disabled' : '' ?>
                    onclick="return confirm('Hitung ulang Naive Bayes untuk periode aktif? Hasil NB sebelumnya akan diganti.');"
                >
                    Hitung Naive Bayes
            </button>
        <?php endif; ?>
    </div>

    <div class="table-responsive">
        <table class="nb-table nb-calculation-table">
            <thead>
                <tr>
                    <th>NIM</th>
                    <th>Nama Mahasiswa</th>
                    <th>∏ Belief</th>
                    <th>∏ (1 − Belief)</th>
                    <th>P(H1) × ∏ Belief</th>
                    <th>P(H2) × ∏ (1 − Belief)</th>
                    <th>Posterior H1</th>
                    <th>Posterior H2</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rincianNB)): ?>
                    <tr>
                        <td colspan="8">Belum ada data perhitungan.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rincianNB as $rincian): ?>
                        <tr>
                            <td><?= e($rincian['nim']) ?></td>
                            <td><?= e($rincian['nama']) ?></td>
                            <td><?= number_format($rincian['produk_h1'], 8, '.', '') ?></td>
                            <td><?= number_format($rincian['produk_h2'], 8, '.', '') ?></td>
                            <td><?= number_format($rincian['pembilang_h1'], 8, '.', '') ?></td>
                            <td><?= number_format($rincian['pembilang_h2'], 8, '.', '') ?></td>
                            <td>
                                <strong>
                                    <?= number_format($rincian['posterior_h1'] * 100, 4, '.', '') ?>%
                                </strong>
                            </td>
                            <td>
                                <?= number_format($rincian['posterior_h2'] * 100, 4, '.', '') ?>%
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="content-card">
    <div class="card-header">
        <div>
            <h3>Hasil Perankingan Naive Bayes</h3>
            <p>Urutan mahasiswa berdasarkan probabilitas posterior H1.</p>
        </div>
    </div>

    <div class="table-responsive">
        <table class="nb-table nb-ranking-table">
            <thead>
                <tr>
                    <th>NIM</th>
                    <th>Nama Mahasiswa</th>
                    <th>Nilai NB</th>
                    <th>Ranking</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($hasilTersimpan)): ?>
                    <tr>
                        <td colspan="5">Belum ada hasil perhitungan Naive Bayes.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($hasilTersimpan as $hasil): ?>
                        <tr>
                            <td><?= e($hasil['nim']) ?></td>
                            <td><?= e($hasil['nama_mahasiswa']) ?></td>
                            <td>
                                <?= number_format(
                                    (float) $hasil['nilai_akhir'] * 100,
                                    4, '.', ''
                                ) ?>%
                            </td>
                            <td><?= e($hasil['ranking']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<style>
.nb-summary {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    gap: 14px;
    margin: 18px 0;
}
.nb-summary > div {
    padding: 16px;
    border: 1px solid #e5e7eb;
    border-radius: 10px;
}
.nb-summary span,
.nb-summary strong {
    display: block;
}
.nb-summary span {
    color: #6b7280;
    font-size: 13px;
    margin-bottom: 8px;
}
.nb-summary strong {
    font-size: 22px;
}
.nb-formula {
    padding: 16px;
    background: #f5f3ff;
    border-radius: 10px;
    line-height: 1.7;
}
.nb-formula p {
    font-weight: 600;
    overflow-wrap: anywhere;
}
.nb-formula small {
    color: #5b556b;
}
.nb-validation {
    padding-left: 20px;
    line-height: 2;
    margin-bottom: 20px;
}

/* Pengaturan dasar seluruh tabel Naive Bayes */
.nb-table {
    width: 100%;
    min-width: 1050px;
    table-layout: auto !important;
    border-collapse: collapse;
}
.nb-table th,
.nb-table td {
    padding: 10px 12px !important;
    text-align: left;
    vertical-align: middle;
    font-size: 13px;
    white-space: normal;
    overflow-wrap: break-word;
}

/* Kolom identitas */
.nb-table th:nth-child(1),
.nb-table td:nth-child(1) {
    min-width: 110px;
    white-space: nowrap;
}
.nb-table th:nth-child(2),
.nb-table td:nth-child(2) {
    min-width: 160px;
}

/* Matriks Evidence dan Hasil Ranking mengikuti pola tabel perhitungan */
.nb-evidence-table,
.nb-calculation-table,
.nb-ranking-table {
    width: 100%;
    min-width: 1050px;
    table-layout: auto !important;
}

/* Kolom angka pada tabel perhitungan */
.nb-calculation-table th:nth-child(n+3),
.nb-calculation-table td:nth-child(n+3) {
    text-align: center;
}

/* Input probabilitas prior */
.nb-prior-inputs {
    display: grid;
    grid-template-columns: repeat(2, minmax(180px, 1fr));
    gap: 16px;
    margin: 20px 0 8px;
    max-width: 550px;
}
.nb-prior-inputs label {
    display: block;
    margin-bottom: 7px;
    font-size: 13px;
    font-weight: 600;
}
.nb-prior-inputs input {
    width: 100%;
    padding: 10px 12px;
    border: 1px solid #d1d5db;
    border-radius: 7px;
    font-size: 14px;
    box-sizing: border-box;
}
.nb-prior-note {
    color: #6b7280;
    font-size: 12px;
    margin-bottom: 16px;
}

/* Tombol */
button:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

@media (max-width: 600px) {
    .nb-summary {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .nb-prior-inputs {
        grid-template-columns: 1fr;
    }
}

.nb-legend {
    margin-top: 18px;
    padding-top: 15px;
    border-top: 1px solid #e5e7eb;
}

.nb-legend > strong {
    display: block;
    margin-bottom: 12px;
}

.nb-legend dl {
    display: grid;
    grid-template-columns: minmax(220px, 0.8fr) 2fr;
    gap: 10px 20px;
    margin: 0;
}

.nb-legend dt {
    font-weight: 600;
    color: #374151;
}

.nb-legend dd {
    margin: 0;
    color: #6b7280;
}

@media (max-width: 600px) {
    .nb-legend dl {
        grid-template-columns: 1fr;
        gap: 4px;
    }

    .nb-legend dd {
        margin-bottom: 10px;
    }
}


/* Penyeragaman tipografi blok rumus Naive Bayes */
.nb-formula,
.nb-formula p,
.nb-formula small,
.nb-formula strong,
.nb-formula dt,
.nb-formula dd {
    font-family: inherit !important;
    font-size: 14px !important;
    line-height: 1.6;
}

.nb-formula {
    color: inherit;
}

.nb-formula p {
    font-weight: 700;
    margin: 10px 0;
}

.nb-formula strong,
.nb-formula dt {
    font-weight: 600;
}

.nb-formula small {
    display: block;
    font-weight: 400;
}

.nb-legend {
    font-size: 14px;
}

.nb-legend dl {
    font-size: 14px;
}

.nb-legend dt {
    font-weight: 600;
}

.nb-legend dd {
    font-weight: 400;
}

</style>
