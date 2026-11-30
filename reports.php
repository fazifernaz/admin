<?php
session_start();
require_once 'koneksi.php';
if (!isset($_SESSION['admin_id'])) { header("Location: login.php"); exit; }

// Fitur Ekspor Data CSV
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=Laporan_Keuangan_NemuKos_' . date('Ymd') . '.csv');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['ID Transaksi', 'Tanggal', 'Penyewa', 'Kos', 'Metode Pembayaran', 'Status', 'Nominal (Rp)']);
    
    $stmt = $pdo->query("SELECT b.id, p.payment_date, b.user_email, b.kos_name, p.payment_method, p.payment_status, p.amount FROM bookings b JOIN payments p ON b.id = p.booking_id ORDER BY p.payment_date DESC");
    while ($row = $stmt->fetch()) {
        fputcsv($output, [$row['id'], $row['payment_date'], $row['user_email'], $row['kos_name'], $row['payment_method'], $row['payment_status'], $row['amount']]);
    }
    exit;
}

// Ambil Setting Biaya Layanan API (Default 3000 jika kosong di database)
$stmtFee = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'fee_api'");
$feeResult = $stmtFee->fetchColumn();
$feeApi = $feeResult ? (int)$feeResult : 3000;

// Tabel 1: Laporan Riwayat Transaksi Umum
$stmtReport = $pdo->query("
    SELECT b.id as booking_id, b.user_email, b.kos_name, p.payment_date, p.payment_method, p.amount 
    FROM bookings b 
    JOIN payments p ON b.id = p.booking_id 
    WHERE p.payment_status = 'Paid' 
    ORDER BY p.payment_date DESC
");
$reports = $stmtReport->fetchAll();

// Tabel 2: Statistik Kinerja Transaksi per Penjual/Mitra
$stmtSellerStats = $pdo->query("
    SELECT 
        u.name as seller_name,
        u.email as seller_email,
        COUNT(b.id) as total_transaksi,
        SUM(CASE WHEN p.payment_status = 'Paid' THEN 1 ELSE 0 END) as transaksi_sukses,
        SUM(CASE WHEN b.escrow_status = 'Refunded' THEN 1 ELSE 0 END) as transaksi_refund,
        SUM(CASE WHEN p.payment_status != 'Paid' THEN 1 ELSE 0 END) as transaksi_gagal_pending,
        SUM(CASE WHEN p.payment_status = 'Paid' THEN p.amount ELSE 0 END) as total_omzet_kotor
    FROM users u
    LEFT JOIN kos k ON u.id = k.seller_id
    LEFT JOIN bookings b ON k.id = b.kos_id
    LEFT JOIN payments p ON b.id = p.booking_id
    WHERE u.role = 'seller'
    GROUP BY u.id
    ORDER BY total_transaksi DESC
");
$sellerStats = $stmtSellerStats->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Keuangan - Admin NemuKos</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-gray-50 flex min-h-screen font-sans">
    <aside class="w-64 bg-gray-900 text-white min-h-screen flex flex-col">
        <div class="p-6 text-center border-b border-gray-800"><h2 class="text-2xl font-black">Nemu<span class="text-orange-500">Kos</span></h2></div>
        <nav class="flex-1 p-4 space-y-2">
            <a href="index.php" class="block px-4 py-3 hover:bg-gray-800 rounded-xl font-bold text-sm text-gray-300"><i class="fa-solid fa-chart-pie mr-2"></i> Analitik</a>
            <a href="users.php" class="block px-4 py-3 hover:bg-gray-800 rounded-xl font-bold text-sm text-gray-300"><i class="fa-solid fa-users-gear mr-2"></i> Pengguna</a>
            <a href="transactions.php" class="block px-4 py-3 hover:bg-gray-800 rounded-xl font-bold text-sm text-gray-300"><i class="fa-solid fa-money-bill-transfer mr-2"></i> Transaksi</a>
            <a href="categories.php" class="block px-4 py-3 hover:bg-gray-800 rounded-xl font-bold text-sm text-gray-300"><i class="fa-solid fa-layer-group mr-2"></i> Kategori Kos</a>
            <a href="reports.php" class="block px-4 py-3 bg-orange-600 rounded-xl font-bold text-sm shadow text-white"><i class="fa-solid fa-file-invoice-dollar mr-2"></i> Laporan</a>
            <a href="settings.php" class="block px-4 py-3 hover:bg-gray-800 rounded-xl font-bold text-sm text-gray-300"><i class="fa-solid fa-gear mr-2"></i> Pengaturan</a>
            <a href="audit_logs.php" class="block px-4 py-3 hover:bg-gray-800 rounded-xl font-bold text-sm text-gray-300"><i class="fa-solid fa-clock-rotate-left mr-2"></i> Audit Trail</a>
        </nav>
        <div class="p-4"><a href="logout.php" class="block w-full text-center px-4 py-2.5 bg-red-600 hover:bg-red-700 rounded-xl font-bold text-sm transition">Logout</a></div>
    </aside>

    <main class="flex-1 p-10 overflow-y-auto">
        <div class="flex justify-between items-center mb-6">
            <div>
                <h1 class="text-2xl font-black text-gray-900">Laporan Keuangan & Kinerja Mitra</h1>
                <p class="text-sm text-gray-500">Rekapitulasi omzet dan pantauan transaksi per penjual (Mitra).</p>
            </div>
            <a href="?export=csv" class="bg-gray-900 hover:bg-black text-white font-bold px-4 py-2.5 rounded-xl text-sm shadow flex items-center"><i class="fa-solid fa-file-csv mr-2"></i> Ekspor CSV</a>
        </div>

        <!-- TABEL 1: STATISTIK TRANSAKSI PER SELLER -->
        <h3 class="font-bold text-gray-900 mb-3 mt-8">Statistik Transaksi Berdasarkan Penjual (Mitra)</h3>
        <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-x-auto mb-10">
            <table class="w-full text-left text-sm">
                <thead class="bg-gray-800 text-white font-bold uppercase text-[10px]">
                    <tr>
                        <th class="px-6 py-4">Nama Mitra (Penjual)</th>
                        <th class="px-6 py-4 text-center">Total Transaksi</th>
                        <th class="px-6 py-4 text-center text-green-400">Sukses (Cair)</th>
                        <th class="px-6 py-4 text-center text-yellow-400">Gagal / Pending</th>
                        <th class="px-6 py-4 text-center text-red-400">Refund</th>
                        <th class="px-6 py-4 text-right">Estimasi Omzet Diterima</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    <?php foreach($sellerStats as $stat): 
                        $estimasi_bersih = $stat['total_omzet_kotor'] > 0 ? $stat['total_omzet_kotor'] - ($stat['transaksi_sukses'] * $feeApi) : 0;
                    ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4"><span class="block font-bold text-gray-900"><?= htmlspecialchars($stat['seller_name']) ?></span><span class="text-[10px] text-gray-500"><?= htmlspecialchars($stat['seller_email']) ?></span></td>
                        <td class="px-6 py-4 text-center font-black text-gray-700"><?= $stat['total_transaksi'] ?></td>
                        <td class="px-6 py-4 text-center font-bold text-green-600"><?= $stat['transaksi_sukses'] ?></td>
                        <td class="px-6 py-4 text-center font-bold text-yellow-600"><?= $stat['transaksi_gagal_pending'] ?></td>
                        <td class="px-6 py-4 text-center font-bold text-red-600"><?= $stat['transaksi_refund'] ?></td>
                        <td class="px-6 py-4 text-right font-black text-orange-600">Rp <?= number_format($estimasi_bersih, 0, ',', '.') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- TABEL 2: RIWAYAT TRANSAKSI KEUANGAN -->
        <h3 class="font-bold text-gray-900 mb-3">Rincian Riwayat Transaksi Sukses & Potongan Biaya Layanan API</h3>
        <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden">
            <table class="w-full text-left text-sm">
                <thead class="bg-gray-50 text-gray-500 font-bold uppercase text-[10px]">
                    <tr>
                        <th class="px-6 py-4">ID / Tanggal Lunas</th>
                        <th class="px-6 py-4">Penyewa & Kos</th>
                        <th class="px-6 py-4">Total Bayar</th>
                        <th class="px-6 py-4 text-orange-600">Pendapatan Bersih Mitra</th>
                        <th class="px-6 py-4 text-green-600">Fee Aplikasi (API)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php foreach($reports as $r): 
                        $netto = $r['amount'] - $feeApi; // Kalkulasi potongan
                    ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4"><span class="font-bold block text-gray-900"><?= $r['booking_id'] ?></span><span class="text-[10px] text-gray-400"><?= $r['payment_date'] ?></span></td>
                        <td class="px-6 py-4"><span class="block font-medium"><?= htmlspecialchars($r['user_email']) ?></span><span class="text-xs text-gray-500"><?= htmlspecialchars($r['kos_name']) ?></span></td>
                        <td class="px-6 py-4 font-bold text-gray-700">Rp <?= number_format($r['amount'], 0, ',', '.') ?></td>
                        <td class="px-6 py-4 font-black text-orange-600">Rp <?= number_format($netto, 0, ',', '.') ?></td>
                        <td class="px-6 py-4 font-bold text-green-600">Rp <?= number_format($feeApi, 0, ',', '.') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</body>
</html>