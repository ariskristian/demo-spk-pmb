<?php
/**
 * Layanan perhitungan dan penyimpanan SMART, SAW, TOPSIS, dan WP.
 * Fungsi simpan tidak membuka/menutup transaksi; transaksi dikelola pemanggil.
 */

function ambil_data_perhitungan(PDO $pdo, int $periodId): array
{
    if ($periodId <= 0) {
        throw new RuntimeException('Periode seleksi tidak valid.');
    }

    $criteria = $pdo->query("SELECT id_kriteria, kode_kriteria, nama_kriteria, bobot, atribut FROM kriteria ORDER BY id_kriteria")->fetchAll();
    if (count($criteria) !== 5) {
        throw new RuntimeException('Jumlah kriteria harus tepat 5.');
    }

    $totalWeight = array_sum(array_map(static fn($k) => (float) $k['bobot'], $criteria));
    if (!is_finite($totalWeight) || $totalWeight <= 0) {
        throw new RuntimeException('Total bobot kriteria harus lebih besar dari nol.');
    }

    foreach ($criteria as $criterion) {
        if (!in_array($criterion['atribut'], ['benefit', 'cost'], true) || (float) $criterion['bobot'] < 0) {
            throw new RuntimeException('Atribut atau bobot kriteria tidak valid.');
        }
    }

    $stmt = $pdo->prepare("SELECT a.id_mahasiswa, m.nim, m.nama_mahasiswa,
            a.id_kriteria, k.bobot, k.atribut, s.id_subkriteria,
            s.nama_subkriteria, s.nilai
        FROM alternatif a
        JOIN mahasiswa m ON m.id_mahasiswa = a.id_mahasiswa
        JOIN kriteria k ON k.id_kriteria = a.id_kriteria
        JOIN subkriteria s ON s.id_subkriteria = a.id_subkriteria
            AND s.id_kriteria = a.id_kriteria
        WHERE a.id_periode = :periode
        ORDER BY m.nama_mahasiswa, k.id_kriteria");
    $stmt->execute(['periode' => $periodId]);

    $alternatives = [];
    foreach ($stmt->fetchAll() as $row) {
        $studentId = (int) $row['id_mahasiswa'];
        $criterionId = (int) $row['id_kriteria'];
        if (!isset($alternatives[$studentId])) {
            $alternatives[$studentId] = [
                'id_mahasiswa' => $studentId,
                'nim' => $row['nim'],
                'nama_mahasiswa' => $row['nama_mahasiswa'],
                'nilai' => []
            ];
        }
        $alternatives[$studentId]['nilai'][$criterionId] = [
            'nilai' => (float) $row['nilai'],
            'subkriteria' => $row['nama_subkriteria']
        ];
    }

    if (!$alternatives) {
        throw new RuntimeException('Belum ada data alternatif pada periode aktif.');
    }

    foreach ($alternatives as $alternative) {
        if (count($alternative['nilai']) !== count($criteria)) {
            throw new RuntimeException('Data kriteria belum lengkap untuk seluruh mahasiswa.');
        }
        foreach ($criteria as $criterion) {
            $id = (int) $criterion['id_kriteria'];
            if (!isset($alternative['nilai'][$id])) {
                throw new RuntimeException('Matriks keputusan belum lengkap.');
            }
            $value = $alternative['nilai'][$id]['nilai'];
            if (!is_finite($value) || $value < 0) {
                throw new RuntimeException('Nilai alternatif harus valid dan tidak negatif.');
            }
            if ($criterion['atribut'] === 'cost' && $value <= 0) {
                throw new RuntimeException('Nilai kriteria cost harus lebih besar dari nol.');
            }
        }
    }

    return ['kriteria' => $criteria, 'alternatif' => array_values($alternatives), 'total_bobot' => $totalWeight];
}

function hitung_semua_metode(array $data): array
{
    $criteria = $data['kriteria'];
    $alternatives = $data['alternatif'];
    $totalWeight = (float) $data['total_bobot'];
    $weights = [];
    foreach ($criteria as $k) {
        $weights[(int) $k['id_kriteria']] = (float) $k['bobot'] / $totalWeight;
    }

    // SMART
    $smart = [];
    foreach ($alternatives as $alt) {
        $score = 0.0;
        $details = [];
        foreach ($criteria as $k) {
            $id = (int) $k['id_kriteria'];
            $utility = (float) $alt['nilai'][$id]['nilai'];
            if ($utility < 0 || $utility > 1) {
                throw new RuntimeException('SMART membutuhkan nilai utility dalam rentang 0 sampai 1.');
            }
            $weighted = $weights[$id] * $utility;
            $score += $weighted;
            $details[$id] = [
                'nilai_awal' => $utility,
                'nilai_normalisasi' => $utility,
                'nilai_terbobot' => $weighted,
                'keterangan' => $alt['nilai'][$id]['subkriteria']
            ];
        }
        $smart[] = ['id_mahasiswa' => $alt['id_mahasiswa'], 'nilai_akhir' => $score, 'rincian' => $details];
    }
    usort($smart, static fn($a, $b) => $b['nilai_akhir'] <=> $a['nilai_akhir']);

    // SAW
    $max = $min = [];
    foreach ($criteria as $k) {
        $id = (int) $k['id_kriteria'];
        $values = array_map(static fn($a) => (float) $a['nilai'][$id]['nilai'], $alternatives);
        $max[$id] = max($values);
        $min[$id] = min($values);
    }
    $saw = [];
    foreach ($alternatives as $alt) {
        $score = 0.0;
        $details = [];
        foreach ($criteria as $k) {
            $id = (int) $k['id_kriteria'];
            $raw = (float) $alt['nilai'][$id]['nilai'];
            $normalized = $k['atribut'] === 'benefit' ? ($max[$id] > 0 ? $raw / $max[$id] : 0) : $min[$id] / $raw;
            $weighted = $normalized * $weights[$id];
            $score += $weighted;
            $details[$id] = ['nilai_awal' => $raw, 'nilai_normalisasi' => $normalized, 'nilai_terbobot' => $weighted, 'keterangan' => $alt['nilai'][$id]['subkriteria']];
        }
        $saw[] = ['id_mahasiswa' => $alt['id_mahasiswa'], 'nilai_akhir' => $score, 'rincian' => $details];
    }
    usort($saw, static fn($a, $b) => $b['nilai_akhir'] <=> $a['nilai_akhir']);

    // TOPSIS
    $denominators = [];
    foreach ($criteria as $k) {
        $id = (int) $k['id_kriteria'];
        $sumSquares = 0.0;
        foreach ($alternatives as $alt) $sumSquares += ((float) $alt['nilai'][$id]['nilai']) ** 2;
        $denominators[$id] = sqrt($sumSquares);
        if ($denominators[$id] <= 0 || !is_finite($denominators[$id])) {
            throw new RuntimeException('Pembagi normalisasi TOPSIS tidak valid pada kriteria ' . $k['nama_kriteria'] . '.');
        }
    }
    $weightedMatrix = [];
    foreach ($alternatives as $alt) {
        $idStudent = (int) $alt['id_mahasiswa'];
        foreach ($criteria as $k) {
            $id = (int) $k['id_kriteria'];
            $normalized = (float) $alt['nilai'][$id]['nilai'] / $denominators[$id];
            $weightedMatrix[$idStudent][$id] = $normalized * $weights[$id];
        }
    }
    $idealPositive = $idealNegative = [];
    foreach ($criteria as $k) {
        $id = (int) $k['id_kriteria'];
        $column = array_map(static fn($row) => $row[$id], $weightedMatrix);
        $idealPositive[$id] = $k['atribut'] === 'benefit' ? max($column) : min($column);
        $idealNegative[$id] = $k['atribut'] === 'benefit' ? min($column) : max($column);
    }
    $topsis = [];
    foreach ($alternatives as $alt) {
        $positive = $negative = 0.0;
        $details = [];
        $idStudent = (int) $alt['id_mahasiswa'];
        foreach ($criteria as $k) {
            $id = (int) $k['id_kriteria'];
            $raw = (float) $alt['nilai'][$id]['nilai'];
            $normal = $raw / $denominators[$id];
            $weighted = $weightedMatrix[$idStudent][$id];
            $positive += ($weighted - $idealPositive[$id]) ** 2;
            $negative += ($weighted - $idealNegative[$id]) ** 2;
            $details[$id] = ['nilai_awal' => $raw, 'nilai_normalisasi' => $normal, 'nilai_terbobot' => $weighted, 'keterangan' => $alt['nilai'][$id]['subkriteria']];
        }
        $dPositive = sqrt($positive);
        $dNegative = sqrt($negative);
        $distanceTotal = $dPositive + $dNegative;
        $topsis[] = ['id_mahasiswa' => $idStudent, 'nilai_akhir' => $distanceTotal > 0 ? $dNegative / $distanceTotal : 0, 'rincian' => $details];
    }
    usort($topsis, static fn($a, $b) => $b['nilai_akhir'] <=> $a['nilai_akhir']);

    // WP
    $wp = [];
    foreach ($alternatives as $alt) {
        $s = 1.0;
        $factors = [];
        $details = [];
        foreach ($criteria as $k) {
            $id = (int) $k['id_kriteria'];
            $raw = (float) $alt['nilai'][$id]['nilai'];
            if ($raw <= 0) throw new RuntimeException('WP membutuhkan nilai subkriteria lebih besar dari nol. Periksa ' . $k['nama_kriteria'] . '.');
            $exponent = $k['atribut'] === 'cost' ? -$weights[$id] : $weights[$id];
            $factor = $raw ** $exponent;
            $factors[$id] = $factor;
            $s *= $factor;
            $details[$id] = ['nilai_awal' => $raw, 'nilai_normalisasi' => $weights[$id], 'nilai_terbobot' => $factor, 'keterangan' => $alt['nilai'][$id]['subkriteria']];
        }
        $wp[] = ['id_mahasiswa' => $alt['id_mahasiswa'], 'nilai_s' => $s, 'rincian' => $details];
    }
    $totalS = array_sum(array_column($wp, 'nilai_s'));
    if ($totalS <= 0 || !is_finite($totalS)) throw new RuntimeException('Total nilai vektor S WP tidak valid.');
    foreach ($wp as &$result) $result['nilai_akhir'] = $result['nilai_s'] / $totalS;
    unset($result);
    usort($wp, static fn($a, $b) => $b['nilai_akhir'] <=> $a['nilai_akhir']);

    $all = ['SMART' => $smart, 'SAW' => $saw, 'TOPSIS' => $topsis, 'WP' => $wp];
    foreach ($all as &$rows) {
        foreach ($rows as $index => &$row) $row['ranking'] = $index + 1;
        unset($row);
    }
    unset($rows);
    return $all;
}

/** Simpan hasil satu metode tanpa mengelola transaksi. */
function simpan_hasil_metode(PDO $pdo, int $periodId, string $method, array $results): void
{
    if (!in_array($method, ['SMART', 'SAW', 'TOPSIS', 'WP'], true)) {
        throw new InvalidArgumentException('Metode perhitungan tidak dikenal.');
    }

    $upsert = $pdo->prepare("INSERT INTO hasil_seleksi
        (id_periode, id_mahasiswa, metode, nilai_akhir, ranking, status, tanggal_perhitungan)
        VALUES (:periode, :mahasiswa, :metode, :nilai, :ranking, 'belum_ditentukan', CURRENT_TIMESTAMP)
        ON CONFLICT(id_periode, id_mahasiswa, metode) DO UPDATE SET
            nilai_akhir = excluded.nilai_akhir,
            ranking = excluded.ranking,
            status = 'belum_ditentukan',
            tanggal_perhitungan = CURRENT_TIMESTAMP");
    $findId = $pdo->prepare("SELECT id_hasil FROM hasil_seleksi WHERE id_periode = :periode AND id_mahasiswa = :mahasiswa AND metode = :metode");
    $deleteDetails = $pdo->prepare('DELETE FROM detail_hasil WHERE id_hasil = :hasil');
    $insertDetail = $pdo->prepare("INSERT INTO detail_hasil
        (id_hasil, id_kriteria, nilai_awal, nilai_normalisasi, nilai_terbobot, keterangan)
        VALUES (:hasil, :kriteria, :awal, :normalisasi, :terbobot, :keterangan)");

    foreach ($results as $result) {
        $upsert->execute(['periode' => $periodId, 'mahasiswa' => $result['id_mahasiswa'], 'metode' => $method, 'nilai' => $result['nilai_akhir'], 'ranking' => $result['ranking']]);
        $findId->execute(['periode' => $periodId, 'mahasiswa' => $result['id_mahasiswa'], 'metode' => $method]);
        $resultId = (int) $findId->fetchColumn();
        if ($resultId <= 0) throw new RuntimeException('ID hasil tidak ditemukan setelah penyimpanan ' . $method . '.');
        $deleteDetails->execute(['hasil' => $resultId]);
        foreach ($result['rincian'] as $criterionId => $detail) {
            $insertDetail->execute([
                'hasil' => $resultId,
                'kriteria' => $criterionId,
                'awal' => $detail['nilai_awal'],
                'normalisasi' => $detail['nilai_normalisasi'],
                'terbobot' => $detail['nilai_terbobot'],
                'keterangan' => $detail['keterangan']
            ]);
        }
    }
}

/** Simpan seluruh metode dalam transaksi yang sudah dibuka pemanggil. */
function hitung_dan_simpan_semua_metode(PDO $pdo, int $periodId): array
{
    $data = ambil_data_perhitungan($pdo, $periodId);
    $results = hitung_semua_metode($data);
    foreach (['SMART', 'SAW', 'TOPSIS', 'WP'] as $method) {
        simpan_hasil_metode($pdo, $periodId, $method, $results[$method]);
    }
    return $results;
}
