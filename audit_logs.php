<?php
session_start();
require_once 'koneksi.php';
if (!isset($_SESSION['admin_id'])) { header("Location: login.php"); exit; }

$stmt = $pdo->query("
    SELECT a.*, u.name as user_name, u.email 
    FROM audit_logs a 
    LEFT JOIN users u ON a.user_id = u.id 
    ORDER BY a.created_at DESC LIMIT 100
");
$logs = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Audit Trail - Admin</title>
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
            <a href="reports.php" class="block px-4 py-3 hover:bg-gray-800 rounded-xl font-bold text-sm text-gray-300"><i class="fa-solid fa-file-invoice-dollar mr-2"></i> Laporan</a>
            <a href="settings.php" class="block px-4 py-3 hover:bg-gray-800 rounded-xl font-bold text-sm text-gray-300"><i class="fa-solid fa-gear mr-2"></i> Pengaturan</a>
            <a href="audit_logs.php" class="block px-4 py-3 bg-orange-600 rounded-xl font-bold text-sm shadow text-white"><i class="fa-solid fa-clock-rotate-left mr-2"></i> Audit Trail</a>
        </nav>
        <div class="p-4"><a href="logout.php" class="block w-full text-center px-4 py-2.5 bg-red-600 hover:bg-red-700 rounded-xl font-bold text-sm transition">Logout</a></div>
    </aside>

    <main class="flex-1 p-10 overflow-y-auto">
        <h1 class="text-2xl font-black text-gray-900 mb-1">System Audit Trail</h1>
        <p class="text-sm text-gray-500 mb-6">Catatan riwayat otomatis mengenai siapa, apa, dan kapan aksi dilakukan di sistem.</p>
        
        <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden">
            <table class="w-full text-left text-sm">
                <thead class="bg-gray-50 text-gray-500 font-bold uppercase text-[10px]">
                    <tr>
                        <th class="px-6 py-4">Waktu Kejadian</th>
                        <th class="px-6 py-4">Aktor (Pengguna)</th>
                        <th class="px-6 py-4">Role</th>
                        <th class="px-6 py-4">Aktivitas / Aksi</th>
                        <th class="px-6 py-4">Alamat IP</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php foreach($logs as $log): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4 text-[11px] font-bold text-gray-500"><?= date('d M Y, H:i:s', strtotime($log['created_at'])) ?></td>
                        <td class="px-6 py-4 font-bold text-gray-900"><?= htmlspecialchars($log['user_name'] ?? 'System / Anonymous') ?></td>
                        <td class="px-6 py-4"><span class="px-2 py-1 bg-gray-100 text-gray-600 rounded text-[10px] font-bold uppercase"><?= htmlspecialchars($log['role']) ?></span></td>
                        <td class="px-6 py-4 text-gray-700 font-medium"><?= htmlspecialchars($log['action']) ?></td>
                        <td class="px-6 py-4 font-mono text-[10px] text-gray-400"><?= htmlspecialchars($log['ip_address']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</body>
</html>