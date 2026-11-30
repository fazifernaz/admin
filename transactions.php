<?php
session_start();
require_once 'koneksi.php';
if (!isset($_SESSION['admin_id'])) { header("Location: login.php"); exit; }

$search = $_GET['q'] ?? '';
$where = "1=1";
if ($search) {
    $where .= " AND (b.id LIKE '%$search%' OR b.user_email LIKE '%$search%' OR b.kos_name LIKE '%$search%' OR p.receipt_code LIKE '%$search%')";
}

$stmt = $pdo->query("
    SELECT b.id as booking_id, b.user_email, b.kos_name, b.status, b.escrow_status, b.created_at, p.payment_method, p.amount, p.payment_status, p.receipt_code 
    FROM bookings b 
    LEFT JOIN payments p ON b.id = p.booking_id 
    WHERE $where
    ORDER BY b.created_at DESC
");
$transactions = $stmt->fetchAll();

// Folder admin dan folder nemukos1 terpisah sejajar di dalam folder utama
$receiptBaseUrl = '../nemukos1/receipt.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monitoring Transaksi - Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-gray-50 flex min-h-screen font-sans">
    <aside class="w-64 bg-gray-900 text-white min-h-screen">
        <div class="p-6 text-center border-b border-gray-800">
            <h2 class="text-2xl font-black">Nemu<span class="text-orange-500">Kos</span></h2>
        </div>
        <nav class="p-4 space-y-2">
            <a href="index.php" class="block px-4 py-3 hover:bg-gray-800 rounded-xl font-bold text-sm text-gray-300">Analitik Dashboard</a>
            <a href="users.php" class="block px-4 py-3 hover:bg-gray-800 rounded-xl font-bold text-sm text-gray-300">Manajemen Pengguna</a>
            <a href="transactions.php" class="block px-4 py-3 bg-orange-600 rounded-xl font-bold text-sm shadow">Monitoring Transaksi</a>
            <a href="categories.php" class="block px-4 py-3 hover:bg-gray-800 rounded-xl font-bold text-sm text-gray-300">Kategori Kos</a>
        </nav>
    </aside>

    <main class="flex-1 p-10 overflow-y-auto">
        <h1 class="text-2xl font-black text-gray-900 mb-1">Monitoring Arus Transaksi Pihak Ke-3</h1>
        <p class="text-sm text-gray-500 mb-6">Pantau aktivitas penyewaan dan aliran dana Rekber (View Only).</p>

        <form method="GET" class="mb-6">
            <div class="relative max-w-md">
                <i class="fa-solid fa-search absolute left-4 top-3.5 text-gray-400"></i>
                <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Cari ID Invoice, Email, atau Nama Kos..." class="w-full pl-10 pr-4 py-3 rounded-xl border border-gray-200 text-sm focus:ring-2 focus:ring-orange-500">
            </div>
        </form>
        
        <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden">
            <table class="w-full text-left text-sm">
                <thead class="bg-gray-50 text-gray-500 font-bold uppercase text-[10px]">
                    <tr>
                        <th class="px-6 py-4">Tgl & ID Invoice</th>
                        <th class="px-6 py-4">Penyewa (Email)</th>
                        <th class="px-6 py-4">Data Properti</th>
                        <th class="px-6 py-4">Nilai Transaksi (Metode)</th>
                        <th class="px-6 py-4">Bukti Pembayaran</th>
                        <th class="px-6 py-4">Status Pencairan (Escrow)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php foreach($transactions as $t): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4">
                            <span class="block font-mono text-xs font-bold text-gray-900"><?= $t['booking_id']; ?></span>
                            <span class="text-[10px] text-gray-500"><?= date('d M Y, H:i', strtotime($t['created_at'])); ?></span>
                        </td>
                        <td class="px-6 py-4 text-xs font-medium"><?= htmlspecialchars($t['user_email']); ?></td>
                        <td class="px-6 py-4 font-bold text-gray-800 text-xs"><?= htmlspecialchars($t['kos_name']); ?></td>
                        <td class="px-6 py-4">
                            <span class="block font-black text-orange-600 text-sm">Rp <?= number_format($t['amount'] ?? 0, 0, ',', '.'); ?></span>
                            <span class="text-[10px] uppercase font-bold text-gray-500"><?= htmlspecialchars($t['payment_method'] ?? 'N/A'); ?> &bull; <span class="<?= $t['payment_status'] == 'Paid' ? 'text-green-600' : 'text-yellow-600' ?>"><?= $t['payment_status'] ?? 'Menunggu'; ?></span></span>
                        </td>
                        <td class="px-6 py-4">
                            <?php if(($t['payment_status'] ?? '') === 'Paid'): ?>
                                <a href="<?= $receiptBaseUrl; ?>?id=<?= urlencode($t['booking_id']); ?>" target="_blank" class="inline-flex items-center gap-1.5 bg-blue-50 hover:bg-blue-600 text-blue-600 hover:text-white border border-blue-200 font-bold px-3 py-1.5 rounded-xl transition shadow-sm text-xs">
                                    <i class="fa-solid fa-file-invoice"></i> Lihat Bukti
                                </a>
                                <?php if(!empty($t['receipt_code'])): ?>
                                    <span class="block font-mono text-[10px] text-gray-400 mt-1"><?= htmlspecialchars($t['receipt_code']); ?></span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="text-gray-400 italic text-xs">Belum Bayar</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4">
                            <?php 
                                if($t['escrow_status'] == 'Released') echo '<span class="bg-green-100 text-green-700 px-3 py-1 rounded-md text-[10px] font-bold"><i class="fa-solid fa-check"></i> Dicairkan ke Mitra</span>';
                                else if($t['escrow_status'] == 'Refunded') echo '<span class="bg-red-100 text-red-700 px-3 py-1 rounded-md text-[10px] font-bold"><i class="fa-solid fa-rotate-left"></i> Direfund (Batal)</span>';
                                else echo '<span class="bg-yellow-100 text-yellow-700 px-3 py-1 rounded-md text-[10px] font-bold"><i class="fa-solid fa-lock"></i> Ditahan (Menunggu Check-in)</span>';
                            ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</body>
</html>