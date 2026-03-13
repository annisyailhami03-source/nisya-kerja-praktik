<?php
session_start();
require_once '../includes/functions.php';
check_session();

$sel_list = get_all_sel();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        if ($_POST['action'] == 'add') {
            $nama_sel = escape_string($_POST['nama_sel']);
            $kapasitas = (int)$_POST['kapasitas'];
            $lokasi = escape_string($_POST['lokasi']);
            $kondisi = $_POST['kondisi'];
            
            // Insert sel
            $stmt = $conn->prepare("INSERT INTO sel (nama_sel, kapasitas, lokasi, kondisi) 
                                   VALUES (?, ?, ?, ?)");
            $stmt->bind_param("siss", $nama_sel, $kapasitas, $lokasi, $kondisi);
            
            if ($stmt->execute()) {
                log_activity($_SESSION['user_id'], 'Tambah Sel', "Menambahkan sel: $nama_sel");
                $success = "Data sel berhasil ditambahkan!";
            } else {
                $error = "Gagal menambahkan data sel!";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Sel - SI-MONTAQ</title>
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
                            <a class="nav-link active" href="sel.php">
                                <i class="bi bi-house-door"></i> Data Sel
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="monitoring.php">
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
                    <h1 class="h2">Data Sel</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <div class="btn-group me-2">
                            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addSelModal">
                                <i class="bi bi-plus-circle"></i> Tambah Sel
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

                <!-- Sel Grid -->
                <div class="row">
                    <?php foreach ($sel_list as $sel): ?>
                        <div class="col-xl-4 col-lg-6 col-md-6 mb-4">
                            <div class="card border-left-primary shadow h-100">
                                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                                    <h6 class="m-0 font-weight-bold text-primary"><?php echo $sel['nama_sel']; ?></h6>
                                    <div class="dropdown no-arrow">
                                        <a class="dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                                            <i class="bi bi-three-dots-vertical"></i>
                                        </a>
                                        <ul class="dropdown-menu">
                                            <li><a class="dropdown-item" href="#" onclick="editSel(<?php echo $sel['id']; ?>)">
                                                <i class="bi bi-pencil"></i> Edit
                                            </a></li>
                                            <li><a class="dropdown-item" href="#" onclick="viewTahananSel(<?php echo $sel['id']; ?>)">
                                                <i class="bi bi-people"></i> Lihat Tahanan
                                            </a></li>
                                            <li><hr class="dropdown-divider"></li>
                                            <li><a class="dropdown-item text-danger" href="#" onclick="deleteSel(<?php echo $sel['id']; ?>)">
                                                <i class="bi bi-trash"></i> Hapus
                                            </a></li>
                                        </ul>
                                    </div>
                                </div>
                                <div class="card-body">
                                    <div class="row no-gutters align-items-center mb-3">
                                        <div class="col mr-2">
                                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                                Kapasitas
                                            </div>
                                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                                <?php echo $sel['jumlah_tahanan']; ?> / <?php echo $sel['kapasitas']; ?>
                                            </div>
                                        </div>
                                        <div class="col-auto">
                                            <i class="bi bi-house-door-fill fa-2x text-gray-300"></i>
                                        </div>
                                    </div>
                                    
                                    <div class="progress mb-3" style="height: 10px;">
                                        <div class="progress-bar bg-<?php echo ($sel['jumlah_tahanan'] / $sel['kapasitas']) > 0.8 ? 'danger' : 'success'; ?>" 
                                             role="progressbar" 
                                             style="width: <?php echo ($sel['jumlah_tahanan'] / $sel['kapasitas']) * 100; ?>%">
                                        </div>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-6">
                                            <small class="text-muted">Lokasi:</small><br>
                                            <strong><?php echo $sel['lokasi'] ? $sel['lokasi'] : '-'; ?></strong>
                                        </div>
                                        <div class="col-6">
                                            <small class="text-muted">Kondisi:</small><br>
                                            <span class="badge bg-<?php echo $sel['kondisi'] == 'baik' ? 'success' : ($sel['kondisi'] == 'rusak_ringan' ? 'warning' : 'danger'); ?>">
                                                <?php echo ucfirst($sel['kondisi']); ?>
                                            </span>
                                        </div>
                                    </div>
                                    
                                    <div class="mt-3">
                                        <small class="text-muted">Status:</small><br>
                                        <?php if ($sel['jumlah_tahanan'] == 0): ?>
                                            <span class="badge bg-secondary">Kosong</span>
                                        <?php elseif ($sel['jumlah_tahanan'] < $sel['kapasitas']): ?>
                                            <span class="badge bg-success">Tersedia</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger">Penuh</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Sel Table -->
                <div class="card shadow mb-4 mt-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">Daftar Sel</h6>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered" width="100%" cellspacing="0">
                                <thead>
                                    <tr>
                                        <th>No</th>
                                        <th>Nama Sel</th>
                                        <th>Kapasitas</th>
                                        <th>Terisi</th>
                                        <th>Lokasi</th>
                                        <th>Kondisi</th>
                                        <th>Status</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php $no = 1; foreach ($sel_list as $sel): ?>
                                        <tr>
                                            <td><?php echo $no++; ?></td>
                                            <td><?php echo $sel['nama_sel']; ?></td>
                                            <td><?php echo $sel['kapasitas']; ?></td>
                                            <td><?php echo $sel['jumlah_tahanan']; ?></td>
                                            <td><?php echo $sel['lokasi'] ? $sel['lokasi'] : '-'; ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo $sel['kondisi'] == 'baik' ? 'success' : ($sel['kondisi'] == 'rusak_ringan' ? 'warning' : 'danger'); ?>">
                                                    <?php echo ucfirst($sel['kondisi']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($sel['jumlah_tahanan'] == 0): ?>
                                                    <span class="badge bg-secondary">Kosong</span>
                                                <?php elseif ($sel['jumlah_tahanan'] < $sel['kapasitas']): ?>
                                                    <span class="badge bg-success">Tersedia</span>
                                                <?php else: ?>
                                                    <span class="badge bg-danger">Penuh</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="btn-group btn-group-sm">
                                                    <button type="button" class="btn btn-info btn-sm" onclick="viewTahananSel(<?php echo $sel['id']; ?>)">
                                                        <i class="bi bi-people"></i>
                                                    </button>
                                                    <button type="button" class="btn btn-warning btn-sm" onclick="editSel(<?php echo $sel['id']; ?>)">
                                                        <i class="bi bi-pencil"></i>
                                                    </button>
                                                    <button type="button" class="btn btn-danger btn-sm" onclick="deleteSel(<?php echo $sel['id']; ?>)">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Add Sel Modal -->
    <div class="modal fade" id="addSelModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Tambah Sel Baru</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add">
                        <div class="mb-3">
                            <label for="nama_sel" class="form-label">Nama Sel</label>
                            <input type="text" class="form-control" id="nama_sel" name="nama_sel" required>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="kapasitas" class="form-label">Kapasitas</label>
                                <input type="number" class="form-control" id="kapasitas" name="kapasitas" min="1" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="kondisi" class="form-label">Kondisi</label>
                                <select class="form-select" id="kondisi" name="kondisi" required>
                                    <option value="">Pilih</option>
                                    <option value="baik">Baik</option>
                                    <option value="rusak_ringan">Rusak Ringan</option>
                                    <option value="rusak_berat">Rusak Berat</option>
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="lokasi" class="form-label">Lokasi</label>
                            <input type="text" class="form-control" id="lokasi" name="lokasi" placeholder="Contoh: Lantai 1, Gedung A">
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function viewTahananSel(selId) {
            window.location.href = 'sel_detail.php?id=' + selId;
        }

        function editSel(id) {
            // Implement edit functionality
            window.location.href = 'sel_edit.php?id=' + id;
        }

        function deleteSel(id) {
            if (confirm('Apakah Anda yakin ingin menghapus data sel ini?')) {
                window.location.href = 'sel_delete.php?id=' + id;
            }
        }
    </script>
</body>
</html>
