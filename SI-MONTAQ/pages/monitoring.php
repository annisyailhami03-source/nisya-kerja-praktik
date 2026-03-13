<?php
session_start();
require_once '../includes/functions.php';
check_session();

$sel_list = get_all_sel();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        if ($_POST['action'] == 'add_monitoring') {
            $sel_id = (int)$_POST['sel_id'];
            $kondisi_sel = $_POST['kondisi_sel'];
            $kebersihan = $_POST['kebersihan'];
            $keamanan = $_POST['keamanan'];
            $catatan = escape_string($_POST['catatan']);
            
            // Handle file upload
            $foto = '';
            if (isset($_FILES['foto']) && $_FILES['foto']['error'] == 0) {
                $upload_dir = '../assets/uploads/monitoring/';
                if (!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                $filename = uniqid() . '_' . $_FILES['foto']['name'];
                $filepath = $upload_dir . $filename;
                
                if (move_uploaded_file($_FILES['foto']['tmp_name'], $filepath)) {
                    $foto = 'assets/uploads/monitoring/' . $filename;
                }
            }
            
            // Insert monitoring data
            $stmt = $conn->prepare("INSERT INTO monitoring_sel (sel_id, user_id, kondisi_sel, kebersihan, keamanan, catatan, foto) 
                                   VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("iisssss", $sel_id, $_SESSION['user_id'], $kondisi_sel, $kebersihan, $keamanan, $catatan, $foto);
            
            if ($stmt->execute()) {
                log_activity($_SESSION['user_id'], 'Monitoring Sel', "Melakukan monitoring sel ID: $sel_id");
                $success = "Data monitoring berhasil disimpan!";
            } else {
                $error = "Gagal menyimpan data monitoring!";
            }
        }
    }
}

// Get recent monitoring data
global $conn;
$stmt = $conn->prepare("SELECT ms.*, s.nama_sel, u.nama as petugas 
                       FROM monitoring_sel ms 
                       JOIN sel s ON ms.sel_id = s.id 
                       JOIN users u ON ms.user_id = u.id 
                       ORDER BY ms.created_at DESC LIMIT 10");
$stmt->execute();
$recent_monitoring = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monitoring Sel - SI-MONTAQ</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php">
                <i class="bi bi-shield-lock"></i> SI-MONTAQ
            </a>
            <div class="navbar-nav ms-auto">
                <div class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                        <i class="bi bi-person-circle"></i> <?php echo $_SESSION['nama']; ?>
                    </a>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="profile.php"><i class="bi bi-person"></i> Profil</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="../logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a></li>
                    </ul>
                </div>
            </div>
        </div>
    </nav>

    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <nav class="col-md-3 col-lg-2 d-md-block bg-light sidebar">
                <div class="position-sticky pt-3">
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link" href="dashboard.php">
                                <i class="bi bi-speedometer2"></i> Dashboard
                            </a>
                        </li>
                        <?php if ($_SESSION['role'] == 'admin' || $_SESSION['role'] == 'administrasi'): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="tahanan.php">
                                <i class="bi bi-people"></i> Data Tahanan
                            </a>
                        </li>
                        <?php endif; ?>
                        <li class="nav-item">
                            <a class="nav-link" href="sel.php">
                                <i class="bi bi-house-door"></i> Data Sel
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="monitoring.php">
                                <i class="bi bi-eye"></i> Monitoring
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="laporan.php">
                                <i class="bi bi-file-earmark-text"></i> Laporan
                            </a>
                        </li>
                        <?php if ($_SESSION['role'] == 'admin'): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="pengguna.php">
                                <i class="bi bi-person-gear"></i> Pengguna
                            </a>
                        </li>
                        <?php endif; ?>
                    </ul>
                </div>
            </nav>

            <!-- Main Content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Monitoring Sel Tahanan</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <div class="btn-group me-2">
                            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addMonitoringModal">
                                <i class="bi bi-plus-circle"></i> Tambah Monitoring
                            </button>
                        </div>
                    </div>
                </div>

                <?php if (isset($success)): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <?php echo $success; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if (isset($error)): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?php echo $error; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <!-- Sel Status Overview -->
                <div class="row mb-4">
                    <?php foreach ($sel_list as $sel): ?>
                        <div class="col-xl-4 col-md-6 mb-4">
                            <div class="card border-left-primary shadow h-100 py-2">
                                <div class="card-body">
                                    <div class="row no-gutters align-items-center">
                                        <div class="col mr-2">
                                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                                <?php echo $sel['nama_sel']; ?>
                                            </div>
                                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                                <?php echo $sel['jumlah_tahanan']; ?> / <?php echo $sel['kapasitas']; ?>
                                            </div>
                                            <div class="text-xs text-muted">
                                                Kapasitas: <?php echo round(($sel['jumlah_tahanan'] / $sel['kapasitas']) * 100, 1); ?>%
                                            </div>
                                        </div>
                                        <div class="col-auto">
                                            <i class="bi bi-house-door-fill fa-2x text-gray-300"></i>
                                        </div>
                                    </div>
                                    <div class="progress mt-2" style="height: 5px;">
                                        <div class="progress-bar bg-<?php echo ($sel['jumlah_tahanan'] / $sel['kapasitas']) > 0.8 ? 'danger' : 'success'; ?>" 
                                             role="progressbar" 
                                             style="width: <?php echo ($sel['jumlah_tahanan'] / $sel['kapasitas']) * 100; ?>%">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Recent Monitoring -->
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">Monitoring Terkini</h6>
                    </div>
                    <div class="card-body">
                        <?php if ($recent_monitoring->num_rows > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-bordered" width="100%" cellspacing="0">
                                    <thead>
                                        <tr>
                                            <th>Tanggal & Waktu</th>
                                            <th>Sel</th>
                                            <th>Petugas</th>
                                            <th>Kondisi Sel</th>
                                            <th>Kebersihan</th>
                                            <th>Keamanan</th>
                                            <th>Foto</th>
                                            <th>Catatan</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while ($monitoring = $recent_monitoring->fetch_assoc()): ?>
                                            <tr>
                                                <td><?php echo format_tanggal($monitoring['created_at']) . ' ' . format_waktu($monitoring['created_at']); ?></td>
                                                <td><?php echo $monitoring['nama_sel']; ?></td>
                                                <td><?php echo $monitoring['petugas']; ?></td>
                                                <td>
                                                    <span class="badge bg-<?php echo $monitoring['kondisi_sel'] == 'baik' ? 'success' : ($monitoring['kondisi_sel'] == 'rusak_ringan' ? 'warning' : 'danger'); ?>">
                                                        <?php echo ucfirst($monitoring['kondisi_sel']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="badge bg-<?php echo $monitoring['kebersihan'] == 'bersih' ? 'success' : ($monitoring['kebersihan'] == 'kurang_bersih' ? 'warning' : 'danger'); ?>">
                                                        <?php echo ucfirst($monitoring['kebersihan']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="badge bg-<?php echo $monitoring['keamanan'] == 'aman' ? 'success' : ($monitoring['keamanan'] == 'kurang_aman' ? 'warning' : 'danger'); ?>">
                                                        <?php echo ucfirst($monitoring['keamanan']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php if ($monitoring['foto']): ?>
                                                        <img src="<?php echo '../' . $monitoring['foto']; ?>" alt="Foto" width="50" height="50" class="img-thumbnail" onclick="viewImage('<?php echo '../' . $monitoring['foto']; ?>')">
                                                    <?php else: ?>
                                                        -
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo $monitoring['catatan'] ? substr($monitoring['catatan'], 0, 50) . '...' : '-'; ?></td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <p class="text-muted">Belum ada data monitoring.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Add Monitoring Modal -->
    <div class="modal fade" id="addMonitoringModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Tambah Monitoring Sel</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="" enctype="multipart/form-data">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add_monitoring">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="sel_id" class="form-label">Sel</label>
                                <select class="form-select" id="sel_id" name="sel_id" required>
                                    <option value="">Pilih Sel</option>
                                    <?php foreach ($sel_list as $sel): ?>
                                        <option value="<?php echo $sel['id']; ?>"><?php echo $sel['nama_sel']; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label for="kondisi_sel" class="form-label">Kondisi Sel</label>
                                <select class="form-select" id="kondisi_sel" name="kondisi_sel" required>
                                    <option value="">Pilih</option>
                                    <option value="baik">Baik</option>
                                    <option value="kotor">Kotor</option>
                                    <option value="rusak">Rusak</option>
                                    <option value="lainnya">Lainnya</option>
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label for="kebersihan" class="form-label">Kebersihan</label>
                                <select class="form-select" id="kebersihan" name="kebersihan" required>
                                    <option value="">Pilih</option>
                                    <option value="bersih">Bersih</option>
                                    <option value="kurang_bersih">Kurang Bersih</option>
                                    <option value="kotor">Kotor</option>
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label for="keamanan" class="form-label">Keamanan</label>
                                <select class="form-select" id="keamanan" name="keamanan" required>
                                    <option value="">Pilih</option>
                                    <option value="aman">Aman</option>
                                    <option value="kurang_aman">Kurang Aman</option>
                                    <option value="berbahaya">Berbahaya</option>
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="foto" class="form-label">Foto Kondisi Sel</label>
                            <input type="file" class="form-control" id="foto" name="foto" accept="image/*">
                            <div class="form-text">Format: JPG, PNG, maksimal 2MB</div>
                        </div>
                        <div class="mb-3">
                            <label for="catatan" class="form-label">Catatan</label>
                            <textarea class="form-control" id="catatan" name="catatan" rows="3"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Image Viewer Modal -->
    <div class="modal fade" id="imageModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Foto Monitoring</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center">
                    <img id="modalImage" src="" alt="Foto" class="img-fluid">
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function viewImage(imageSrc) {
            document.getElementById('modalImage').src = imageSrc;
            new bootstrap.Modal(document.getElementById('imageModal')).show();
        }
    </script>
</body>
</html>
