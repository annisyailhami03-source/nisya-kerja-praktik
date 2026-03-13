-- Database: simontaq
CREATE DATABASE IF NOT EXISTS simontaq;
USE simontaq;

-- Tabel Users
CREATE TABLE users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    nama VARCHAR(100) NOT NULL,
    role ENUM('admin', 'petugas_jaga', 'administrasi', 'pimpinan') NOT NULL,
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Tabel Sel
CREATE TABLE sel (
    id INT PRIMARY KEY AUTO_INCREMENT,
    nama_sel VARCHAR(50) UNIQUE NOT NULL,
    kapasitas INT NOT NULL DEFAULT 1,
    lokasi VARCHAR(100),
    kondisi ENUM('baik', 'rusak_ringan', 'rusak_berat') DEFAULT 'baik',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Tabel Tahanan
CREATE TABLE tahanan (
    id INT PRIMARY KEY AUTO_INCREMENT,
    nama_tahanan VARCHAR(100) NOT NULL,
    no_identitas VARCHAR(50) UNIQUE NOT NULL,
    jenis_kelamin ENUM('L', 'P') NOT NULL,
    umur INT,
    alamat TEXT,
    kasus TEXT,
    tanggal_masuk DATE NOT NULL,
    tanggal_keluar DATE,
    sel_id INT,
    status ENUM('ditahan', 'dibebaskan', 'dipindahkan') DEFAULT 'ditahan',
    qrcode VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (sel_id) REFERENCES sel(id) ON DELETE SET NULL
);

-- Tabel Monitoring Sel
CREATE TABLE monitoring_sel (
    id INT PRIMARY KEY AUTO_INCREMENT,
    sel_id INT NOT NULL,
    user_id INT NOT NULL,
    kondisi_sel ENUM('baik', 'kotor', 'rusak', 'lainnya') NOT NULL,
    kebersihan ENUM('bersih', 'kurang_bersih', 'kotor') NOT NULL,
    keamanan ENUM('aman', 'kurang_aman', 'berbahaya') NOT NULL,
    catatan TEXT,
    foto VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (sel_id) REFERENCES sel(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Tabel Activity Log
CREATE TABLE activity_log (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    activity VARCHAR(100) NOT NULL,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Tabel Laporan
CREATE TABLE laporan (
    id INT PRIMARY KEY AUTO_INCREMENT,
    jenis_laporan ENUM('harian', 'mingguan', 'bulanan') NOT NULL,
    periode_mulai DATE NOT NULL,
    periode_selesai DATE NOT NULL,
    total_tahanan INT DEFAULT 0,
    total_sel INT DEFAULT 0,
    user_id INT NOT NULL,
    file_laporan VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Insert default data
-- Insert default admin user (password: admin123)
INSERT INTO users (username, password, nama, role) VALUES 
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Administrator', 'admin');

-- Insert sample sel data
INSERT INTO sel (nama_sel, kapasitas, lokasi) VALUES 
('Sel A1', 2, 'Lantai 1'),
('Sel A2', 2, 'Lantai 1'),
('Sel B1', 3, 'Lantai 2'),
('Sel B2', 3, 'Lantai 2'),
('Sel C1', 4, 'Lantai 3');

-- Insert sample tahanan data
INSERT INTO tahanan (nama_tahanan, no_identitas, jenis_kelamin, umur, alamat, kasus, tanggal_masuk, sel_id, qrcode) VALUES 
('Ahmad Fauzi', '3201011234567890', 'L', 28, 'Jl. Merdeka No. 123, Ibun', 'Pencurian', '2024-01-10', 1, 'THN001'),
('Siti Nurhaliza', '3201019876543210', 'P', 35, 'Jl. Sudirman No. 45, Ibun', 'Penggelapan', '2024-01-12', 2, 'THN002'),
('Budi Santoso', '3201015678901234', 'L', 42, 'Jl. Gatotkaca No. 67, Ibun', 'Penganiayaan', '2024-01-15', 3, 'THN003');
