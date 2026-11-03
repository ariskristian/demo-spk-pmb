<?php
$moduleTitle = 'Hasil SAW';
$moduleDescription = 'Perhitungan Simple Additive Weighting untuk menentukan peringkat calon mahasiswa baru.';

require __DIR__ . '/../includes/page_header.php';

$kriteria = $pdo->query("
    SELECT id_kriteria, kode_kriteria, nama_kriteria, bobot, atribut
    FROM kriteria
    ORDER BY id_kriteria
")->fetchAll();

$totalBobot = array_sum(array_map(
    fn($k) => (float) $k['bobot'],
    $kriteria
));

$alternatif = [];
$hasilPerhitungan = [];
$pesanError = '';
$pesanSukses = '';

if (!$activePeriod) {
    $pesanError = 'Belum ada periode seleksi aktif.';
} elseif (!$kriteria) {
    $pesanError = 'Data kriteria belum tersedia.';
} elseif ($totalBobot <= 0) {
    $pesanError = 'Total bobot kriteria harus lebih besar dari nol.';
} else {
    $stmt = $pdo->prepare("
        SELECT
            m.id_mahasiswa, m.nim, m.nama_mahasiswa,
            k.id_kriteria, k.kode_kriteria, k.nama_kriteria,
            k.bobot, k.atribut,
            s.id_subkriteria, s.nama_subkriteria, s.nilai
        FROM alternatif a
        JOIN mahasiswa m ON m.id_mahasiswa = a.id_mahasiswa
        JOIN kriteria k ON k.id_kriteria = a.id_kriteria
        JOIN subkriteria s
            ON s.id_subkriteria = a.id_subkriteria
            AND s.id_kriteria = a.id_kriteria
        WHERE a.id_periode = :periode
        ORDER BY m.nama_mahasiswa, k.id_kriteria
    ");
    $stmt->execute(['periode' => $periodId]);

    foreach ($stmt->fetchAll() as $row) {
        $id = (int) $row['id_mahasiswa'];

        if (!isset($alternatif[$id])) {
            $alternatif[$id] = [
                'id_mahasiswa' => $id,
                'nim' => $row['nim'],
                'nama_mahasiswa' => $row['nama_mahasiswa'],
                'nilai' => []
            ];
        }

        $alternatif[$id]['nilai'][(int) $row['id_kriteria']] = [
            'nilai' => (float) $row['nilai'],
            'subkriteria' => $row['nama_subkriteria']
        ];
    }

    if (!$alternatif) {
        $pesanError = 'Belum ada data alternatif pada periode aktif.';
    }

    foreach ($alternatif as $item) {
        if (count($item['nilai']) !== count($kriteria)) {
            $pesanError = 'Data kriteria belum lengkap untuk seluruh mahasiswa.';
            break;
        }

        foreach ($kriteria as $k) {
            $idKriteria = (int) $k['id_kriteria'];

            if (!isset($item['nilai'][$idKriteria])) {
                $pesanError = 'Terdapat kriteria yang belum diisi.';
                break 2;
            }

            $nilai = $item['nilai'][$idKriteria]['nilai'];

            if (!is_finite($nilai) || $nilai < 0) {
                $pesanError = 'Nilai alternatif harus berupa angka valid dan tidak negatif.';
                break 2;
            }

            if ($k['atribut'] === 'cost' && $nilai <= 0) {
                $pesanError = 'Nilai kriteria cost harus lebih besar dari nol.';
                break 2;
            }
        }
    }
}

/* Hitung SAW */
if ($pesanError === '' && $alternatif) {
    $maks = [];
    $min = [];

    foreach ($kriteria as $k) {
        $id = (int) $k['id_kriteria'];
        $values = [];

        foreach ($alternatif as $item) {
            $values[] = $item['nilai'][$id]['nilai'];
        }

        $maks[$id] = max($values);
        $min[$id] = min($values);
    }

    foreach ($alternatif as $item) {
        $rincian = [];
        $nilaiAkhir = 0;

        foreach ($kriteria as $k) {
            $id = (int) $k['id_kriteria'];
            $nilaiAwal = $item['nilai'][$id]['nilai'];

            if ($k['atribut'] === 'benefit') {
                $normalisasi = $maks[$id] > 0
                    ? $nilaiAwal / $maks[$id]
                    : 0;
            } else {
                $normalisasi = $min[$id] / $nilaiAwal;
            }

            $bobotNormal = (float) $k['bobot'] / $totalBobot;
            $terbobot = $normalisasi * $bobotNormal;
            $nilaiAkhir += $terbobot;

            $rincian[$id] = [
                'nilai_awal' => $nilaiAwal,
                'subkriteria' => $item['nilai'][$id]['subkriteria'],
                'normalisasi' => $normalisasi,
                'terbobot' => $terbobot
            ];
        }

        $hasilPerhitungan[] = [
            'id_mahasiswa' => $item['id_mahasiswa'],
            'nim' => $item['nim'],
            'nama_mahasiswa' => $item['nama_mahasiswa'],
            'rincian' => $rincian,
            'nilai_akhir' => $nilaiAkhir
        ];
    }

    usort($hasilPerhitungan, fn($a, $b) =>
        $b['nilai_akhir'] <=> $a['nilai_akhir']
    );

    foreach ($hasilPerhitungan as $i => &$hasil) {
        $hasil['ranking'] = $i + 1;
    }
    unset($hasil);
}

/* Simpan hasil SAW */
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['aksi'] ?? '') === 'hitung_saw') {

    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $pesanError = 'Token keamanan tidak valid. Muat ulang halaman.';
    } elseif ($pesanError !== '' || !$hasilPerhitungan) {
        if ($pesanError === '') {
            $pesanError = 'Tidak ada data yang dapat dihitung.';
        }
    } else {
        try {
            $pdo->beginTransaction();

            $upsert = $pdo->prepare("
                INSERT INTO hasil_seleksi
                    (id_periode, id_mahasiswa, metode, nilai_akhir, ranking, status)
                VALUES
                    (:periode, :mahasiswa, 'SAW', :nilai, :ranking, 'belum_ditentukan')
                ON CONFLICT(id_periode, id_mahasiswa, metode)
                DO UPDATE SET
                    nilai_akhir = excluded.nilai_akhir,
                    ranking = excluded.ranking,
                    status = 'belum_ditentukan',
                    tanggal_perhitungan = CURRENT_TIMESTAMP
            ");

            $getId = $pdo->prepare("
                SELECT id_hasil FROM hasil_seleksi
                WHERE id_periode = :periode
                  AND id_mahasiswa = :mahasiswa
                  AND metode = 'SAW'
            ");

            $deleteDetail = $pdo->prepare("
                DELETE FROM detail_hasil WHERE id_hasil = :hasil
            ");

            $insertDetail = $pdo->prepare("
                INSERT INTO detail_hasil
                    (id_hasil, id_kriteria, nilai_awal,
                     nilai_normalisasi, nilai_terbobot, keterangan)
                VALUES
                    (:hasil, :kriteria, :awal, :normalisasi, :terbobot, :keterangan)
            ");

            foreach ($hasilPerhitungan as $hasil) {
                $upsert->execute([
                    'periode' => $periodId,
                    'mahasiswa' => $hasil['id_mahasiswa'],
                    'nilai' => $hasil['nilai_akhir'],
                    'ranking' => $hasil['ranking']
                ]);

                $getId->execute([
                    'periode' => $periodId,
                    'mahasiswa' => $hasil['id_mahasiswa']
                ]);

                $idHasil = $getId->fetchColumn();
                $deleteDetail->execute(['hasil' => $idHasil]);

                foreach ($hasil['rincian'] as $idKriteria => $r) {
                    $insertDetail->execute([
                        'hasil' => $idHasil,
                        'kriteria' => $idKriteria,
                        'awal' => $r['nilai_awal'],
                        'normalisasi' => $r['normalisasi'],
                        'terbobot' => $r['terbobot'],
                        'keterangan' => $r['subkriteria']
                    ]);
                }
            }

            $pdo->commit();
            $pesanSukses = 'Perhitungan SAW berhasil disimpan ke database.';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $pesanError = 'Gagal menyimpan hasil SAW: ' . $e->getMessage();
        }
    }
}

/* Ambil hasil yang tersimpan */
$hasilTersimpan = [];

if ($activePeriod) {
    $stmt = $pdo->prepare("
        SELECT hs.nilai_akhir, hs.ranking, hs.status,
               hs.tanggal_perhitungan, m.nim, m.nama_mahasiswa
        FROM hasil_seleksi hs
        JOIN mahasiswa m ON m.id_mahasiswa = hs.id_mahasiswa
        WHERE hs.id_periode = :periode AND hs.metode = 'SAW'
        ORDER BY hs.ranking, hs.nilai_akhir DESC
    ");
    $stmt->execute(['periode' => $periodId]);
    $hasilTersimpan = $stmt->fetchAll();
}
?>

<style>
.saw-table {
    width: 100%;
    min-width: 1050px;
    table-layout: auto !important;
    border-collapse: collapse;
}
.saw-table th,
.saw-table td {
    padding: 10px 12px !important;
    text-align: left;
    vertical-align: middle;
    font-size: 13px;
    white-space: normal;
    overflow-wrap: break-word;
}
.saw-table th:nth-child(1),
.saw-table td:nth-child(1) {
    min-width: 110px;
    white-space: nowrap;
}
.saw-table th:nth-child(2),
.saw-table td:nth-child(2) {
    min-width: 160px;
}
.saw-table th:nth-child(n+3),
.saw-table td:nth-child(n+3) {
    text-align: center;
}
.saw-formula {
    padding: 16px;
    line-height: 1.8;
    background: var(--surface-secondary, #f5f5f5);
    border-radius: 8px;
}
.saw-note {
    font-size: 13px;
    color: var(--text-secondary, #666);
}
</style>

<?php if ($pesanError): ?>
    <div class="alert alert-danger"><?= e($pesanError) ?></div>
<?php endif; ?>

<?php if ($pesanSukses): ?>
    <div class="alert alert-success"><?= e($pesanSukses) ?></div>
<?php endif; ?>

<section class="content-card">
    <div class="card-header">
        <div>
            <h3>Rumus Metode SAW</h3>
            <p>Tahapan perhitungan yang digunakan pada sistem.</p>
        </div>
    </div>
    <div class="topsis-formula">
        <p><strong>1. Normalisasi bobot kriteria</strong></p>
        <p>Wj = wj / Σwj</p>

        <p><strong>2. Normalisasi matriks keputusan</strong></p>
        <p>Benefit: Rij = Xij / Max(Xj)</p>
        <p>Cost: Rij = Min(Xj) / Xij</p>

        <p><strong>3. Perhitungan matriks normalisasi terbobot</strong></p>
        <p>Vij = Wj × Rij</p>

        <p><strong>4. Perhitungan nilai preferensi</strong></p>
        <p>Vi = Σ(Wj × Rij)</p>

        <small>
            X merupakan nilai awal alternatif, R merupakan nilai normalisasi,
            W merupakan bobot kriteria yang telah dinormalisasi, dan V merupakan
            nilai preferensi akhir. Alternatif dengan nilai terbesar memperoleh
            ranking tertinggi. Hasil perhitungan tidak otomatis menentukan
            status penerimaan.
        </small>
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
        <table class="saw-table">
            <thead>
                <tr>
                    <th>Kode</th><th>Nama Kriteria</th><th>Atribut</th>
                    <th>Bobot</th><th>Bobot Normalisasi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($kriteria as $k): ?>
                    <tr>
                        <td><?= e(kode_kriteria_tampilan($k['kode_kriteria'])) ?></td>
                        <td><?= e($k['nama_kriteria']) ?></td>
                        <td><?= e(ucfirst($k['atribut'])) ?></td>
                        <td><?= number_format((float)$k['bobot'], 0, '.', '') ?></td>
                        <td><?= number_format((float)$k['bobot'] / $totalBobot, 4) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <th>Total</th>
                    <th></th>
                    <th></th>
                    <th><?= number_format($totalBobot, 0, '.', '') ?></th>
                    <th>1.0000</th>
                </tr>
            </tfoot>
        </table>
    </div>
</section>

<section class="content-card">
    <div class="card-header">
        <div>
            <h3>Matriks Keputusan Alternatif (X)</h3>
            <p>Nilai awal berdasarkan subkriteria yang dipilih.</p>
        </div>
    </div>
    <div class="table-responsive">
        <table class="saw-table">
            <thead>
                <tr>
                    <th>NIM</th><th>Nama Mahasiswa</th>
                    <?php foreach ($kriteria as $k): ?>
                        <th><?= e(kode_kriteria_tampilan($k['kode_kriteria'])) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($alternatif as $item): ?>
                    <tr>
                        <td><?= e($item['nim']) ?></td>
                        <td><?= e($item['nama_mahasiswa']) ?></td>
                        <?php foreach ($kriteria as $k): $id=(int)$k['id_kriteria']; ?>
                            <td>
                                <?= number_format((float) $item['nilai'][$id]['nilai'], 4, '.', '') ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$alternatif): ?>
                    <tr><td colspan="<?= count($kriteria)+2 ?>">Belum ada data alternatif.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php if ($hasilPerhitungan): ?>
<section class="content-card">
    <div class="card-header">
        <div>
            <h3>Matriks Normalisasi (R)</h3>
            <p>Hasil normalisasi setiap alternatif.</p>
        </div>
    </div>
    <div class="table-responsive">
        <table class="saw-table">
            <thead>
                <tr>
                    <th>NIM</th><th>Nama Mahasiswa</th>
                    <?php foreach ($kriteria as $k): ?>
                        <th><?= e(kode_kriteria_tampilan($k['kode_kriteria'])) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($hasilPerhitungan as $h): ?>
                    <tr>
                        <td><?= e($h['nim']) ?></td>
                        <td><?= e($h['nama_mahasiswa']) ?></td>
                        <?php foreach ($kriteria as $k): $id=(int)$k['id_kriteria']; ?>
                            <td><?= number_format($h['rincian'][$id]['normalisasi'], 4) ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="content-card">
    <div class="card-header saw-weighted-header">
        <div>
            <h3>Matriks Normalisasi Terbobot</h3>
            <p>Hasil perkalian normalisasi dengan bobot kriteria.</p>
        </div>
        <?php if ($isAdmin): ?>
            <button
                type="submit"
                form="saw-calculation-form"
                class="btn-primary saw-calculation-button"
                onclick="return confirm('Simpan hasil perhitungan SAW ke database?')"
            >
                Hitung SAW
            </button>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="saw-table">
            <thead>
                <tr>
                    <th>NIM</th><th>Nama Mahasiswa</th>
                    <?php foreach ($kriteria as $k): ?>
                        <th><?= e(kode_kriteria_tampilan($k['kode_kriteria'])) ?></th>
                    <?php endforeach; ?>
                    <th>Nilai Akhir</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($hasilPerhitungan as $h): ?>
                    <tr>
                        <td><?= e($h['nim']) ?></td>
                        <td><?= e($h['nama_mahasiswa']) ?></td>
                        <?php foreach ($kriteria as $k): $id=(int)$k['id_kriteria']; ?>
                            <td><?= number_format($h['rincian'][$id]['terbobot'], 4) ?></td>
                        <?php endforeach; ?>
                        <td><strong><?= number_format($h['nilai_akhir'], 6) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="content-card">
    <div class="card-header">
        <div>
            <h3>Hasil Perankingan SAW</h3>
            <p>Urutan mahasiswa berdasarkan nilai akhir tertinggi.</p>
        </div>
    </div>
    <div class="table-responsive">
        <table class="saw-table">
            <thead>
                <tr>
                    <th>NIM</th>
                    <th>Nama Mahasiswa</th>
                    <th>Nilai SW</th>
                    <th>Ranking</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($hasilPerhitungan as $h): ?>
                    <tr>
                        <td><?= e($h['nim']) ?></td>
                        <td><?= e($h['nama_mahasiswa']) ?></td>
                        <td><strong><?= number_format($h['nilai_akhir'], 6) ?></strong></td>
                        <td><?= (int)$h['ranking'] ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <form method="POST" id="saw-calculation-form">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="aksi" value="hitung_saw">
    </form>
</section>
<?php endif; ?>


