<?php
session_start();
require_once 'koneksi.php';
if (!isset($_SESSION['admin_id'])) { header("Location: login.php"); exit; }

// --- 1. FITUR EKSPOR CSV ---
if (isset($_GET['export']) && $_GET['export'] == 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=Data_Pengguna_NemuKos_' . date('Ymd') . '.csv');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['ID', 'Nama', 'Email', 'Telepon', 'Role', 'Status Akun', 'Verifikasi Mitra', 'Tgl Gabung', 'Login Terakhir']);
    $expStmt = $pdo->query("SELECT * FROM users ORDER BY created_at DESC");
    while ($row = $expStmt->fetch()) {
        fputcsv($output, [$row['id'], $row['name'], $row['email'], $row['phone'], $row['role'], $row['status'], ($row['is_verified'] ? 'Ya' : 'Tidak'), $row['created_at'], $row['last_login']]);
    }
    exit;
}

// --- 2. AKSI KEAMANAN & KONTROL (GET) ---
if (isset($_GET['action']) && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    $action = $_GET['action'];
    
    if ($action == 'verify') $pdo->query("UPDATE users SET is_verified = 1 WHERE id = $id");
    elseif ($action == 'suspend') $pdo->query("UPDATE users SET status = 'Suspended' WHERE id = $id");
    elseif ($action == 'ban') $pdo->query("UPDATE users SET status = 'Banned' WHERE id = $id");
    elseif ($action == 'activate') $pdo->query("UPDATE users SET status = 'Active' WHERE id = $id");
    elseif ($action == 'delete') $pdo->query("DELETE FROM users WHERE id = $id"); // Hard delete
    
    header("Location: users.php?role=" . ($_GET['role'] ?? 'student') . "&msg=success");
    exit;
}

// --- 3. TAMBAH & EDIT PENGGUNA (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_user'])) {
        $name = $_POST['name']; $email = $_POST['email']; $phone = $_POST['phone'];
        $role = $_POST['role']; $password = md5($_POST['password']);
        $stmt = $pdo->prepare("INSERT INTO users (name, email, phone, role, password, status) VALUES (?, ?, ?, ?, ?, 'Active')");
        $stmt->execute([$name, $email, $phone, $role, $password]);
    } elseif (isset($_POST['edit_user'])) {
        $id = $_POST['id']; $name = $_POST['name']; $phone = $_POST['phone']; $role = $_POST['role'];
        if (!empty($_POST['password'])) {
            $stmt = $pdo->prepare("UPDATE users SET name=?, phone=?, role=?, password=? WHERE id=?");
            $stmt->execute([$name, $phone, $role, md5($_POST['password']), $id]);
        } else {
            $stmt = $pdo->prepare("UPDATE users SET name=?, phone=?, role=? WHERE id=?");
            $stmt->execute([$name, $phone, $role, $id]);
        }
    }
    header("Location: users.php?role=" . ($_POST['role'] ?? 'student') . "&msg=saved");
    exit;
}

// --- 4. FILTER, PENCARIAN & PAGINASI ---
$activeTab = $_GET['role'] ?? 'student';
$search = $_GET['q'] ?? '';
$statusFilter = $_GET['status'] ?? '';

$where = ["role = :role"];
$params = [':role' => $activeTab];

if ($search) {
    $where[] = "(name LIKE :search OR email LIKE :search)";
    $params[':search'] = "%$search%";
}
if ($statusFilter) {
    $where[] = "status = :status";
    $params[':status'] = $statusFilter;
}

$whereClause = implode(' AND ', $where);

// Paginasi
$limit = 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

$stmtTotal = $pdo->prepare("SELECT COUNT(id) FROM users WHERE $whereClause");
$stmtTotal->execute($params);
$totalRows = $stmtTotal->fetchColumn();
$totalPages = ceil($totalRows / $limit);

$stmtData = $pdo->prepare("SELECT * FROM users WHERE $whereClause ORDER BY created_at DESC LIMIT $limit OFFSET $offset");
$stmtData->execute($params);
$users = $stmtData->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Pengguna - Admin NemuKos</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-gray-50 flex flex-col md:flex-row min-h-screen font-sans">
    
    <!-- Sidebar Admin -->
    <aside class="w-full md:w-64 bg-gray-900 text-white flex flex-col md:min-h-screen">
        <div class="p-6 text-center border-b border-gray-800">
            <h2 class="text-2xl font-black">Nemu<span class="text-orange-500">Kos</span></h2>
            <p class="text-[10px] uppercase tracking-widest text-gray-400 mt-1">Admin Users</p>
        </div>
        <nav class="flex-1 p-4 space-y-2">
            <a href="index.php" class="block px-4 py-3 hover:bg-gray-800 rounded-xl font-bold text-sm text-gray-300 transition"><i class="fa-solid fa-chart-pie mr-2"></i> Analitik Dashboard</a>
            <a href="users.php" class="block px-4 py-3 bg-orange-600 rounded-xl font-bold text-sm shadow"><i class="fa-solid fa-users-gear mr-2"></i> Manajemen Pengguna</a>
            <a href="transactions.php" class="block px-4 py-3 hover:bg-gray-800 rounded-xl font-bold text-sm text-gray-300 transition"><i class="fa-solid fa-money-bill-transfer mr-2"></i> Monitoring Transaksi</a>
            <a href="categories.php" class="block px-4 py-3 hover:bg-gray-800 rounded-xl font-bold text-sm text-gray-300 transition"><i class="fa-solid fa-layer-group mr-2"></i> Kategori Kos</a>
        </nav>
    </aside>

    <!-- Konten Utama -->
    <main class="flex-1 p-6 md:p-10 overflow-y-auto">
        <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
            <div>
                <h1 class="text-2xl font-black text-gray-900">Manajemen Pengguna</h1>
                <p class="text-sm text-gray-500">Kelola akun, hak akses, dan status keamanan sistem.</p>
            </div>
            <div class="flex gap-2">
                <a href="?export=csv" class="bg-gray-200 hover:bg-gray-300 text-gray-800 font-bold px-4 py-2.5 rounded-xl text-sm transition shadow-sm"><i class="fa-solid fa-download mr-1"></i> Ekspor CSV</a>
                <button onclick="document.getElementById('modalAdd').classList.remove('hidden')" class="bg-gray-900 hover:bg-black text-white font-bold px-4 py-2.5 rounded-xl text-sm transition shadow-sm"><i class="fa-solid fa-plus mr-1"></i> Pengguna Baru</button>
            </div>
        </div>

        <!-- 1. TABS: Pembeli vs Penjual vs Admin -->
        <div class="flex border-b border-gray-200 mb-6 space-x-6">
            <a href="?role=student" class="pb-3 text-sm font-bold <?= $activeTab == 'student' ? 'text-orange-600 border-b-2 border-orange-600' : 'text-gray-400 hover:text-gray-700' ?>">Akun Pembeli / Mahasiswa</a>
            <a href="?role=seller" class="pb-3 text-sm font-bold <?= $activeTab == 'seller' ? 'text-orange-600 border-b-2 border-orange-600' : 'text-gray-400 hover:text-gray-700' ?>">Akun Penjual / Mitra</a>
            <a href="?role=admin" class="pb-3 text-sm font-bold <?= $activeTab == 'admin' ? 'text-orange-600 border-b-2 border-orange-600' : 'text-gray-400 hover:text-gray-700' ?>">Tim Admin</a>
        </div>

        <!-- 2. SEARCH & FILTER -->
        <form method="GET" class="bg-white p-4 rounded-2xl shadow-sm border border-gray-200 mb-6 flex flex-col md:flex-row gap-4">
            <input type="hidden" name="role" value="<?= $activeTab ?>">
            <div class="flex-1 relative">
                <i class="fa-solid fa-magnifying-glass absolute left-4 top-3 text-gray-400"></i>
                <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Cari nama atau email..." class="w-full bg-gray-50 border border-gray-200 rounded-xl pl-10 pr-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500">
            </div>
            <select name="status" class="bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm font-semibold focus:outline-none text-gray-700">
                <option value="">Semua Status</option>
                <option value="Active" <?= $statusFilter == 'Active' ? 'selected' : '' ?>>Aktif</option>
                <option value="Suspended" <?= $statusFilter == 'Suspended' ? 'selected' : '' ?>>Ditangguhkan</option>
                <option value="Banned" <?= $statusFilter == 'Banned' ? 'selected' : '' ?>>Diblokir</option>
            </select>
            <button type="submit" class="bg-orange-100 hover:bg-orange-200 text-orange-700 font-bold px-6 py-2.5 rounded-xl text-sm transition">Cari</button>
        </form>

        <!-- 3. TABEL DATA PENGGUNA -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-gray-50 text-gray-500 font-bold uppercase text-[10px] border-b border-gray-200">
                    <tr>
                        <th class="px-6 py-4">Profil & Identitas</th>
                        <th class="px-6 py-4">Status & Keamanan</th>
                        <th class="px-6 py-4">Aktivitas Terakhir</th>
                        <th class="px-6 py-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php if(count($users) === 0): ?>
                        <tr><td colspan="4" class="text-center py-10 text-gray-400">Tidak ada pengguna ditemukan.</td></tr>
                    <?php endif; ?>
                    
                    <?php foreach($users as $u): ?>
                    <tr class="hover:bg-orange-50/30 transition group">
                        <td class="px-6 py-4 flex items-center gap-4">
                            <div class="w-10 h-10 rounded-full bg-gray-200 text-gray-600 flex items-center justify-center font-bold">
                                <?= strtoupper(substr($u['name'], 0, 1)); ?>
                            </div>
                            <div>
                                <p class="font-bold text-gray-900"><?= htmlspecialchars($u['name']); ?></p>
                                <p class="text-xs text-gray-500"><?= htmlspecialchars($u['email']); ?></p>
                                <p class="text-[10px] text-gray-400 mt-0.5"><i class="fa-solid fa-phone"></i> <?= htmlspecialchars($u['phone']); ?></p>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <?php 
                                $statusBadge = ['Active' => 'bg-green-100 text-green-700', 'Suspended' => 'bg-yellow-100 text-yellow-700', 'Banned' => 'bg-red-100 text-red-700'];
                            ?>
                            <span class="px-2.5 py-1 rounded-md text-[10px] font-bold <?= $statusBadge[$u['status']]; ?>"><?= strtoupper($u['status']); ?></span>
                            
                            <?php if($u['role'] == 'seller'): ?>
                                <div class="mt-1">
                                    <?= $u['is_verified'] ? '<span class="text-[10px] text-green-600 font-bold"><i class="fa-solid fa-check"></i> Terverifikasi</span>' : '<span class="text-[10px] text-red-500 font-bold"><i class="fa-solid fa-xmark"></i> Belum Verifikasi</span>' ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4">
                            <p class="text-xs text-gray-500 mb-1">Gabung: <?= date('d M Y', strtotime($u['created_at'])); ?></p>
                            <p class="text-xs font-semibold <?= $u['last_login'] ? 'text-gray-800' : 'text-gray-400' ?>">
                                Login: <?= $u['last_login'] ? date('d M Y, H:i', strtotime($u['last_login'])) : 'Belum Pernah'; ?>
                            </p>
                        </td>
                        <td class="px-6 py-4 text-right space-x-2">
                            <!-- Aksi Keamanan Dropdown / Tombol Cepat -->
                            <?php if($u['role'] == 'seller' && !$u['is_verified']): ?>
                                <a href="?action=verify&id=<?= $u['id'] ?>&role=<?= $activeTab ?>" class="text-green-600 hover:text-green-800 text-xs font-bold bg-green-50 px-2 py-1 rounded"><i class="fa-solid fa-check"></i> Verifikasi</a>
                            <?php endif; ?>
                            
                            <?php if($u['status'] == 'Active'): ?>
                                <a href="?action=suspend&id=<?= $u['id'] ?>&role=<?= $activeTab ?>" onclick="return confirm('Tangguhkan akun ini?')" class="text-yellow-600 hover:text-yellow-800 text-xs font-bold bg-yellow-50 px-2 py-1 rounded" title="Suspend"><i class="fa-solid fa-pause"></i></a>
                                <a href="?action=ban&id=<?= $u['id'] ?>&role=<?= $activeTab ?>" onclick="return confirm('Blokir permanen akun ini?')" class="text-red-600 hover:text-red-800 text-xs font-bold bg-red-50 px-2 py-1 rounded" title="Ban"><i class="fa-solid fa-ban"></i></a>
                            <?php else: ?>
                                <a href="?action=activate&id=<?= $u['id'] ?>&role=<?= $activeTab ?>" class="text-green-600 hover:text-green-800 text-xs font-bold bg-green-50 px-2 py-1 rounded" title="Pulihkan (Aktifkan)"><i class="fa-solid fa-play"></i> Pulihkan</a>
                            <?php endif; ?>
                            
                            <button onclick="editUser(<?= htmlspecialchars(json_encode($u)) ?>)" class="text-gray-600 hover:text-gray-900 text-xs font-bold bg-gray-100 px-2 py-1 rounded" title="Edit Data"><i class="fa-solid fa-pen"></i></button>
                            <a href="?action=delete&id=<?= $u['id'] ?>&role=<?= $activeTab ?>" onclick="return confirm('Hapus permanen pengguna ini beserta seluruh datanya?')" class="text-red-600 hover:text-red-800 text-xs font-bold bg-red-50 px-2 py-1 rounded" title="Hapus"><i class="fa-solid fa-trash"></i></a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            
            <!-- Paginasi -->
            <?php if($totalPages > 1): ?>
            <div class="bg-gray-50 px-6 py-4 border-t border-gray-200 flex justify-center gap-2">
                <?php for($i=1; $i<=$totalPages; $i++): ?>
                    <a href="?role=<?= $activeTab ?>&q=<?= $search ?>&status=<?= $statusFilter ?>&page=<?= $i ?>" class="px-3 py-1 text-xs font-bold rounded <?= $i == $page ? 'bg-orange-600 text-white' : 'bg-white border text-gray-600' ?>"><?= $i ?></a>
                <?php endfor; ?>
            </div>
            <?php endif; ?>
        </div>
    </main>

    <!-- Modal Tambah Pengguna -->
    <div id="modalAdd" class="fixed inset-0 bg-black/50 hidden flex items-center justify-center z-50">
        <div class="bg-white rounded-3xl w-full max-w-md p-6 shadow-2xl">
            <h3 class="text-lg font-black text-gray-900 mb-4">Tambah Pengguna Baru</h3>
            <form method="POST" class="space-y-4">
                <input type="hidden" name="add_user" value="1">
                <div><label class="text-xs font-bold text-gray-700">Nama Lengkap</label><input type="text" name="name" required class="w-full bg-gray-50 border rounded-xl px-3 py-2 mt-1"></div>
                <div><label class="text-xs font-bold text-gray-700">Email</label><input type="email" name="email" required class="w-full bg-gray-50 border rounded-xl px-3 py-2 mt-1"></div>
                <div><label class="text-xs font-bold text-gray-700">Nomor Telepon</label><input type="text" name="phone" class="w-full bg-gray-50 border rounded-xl px-3 py-2 mt-1"></div>
                <div>
                    <label class="text-xs font-bold text-gray-700">Hak Akses (Role)</label>
                    <select name="role" class="w-full bg-gray-50 border rounded-xl px-3 py-2 mt-1">
                        <option value="student">Pembeli / Mahasiswa</option>
                        <option value="seller">Penjual / Mitra</option>
                        <option value="admin">Tim Admin</option>
                    </select>
                </div>
                <div><label class="text-xs font-bold text-gray-700">Password Awal</label><input type="password" name="password" required class="w-full bg-gray-50 border rounded-xl px-3 py-2 mt-1"></div>
                <div class="flex justify-end gap-2 pt-4">
                    <button type="button" onclick="document.getElementById('modalAdd').classList.add('hidden')" class="px-4 py-2 bg-gray-100 rounded-xl text-sm font-bold text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 bg-orange-600 text-white rounded-xl text-sm font-bold shadow-md">Simpan Akun</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Edit Pengguna -->
    <div id="modalEdit" class="fixed inset-0 bg-black/50 hidden flex items-center justify-center z-50">
        <div class="bg-white rounded-3xl w-full max-w-md p-6 shadow-2xl">
            <h3 class="text-lg font-black text-gray-900 mb-4">Edit / Profil Pengguna</h3>
            <form method="POST" class="space-y-4">
                <input type="hidden" name="edit_user" value="1">
                <input type="hidden" name="id" id="edit_id">
                <div><label class="text-xs font-bold text-gray-700">Nama Lengkap</label><input type="text" name="name" id="edit_name" required class="w-full bg-gray-50 border rounded-xl px-3 py-2 mt-1"></div>
                <div><label class="text-xs font-bold text-gray-700">Nomor Telepon</label><input type="text" name="phone" id="edit_phone" class="w-full bg-gray-50 border rounded-xl px-3 py-2 mt-1"></div>
                <div>
                    <label class="text-xs font-bold text-gray-700">Hak Akses (Role)</label>
                    <select name="role" id="edit_role" class="w-full bg-gray-50 border rounded-xl px-3 py-2 mt-1">
                        <option value="student">Pembeli / Mahasiswa</option>
                        <option value="seller">Penjual / Mitra</option>
                        <option value="admin">Tim Admin</option>
                    </select>
                </div>
                <div class="bg-red-50 p-3 rounded-xl border border-red-100">
                    <label class="text-xs font-bold text-red-700">Reset Password (Kosongkan jika tidak diubah)</label>
                    <input type="password" name="password" placeholder="Ketik kata sandi baru..." class="w-full bg-white border border-red-200 rounded-xl px-3 py-2 mt-1 text-sm">
                </div>
                <div class="flex justify-end gap-2 pt-4">
                    <button type="button" onclick="document.getElementById('modalEdit').classList.add('hidden')" class="px-4 py-2 bg-gray-100 rounded-xl text-sm font-bold text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 bg-gray-900 text-white rounded-xl text-sm font-bold shadow-md">Update Profil</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function editUser(user) {
            document.getElementById('edit_id').value = user.id;
            document.getElementById('edit_name').value = user.name;
            document.getElementById('edit_phone').value = user.phone;
            document.getElementById('edit_role').value = user.role;
            document.getElementById('modalEdit').classList.remove('hidden');
        }
    </script>
</body>
</html>