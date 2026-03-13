<?php
require_once 'config/database.php';

// Fungsi Login
function login($username, $password) {
    global $conn;
    
    $stmt = $conn->prepare("SELECT * FROM users WHERE username = ? AND status = 'active'");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows == 1) {
        $user = $result->fetch_assoc();
        if (password_verify($password, $user['password'])) {
            return $user;
        }
    }
    
    return false;
}

// Fungsi cek session
function check_session() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: ../index.php');
        exit();
    }
}

// Fungsi generate QR Code
function generate_qrcode($data) {
    include_once 'assets/phpqrcode/qrlib.php';
    
    $temp_dir = 'assets/qrcodes/';
    if (!file_exists($temp_dir)) {
        mkdir($temp_dir, 0777, true);
    }
    
    $filename = $temp_dir . uniqid() . '.png';
    QRcode::png($data, $filename, QR_ECLEVEL_M, 4);
    
    return $filename;
}

// Fungsi format tanggal
function format_tanggal($tanggal) {
    return date('d-m-Y', strtotime($tanggal));
}

// Fungsi format waktu
function format_waktu($waktu) {
    return date('H:i', strtotime($waktu));
}

// Fungsi escape string
function escape_string($string) {
    global $conn;
    return $conn->real_escape_string($string);
}

// Fungsi get user data
function get_user_data($user_id) {
    global $conn;
    
    $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    return $result->fetch_assoc();
}

// Fungsi get all tahanan
function get_all_tahanan() {
    global $conn;
    
    $query = "SELECT t.*, s.nama_sel, s.kapasitas 
              FROM tahanan t 
              LEFT JOIN sel s ON t.sel_id = s.id 
              ORDER BY t.tanggal_masuk DESC";
    
    $result = $conn->query($query);
    $tahanan = [];
    
    while ($row = $result->fetch_assoc()) {
        $tahanan[] = $row;
    }
    
    return $tahanan;
}

// Fungsi get tahanan by id
function get_tahanan_by_id($id) {
    global $conn;
    
    $stmt = $conn->prepare("SELECT t.*, s.nama_sel, s.kapasitas 
                           FROM tahanan t 
                           LEFT JOIN sel s ON t.sel_id = s.id 
                           WHERE t.id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    return $result->fetch_assoc();
}

// Fungsi get all sel
function get_all_sel() {
    global $conn;
    
    $query = "SELECT s.*, COUNT(t.id) as jumlah_tahanan 
              FROM sel s 
              LEFT JOIN tahanan t ON s.id = t.sel_id AND t.status = 'ditahan'
              GROUP BY s.id 
              ORDER BY s.nama_sel";
    
    $result = $conn->query($query);
    $sel = [];
    
    while ($row = $result->fetch_assoc()) {
        $sel[] = $row;
    }
    
    return $sel;
}

// Fungsi cek kapasitas sel
function cek_kapasitas_sel($sel_id) {
    global $conn;
    
    $stmt = $conn->prepare("SELECT s.kapasitas, COUNT(t.id) as jumlah_tahanan 
                           FROM sel s 
                           LEFT JOIN tahanan t ON s.id = t.sel_id AND t.status = 'ditahan'
                           WHERE s.id = ? 
                           GROUP BY s.id, s.kapasitas");
    $stmt->bind_param("i", $sel_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows == 1) {
        $data = $result->fetch_assoc();
        return $data['jumlah_tahanan'] < $data['kapasitas'];
    }
    
    return false;
}

// Fungsi log activity
function log_activity($user_id, $activity, $description = '') {
    global $conn;
    
    $stmt = $conn->prepare("INSERT INTO activity_log (user_id, activity, description, created_at) 
                           VALUES (?, ?, ?, NOW())");
    $stmt->bind_param("iss", $user_id, $activity, $description);
    $stmt->execute();
}
?>
