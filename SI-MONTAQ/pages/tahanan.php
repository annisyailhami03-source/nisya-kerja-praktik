<?php
session_start();
require_once '../includes/functions.php';
check_session();

// Check role permission
if ($_SESSION['role'] != 'admin' && $_SESSION['role'] != 'administrasi') {
    header('Location: dashboard.php');
    exit();
}

$tahanan_list = get_all_tahanan();
$sel_list = get_all_sel();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        if ($_POST['action'] == 'add') {
            $nama_tahanan = escape_string($_POST['nama_tahanan']);
            $no_identitas = escape_string($_POST['no_identitas']);
            $jenis_kelamin = $_POST['jenis_kelamin'];
            $umur = (int)$_POST['umur'];
            $alamat = escape_string($_POST['alamat']);
            $kasus = escape_string($_POST['kasus']);
            $tanggal_masuk = $_POST['tanggal_masuk'];
            $sel_id = (int)$_POST['sel_id'];
            
            // Generate QR Code
            $qrcode_data = 'THN' . str_pad(count($tahanan_list) + 1, 3, '0', STR_PAD_LEFT);
            $qrcode_file = generate_qrcode($qrcode_data);
            
            // Insert tahanan
            $stmt = $conn->prepare("INSERT INTO tahanan (nama_tahanan, no_identitas, jenis_kelamin, umur, alamat, kasus, tanggal_masuk, sel_id, qrcode) 
                                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sssiissss", $nama_tahanan, $no_identitas, $jenis_kelamin, $umur, $alamat, $kasus, $tanggal_masuk, $sel_id, $qrcode_file);
            
            if ($stmt->execute()) {
                log_activity($_SESSION['user_id'], 'Tambah Tahanan', "Menambahkan tahanan: $nama_tahanan");
                $success = "Data tahanan berhasil ditambahkan!";
            } else {
                $error = "Gagal menambahkan data tahanan!";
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
    <title>Data Tahanan - SI-MONTAQ</title>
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
                            <a class="nav-link active" href="tahanan.php">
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
                    <h1 class="h2">Data Tahanan</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <div class="btn-group me-2">
                            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addTahananModal">
                                <i class="bi bi-plus-circle"></i> Tambah Tahanan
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

                <!-- Tahanan Table -->
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">Daftar Tahanan</h6>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered" id="tahananTable" width="100%" cellspacing="0">
                                <thead>
                                    <tr>
                                        <th>No</th>
                                        <th>Nama</th>
                                        <th>No. Identitas</th>
                                        <th>Jenis Kelamin</th>
                                        <th>Umur</th>
                                        <th>Sel</th>
                                        <th>Status</th>
                                        <th>QR Code</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php $no = 1; foreach ($tahanan_list as $tahanan): ?>
                                    <tr>
                                        <td><?php echo $no++; ?></td>
                                        <td><?php echo $tahanan['nama_tahanan']; ?></td>
                                        <td><?php echo $tahanan['no_identitas']; ?></td>
                                        <td><?php echo $tahanan['jenis_kelamin'] == 'L' ? 'Laki-laki' : 'Perempuan'; ?></td>
                                        <td><?php echo $tahanan['umur']; ?></td>
                                        <td><?php echo $tahanan['nama_sel'] ? $tahanan['nama_sel'] : '-'; ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo $tahanan['status'] == 'ditahan' ? 'success' : ($tahanan['status'] == 'dibebaskan' ? 'primary' : 'warning'); ?>">
                                                <?php echo ucfirst($tahanan['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($tahanan['qrcode']): ?>
                                                <img src="<?php echo '../' . $tahanan['qrcode']; ?>" alt="QR Code" width="50" height="50">
                                            <?php else: ?>
                                                -
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="btn-group btn-group-sm">
                                                <button type="button" class="btn btn-info btn-sm" onclick="viewTahanan(<?php echo $tahanan['id']; ?>)">
                                                    <i class="bi bi-eye"></i>
                                                </button>
                                                <button type="button" class="btn btn-warning btn-sm" onclick="editTahanan(<?php echo $tahanan['id']; ?>)">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <button type="button" class="btn btn-danger btn-sm" onclick="deleteTahanan(<?php echo $tahanan['id']; ?>)">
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

    <!-- Add Tahanan Modal -->
    <div class="modal fade" id="addTahananModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Tambah Tahanan Baru</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="nama_tahanan" class="form-label">Nama Tahanan</label>
                                <input type="text" class="form-control" id="nama_tahanan" name="nama_tahanan" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="no_identitas" class="form-label">No. Identitas</label>
                                <input type="text" class="form-control" id="no_identitas" name="no_identitas" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label for="jenis_kelamin" class="form-label">Jenis Kelamin</label>
                                <select class="form-select" id="jenis_kelamin" name="jenis_kelamin" required>
                                    <option value="">Pilih</option>
                                    <option value="L">Laki-laki</option>
                                    <option value="P">Perempuan</option>
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label for="umur" class="form-label">Umur</label>
                                <input type="number" class="form-control" id="umur" name="umur" required>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label for="tanggal_masuk" class="form-label">Tanggal Masuk</label>
                                <input type="date" class="form-control" id="tanggal_masuk" name="tanggal_masuk" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="sel_id" class="form-label">Sel</label>
                                <select class="form-select" id="sel_id" name="sel_id" required>
                                    <option value="">Pilih Sel</option>
                                    <?php foreach ($sel_list as $sel): ?>
                                        <?php if (cek_kapasitas_sel($sel['id'])): ?>
                                            <option value="<?php echo $sel['id']; ?>"><?php echo $sel['nama_sel']; ?> (Kapasitas: <?php echo $sel['kapasitas']; ?>)</option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="alamat" class="form-label">Alamat</label>
                            <textarea class="form-control" id="alamat" name="alamat" rows="2"></textarea>
                        </div>
                        <div class="mb-3">
                            <label for="kasus" class="form-label">Kasus</label>
                            <textarea class="form-control" id="kasus" name="kasus" rows="3" required></textarea>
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
        function viewTahanan(id) {
            // Implement view functionality
            window.location.href = 'tahanan_detail.php?id=' + id;
        }

        function editTahanan(id) {
            // Implement edit functionality
            window.location.href = 'tahanan_edit.php?id=' + id;
        }

        function deleteTahanan(id) {
            if (confirm('Apakah Anda yakin ingin menghapus data tahanan ini?')) {
                window.location.href = 'tahanan_delete.php?id=' + id;
            }
        }
    </script>
</body>
</html>
