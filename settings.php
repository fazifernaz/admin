<?php
session_start();
require_once 'koneksi.php';
if (!isset($_SESSION['admin_id'])) { header("Location: login.php"); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($_POST['settings'] as $key => $value) {
        $stmt = $pdo->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = ?");
        $stmt->execute([trim($value), $key]);
    }
    
    // Log Activity
    $pdo->prepare("INSERT INTO audit_logs (user_id, role, action, ip_address) VALUES (?, 'admin', 'Memperbarui Pengaturan Sistem', ?)")
        ->execute([$_SESSION['admin_id'], $_SERVER['REMOTE_ADDR']]);
        
    $success = "Pengaturan berhasil diperbarui.";
}

// Tarik data settings ke array
$settingsData = $pdo->query("SELECT * FROM settings")->fetchAll(PDO::FETCH_KEY_PAIR);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Pengaturan Sistem - Admin</title>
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
            <a href="settings.php" class="block px-4 py-3 bg-orange-600 rounded-xl font-bold text-sm shadow text-white"><i class="fa-solid fa-gear mr-2"></i> Pengaturan</a>
            <a href="audit_logs.php" class="block px-4 py-3 hover:bg-gray-800 rounded-xl font-bold text-sm text-gray-300"><i class="fa-solid fa-clock-rotate-left mr-2"></i> Audit Trail</a>
        </nav>
        <div class="p-4"><a href="logout.php" class="block w-full text-center px-4 py-2.5 bg-red-600 hover:bg-red-700 rounded-xl font-bold text-sm transition">Logout</a></div>
    </aside>

    <main class="flex-1 p-10 overflow-y-auto">
        <h1 class="text-2xl font-black text-gray-900 mb-1">Pengaturan Sistem & API</h1>
        <p class="text-sm text-gray-500 mb-6">Konfigurasi Gateway, Biaya Layanan, dan status Maintenance web.</p>
        
        <?php if(isset($success)) echo "<div class='bg-green-100 text-green-700 p-4 rounded-xl mb-6 font-bold text-sm'>$success</div>"; ?>

        <form method="POST" class="bg-white p-6 rounded-2xl shadow-sm border border-gray-200 max-w-2xl space-y-6">
            <div>
                <label class="block text-xs font-bold text-gray-700 mb-1">Nama Situs</label>
                <input type="text" name="settings[site_name]" value="<?= htmlspecialchars($settingsData['site_name'] ?? '') ?>" class="w-full bg-gray-50 border rounded-xl px-4 py-2.5 text-sm focus:ring-orange-500">
            </div>
            <div>
                <label class="block text-xs font-bold text-gray-700 mb-1">API Payment Gateway (Pihak Ke-3)</label>
                <input type="text" name="settings[payment_gateway]" value="<?= htmlspecialchars($settingsData['payment_gateway'] ?? '') ?>" class="w-full bg-gray-50 border rounded-xl px-4 py-2.5 text-sm focus:ring-orange-500">
            </div>
            <div>
                <label class="block text-xs font-bold text-gray-700 mb-1">Biaya Layanan / Fee Aplikasi per Transaksi (Rp)</label>
                <input type="number" name="settings[fee_api]" value="<?= htmlspecialchars($settingsData['fee_api'] ?? '3000') ?>" class="w-full bg-gray-50 border rounded-xl px-4 py-2.5 text-sm font-black text-orange-600 focus:ring-orange-500">
            </div>
            <div>
                <label class="block text-xs font-bold text-gray-700 mb-1">Mode Perawatan (Maintenance Mode)</label>
                <select name="settings[maintenance_mode]" class="w-full bg-gray-50 border rounded-xl px-4 py-2.5 text-sm focus:ring-orange-500">
                    <option value="0" <?= ($settingsData['maintenance_mode'] ?? '0') == '0' ? 'selected' : '' ?>>Nonaktif (Web Normal)</option>
                    <option value="1" <?= ($settingsData['maintenance_mode'] ?? '0') == '1' ? 'selected' : '' ?>>Aktif (Web Sedang Diperbaiki)</option>
                </select>
            </div>
            <button type="submit" class="bg-gray-900 hover:bg-black text-white font-bold py-3 px-6 rounded-xl shadow transition">Simpan Pengaturan</button>
        </form>
    </main>
</body>
</html>