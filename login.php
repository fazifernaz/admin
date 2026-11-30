<?php
session_start();
require_once 'koneksi.php';

// Jika sudah login, tendang ke index
if (isset($_SESSION['admin_id'])) {
    header("Location: index.php");
    exit;
}

// Generate Captcha Matematika
if (!isset($_SESSION['captcha_num1'])) {
    $_SESSION['captcha_num1'] = rand(1, 9);$_SESSION['captcha_num2'] = rand(1, 9);
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {$email = trim($_POST['email']);$password = md5(trim($_POST['password']));$captcha_answer = (int)$_POST['captcha'];$expected_captcha = $_SESSION['captcha_num1'] +$_SESSION['captcha_num2'];

    if ($captcha_answer !== $expected_captcha) {$error = "CAPTCHA salah! Deteksi spam aktif.";
    } else {
        $stmt =$pdo->prepare("SELECT * FROM users WHERE email = ? AND password = ? AND role = 'admin'");
        $stmt->execute([$email,$password]);
        $admin =$stmt->fetch();

        if ($admin) {
            // Cek apakah admin diblokir
            if ($admin['status'] !== 'Active') {$error = "Akun admin Anda sedang dinonaktifkan.";
            } else {
                $_SESSION['admin_id'] =$admin['id'];
                $_SESSION['admin_name'] =$admin['name'];
                
                // Update last login
                $pdo->query("UPDATE users SET last_login = NOW() WHERE id = " . $admin['id']);
                
                header("Location: index.php");
                exit;
            }
        } else {
            $error = "Email atau Password Admin salah!";
        }
    }
    // Reset captcha setiap kali gagal
    $_SESSION['captcha_num1'] = rand(1, 9);$_SESSION['captcha_num2'] = rand(1, 9);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Admin - NemuKos</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-900 flex items-center justify-center min-h-screen p-4 font-sans">
    <div class="bg-white p-8 rounded-3xl shadow-2xl w-full max-w-md">
        <div class="text-center mb-8">
            <h1 class="text-3xl font-black text-gray-900">Nemu<span class="text-orange-600">Kos</span></h1>
            <p class="text-sm text-gray-500 font-bold uppercase tracking-widest mt-1">Admin Portal</p>
        </div>

        <?php if($error): ?>
            <div class="bg-red-50 text-red-600 p-3 rounded-xl text-sm font-bold mb-4 text-center">
                <?= $error; ?>
            </div>
        <?php endif; ?>

        <form method="POST" class="space-y-5">
            <div>
                <label class="block text-xs font-bold text-gray-700 mb-1">Email Admin</label>
                <input type="email" name="email" class="w-full bg-gray-50 border border-gray-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500" required>
            </div>
            <div>
                <label class="block text-xs font-bold text-gray-700 mb-1">Password</label>
                <input type="password" name="password" class="w-full bg-gray-50 border border-gray-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500" required>
            </div>
            
            <div class="bg-gray-100 p-4 rounded-xl flex items-center justify-between border border-gray-200">
                <span class="text-sm font-black text-gray-800">Berapa <?= $_SESSION['captcha_num1']; ?> + <?=$_SESSION['captcha_num2']; ?>?</span>
                <input type="number" name="captcha" class="w-24 bg-white border border-gray-300 rounded-lg px-3 py-2 text-sm text-center focus:outline-none focus:ring-2 focus:ring-orange-500" placeholder="Hasil" required>
            </div>

            <button type="submit" class="w-full bg-gray-900 hover:bg-black text-white font-bold py-3.5 rounded-xl transition shadow-lg">
                Masuk ke Dashboard
            </button>
        </form>
    </div>
</body>
</html>