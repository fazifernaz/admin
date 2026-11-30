<?php
session_start();
require_once 'koneksi.php';
if (!isset($_SESSION['admin_id'])) { header("Location: login.php"); exit; }

// --- PROSES KELOLA & VALIDASI KELAYAKAN KOS OLEH ADMIN ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['manage_kos_action'])) {
    $kos_id = (int)($_POST['kos_id'] ?? 0);
    $decision = $_POST['manage_kos_action'];
    $reject_reason = trim($_POST['reject_reason'] ?? '');

    if ($kos_id > 0 && in_array($decision, ['approve', 'reject', 'delete'])) {
        $stmtInfo = $pdo->prepare("SELECT name, main_img, sub_img1, sub_img2 FROM kos WHERE id = ?");
        $stmtInfo->execute([$kos_id]);
        $kosInfo = $stmtInfo->fetch();
        $kosName = $kosInfo ? $kosInfo['name'] : "ID #$kos_id";

        if ($decision === 'approve') {
            $stmtUpd = $pdo->prepare("UPDATE kos SET approval_status = 'Approved', reject_reason = NULL WHERE id = ?");
            $stmtUpd->execute([$kos_id]);
            $logAction = "Memvalidasi & menyetujui kelayakan kos: $kosName";
            $msgType = 'approved';
        } elseif ($decision === 'reject') {
            $reasonText = $reject_reason !== '' ? $reject_reason : 'Tidak memenuhi kriteria kelayakan penyewaan.';
            $stmtUpd = $pdo->prepare("UPDATE kos SET approval_status = 'Rejected', reject_reason = ? WHERE id = ?");
            $stmtUpd->execute([$reasonText, $kos_id]);
            $logAction = "Menolak pengajuan kos: $kosName (Alasan: $reasonText)";
            $msgType = 'rejected';
        } else {
            $reasonText = $reject_reason !== '' ? $reject_reason : 'Dihapus oleh admin.';

            // Bersihkan data relasi ulasan jika ada agar penghapusan di database berjalan lancar
            try {
                $stmtDelRev = $pdo->prepare("DELETE FROM reviews WHERE kos_id = ?");
                $stmtDelRev->execute([$kos_id]);
            } catch (Exception $e) {
                // Abaikan jika tidak ada ulasan terkait
            }

            // Hapus data kos secara otomatis dari database
            $stmtDel = $pdo->prepare("DELETE FROM kos WHERE id = ?");
            $stmtDel->execute([$kos_id]);

            // Hapus file foto lokal jika tersimpan di folder uploads
            if ($kosInfo) {
                foreach (['main_img', 'sub_img1', 'sub_img2'] as $imgCol) {
                    $imgVal = $kosInfo[$imgCol] ?? '';
                    if (!empty($imgVal) && strpos($imgVal, 'http') !== 0) {
                        $cleanFile = basename($imgVal);
                        $possiblePaths = [
                            __DIR__ . '/../nemukos1/uploads/' . $cleanFile,
                            __DIR__ . '/../uploads/' . $cleanFile
                        ];
                        foreach ($possiblePaths as $path) {
                            if (file_exists($path)) {
                                @unlink($path);
                            }
                        }
                    }
                }
            }

            $logAction = "Menghapus properti kos: $kosName (Alasan: $reasonText)";
            $msgType = 'deleted';
        }

        // Catat otomatis ke audit_logs jika tabel tersedia
        try {
            $stmtLog = $pdo->prepare("INSERT INTO audit_logs (user_id, role, action, ip_address) VALUES (?, 'admin', ?, ?)");
            $stmtLog->execute([$_SESSION['admin_id'], $logAction, $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0']);
        } catch (Exception $e) {
            // Abaikan jika tabel audit_logs tidak digunakan
        }

        $redirectType = $_POST['current_type'] ?? 'Semua';
        $redirectStatus = $_POST['current_status'] ?? 'Semua';
        $redirectQuery = trim($_POST['current_q'] ?? '');
        $redirectUrl = "categories.php?type=" . urlencode($redirectType) . "&status=" . urlencode($redirectStatus);
        if ($redirectQuery !== '') {
            $redirectUrl .= "&q=" . urlencode($redirectQuery);
        }
        $redirectUrl .= "&msg=" . $msgType;

        header("Location: " . $redirectUrl);
        exit;
    }
}

// 1. Tangkap parameter filter kategori, status validasi, & kata kunci pencarian dari URL
$filter = $_GET['type'] ?? 'Semua';
$statusFilter = $_GET['status'] ?? 'Semua';
$search = trim($_GET['q'] ?? '');
$valid_types = ['Putra', 'Putri', 'Campur'];
$valid_statuses = ['Pending', 'Approved', 'Rejected'];

// 2. Susun Query berdasarkan filter kolom k.type, k.approval_status, & pencarian
$whereClauses = ["1=1"];
$params = [];
if (in_array($filter, $valid_types)) {
    $whereClauses[] = "k.type = :type";
    $params[':type'] = $filter;
}
if (in_array($statusFilter, $valid_statuses)) {
    $whereClauses[] = "k.approval_status = :approval_status";
    $params[':approval_status'] = $statusFilter;
}
if ($search !== '') {
    $whereClauses[] = "(k.name LIKE :q OR k.address LIKE :q OR u.name LIKE :q OR u.phone LIKE :q)";
    $params[':q'] = '%' . $search . '%';
}
$where = implode(" AND ", $whereClauses);

// Hitung jumlah pengajuan kos baru yang menunggu validasi admin
$pendingCount = (int)$pdo->query("SELECT COUNT(id) FROM kos WHERE approval_status = 'Pending'")->fetchColumn();

// 3. Ambil data dari tabel `kos` (Relasi langsung ke tabel `users` untuk mengambil nama pemilik)
$stmt = $pdo->prepare("
    SELECT k.*, u.name as seller_name, u.phone as seller_phone
    FROM kos k 
    LEFT JOIN users u ON k.seller_id = u.id 
    WHERE $where 
    ORDER BY FIELD(k.approval_status, 'Pending', 'Approved', 'Rejected'), k.created_at DESC
");
$stmt->execute($params);
$kos_list = $stmt->fetchAll();

function resolveAdminImg($img_db) {
    if (empty($img_db)) return 'https://via.placeholder.com/150?text=No+Image';
    if (strpos($img_db, 'http') === 0) {
        return $img_db;
    }

    $normalized = ltrim(str_replace('\\', '/', trim($img_db)), '/');
    $clean_filename = basename($normalized);

    $candidates = [
        '../nemukos1/uploads/' . $clean_filename,
        '../' . $normalized,
        '../nemukos1/' . $normalized,
        '../uploads/' . $clean_filename,
    ];

    foreach ($candidates as $relPath) {
        if (file_exists(__DIR__ . '/' . $relPath)) {
            return $relPath;
        }
    }

    return '../nemukos1/uploads/' . $clean_filename;
}

$searchQueryParam = $search !== '' ? '&q=' . urlencode($search) : '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kategori Kos - Admin NemuKos</title>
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
            <a href="index.php" class="block px-4 py-3 hover:bg-gray-800 rounded-xl font-bold text-sm text-gray-300 transition"><i class="fa-solid fa-chart-pie mr-2 w-5"></i> Analitik</a>
            <a href="users.php" class="block px-4 py-3 hover:bg-gray-800 rounded-xl font-bold text-sm text-gray-300 transition"><i class="fa-solid fa-users-gear mr-2 w-5"></i> Pengguna</a>
            <a href="transactions.php" class="block px-4 py-3 hover:bg-gray-800 rounded-xl font-bold text-sm text-gray-300 transition"><i class="fa-solid fa-money-bill-transfer mr-2 w-5"></i> Transaksi</a>
            <a href="categories.php" class="block px-4 py-3 bg-orange-600 rounded-xl font-bold text-sm shadow flex items-center justify-between">
                <span><i class="fa-solid fa-layer-group mr-2 w-5"></i> Kategori Kos</span>
                <?php if ($pendingCount > 0): ?>
                    <span class="bg-white text-orange-600 text-[10px] font-black px-2 py-0.5 rounded-full"><?= $pendingCount ?></span>
                <?php endif; ?>
            </a>
        </nav>
        <div class="p-4 border-t border-gray-800">
            <a href="logout.php" class="block w-full text-center px-4 py-2.5 bg-red-600 hover:bg-red-700 rounded-xl font-bold text-sm transition">Logout</a>
        </div>
    </aside>

    <!-- Konten Utama -->
    <main class="flex-1 p-6 md:p-10 overflow-y-auto">
        <h1 class="text-2xl font-black text-gray-900 mb-1">Daftar & Kategori Kos</h1>
        <p class="text-sm text-gray-500 mb-6">Filter, kelola, dan pantau seluruh properti kos yang didaftarkan oleh mitra.</p>

        <?php if (isset($_GET['msg'])): ?>
            <?php if ($_GET['msg'] === 'approved'): ?>
                <div class="bg-green-50 border border-green-200 text-green-800 px-4 py-3 rounded-2xl text-xs font-bold mb-6 flex items-center justify-between">
                    <span><i class="fa-solid fa-circle-check text-green-600 mr-2"></i> Kos berhasil divalidasi dan otomatis ditayangkan di web pembeli maupun penjual.</span>
                    <button onclick="this.parentElement.remove()" class="text-green-600 hover:text-green-800"><i class="fa-solid fa-xmark"></i></button>
                </div>
            <?php elseif ($_GET['msg'] === 'rejected'): ?>
                <div class="bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-2xl text-xs font-bold mb-6 flex items-center justify-between">
                    <span><i class="fa-solid fa-circle-xmark text-red-600 mr-2"></i> Pengajuan kos ditolak, tersimpan di bagian Ditolak beserta keterangannya, dan tidak ditampilkan di katalog penyewaan.</span>
                    <button onclick="this.parentElement.remove()" class="text-red-600 hover:text-red-800"><i class="fa-solid fa-xmark"></i></button>
                </div>
            <?php elseif ($_GET['msg'] === 'deleted'): ?>
                <div class="bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-2xl text-xs font-bold mb-6 flex items-center justify-between">
                    <span><i class="fa-solid fa-trash text-red-600 mr-2"></i> Properti kos berhasil dihapus dari database dan tercatat dalam log aktivitas admin.</span>
                    <button onclick="this.parentElement.remove()" class="text-red-600 hover:text-red-800"><i class="fa-solid fa-xmark"></i></button>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <!-- Pencarian Properti Kos -->
        <form method="GET" class="mb-6 flex flex-wrap items-center gap-2">
            <input type="hidden" name="type" value="<?= htmlspecialchars($filter) ?>">
            <input type="hidden" name="status" value="<?= htmlspecialchars($statusFilter) ?>">
            <div class="relative flex-1 min-w-[260px] max-w-md">
                <i class="fa-solid fa-search absolute left-4 top-3.5 text-gray-400 text-xs"></i>
                <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Cari nama kos, alamat, atau nama/no. WA mitra..." class="w-full pl-10 pr-4 py-2.5 bg-white rounded-xl border border-gray-200 text-xs font-medium text-gray-800 focus:outline-none focus:ring-2 focus:ring-orange-500">
            </div>
            <button type="submit" class="px-4 py-2.5 bg-orange-600 hover:bg-orange-700 text-white rounded-xl text-xs font-bold shadow-sm transition cursor-pointer">
                Cari
            </button>
            <?php if ($search !== ''): ?>
                <a href="?type=<?= urlencode($filter) ?>&status=<?= urlencode($statusFilter) ?>" class="px-3.5 py-2.5 bg-white hover:bg-gray-100 border border-gray-200 text-gray-600 rounded-xl text-xs font-bold transition">
                    <i class="fa-solid fa-xmark mr-1"></i> Reset
                </a>
            <?php endif; ?>
        </form>
        
        <!-- Filter Kategori (Navigasi Tab) & Filter Status Kelola Kos -->
        <div class="flex flex-wrap items-center justify-between border-b border-gray-200 mb-6 gap-4">
            <div class="flex space-x-6">
                <a href="?type=Semua&status=<?= urlencode($statusFilter) . $searchQueryParam ?>" class="pb-3 text-sm font-bold <?= $filter == 'Semua' ? 'text-orange-600 border-b-2 border-orange-600' : 'text-gray-400 hover:text-gray-700' ?>">Semua Kos</a>
                <a href="?type=Putra&status=<?= urlencode($statusFilter) . $searchQueryParam ?>" class="pb-3 text-sm font-bold <?= $filter == 'Putra' ? 'text-orange-600 border-b-2 border-orange-600' : 'text-gray-400 hover:text-gray-700' ?>">Kos Putra</a>
                <a href="?type=Putri&status=<?= urlencode($statusFilter) . $searchQueryParam ?>" class="pb-3 text-sm font-bold <?= $filter == 'Putri' ? 'text-orange-600 border-b-2 border-orange-600' : 'text-gray-400 hover:text-gray-700' ?>">Kos Putri</a>
                <a href="?type=Campur&status=<?= urlencode($statusFilter) . $searchQueryParam ?>" class="pb-3 text-sm font-bold <?= $filter == 'Campur' ? 'text-orange-600 border-b-2 border-orange-600' : 'text-gray-400 hover:text-gray-700' ?>">Kos Campur</a>
            </div>

            <div class="flex flex-wrap items-center gap-2 pb-2">
                <a href="?type=<?= urlencode($filter) ?>&status=Semua<?= $searchQueryParam ?>" class="px-3 py-1.5 rounded-xl text-xs font-bold transition <?= $statusFilter === 'Semua' ? 'bg-gray-900 text-white' : 'bg-white border border-gray-200 text-gray-600 hover:bg-gray-100' ?>">
                    Semua Status
                </a>
                <a href="?type=<?= urlencode($filter) ?>&status=Pending<?= $searchQueryParam ?>" class="px-3 py-1.5 rounded-xl text-xs font-bold transition flex items-center gap-1.5 <?= $statusFilter === 'Pending' ? 'bg-amber-500 text-white' : 'bg-amber-50 border border-amber-200 text-amber-700 hover:bg-amber-100' ?>">
                    <i class="fa-solid fa-clock"></i> Menunggu Validasi
                    <?php if ($pendingCount > 0): ?>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black <?= $statusFilter === 'Pending' ? 'bg-white text-amber-600' : 'bg-amber-500 text-white' ?>"><?= $pendingCount ?></span>
                    <?php endif; ?>
                </a>
                <a href="?type=<?= urlencode($filter) ?>&status=Approved<?= $searchQueryParam ?>" class="px-3 py-1.5 rounded-xl text-xs font-bold transition <?= $statusFilter === 'Approved' ? 'bg-green-600 text-white' : 'bg-green-50 border border-green-200 text-green-700 hover:bg-green-100' ?>">
                    <i class="fa-solid fa-check"></i> Disetujui
                </a>
                <a href="?type=<?= urlencode($filter) ?>&status=Rejected<?= $searchQueryParam ?>" class="px-3 py-1.5 rounded-xl text-xs font-bold transition <?= $statusFilter === 'Rejected' ? 'bg-red-600 text-white' : 'bg-red-50 border border-red-200 text-red-700 hover:bg-red-100' ?>">
                    <i class="fa-solid fa-xmark"></i> Ditolak
                </a>
            </div>
        </div>

        <!-- Tabel Properti Kos berdasarkan Kategori -->
        <div class="bg-white rounded-3xl shadow-sm border border-gray-200 overflow-x-auto">
            <table class="w-full text-left text-sm whitespace-nowrap">
                <thead class="bg-gray-50 text-gray-500 font-bold uppercase text-[10px] border-b border-gray-200">
                    <tr>
                        <th class="px-6 py-4">Foto & Data Properti</th>
                        <th class="px-6 py-4">Kategori Tipe</th>
                        <th class="px-6 py-4">Mitra / Pemilik</th>
                        <th class="px-6 py-4">Ketersediaan & Harga</th>
                        <th class="px-6 py-4">Status Kelayakan</th>
                        <th class="px-6 py-4 text-right">Kelola Kos</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php if(count($kos_list) === 0): ?>
                        <tr>
                            <td colspan="6" class="text-center py-10 text-gray-400">
                                <?= $search !== '' ? 'Tidak ditemukan properti kos untuk kata kunci "' . htmlspecialchars($search) . '".' : 'Belum ada properti kos untuk kategori ini.' ?>
                            </td>
                        </tr>
                    <?php endif; ?>

                    <?php foreach($kos_list as $k): ?>
                    <?php 
                        $imgSrc = resolveAdminImg($k['main_img']);
                        $subImg1Src = resolveAdminImg($k['sub_img1']);
                        $subImg2Src = resolveAdminImg($k['sub_img2']);
                        $approvalStatus = $k['approval_status'] ?? 'Approved';

                        $inspectData = [
                            'id' => $k['id'],
                            'name' => $k['name'],
                            'type' => $k['type'],
                            'price' => number_format($k['price'], 0, ',', '.'),
                            'address' => $k['address'],
                            'area_lokasi' => $k['area_lokasi'] ?? '-',
                            'total_rooms' => $k['total_rooms'],
                            'available_rooms' => $k['available_rooms'],
                            'description' => $k['description'] ?? '-',
                            'facilities' => $k['facilities'] ?? '-',
                            'rules' => $k['rules'] ?? '-',
                            'seller_name' => $k['seller_name'] ?? ($k['owner'] ?? 'Mitra'),
                            'seller_phone' => $k['seller_phone'] ?? '-',
                            'main_img' => $imgSrc,
                            'sub_img1' => $subImg1Src,
                            'sub_img2' => $subImg2Src,
                            'approval_status' => $approvalStatus,
                            'reject_reason' => $k['reject_reason'] ?? ''
                        ];
                    ?>
                    <tr class="hover:bg-gray-50 transition <?= $approvalStatus === 'Pending' ? 'bg-amber-50/40' : '' ?>">
                        <td class="px-6 py-4 flex items-center gap-4">
                            <img src="<?= htmlspecialchars($imgSrc); ?>" alt="Foto Kos" class="w-14 h-14 rounded-xl object-cover border border-gray-200 shadow-sm" onerror="this.src='https://via.placeholder.com/150?text=No+Image'">
                            <div>
                                <p class="font-bold text-gray-900"><?= htmlspecialchars($k['name']); ?></p>
                                <p class="text-[10px] text-gray-500 w-48 md:w-64 truncate mt-0.5" title="<?= htmlspecialchars($k['address']); ?>">
                                    <i class="fa-solid fa-location-dot"></i> <?= htmlspecialchars($k['address']); ?>
                                </p>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <?php 
                                $bgBadge = 'bg-gray-100 text-gray-700';
                                if($k['type'] == 'Putra') $bgBadge = 'bg-blue-100 text-blue-700';
                                if($k['type'] == 'Putri') $bgBadge = 'bg-pink-100 text-pink-700';
                                if($k['type'] == 'Campur') $bgBadge = 'bg-purple-100 text-purple-700';
                            ?>
                            <span class="px-3 py-1 rounded-md text-[10px] font-bold <?= $bgBadge; ?> uppercase">
                                <?= htmlspecialchars($k['type']); ?>
                            </span>
                        </td>
                        <td class="px-6 py-4">
                            <p class="font-bold text-gray-800 text-xs flex items-center gap-1.5">
                                <i class="fa-solid fa-user-tie text-gray-400"></i> <?= htmlspecialchars($k['seller_name'] ?? 'Mitra Dihapus'); ?>
                            </p>
                            <p class="text-[10px] font-semibold text-gray-500 mt-1">
                                <i class="fa-brands fa-whatsapp text-green-500"></i> <?= htmlspecialchars($k['seller_phone'] ?? '-'); ?>
                            </p>
                        </td>
                        <td class="px-6 py-4">
                            <p class="font-black text-orange-600 text-sm">Rp <?= number_format($k['price'], 0, ',', '.'); ?> <span class="text-[10px] text-gray-400 font-normal">/ bln</span></p>
                            <div class="mt-1 flex items-center gap-2">
                                <p class="text-[10px] font-bold text-gray-500">
                                    Sisa: <span class="<?= $k['available_rooms'] > 0 ? 'text-green-600' : 'text-red-600' ?>"><?= $k['available_rooms'] ?></span> / <?= $k['total_rooms'] ?>
                                </p>
                                <?php if($k['available_rooms'] == 0): ?>
                                    <span class="bg-red-100 text-red-600 px-1.5 py-0.5 rounded text-[8px] font-bold uppercase">Penuh</span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <?php if ($approvalStatus === 'Approved'): ?>
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-green-100 text-green-700">
                                    <i class="fa-solid fa-circle-check"></i> Layak / Tayang
                                </span>
                            <?php elseif ($approvalStatus === 'Rejected'): ?>
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-red-100 text-red-700">
                                    <i class="fa-solid fa-circle-xmark"></i> Ditolak
                                </span>
                                <?php if (!empty($k['reject_reason'])): ?>
                                    <p class="text-[10px] text-red-600 mt-1 max-w-[220px] whitespace-normal leading-snug" title="<?= htmlspecialchars($k['reject_reason']); ?>">
                                        <span class="font-bold">Alasan:</span> <?= htmlspecialchars($k['reject_reason']); ?>
                                    </p>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">
                                    <i class="fa-solid fa-clock"></i> Menunggu Cek
                                </span>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <div class="inline-flex items-center justify-end gap-1.5">
                                <button type="button" onclick='openInspectModal(<?= htmlspecialchars(json_encode($inspectData), ENT_QUOTES, "UTF-8"); ?>)' class="bg-gray-100 hover:bg-gray-200 text-gray-800 px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer" title="Cek Detail & Kelayakan Kos">
                                    <i class="fa-solid fa-eye mr-1"></i> Cek
                                </button>

                                <?php if ($approvalStatus === 'Pending'): ?>
                                    <form method="POST" class="inline" onsubmit="return confirm('Validasi dan terima kos ini agar otomatis tampil dan disewakan di web pembeli & penjual?');">
                                        <input type="hidden" name="kos_id" value="<?= $k['id']; ?>">
                                        <input type="hidden" name="manage_kos_action" value="approve">
                                        <input type="hidden" name="current_type" value="<?= htmlspecialchars($filter); ?>">
                                        <input type="hidden" name="current_status" value="<?= htmlspecialchars($statusFilter); ?>">
                                        <input type="hidden" name="current_q" value="<?= htmlspecialchars($search); ?>">
                                        <button type="submit" class="bg-green-600 hover:bg-green-700 text-white px-3 py-1.5 rounded-xl text-xs font-bold transition shadow-sm cursor-pointer">
                                            <i class="fa-solid fa-check mr-1"></i> Terima
                                        </button>
                                    </form>
                                    <button type="button" onclick="openRejectModal(<?= $k['id']; ?>, '<?= htmlspecialchars(addslashes($k['name'])); ?>', 'reject')" class="bg-red-50 hover:bg-red-600 text-red-600 hover:text-white px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer">
                                        <i class="fa-solid fa-xmark mr-1"></i> Tolak
                                    </button>
                                <?php else: ?>
                                    <button type="button" onclick="openRejectModal(<?= $k['id']; ?>, '<?= htmlspecialchars(addslashes($k['name'])); ?>', 'delete')" class="bg-red-50 hover:bg-red-600 text-red-600 hover:text-white px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer">
                                        <i class="fa-solid fa-trash mr-1"></i> Hapus
                                    </button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>

    <!-- MODAL PENGECEKAN KELAYAKAN KOS -->
    <div id="modalInspectKos" class="fixed inset-0 bg-black/60 hidden items-center justify-center z-50 p-4">
        <div class="bg-white rounded-3xl w-full max-w-2xl max-h-[90vh] overflow-y-auto p-6 md:p-8 shadow-2xl space-y-6">
            <div class="flex items-start justify-between border-b border-gray-100 pb-4">
                <div>
                    <span id="inspBadgeStatus" class="inline-block px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase mb-1"></span>
                    <h3 id="inspName" class="text-xl font-black text-gray-900"></h3>
                    <p id="inspAddress" class="text-xs text-gray-500 mt-0.5"></p>
                </div>
                <button type="button" onclick="closeInspectModal()" class="text-gray-400 hover:text-gray-700 text-lg p-1 cursor-pointer">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="grid grid-cols-3 gap-3">
                <img id="inspMainImg" src="" onerror="this.src='https://via.placeholder.com/300?text=Foto+Utama'" class="w-full h-32 object-cover rounded-2xl border border-gray-200">
                <img id="inspSubImg1" src="" onerror="this.src='https://via.placeholder.com/300?text=Foto+2'" class="w-full h-32 object-cover rounded-2xl border border-gray-200">
                <img id="inspSubImg2" src="" onerror="this.src='https://via.placeholder.com/300?text=Foto+3'" class="w-full h-32 object-cover rounded-2xl border border-gray-200">
            </div>

            <div class="grid grid-cols-2 md:grid-cols-4 gap-3 bg-gray-50 p-4 rounded-2xl border border-gray-200 text-xs">
                <div>
                    <p class="text-[10px] text-gray-400 font-bold uppercase">Kategori</p>
                    <p id="inspType" class="font-bold text-gray-900 mt-0.5"></p>
                </div>
                <div>
                    <p class="text-[10px] text-gray-400 font-bold uppercase">Harga Sewa</p>
                    <p id="inspPrice" class="font-black text-orange-600 mt-0.5"></p>
                </div>
                <div>
                    <p class="text-[10px] text-gray-400 font-bold uppercase">Kapasitas Kamar</p>
                    <p id="inspRooms" class="font-bold text-gray-900 mt-0.5"></p>
                </div>
                <div>
                    <p class="text-[10px] text-gray-400 font-bold uppercase">Pemilik / Mitra</p>
                    <p id="inspSeller" class="font-bold text-gray-900 mt-0.5"></p>
                </div>
            </div>

            <div class="space-y-3 text-xs">
                <div>
                    <p class="font-bold text-gray-700 uppercase text-[10px] mb-1">Deskripsi Kos</p>
                    <p id="inspDesc" class="text-gray-600 bg-gray-50 p-3 rounded-xl border border-gray-100 leading-relaxed"></p>
                </div>
                <div>
                    <p class="font-bold text-gray-700 uppercase text-[10px] mb-1">Fasilitas</p>
                    <p id="inspFacilities" class="text-gray-600 bg-gray-50 p-3 rounded-xl border border-gray-100"></p>
                </div>
                <div>
                    <p class="font-bold text-gray-700 uppercase text-[10px] mb-1">Tata Tertib Kos</p>
                    <p id="inspRules" class="text-gray-600 bg-gray-50 p-3 rounded-xl border border-gray-100"></p>
                </div>
                <div id="inspRejectBox" class="hidden bg-red-50 border border-red-200 p-3 rounded-xl text-red-700">
                    <p class="font-bold text-[10px] uppercase">Alasan Penolakan:</p>
                    <p id="inspRejectReason" class="mt-0.5 font-medium"></p>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-2 pt-4 border-t border-gray-100">
                <button type="button" onclick="closeInspectModal()" class="px-4 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-bold cursor-pointer">Tutup</button>
                <button type="button" id="inspBtnReject" class="px-4 py-2.5 bg-red-50 hover:bg-red-600 text-red-600 hover:text-white rounded-xl text-xs font-bold transition cursor-pointer">
                    <i class="fa-solid fa-xmark mr-1"></i> Tolak Kos
                </button>
                <form method="POST" id="inspFormApprove" class="inline">
                    <input type="hidden" name="kos_id" id="inspApproveId" value="">
                    <input type="hidden" name="manage_kos_action" value="approve">
                    <input type="hidden" name="current_type" value="<?= htmlspecialchars($filter); ?>">
                    <input type="hidden" name="current_status" value="<?= htmlspecialchars($statusFilter); ?>">
                    <input type="hidden" name="current_q" value="<?= htmlspecialchars($search); ?>">
                    <button type="submit" class="px-5 py-2.5 bg-green-600 hover:bg-green-700 text-white rounded-xl text-xs font-bold shadow transition cursor-pointer">
                        <i class="fa-solid fa-check mr-1"></i> Validasi & Terima Kos
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL ALASAN PENOLAKAN / PENGHAPUSAN KOS -->
    <div id="modalRejectKos" class="fixed inset-0 bg-black/60 hidden items-center justify-center z-50 p-4">
        <div class="bg-white rounded-3xl w-full max-w-md p-6 shadow-2xl space-y-4">
            <h3 id="modalRejectTitle" class="text-lg font-black text-gray-900">Tolak Pengajuan Kos</h3>
            <p id="modalRejectDesc" class="text-xs text-gray-500">Kos <strong id="rejectKosTitle" class="text-gray-800"></strong> tidak akan ditampilkan atau disewakan ke pembeli.</p>
            <form method="POST" class="space-y-4">
                <input type="hidden" name="kos_id" id="rejectKosId" value="">
                <input type="hidden" name="manage_kos_action" id="rejectActionMode" value="reject">
                <input type="hidden" name="current_type" value="<?= htmlspecialchars($filter); ?>">
                <input type="hidden" name="current_status" value="<?= htmlspecialchars($statusFilter); ?>">
                <input type="hidden" name="current_q" value="<?= htmlspecialchars($search); ?>">
                <div>
                    <label id="rejectReasonLabel" class="block text-xs font-bold text-gray-700 mb-1">Alasan Penolakan (Ditampilkan di Bagian Ditolak)</label>
                    <textarea name="reject_reason" id="rejectReasonTextarea" rows="3" required placeholder="Contoh: Foto kamar kurang jelas, alamat tidak valid, atau melanggar ketentuan..." class="w-full bg-gray-50 border border-gray-200 rounded-xl p-3 text-xs focus:outline-none focus:ring-2 focus:ring-red-500"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" onclick="closeRejectModal()" class="px-4 py-2 bg-gray-100 rounded-xl text-xs font-bold text-gray-600 cursor-pointer">Batal</button>
                    <button type="submit" id="rejectSubmitBtn" class="px-4 py-2 bg-red-600 hover:bg-red-700 text-white rounded-xl text-xs font-bold shadow cursor-pointer">Konfirmasi Tolak</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openInspectModal(data) {
            document.getElementById('inspName').innerText = data.name;
            document.getElementById('inspAddress').innerText = data.address + ' (' + data.area_lokasi + ')';
            document.getElementById('inspMainImg').src = data.main_img;
            document.getElementById('inspSubImg1').src = data.sub_img1;
            document.getElementById('inspSubImg2').src = data.sub_img2;
            document.getElementById('inspType').innerText = 'Kos ' + data.type;
            document.getElementById('inspPrice').innerText = 'Rp ' + data.price + ' / bln';
            document.getElementById('inspRooms').innerText = data.available_rooms + ' Kosong / ' + data.total_rooms + ' Total';
            document.getElementById('inspSeller').innerText = data.seller_name + ' (' + data.seller_phone + ')';
            document.getElementById('inspDesc').innerText = data.description;
            document.getElementById('inspFacilities').innerText = data.facilities;
            document.getElementById('inspRules').innerText = data.rules;
            document.getElementById('inspApproveId').value = data.id;

            const badge = document.getElementById('inspBadgeStatus');
            const approveForm = document.getElementById('inspFormApprove');
            const actionBtn = document.getElementById('inspBtnReject');

            if (data.approval_status === 'Approved') {
                badge.className = 'inline-block px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase mb-1 bg-green-100 text-green-700';
                badge.innerText = 'Tervalidasi / Layak Sewa';
                approveForm.classList.add('hidden');
                actionBtn.innerHTML = '<i class="fa-solid fa-trash mr-1"></i> Hapus Kos';
                actionBtn.onclick = function() {
                    closeInspectModal();
                    openRejectModal(data.id, data.name, 'delete');
                };
            } else if (data.approval_status === 'Rejected') {
                badge.className = 'inline-block px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase mb-1 bg-red-100 text-red-700';
                badge.innerText = 'Ditolak Admin';
                approveForm.classList.add('hidden');
                actionBtn.innerHTML = '<i class="fa-solid fa-trash mr-1"></i> Hapus Kos';
                actionBtn.onclick = function() {
                    closeInspectModal();
                    openRejectModal(data.id, data.name, 'delete');
                };
            } else {
                badge.className = 'inline-block px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase mb-1 bg-amber-100 text-amber-800';
                badge.innerText = 'Menunggu Validasi Admin';
                approveForm.classList.remove('hidden');
                actionBtn.innerHTML = '<i class="fa-solid fa-xmark mr-1"></i> Tolak Kos';
                actionBtn.onclick = function() {
                    closeInspectModal();
                    openRejectModal(data.id, data.name, 'reject');
                };
            }

            const rejectBox = document.getElementById('inspRejectBox');
            if (data.approval_status === 'Rejected' && data.reject_reason) {
                rejectBox.classList.remove('hidden');
                document.getElementById('inspRejectReason').innerText = data.reject_reason;
            } else {
                rejectBox.classList.add('hidden');
            }

            const modal = document.getElementById('modalInspectKos');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeInspectModal() {
            const modal = document.getElementById('modalInspectKos');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        function openRejectModal(id, name, mode = 'reject') {
            document.getElementById('rejectKosId').value = id;
            document.getElementById('rejectActionMode').value = mode;
            document.getElementById('rejectReasonTextarea').value = '';

            const titleEl = document.getElementById('modalRejectTitle');
            const descEl = document.getElementById('modalRejectDesc');
            const labelEl = document.getElementById('rejectReasonLabel');
            const btnEl = document.getElementById('rejectSubmitBtn');

            if (mode === 'delete') {
                titleEl.innerText = 'Hapus Properti Kos';
                descEl.innerHTML = 'Kos <strong class="text-gray-800">' + name + '</strong> akan dihapus permanen dari database dan katalog penyewaan. Silakan berikan alasan penghapusannya.';
                labelEl.innerText = 'Alasan Penghapusan (Wajib Diisi)';
                btnEl.innerText = 'Konfirmasi Hapus Kos';
            } else {
                titleEl.innerText = 'Tolak Pengajuan Kos';
                descEl.innerHTML = 'Kos <strong class="text-gray-800">' + name + '</strong> akan ditolak dan muncul di bagian Ditolak beserta keterangan alasannya.';
                labelEl.innerText = 'Alasan Penolakan (Ditampilkan di Bagian Ditolak)';
                btnEl.innerText = 'Konfirmasi Tolak';
            }

            const modal = document.getElementById('modalRejectKos');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeRejectModal() {
            const modal = document.getElementById('modalRejectKos');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }
    </script>
</body>
</html>