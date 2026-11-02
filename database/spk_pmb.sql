
PRAGMA foreign_keys = ON;

-- =====================================================
-- 1. TABEL USERS
-- =====================================================

CREATE TABLE IF NOT EXISTS users (
    id_user INTEGER PRIMARY KEY AUTOINCREMENT,
    nama_lengkap TEXT NOT NULL,
    username TEXT NOT NULL UNIQUE,
    password TEXT NOT NULL,
    role TEXT NOT NULL DEFAULT 'admin'
        CHECK (role IN ('admin', 'operator')),
    remember_token TEXT,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

-- =====================================================
-- 2. TABEL PERIODE SELEKSI
-- =====================================================

CREATE TABLE IF NOT EXISTS periode_seleksi (
    id_periode INTEGER PRIMARY KEY AUTOINCREMENT,
    nama_periode TEXT NOT NULL UNIQUE,
    tahun INTEGER NOT NULL,
    kuota INTEGER DEFAULT 0,
    tanggal_mulai TEXT,
    tanggal_selesai TEXT,
    status TEXT NOT NULL DEFAULT 'aktif'
        CHECK (status IN ('aktif', 'selesai', 'nonaktif')),
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
);

-- =====================================================
-- 3. TABEL KRITERIA
-- =====================================================

CREATE TABLE IF NOT EXISTS kriteria (
    id_kriteria INTEGER PRIMARY KEY AUTOINCREMENT,
    kode_kriteria TEXT NOT NULL UNIQUE,
    nama_kriteria TEXT NOT NULL,
    bobot REAL NOT NULL DEFAULT 0,
    atribut TEXT NOT NULL
        CHECK (atribut IN ('benefit', 'cost')),
    deskripsi TEXT,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

-- =====================================================
-- 4. TABEL SUBKRITERIA
-- =====================================================

CREATE TABLE IF NOT EXISTS subkriteria (
    id_subkriteria INTEGER PRIMARY KEY AUTOINCREMENT,
    kode_subkriteria TEXT NOT NULL UNIQUE,
    id_kriteria INTEGER NOT NULL,
    nama_subkriteria TEXT NOT NULL,
    nilai REAL NOT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (id_kriteria)
        REFERENCES kriteria(id_kriteria)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    UNIQUE (id_kriteria, nama_subkriteria),
    UNIQUE (id_subkriteria, id_kriteria)
);

-- =====================================================
-- 5. TABEL MAHASISWA
-- =====================================================

CREATE TABLE IF NOT EXISTS mahasiswa (
    id_mahasiswa INTEGER PRIMARY KEY AUTOINCREMENT,
    nim TEXT NOT NULL UNIQUE,
    nama_mahasiswa TEXT NOT NULL,
    program_studi TEXT NOT NULL,
    jenis_kelamin TEXT NOT NULL
        CHECK (jenis_kelamin IN ('Laki-laki', 'Perempuan')),
    tempat_lahir TEXT,
    tanggal_lahir TEXT,
    alamat TEXT,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

-- =====================================================
-- 6. TABEL ALTERNATIF
-- =====================================================

CREATE TABLE IF NOT EXISTS alternatif (
    id_alternatif INTEGER PRIMARY KEY AUTOINCREMENT,
    id_periode INTEGER NOT NULL,
    id_mahasiswa INTEGER NOT NULL,
    id_kriteria INTEGER NOT NULL,
    id_subkriteria INTEGER NOT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (id_periode)
        REFERENCES periode_seleksi(id_periode)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    FOREIGN KEY (id_mahasiswa)
        REFERENCES mahasiswa(id_mahasiswa)
        ON UPDATE CASCADE
        ON DELETE CASCADE,

    FOREIGN KEY (id_kriteria)
        REFERENCES kriteria(id_kriteria)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    FOREIGN KEY (id_subkriteria, id_kriteria)
        REFERENCES subkriteria(id_subkriteria, id_kriteria)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    UNIQUE (id_periode, id_mahasiswa, id_kriteria)
);

-- =====================================================
-- 7. TABEL DATA TRAINING NAIVE BAYES
-- =====================================================

CREATE TABLE IF NOT EXISTS data_training (
    id_training INTEGER PRIMARY KEY AUTOINCREMENT,
    id_periode INTEGER NOT NULL,
    id_mahasiswa INTEGER NOT NULL,
    status_seleksi TEXT NOT NULL
        CHECK (status_seleksi IN ('diterima', 'tidak_diterima')),
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (id_periode)
        REFERENCES periode_seleksi(id_periode)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    FOREIGN KEY (id_mahasiswa)
        REFERENCES mahasiswa(id_mahasiswa)
        ON UPDATE CASCADE
        ON DELETE CASCADE,

    UNIQUE (id_periode, id_mahasiswa)
);

-- =====================================================
-- 8. TABEL HASIL SELEKSI
-- =====================================================

CREATE TABLE IF NOT EXISTS hasil_seleksi (
    id_hasil INTEGER PRIMARY KEY AUTOINCREMENT,
    id_periode INTEGER NOT NULL,
    id_mahasiswa INTEGER NOT NULL,

    metode TEXT NOT NULL
        CHECK (metode IN ('NB', 'SMART', 'SAW', 'TOPSIS', 'WP')),

    nilai_akhir REAL NOT NULL DEFAULT 0,
    ranking INTEGER,

    status TEXT NOT NULL DEFAULT 'belum_ditentukan'
        CHECK (status IN (
            'diterima',
            'tidak_diterima',
            'belum_ditentukan'
        )),

    tanggal_perhitungan TEXT DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (id_periode)
        REFERENCES periode_seleksi(id_periode)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    FOREIGN KEY (id_mahasiswa)
        REFERENCES mahasiswa(id_mahasiswa)
        ON UPDATE CASCADE
        ON DELETE CASCADE,

    UNIQUE (id_periode, id_mahasiswa, metode)
);

-- =====================================================
-- 9. TABEL DETAIL HASIL
-- =====================================================

CREATE TABLE IF NOT EXISTS detail_hasil (
    id_detail INTEGER PRIMARY KEY AUTOINCREMENT,
    id_hasil INTEGER NOT NULL,
    id_kriteria INTEGER NOT NULL,
    nilai_awal REAL,
    nilai_normalisasi REAL,
    nilai_terbobot REAL,
    keterangan TEXT,

    FOREIGN KEY (id_hasil)
        REFERENCES hasil_seleksi(id_hasil)
        ON UPDATE CASCADE
        ON DELETE CASCADE,

    FOREIGN KEY (id_kriteria)
        REFERENCES kriteria(id_kriteria)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    UNIQUE (id_hasil, id_kriteria)
);

-- =====================================================
-- 10. INDEX DATABASE
-- =====================================================

CREATE INDEX IF NOT EXISTS idx_subkriteria_kriteria
ON subkriteria(id_kriteria);

CREATE INDEX IF NOT EXISTS idx_alternatif_mahasiswa
ON alternatif(id_mahasiswa);

CREATE INDEX IF NOT EXISTS idx_alternatif_periode
ON alternatif(id_periode);

CREATE INDEX IF NOT EXISTS idx_training_status
ON data_training(status_seleksi);

CREATE INDEX IF NOT EXISTS idx_hasil_metode_ranking
ON hasil_seleksi(id_periode, metode, ranking);

-- =====================================================
-- 11. DATA AWAL PERIODE
-- =====================================================

INSERT OR IGNORE INTO periode_seleksi
(nama_periode, tahun, kuota, tanggal_mulai, tanggal_selesai, status)
VALUES
('Penerimaan Mahasiswa Baru 2026', 2026, 100,
 '2026-01-01', '2026-12-31', 'aktif');

-- =====================================================
-- 12. DATA AWAL KRITERIA
-- =====================================================

INSERT OR IGNORE INTO kriteria
(kode_kriteria, nama_kriteria, bobot, atribut)
VALUES
('KRI001', 'Nilai Rapor', 0.25, 'benefit'),
('KRI002', 'Prestasi Akademik', 0.20, 'benefit'),
('KRI003', 'Prestasi Non Akademik', 0.15, 'benefit'),
('KRI004', 'Nilai TKA', 0.25, 'benefit'),
('KRI005', 'Skor Bahasa Inggris', 0.15, 'benefit');

-- =====================================================
-- 13. DATA AWAL SUBKRITERIA
-- Nilai sesuai tabel dosen
-- =====================================================

INSERT OR IGNORE INTO subkriteria
(kode_subkriteria, id_kriteria, nama_subkriteria, nilai)
VALUES
('SUB001', 1, '< 70', 0.25),
('SUB002', 1, '70 - < 80', 0.50),
('SUB003', 1, '>= 80', 0.75),

('SUB004', 2, 'Lokal', 0.20),
('SUB005', 2, 'Nasional', 0.40),
('SUB006', 2, 'Internasional', 0.80),

('SUB007', 3, 'Lokal', 0.20),
('SUB008', 3, 'Nasional', 0.40),
('SUB009', 3, 'Internasional', 0.80),

('SUB010', 4, '< 65', 0.30),
('SUB011', 4, '65 - < 75', 0.60),
('SUB012', 4, '>= 75', 0.90),

('SUB013', 5, '< 300', 0.25),
('SUB014', 5, '300 - < 350', 0.50),
('SUB015', 5, '>= 350', 0.75);
