from pathlib import Path

def replace_once(file, old, new):
    p = Path(file)
    s = p.read_text()
    count = s.count(old)

    if count != 1:
        raise SystemExit(
            f"GAGAL: {file} - ditemukan {count} bagian, seharusnya 1."
        )

    p.write_text(s.replace(old, new, 1))
    print(f"OK: {file}")


# 1. Komponen header
Path("user/includes").mkdir(parents=True, exist_ok=True)

Path("user/includes/page_header.php").write_text(
    '<section class="content-card page-title-card">\n'
    '    <div class="card-header">\n'
    '        <div>\n'
    '            <h2><?= e($moduleTitle) ?></h2>\n'
    '            <p><?= e($moduleDescription) ?></p>\n'
    '        </div>\n'
    '        <span class="badge-role">\n'
    "            <?= $activePeriod\n"
    "                ? 'Periode ' . e($activePeriod['tahun'])\n"
    "                : 'Belum ada periode aktif' ?>\n"
    '        </span>\n'
    '    </div>\n'
    '</section>\n'
)
print("OK: komponen header")


# 3. Kriteria
replace_once(
    "user/pages/kriteria.php",
    """<section class="page-heading">
    <h2>Kriteria</h2>
</section>""",
    """<?php
$moduleTitle = 'Kriteria';
$moduleDescription = 'Kelola kriteria penilaian penerimaan mahasiswa baru.';
require __DIR__ . '/../includes/page_header.php';
?>"""
)


# 4. Subkriteria
replace_once(
    "user/pages/subkriteria.php",
    """<div class="page-heading">
    <h1>Sub Kriteria: <?= e($namaKriteria); ?></h1>
</div>""",
    """<?php
$moduleTitle = 'Sub Kriteria: ' . $namaKriteria;
$moduleDescription = 'Kelola subkriteria berdasarkan kriteria yang dipilih.';
require __DIR__ . '/../includes/page_header.php';
?>"""
)


# 5. Data Mahasiswa
replace_once(
    "user/pages/mahasiswa.php",
    """<section class="content-card">""",
    """<?php
$moduleTitle = 'Data Mahasiswa';
$moduleDescription = 'Daftar mahasiswa yang terdaftar dalam sistem.';
require __DIR__ . '/../includes/page_header.php';
?>

<section class="content-card">"""
)


# 6. Set Alternatif
replace_once(
    "user/pages/alternatif.php",
    """<div class="content-card">
    <div class="card-header">
        <div>
            <h3>Data Alternatif</h3>
            <p>
                Periode:
                <?= e($activePeriod['nama_periode'] ?? 'Tidak ada periode aktif') ?>
            </p>
        </div>
    </div>""",
    """<?php
$moduleTitle = 'Data Alternatif';
$moduleDescription = 'Pilih mahasiswa dan tentukan nilai untuk setiap kriteria.';
require __DIR__ . '/../includes/page_header.php';
?>

<div class="content-card">
    <div class="card-header">
        <div>
            <h2>Daftar Alternatif</h2>
            <p>Mahasiswa dan nilai subkriteria yang digunakan sebagai alternatif seleksi.</p>
        </div>
    </div>"""
)


# 7. CSS
css = Path("assets/css/dashboard.css")
styles = """

/* CONSISTENT PAGE HEADER */
.page-title-card {
    margin-bottom: 22px;
    padding: 0;
}

.page-title-card .card-header {
    margin: 0;
    padding: 20px 22px;
    border-bottom: none;
}

.page-title-card .card-header h2 {
    margin: 0;
    font-size: 16px;
    font-weight: 700;
}

.page-title-card .card-header p {
    margin-top: 5px;
    font-size: 12px;
    color: #91899a;
}

@media (max-width: 768px) {
    .page-title-card .card-header {
        flex-direction: row;
        align-items: center;
    }
}
"""

current_css = css.read_text()

if "/* CONSISTENT PAGE HEADER */" not in current_css:
    css.write_text(current_css + styles)
    print("OK: CSS ditambahkan")
else:
    print("SKIP: CSS sudah tersedia")

print("\nPembaruan selesai.")
