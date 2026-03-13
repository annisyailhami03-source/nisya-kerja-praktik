<?php
session_start();
require_once '../includes/functions.php';
check_session();

// Handle form submission for generating reports
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        if ($_POST['action'] == 'generate_report') {
            $jenis_laporan = $_POST['jenis_laporan'];
            $periode_mulai = $_POST['periode_mulai'];
            $periode_selesai = $_POST['periode_selesai'];
            
            // Get statistics for the period
            global $conn;
            
            // Total tahanan in period
            $stmt = $conn->prepare("SELECT COUNT(*) as total FROM tahanan 
                                   WHERE tanggal_masuk BETWEEN ? AND ?");
            $stmt->bind_param("ss", $periode_mulai, $periode_selesai);
            $stmt->execute();
            $total_tahanan = $stmt->get_result()->fetch_assoc()['total'];
            
            // Total sel
            $stmt = $conn->prepare("SELECT COUNT(*) as total FROM sel");
            $stmt->execute();
            $total_sel = $stmt->get_result()->fetch_assoc()['total'];
            
            // Insert laporan record
            $stmt = $conn->prepare("INSERT INTO laporan (jenis_laporan, periode_mulai, periode_selesai, total_tahanan, total_sel, user_id) 
                                   VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sssiii", $jenis_laporan, $periode_mulai, $periode_selesai, $total_tahanan, $total_sel, $_SESSION['user_id']);
            
            if ($stmt->execute()) {
                $laporan_id = $conn->insert_id;
                log_activity($_SESSION['user_id'], 'Generate Laporan', "Generate laporan $jenis_laporan periode $periode_mulai - $periode_selesai");
                $success = "Laporan berhasil dibuat!";
            } else {
                $error = "Gagal membuat laporan!";
            }
        }
    }
}

// Get recent reports
global $conn;
$stmt = $conn->prepare("SELECT l.*, u.nama as pembuat 
                       FROM laporan l 
                       JOIN users u ON l.user_id = u.id 
                       ORDER BY l.created_at DESC LIMIT 10");
$stmt->execute();
$recent_reports = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan - SI-MONTAQ</title>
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
                            <a class="nav-link" href="monitoring.php">
                                <i class="bi bi-eye"></i> Monitoring
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="laporan.php">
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
                    <h1 class="h2">Laporan</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <div class="btn-group me-2">
                            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#generateReportModal">
                                <i class="bi bi-file-earmark-plus"></i> Buat Laporan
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

                <!-- Quick Statistics -->
                <div class="row mb-4">
                    <div class="col-xl-3 col-md-6 mb-4">
                        <div class="card border-left-primary shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                            Total Tahanan Aktif
                                        </div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800">
                                            <?php 
                                            global $conn;
                                            $stmt = $conn->prepare("SELECT COUNT(*) as total FROM tahanan WHERE status = 'ditahan'");
                                            $stmt->execute();
                                            echo $stmt->get_result()->fetch_assoc()['total'];
                                            ?>
                                        </div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="bi bi-people-fill fa-2x text-gray-300"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-3 col-md-6 mb-4">
                        <div class="card border-left-success shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                            Total Sel
                                        </div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800">
                                            <?php 
                                            $stmt = $conn->prepare("SELECT COUNT(*) as total FROM sel");
                                            $stmt->execute();
                                            echo $stmt->get_result()->fetch_assoc()['total'];
                                            ?>
                                        </div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="bi bi-house-door-fill fa-2x text-gray-300"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-3 col-md-6 mb-4">
                        <div class="card border-left-info shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                            Monitoring Hari Ini
                                        </div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800">
                                            <?php 
                                            $today = date('Y-m-d');
                                            $stmt = $conn->prepare("SELECT COUNT(*) as total FROM monitoring_sel WHERE DATE(created_at) = ?");
                                            $stmt->bind_param("s", $today);
                                            $stmt->execute();
                                            echo $stmt->get_result()->fetch_assoc()['total'];
                                            ?>
                                        </div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="bi bi-eye-fill fa-2x text-gray-300"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-3 col-md-6 mb-4">
                        <div class="card border-left-warning shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                            Total Laporan
                                        </div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800">
                                            <?php 
                                            $stmt = $conn->prepare("SELECT COUNT(*) as total FROM laporan");
                                            $stmt->execute();
                                            echo $stmt->get_result()->fetch_assoc()['total'];
                                            ?>
                                        </div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="bi bi-file-earmark-text-fill fa-2x text-gray-300"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Recent Reports -->
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">Laporan Terkini</h6>
                    </div>
                    <div class="card-body">
                        <?php if ($recent_reports->num_rows > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-bordered" width="100%" cellspacing="0">
                                    <thead>
                                        <tr>
                                            <th>No</th>
                                            <th>Jenis Laporan</th>
                                            <th>Periode</th>
                                            <th>Total Tahanan</th>
                                            <th>Total Sel</th>
                                            <th>Pembuat</th>
                                            <th>Tanggal Buat</th>
                                            <th>Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $no = 1; while ($report = $recent_reports->fetch_assoc()): ?>
                                            <tr>
                                                <td><?php echo $no++; ?></td>
                                                <td>
                                                    <span class="badge bg-primary">
                                                        <?php echo ucfirst($report['jenis_laporan']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php echo format_tanggal($report['periode_mulai']); ?> - 
                                                    <?php echo format_tanggal($report['periode_selesai']); ?>
                                                </td>
                                                <td><?php echo $report['total_tahanan']; ?></td>
                                                <td><?php echo $report['total_sel']; ?></td>
                                                <td><?php echo $report['pembuat']; ?></td>
                                                <td><?php echo format_tanggal($report['created_at']); ?></td>
                                                <td>
                                                    <div class="btn-group btn-group-sm">
                                                        <button type="button" class="btn btn-info btn-sm" onclick="viewReport(<?php echo $report['id']; ?>)">
                                                            <i class="bi bi-eye"></i>
                                                        </button>
                                                        <button type="button" class="btn btn-success btn-sm" onclick="downloadReport(<?php echo $report['id']; ?>)">
                                                            <i class="bi bi-download"></i>
                                                        </button>
                                                        <button type="button" class="btn btn-danger btn-sm" onclick="deleteReport(<?php echo $report['id']; ?>)">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <p class="text-muted">Belum ada laporan yang dibuat.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Generate Report Modal -->
    <div class="modal fade" id="generateReportModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Buat Laporan Baru</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="generate_report">
                        <div class="mb-3">
                            <label for="jenis_laporan" class="form-label">Jenis Laporan</label>
                            <select class="form-select" id="jenis_laporan" name="jenis_laporan" required>
                                <option value="">Pilih Jenis Laporan</option>
                                <option value="harian">Harian</option>
                                <option value="mingguan">Mingguan</option>
                                <option value="bulanan">Bulanan</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="periode_mulai" class="form-label">Periode Mulai</label>
                            <input type="date" class="form-control" id="periode_mulai" name="periode_mulai" required>
                        </div>
                        <div class="mb-3">
                            <label for="periode_selesai" class="form-label">Periode Selesai</label>
                            <input type="date" class="form-control" id="periode_selesai" name="periode_selesai" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary">Buat Laporan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function viewReport(id) {
            // Implement view report functionality
            window.location.href = 'laporan_detail.php?id=' + id;
        }

        function downloadReport(id) {
            // Implement download report functionality
            window.location.href = 'laporan_download.php?id=' + id;
        }

        function deleteReport(id) {
            if (confirm('Apakah Anda yakin ingin menghapus laporan ini?')) {
                window.location.href = 'laporan_delete.php?id=' + id;
            }
        }

        // Auto-fill periode based on jenis laporan
        document.getElementById('jenis_laporan').addEventListener('change', function() {
            const jenis = this.value;
            const today = new Date();
            
            if (jenis === 'harian') {
                document.getElementById('periode_mulai').value = today.toISOString().split('T')[0];
                document.getElementById('periode_selesai').value = today.toISOString().split('T')[0];
            } else if (jenis === 'mingguan') {
                const weekStart = new Date(today);
                weekStart.setDate(today.getDate() - today.getDay());
                const weekEnd = new Date(weekStart);
                weekEnd.setDate(weekStart.getDate() + 6);
                
                document.getElementById('periode_mulai').value = weekStart.toISOString().split('T')[0];
                document.getElementById('periode_selesai').value = weekEnd.toISOString().split('T')[0];
            } else if (jenis === 'bulanan') {
                const monthStart = new Date(today.getFullYear(), today.getMonth(), 1);
                const monthEnd = new Date(today.getFullYear(), today.getMonth() + 1, 0);
                
                document.getElementById('periode_mulai').value = monthStart.toISOString().split('T')[0];
                document.getElementById('periode_selesai').value = monthEnd.toISOString().split('T')[0];
            }
        });
    </script>
</body>
</html>
