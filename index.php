<?php
session_start();
require_once 'koneksi.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

// Ambil pengaturan biaya layanan aplikasi (default Rp 3.000 jika tabel settings belum ada)
$feeApi = 3000;
try {
    $stmtFee = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'fee_api'");
    $feeResult = $stmtFee->fetchColumn();
    if ($feeResult !== false && $feeResult !== '') {
        $feeApi = (int)$feeResult;
    }
} catch (Exception $e) {
    $feeApi = 3000;
}

// 1. Total Omzet Bersih Platform & Total Pendapatan Seluruh Mitra Kos (Hanya transaksi berhasil & sudah cair)
$stmtSales = $pdo->query("
    SELECT 
        COUNT(b.id) as total_orders,
        COALESCE(SUM(p.amount), 0) as total_bruto,
        COALESCE(SUM(p.amount - GREATEST(p.amount - $feeApi, 0)), 0) as total_omzet_bersih,
        COALESCE(SUM(GREATEST(p.amount - $feeApi, 0)), 0) as total_pendapatan_mitra
    FROM bookings b
    JOIN payments p ON b.id = p.booking_id
    WHERE p.payment_status = 'Paid'
      AND b.escrow_status = 'Released'
      AND b.status NOT IN ('Cancelled', 'Pending_Payment')
");
$salesData = $stmtSales->fetch();
$totalOrders = (int)($salesData['total_orders'] ?? 0);
$totalBruto = (float)($salesData['total_bruto'] ?? 0);
$totalOmzetBersih = (float)($salesData['total_omzet_bersih'] ?? 0);
$totalPendapatanMitra = (float)($salesData['total_pendapatan_mitra'] ?? 0);

// 3. Rata-rata Harga Sewa Kos di Web Marketplace Kos (Kos Approved/Tayang)
$stmtAvgKos = $pdo->query("SELECT COALESCE(AVG(price), 0) as avg_price, COUNT(id) as total_kos_aktif FROM kos WHERE approval_status = 'Approved'");
$avgKosData = $stmtAvgKos->fetch();
$avgKosPrice = (float)($avgKosData['avg_price'] ?? 0);
$totalKosAktif = (int)($avgKosData['total_kos_aktif'] ?? 0);

// 4. Data untuk Infografis (Chart.js) - 7 Hari Terakhir (Hanya transaksi berhasil & cair)
$stmtChart = $pdo->query("
    SELECT DATE(p.payment_date) as tgl, COALESCE(SUM(p.amount), 0) as harian 
    FROM payments p
    JOIN bookings b ON p.booking_id = b.id
    WHERE p.payment_status = 'Paid'
      AND b.escrow_status = 'Released'
      AND b.status NOT IN ('Cancelled', 'Pending_Payment')
    GROUP BY DATE(p.payment_date) 
    ORDER BY tgl DESC LIMIT 7
");
$chartData = array_reverse($stmtChart->fetchAll());
$labels = [];
$dataPoints = [];
foreach ($chartData as $cd) {
    $labels[] = $cd['tgl'];
    $dataPoints[] = (float)$cd['harian'];
}

// 5. Klaster Pengguna (Pembeli/Mahasiswa vs Pemilik Kos/Mitra - tanpa Admin)
$stmtCluster = $pdo->query("
    SELECT 
        COALESCE(SUM(CASE WHEN role = 'student' THEN 1 ELSE 0 END), 0) as jml_pembeli,
        COALESCE(SUM(CASE WHEN role = 'seller' THEN 1 ELSE 0 END), 0) as jml_pemilik
    FROM users
");
$clusterData = $stmtCluster->fetch();
$jmlPembeli = (int)($clusterData['jml_pembeli'] ?? 0);
$jmlPemilik = (int)($clusterData['jml_pemilik'] ?? 0);
$totalCluster = $jmlPembeli + $jmlPemilik;
$persenPembeli = $totalCluster > 0 ? round(($jmlPembeli / $totalCluster) * 100, 1) : 0;
$persenPemilik = $totalCluster > 0 ? round(($jmlPemilik / $totalCluster) * 100, 1) : 0;

// 6. Kategori Kos Terfavorit (Putra, Putri, Campur) - Hanya transaksi berhasil & cair
$kategoriSewa = ['Putra' => 0, 'Putri' => 0, 'Campur' => 0];
$kategoriUnit = ['Putra' => 0, 'Putri' => 0, 'Campur' => 0];

$stmtKatSewa = $pdo->query("
    SELECT k.type, COUNT(b.id) as jumlah_sewa
    FROM bookings b
    JOIN payments p ON b.id = p.booking_id
    JOIN kos k ON b.kos_id = k.id
    WHERE p.payment_status = 'Paid'
      AND b.escrow_status = 'Released'
      AND b.status NOT IN ('Cancelled', 'Pending_Payment')
    GROUP BY k.type
");
foreach ($stmtKatSewa->fetchAll() as $row) {
    if (isset($kategoriSewa[$row['type']])) {
        $kategoriSewa[$row['type']] = (int)$row['jumlah_sewa'];
    }
}

$stmtKatUnit = $pdo->query("
    SELECT type, COUNT(id) as jumlah_unit
    FROM kos
    WHERE approval_status = 'Approved'
    GROUP BY type
");
foreach ($stmtKatUnit->fetchAll() as $row) {
    if (isset($kategoriUnit[$row['type']])) {
        $kategoriUnit[$row['type']] = (int)$row['jumlah_unit'];
    }
}

// Tentukan kategori paling favorit berdasarkan jumlah penyewaan berhasil tertinggi
$favoritKategori = 'Belum Ada';
$maxKatSewa = max($kategoriSewa);
if ($maxKatSewa > 0) {
    $favoritKategori = array_search($maxKatSewa, $kategoriSewa);
} elseif (max($kategoriUnit) > 0) {
    $favoritKategori = array_search(max($kategoriUnit), $kategoriUnit);
}

// 7. Top 5 Kos yang Paling Sering Disewakan (Hanya transaksi berhasil & sudah cair, yang 0 tidak ditampilkan)
$stmtTopKos = $pdo->query("
    SELECT 
        COALESCE(k.name, b.kos_name) as nama_kos,
        COALESCE(k.type, '-') as tipe_kos,
        COUNT(b.id) as total_disewa,
        COALESCE(SUM(p.amount), 0) as total_omzet_kos
    FROM bookings b
    JOIN payments p ON b.id = p.booking_id
    LEFT JOIN kos k ON b.kos_id = k.id
    WHERE p.payment_status = 'Paid'
      AND b.escrow_status = 'Released'
      AND b.status NOT IN ('Cancelled', 'Pending_Payment')
    GROUP BY COALESCE(k.id, b.kos_name), COALESCE(k.name, b.kos_name), k.type
    HAVING COUNT(b.id) > 0
    ORDER BY total_disewa DESC, total_omzet_kos DESC
    LIMIT 5
");
$topKosList = $stmtTopKos->fetchAll();
$maxKosSewa = count($topKosList) > 0 ? (int)$topKosList[0]['total_disewa'] : 0;

// 8. Top Pendapatan Mitra Kos (User Pemilik Kos dari transaksi berhasil & sudah cair)
$stmtTopMitra = $pdo->query("
    SELECT 
        u.id,
        u.name as nama_mitra,
        u.email as email_mitra,
        COUNT(b.id) as total_transaksi,
        COALESCE(SUM(GREATEST(p.amount - $feeApi, 0)), 0) as pendapatan_bersih
    FROM users u
    JOIN kos k ON u.id = k.seller_id
    JOIN bookings b ON k.id = b.kos_id
    JOIN payments p ON b.id = p.booking_id
    WHERE u.role = 'seller'
      AND p.payment_status = 'Paid'
      AND b.escrow_status = 'Released'
      AND b.status NOT IN ('Cancelled', 'Pending_Payment')
    GROUP BY u.id, u.name, u.email
    HAVING pendapatan_bersih > 0
    ORDER BY pendapatan_bersih DESC
    LIMIT 5
");
$topMitraList = $stmtTopMitra->fetchAll();
$maxMitraPendapatan = count($topMitraList) > 0 ? (float)$topMitraList[0]['pendapatan_bersih'] : 0;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin - NemuKos</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-gray-50 flex flex-col md:flex-row min-h-screen font-sans">

    <!-- Sidebar -->
    <aside class="w-full md:w-64 bg-gray-900 text-white flex flex-col md:min-h-screen">
        <div class="p-6 text-center border-b border-gray-800">
            <h2 class="text-2xl font-black">Nemu<span class="text-orange-500">Kos</span></h2>
            <p class="text-[10px] uppercase tracking-widest text-gray-400 mt-1">Admin Users</p>
        </div>
        <nav class="flex-1 p-4 space-y-2">
            <a href="index.php" class="block px-4 py-3 bg-orange-600 rounded-xl font-bold text-sm shadow"><i class="fa-solid fa-chart-pie mr-2"></i> Analitik Dashboard</a>
            <a href="users.php" class="block px-4 py-3 hover:bg-gray-800 rounded-xl font-bold text-sm text-gray-300 transition"><i class="fa-solid fa-users-gear mr-2"></i> Manajemen Pengguna</a>
            <a href="transactions.php" class="block px-4 py-3 hover:bg-gray-800 rounded-xl font-bold text-sm text-gray-300 transition"><i class="fa-solid fa-money-bill-transfer mr-2"></i> Monitoring Transaksi</a>
            <a href="categories.php" class="block px-4 py-3 hover:bg-gray-800 rounded-xl font-bold text-sm text-gray-300 transition"><i class="fa-solid fa-layer-group mr-2"></i> Kategori Kos</a>
        </nav>
        <div class="p-4 border-t border-gray-800">
            <a href="logout.php" class="block w-full text-center px-4 py-2.5 bg-red-600 hover:bg-red-700 rounded-xl font-bold text-sm transition">Logout</a>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="flex-1 p-6 md:p-10 overflow-y-auto">
        <header class="mb-8">
            <h1 class="text-2xl font-black text-gray-900">Infografis & Analitik</h1>
            <p class="text-sm text-gray-500">Ringkasan performa platform NemuKos berdasarkan transaksi berhasil.</p>
        </header>

        <!-- 1. Stats Cards (3 Metrik Utama) -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
            <div class="bg-white p-6 rounded-3xl shadow-sm border border-gray-200">
                <div class="flex items-center justify-between mb-1">
                    <p class="text-xs font-bold text-gray-400 uppercase tracking-wider">Total Omzet Bersih</p>
                    <span class="w-8 h-8 rounded-xl bg-orange-50 text-orange-600 flex items-center justify-center text-xs"><i class="fa-solid fa-chart-line"></i></span>
                </div>
                <h3 class="text-2xl font-black text-gray-900">Rp <?= number_format($totalOmzetBersih, 0, ',', '.'); ?></h3>
                <p class="text-[11px] text-gray-500 mt-1 font-medium">Untung bersih dari <?= number_format($totalOrders, 0, ',', '.'); ?> transaksi berhasil</p>
            </div>

            <div class="bg-white p-6 rounded-3xl shadow-sm border border-gray-200">
                <div class="flex items-center justify-between mb-1">
                    <p class="text-xs font-bold text-gray-400 uppercase tracking-wider">Total Pendapatan Mitra</p>
                    <span class="w-8 h-8 rounded-xl bg-green-50 text-green-600 flex items-center justify-center text-xs"><i class="fa-solid fa-wallet"></i></span>
                </div>
                <h3 class="text-2xl font-black text-green-600">Rp <?= number_format($totalPendapatanMitra, 0, ',', '.'); ?></h3>
                <p class="text-[11px] text-gray-500 mt-1 font-medium">Dari <?= number_format($totalOrders, 0, ',', '.'); ?> sewa berhasil & cair</p>
            </div>

            <div class="bg-white p-6 rounded-3xl shadow-sm border border-gray-200">
                <div class="flex items-center justify-between mb-1">
                    <p class="text-xs font-bold text-gray-400 uppercase tracking-wider">Rata-Rata Harga Kos</p>
                    <span class="w-8 h-8 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center text-xs"><i class="fa-solid fa-house-chimney"></i></span>
                </div>
                <h3 class="text-2xl font-black text-orange-600">Rp <?= number_format($avgKosPrice, 0, ',', '.'); ?></h3>
                <p class="text-[11px] text-gray-500 mt-1 font-medium">Dari <?= $totalKosAktif; ?> kos aktif &bull;</p>
            </div>
        </div>

        <!-- 2. Baris Infografis: Grafik Harian, Klaster Pengguna, & Kategori Kos Terfavorit -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 mb-8">
            <!-- Grafik Transaksi Harian (Fitur Awal) -->
            <div class="lg:col-span-5 bg-white p-6 rounded-3xl shadow-sm border border-gray-200 flex flex-col justify-between">
                <div>
                    <h3 class="font-bold text-gray-900 mb-1">Grafik Transaksi Harian</h3>
                    <p class="text-xs text-gray-400 mb-4">Pergerakan omzet transaksi berhasil & cair 7 hari aktif terakhir.</p>
                </div>
                <div class="relative h-56">
                    <canvas id="salesChart"></canvas>
                </div>
            </div>

            <!-- Klaster Pengguna -->
            <div class="lg:col-span-3 bg-white p-6 rounded-3xl shadow-sm border border-gray-200 flex flex-col justify-between">
                <div>
                    <h3 class="font-bold text-gray-900 mb-1">Klaster Pengguna</h3>
                    <p class="text-xs text-gray-400 mb-4">Perbandingan akun pembeli & pemilik kos.</p>
                </div>
                <div class="relative h-44 flex items-center justify-center">
                    <canvas id="clusterChart"></canvas>
                </div>
                <div class="mt-4 pt-3 border-t border-gray-100 space-y-2 text-xs">
                    <div class="flex items-center justify-between">
                        <span class="flex items-center gap-2 font-semibold text-gray-700">
                            <span class="w-2.5 h-2.5 rounded-full bg-blue-600 inline-block"></span> Pembeli (Mahasiswa)
                        </span>
                        <span class="font-black text-gray-900"> <span class="text-gray-400 font-normal">(<?= $persenPembeli; ?>%)</span></span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="flex items-center gap-2 font-semibold text-gray-700">
                            <span class="w-2.5 h-2.5 rounded-full bg-orange-500 inline-block"></span> Pemilik Kos (Mitra)
                        </span>
                        <span class="font-black text-gray-900"><span class="text-gray-400 font-normal">(<?= $persenPemilik; ?>%)</span></span>
                    </div>
                </div>
            </div>

            <!-- Kategori Kos Terfavorit -->
            <div class="lg:col-span-4 bg-white p-6 rounded-3xl shadow-sm border border-gray-200 flex flex-col justify-between">
                <div class="flex items-start justify-between gap-2 mb-3">
                    <div>
                        <h3 class="font-bold text-gray-900 mb-1">Kategori Kos Terfavorit</h3>
                        <p class="text-xs text-gray-400">Jumlah sewa berhasil berdasarkan tipe kos.</p>
                    </div>
                    <span class="px-2.5 py-1 rounded-xl bg-orange-50 text-orange-600 text-[11px] font-black whitespace-nowrap">
                        <i class="fa-solid fa-crown mr-1"></i> <?= htmlspecialchars($favoritKategori); ?>
                    </span>
                </div>
                <div class="relative h-44">
                    <canvas id="categoryChart"></canvas>
                </div>
                <div class="grid grid-cols-3 gap-2 mt-4 pt-3 border-t border-gray-100 text-center text-xs">
                    <div class="bg-blue-50/70 rounded-xl p-2">
                        <p class="text-[10px] font-bold text-blue-700 uppercase">Putra</p>
                        <p class="font-black text-gray-900 text-sm"><?= $kategoriSewa['Putra']; ?> <span class="text-[10px] font-normal text-gray-500">sewa</span></p>
                        <p class="text-[10px] text-gray-400"><?= $kategoriUnit['Putra']; ?> unit kos</p>
                    </div>
                    <div class="bg-pink-50/70 rounded-xl p-2">
                        <p class="text-[10px] font-bold text-pink-700 uppercase">Putri</p>
                        <p class="font-black text-gray-900 text-sm"><?= $kategoriSewa['Putri']; ?> <span class="text-[10px] font-normal text-gray-500">sewa</span></p>
                        <p class="text-[10px] text-gray-400"><?= $kategoriUnit['Putri']; ?> unit kos</p>
                    </div>
                    <div class="bg-purple-50/70 rounded-xl p-2">
                        <p class="text-[10px] font-bold text-purple-700 uppercase">Campur</p>
                        <p class="font-black text-gray-900 text-sm"><?= $kategoriSewa['Campur']; ?> <span class="text-[10px] font-normal text-gray-500">sewa</span></p>
                        <p class="text-[10px] text-gray-400"><?= $kategoriUnit['Campur']; ?> unit kos</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. Baris Peringkat: Top 5 Kos Paling Sering Disewakan & Top Pendapatan Mitra Kos -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- Top 5 Kos Paling Sering Disewakan (Hanya transaksi berhasil & sudah cair, yang 0 tidak ditampilkan) -->
            <div class="bg-white p-6 rounded-3xl shadow-sm border border-gray-200">
                <div class="flex items-center justify-between mb-5">
                    <div>
                        <h3 class="font-bold text-gray-900">Top 5 Kos Paling Sering Disewakan</h3>
                        <p class="text-xs text-gray-400">Transaksi sewa berhasil & dana sudah cair.</p>
                    </div>
                    <span class="px-2.5 py-1 bg-gray-100 text-gray-600 rounded-xl text-[11px] font-bold">
                        <?= count($topKosList); ?> Kos
                    </span>
                </div>

                <?php if (count($topKosList) === 0): ?>
                    <div class="text-center py-10 text-gray-400 text-xs">
                        Belum ada properti kos dengan transaksi berhasil yang sudah cair.
                    </div>
                <?php else: ?>
                    <div class="space-y-4">
                        <?php foreach ($topKosList as $idx => $tk): 
                            $barWidth = $maxKosSewa > 0 ? round(($tk['total_disewa'] / $maxKosSewa) * 100) : 0;
                            $badgeColor = 'bg-gray-100 text-gray-600';
                            if ($tk['tipe_kos'] === 'Putra') $badgeColor = 'bg-blue-100 text-blue-700';
                            elseif ($tk['tipe_kos'] === 'Putri') $badgeColor = 'bg-pink-100 text-pink-700';
                            elseif ($tk['tipe_kos'] === 'Campur') $badgeColor = 'bg-purple-100 text-purple-700';
                        ?>
                        <div>
                            <div class="flex items-center justify-between text-xs mb-1.5 gap-2">
                                <div class="flex items-center gap-2 min-w-0">
                                    <span class="w-5 h-5 rounded-full bg-orange-100 text-orange-600 font-black text-[10px] flex items-center justify-center shrink-0"><?= $idx + 1; ?></span>
                                    <span class="font-bold text-gray-900 truncate"><?= htmlspecialchars($tk['nama_kos']); ?></span>
                                    <?php if ($tk['tipe_kos'] !== '-'): ?>
                                        <span class="px-2 py-0.5 rounded text-[9px] font-bold uppercase shrink-0 <?= $badgeColor; ?>"><?= htmlspecialchars($tk['tipe_kos']); ?></span>
                                    <?php endif; ?>
                                </div>
                                <span class="font-black text-gray-900 whitespace-nowrap"><?= number_format($tk['total_disewa'], 0, ',', '.'); ?>x <span class="font-normal text-gray-400">disewa</span></span>
                            </div>
                            <div class="w-full bg-gray-100 rounded-full h-2.5 overflow-hidden">
                                <div class="bg-gradient-to-r from-blue-600 to-emerald-500 h-2.5 rounded-full transition-all duration-500" style="width: <?= $barWidth; ?>%"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Top Pendapatan Mitra Kos (User Pemilik Kos dari transaksi berhasil & cair) -->
            <div class="bg-white p-6 rounded-3xl shadow-sm border border-gray-200">
                <div class="flex items-center justify-between mb-5">
                    <div>
                        <h3 class="font-bold text-gray-900">Top Pendapatan Mitra Kos</h3>
                        <p class="text-xs text-gray-400">Pemilik kos dengan akumulasi pendapatan bersih berhasil & cair terbesar.</p>
                    </div>
                    <span class="px-2.5 py-1 bg-orange-50 text-orange-600 rounded-xl text-[11px] font-bold">
                        Top <?= count($topMitraList); ?> Mitra
                    </span>
                </div>

                <?php if (count($topMitraList) === 0): ?>
                    <div class="text-center py-10 text-gray-400 text-xs">
                        Belum ada pendapatan mitra kos yang tercatat dari transaksi berhasil.
                    </div>
                <?php else: ?>
                    <div class="space-y-4">
                        <?php foreach ($topMitraList as $idx => $tm): 
                            $mitraBarWidth = $maxMitraPendapatan > 0 ? round(($tm['pendapatan_bersih'] / $maxMitraPendapatan) * 100) : 0;
                        ?>
                        <div>
                            <div class="flex items-center justify-between text-xs mb-1.5 gap-3">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <div class="w-7 h-7 rounded-full bg-gray-900 text-white font-bold text-[11px] flex items-center justify-center shrink-0">
                                        <?= strtoupper(substr($tm['nama_mitra'], 0, 1)); ?>
                                    </div>
                                    <div class="min-w-0">
                                        <p class="font-bold text-gray-900 truncate"><?= htmlspecialchars($tm['nama_mitra']); ?></p>
                                        <p class="text-[10px] text-gray-400 truncate"><?= $tm['total_transaksi']; ?> sewa berhasil &bull; Sudah cair</p>
                                    </div>
                                </div>
                                <span class="font-black text-orange-600 whitespace-nowrap">Rp <?= number_format($tm['pendapatan_bersih'], 0, ',', '.'); ?></span>
                            </div>
                            <div class="w-full bg-gray-100 rounded-full h-2.5 overflow-hidden">
                                <div class="bg-gradient-to-r from-orange-500 to-amber-500 h-2.5 rounded-full transition-all duration-500" style="width: <?= $mitraBarWidth; ?>%"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <script>
        // 1. Grafik Transaksi Harian (Line Chart)
        const ctxSales = document.getElementById('salesChart').getContext('2d');
        new Chart(ctxSales, {
            type: 'line',
            data: {
                labels: <?= json_encode($labels); ?>,
                datasets: [{
                    label: 'Total Sales (Rp)',
                    data: <?= json_encode($dataPoints); ?>,
                    borderColor: '#ea580c',
                    backgroundColor: 'rgba(234, 88, 12, 0.1)',
                    borderWidth: 3,
                    fill: true,
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true } }
            }
        });

        // 2. Grafik Klaster Pengguna (Doughnut Chart)
        const ctxCluster = document.getElementById('clusterChart').getContext('2d');
        new Chart(ctxCluster, {
            type: 'doughnut',
            data: {
                labels: ['Pembeli (Mahasiswa)', 'Pemilik Kos (Mitra)'],
                datasets: [{
                    data: [<?= $jmlPembeli; ?>, <?= $jmlPemilik; ?>],
                    backgroundColor: ['#2563eb', '#f97316'],
                    borderWidth: 0,
                    hoverOffset: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '68%',
                plugins: { legend: { display: false } }
            }
        });

        // 3. Grafik Kategori Kos Terfavorit (Bar Chart)
        const ctxCategory = document.getElementById('categoryChart').getContext('2d');
        new Chart(ctxCategory, {
            type: 'bar',
            data: {
                labels: ['Putra', 'Putri', 'Campur'],
                datasets: [{
                    label: 'Jumlah Sewa Berhasil',
                    data: [<?= $kategoriSewa['Putra']; ?>, <?= $kategoriSewa['Putri']; ?>, <?= $kategoriSewa['Campur']; ?>],
                    backgroundColor: ['#3b82f6', '#ec4899', '#8b5cf6'],
                    borderRadius: 8,
                    barThickness: 32
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { precision: 0 }
                    },
                    x: { grid: { display: false } }
                }
            }
        });
    </script>
</body>
</html>