<?php
session_start();
require '../config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Pastikan tabel pendukung profil otomatis tersedia jika belum dibuat
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS user_profiles (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        avatar VARCHAR(255) DEFAULT NULL,
        bio TEXT DEFAULT NULL,
        position VARCHAR(50) DEFAULT NULL,
        jersey_number INT DEFAULT NULL,
        preferred_foot VARCHAR(20) DEFAULT NULL,
        address TEXT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS user_contacts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        type VARCHAR(50) NOT NULL,
        title VARCHAR(100) NOT NULL,
        detail VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");
} catch (PDOException $e) {
    // Abaikan jika tabel sudah siap
}

$avatar_dir = "../assets/uploads/avatars/";
if (!file_exists($avatar_dir)) {
    mkdir($avatar_dir, 0777, true);
}

$error = null;
$success = null;
$active_tab = $_GET['tab'] ?? 'overview';

// ==========================================
// HANDLE PROSES CRUD (CREATE, READ, UPDATE, DELETE)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $csrf = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $csrf)) {
        $error = "Permintaan tidak valid (token CSRF tidak cocok). Silakan muat ulang halaman.";
    } else {
        // Ambil data user terkini untuk verifikasi
        $stmt_check = $pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stmt_check->execute([$user_id]);
        $current_user = $stmt_check->fetch();

        // ----------------------------------------------------
        // 1. UPDATE: Info Akun Utama (Nama, Email, No HP)
        // ----------------------------------------------------
        if ($action === 'update_account') {
            $active_tab = 'edit_account';
            $name = trim($_POST['name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $phone = trim($_POST['phone'] ?? '');

            if ($name === '' || $email === '') {
                $error = "Nama dan email wajib diisi.";
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = "Format email tidak valid.";
            } else {
                $chk = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                $chk->execute([$email, $user_id]);
                if ($chk->rowCount() > 0) {
                    $error = "Email sudah digunakan oleh akun lain.";
                } else {
                    $upd = $pdo->prepare("UPDATE users SET name = ?, email = ?, phone = ? WHERE id = ?");
                    if ($upd->execute([$name, $email, $phone, $user_id])) {
                        $_SESSION['user_name'] = $name;
                        $success = "[Update] Informasi akun berhasil diperbarui!";
                    } else {
                        $error = "Gagal memperbarui akun.";
                    }
                }
            }
        }

        // ----------------------------------------------------
        // 2. CREATE / UPDATE: Upload Foto Profil
        // ----------------------------------------------------
        elseif ($action === 'upload_avatar') {
            $active_tab = 'edit_account';
            if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['avatar'];
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                $allowed = ['jpg', 'jpeg', 'png', 'webp'];

                if (!in_array($ext, $allowed)) {
                    $error = "Format file tidak didukung. Harap unggah file JPG, JPEG, PNG, atau WEBP.";
                } elseif ($file['size'] > 2 * 1024 * 1024) {
                    $error = "Ukuran gambar terlalu besar. Maksimal 2 MB.";
                } else {
                    $new_filename = "avatar_" . $user_id . "_" . time() . "." . $ext;
                    $dest = $avatar_dir . $new_filename;

                    if (move_uploaded_file($file['tmp_name'], $dest)) {
                        // Cek apakah data profil sudah ada
                        $p_chk = $pdo->prepare("SELECT avatar FROM user_profiles WHERE user_id = ?");
                        $p_chk->execute([$user_id]);
                        $old_p = $p_chk->fetch();

                        if ($old_p) {
                            if (!empty($old_p['avatar']) && file_exists($avatar_dir . $old_p['avatar'])) {
                                @unlink($avatar_dir . $old_p['avatar']);
                            }
                            $upd = $pdo->prepare("UPDATE user_profiles SET avatar = ? WHERE user_id = ?");
                            $upd->execute([$new_filename, $user_id]);
                        } else {
                            $ins = $pdo->prepare("INSERT INTO user_profiles (user_id, avatar) VALUES (?, ?)");
                            $ins->execute([$user_id, $new_filename]);
                        }
                        $success = "[Create / Update] Foto profil berhasil diunggah!";
                    } else {
                        $error = "Gagal menyimpan file ke server.";
                    }
                }
            } else {
                $error = "Pilih file gambar terlebih dahulu.";
            }
        }

        // ----------------------------------------------------
        // 3. DELETE: Hapus Foto Profil
        // ----------------------------------------------------
        elseif ($action === 'delete_avatar') {
            $active_tab = 'edit_account';
            $p_chk = $pdo->prepare("SELECT avatar FROM user_profiles WHERE user_id = ?");
            $p_chk->execute([$user_id]);
            $old_p = $p_chk->fetch();

            if ($old_p && !empty($old_p['avatar'])) {
                $old_file = $avatar_dir . $old_p['avatar'];
                if (file_exists($old_file)) {
                    @unlink($old_file);
                }
                $upd = $pdo->prepare("UPDATE user_profiles SET avatar = NULL WHERE user_id = ?");
                $upd->execute([$user_id]);
                $success = "[Delete] Foto profil berhasil dihapus dan kembali ke inisial nama default!";
            } else {
                $error = "Belum ada foto profil kustom yang tersimpan.";
            }
        }

        // ----------------------------------------------------
        // 4. CREATE / UPDATE: Biodata Pemain Mini Soccer
        // ----------------------------------------------------
        elseif ($action === 'save_player_profile') {
            $active_tab = 'edit_player';
            $position = trim($_POST['position'] ?? '');
            $jersey_number = !empty($_POST['jersey_number']) ? (int)$_POST['jersey_number'] : null;
            $preferred_foot = $_POST['preferred_foot'] ?? 'kanan';
            $bio = trim($_POST['bio'] ?? '');
            $address = trim($_POST['address'] ?? '');

            $p_chk = $pdo->prepare("SELECT id FROM user_profiles WHERE user_id = ?");
            $p_chk->execute([$user_id]);

            if ($p_chk->rowCount() > 0) {
                // UPDATE
                $upd = $pdo->prepare("UPDATE user_profiles SET position = ?, jersey_number = ?, preferred_foot = ?, bio = ?, address = ? WHERE user_id = ?");
                $upd->execute([$position, $jersey_number, $preferred_foot, $bio, $address, $user_id]);
                $success = "[Update] Biodata pemain mini soccer berhasil diperbarui!";
            } else {
                // CREATE
                $ins = $pdo->prepare("INSERT INTO user_profiles (user_id, position, jersey_number, preferred_foot, bio, address) VALUES (?, ?, ?, ?, ?, ?)");
                $ins->execute([$user_id, $position, $jersey_number, $preferred_foot, $bio, $address]);
                $success = "[Create] Biodata pemain baru berhasil dibuat!";
            }
        }

        // ----------------------------------------------------
        // 5. DELETE: Hapus / Reset Biodata Pemain
        // ----------------------------------------------------
        elseif ($action === 'delete_player_profile') {
            $active_tab = 'edit_player';
            $p_chk = $pdo->prepare("SELECT avatar FROM user_profiles WHERE user_id = ?");
            $p_chk->execute([$user_id]);
            $old_p = $p_chk->fetch();

            if ($old_p) {
                if (!empty($old_p['avatar'])) {
                    $upd = $pdo->prepare("UPDATE user_profiles SET position = NULL, jersey_number = NULL, preferred_foot = NULL, bio = NULL, address = NULL WHERE user_id = ?");
                    $upd->execute([$user_id]);
                } else {
                    $del = $pdo->prepare("DELETE FROM user_profiles WHERE user_id = ?");
                    $del->execute([$user_id]);
                }
                $success = "[Delete] Biodata pemain berhasil dihapus dan dikosongkan!";
            }
        }

        // ----------------------------------------------------
        // 6. CREATE: Tambah Kontak / Sosmed Profil Baru
        // ----------------------------------------------------
        elseif ($action === 'create_contact') {
            $active_tab = 'edit_contacts';
            $type = trim($_POST['contact_type'] ?? '');
            $title = trim($_POST['contact_title'] ?? '');
            $detail = trim($_POST['contact_detail'] ?? '');

            if ($type === '' || $title === '' || $detail === '') {
                $error = "Semua kolom kontak wajib diisi.";
            } else {
                $ins = $pdo->prepare("INSERT INTO user_contacts (user_id, type, title, detail) VALUES (?, ?, ?, ?)");
                if ($ins->execute([$user_id, $type, $title, $detail])) {
                    $success = "[Create] Kontak profil baru berhasil ditambahkan!";
                } else {
                    $error = "Gagal menambahkan kontak.";
                }
            }
        }

        // ----------------------------------------------------
        // 7. UPDATE: Perbarui Kontak Profil
        // ----------------------------------------------------
        elseif ($action === 'update_contact') {
            $active_tab = 'edit_contacts';
            $contact_id = (int)($_POST['contact_id'] ?? 0);
            $type = trim($_POST['contact_type'] ?? '');
            $title = trim($_POST['contact_title'] ?? '');
            $detail = trim($_POST['contact_detail'] ?? '');

            if (!$contact_id || $type === '' || $title === '' || $detail === '') {
                $error = "Data kontak tidak lengkap.";
            } else {
                $upd = $pdo->prepare("UPDATE user_contacts SET type = ?, title = ?, detail = ? WHERE id = ? AND user_id = ?");
                if ($upd->execute([$type, $title, $detail, $contact_id, $user_id])) {
                    $success = "[Update] Kontak profil berhasil diperbarui!";
                } else {
                    $error = "Gagal memperbarui kontak.";
                }
            }
        }

        // ----------------------------------------------------
        // 8. DELETE: Hapus Kontak Profil
        // ----------------------------------------------------
        elseif ($action === 'delete_contact') {
            $active_tab = 'edit_contacts';
            $contact_id = (int)($_POST['contact_id'] ?? 0);

            if ($contact_id) {
                $del = $pdo->prepare("DELETE FROM user_contacts WHERE id = ? AND user_id = ?");
                $del->execute([$contact_id, $user_id]);
                $success = "[Delete] Kontak berhasil dihapus!";
            }
        }

        // ----------------------------------------------------
        // 9. UPDATE: Ganti Kata Sandi (Password)
        // ----------------------------------------------------
        elseif ($action === 'update_password') {
            $active_tab = 'edit_password';
            $old_pass = $_POST['old_password'] ?? '';
            $new_pass = $_POST['new_password'] ?? '';
            $confirm_pass = $_POST['confirm_password'] ?? '';

            if ($old_pass === '' || $new_pass === '' || $confirm_pass === '') {
                $error = "Semua field password wajib diisi.";
            } elseif (!password_verify($old_pass, $current_user['password'])) {
                $error = "Kata sandi saat ini (lama) tidak sesuai.";
            } elseif (strlen($new_pass) < 6) {
                $error = "Kata sandi baru minimal harus 6 karakter.";
            } elseif ($new_pass !== $confirm_pass) {
                $error = "Konfirmasi kata sandi baru tidak cocok.";
            } else {
                $new_hash = password_hash($new_pass, PASSWORD_DEFAULT);
                $upd = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
                if ($upd->execute([$new_hash, $user_id])) {
                    $success = "[Update] Kata sandi akun Anda berhasil diperbarui!";
                } else {
                    $error = "Gagal memperbarui kata sandi.";
                }
            }
        }

        // ----------------------------------------------------
        // 10. DELETE: Hapus Akun Permanen (Delete User Account)
        // ----------------------------------------------------
        elseif ($action === 'delete_account') {
            $active_tab = 'delete_account';
            $confirm_pass = $_POST['delete_confirm_password'] ?? '';
            $agree = isset($_POST['agree_delete']);

            if (!$agree) {
                $error = "Anda harus mencentang kotak persetujuan penghapusan akun.";
            } elseif (!password_verify($confirm_pass, $current_user['password'])) {
                $error = "Kata sandi salah. Proses penghapusan akun dibatalkan.";
            } else {
                // Hapus avatar jika ada
                $p_chk = $pdo->prepare("SELECT avatar FROM user_profiles WHERE user_id = ?");
                $p_chk->execute([$user_id]);
                $old_p = $p_chk->fetch();
                if ($old_p && !empty($old_p['avatar']) && file_exists($avatar_dir . $old_p['avatar'])) {
                    @unlink($avatar_dir . $old_p['avatar']);
                }

                // Hapus akun dari database (Cascade delete semua relasi)
                $del = $pdo->prepare("DELETE FROM users WHERE id = ?");
                $del->execute([$user_id]);

                session_unset();
                session_destroy();
                header("Location: ../auth/login.php?msg=account_deleted");
                exit();
            }
        }
    }
}

// ==========================================
// AMBIL DATA TERKINI UNTUK VIEW (READ)
// ==========================================
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

if (!$user) {
    session_destroy();
    header("Location: ../auth/login.php");
    exit();
}

$stmt = $pdo->prepare("SELECT * FROM user_profiles WHERE user_id = ?");
$stmt->execute([$user_id]);
$profile = $stmt->fetch();

$stmt = $pdo->prepare("SELECT * FROM user_contacts WHERE user_id = ? ORDER BY id DESC");
$stmt->execute([$user_id]);
$contacts = $stmt->fetchAll();

// Statistik
$stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE user_id = ?");
$stmt->execute([$user_id]);
$total_bookings = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE user_id = ? AND (status = 'paid' OR status = 'completed')");
$stmt->execute([$user_id]);
$completed_bookings = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM mabar_posts WHERE user_id = ?");
$stmt->execute([$user_id]);
$total_mabar = (int) $stmt->fetchColumn();

$has_player_profile = $profile && (!empty($profile['position']) || !empty($profile['jersey_number']) || !empty($profile['bio']) || !empty($profile['address']));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Saya & Kelola CRUD - Mini Soccer Booking</title>
    <link rel="stylesheet" href="../assets/css/tailwind.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>body { font-family: 'Inter', sans-serif; }</style>
</head>
<body class="bg-slate-50 min-h-screen text-slate-800">
    <!-- Navbar -->
    <nav class="bg-white shadow-sm border-b border-slate-200 sticky top-0 z-40">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between h-16">
                <div class="flex items-center">
                    <span class="font-bold text-xl text-emerald-600">⚽ MiniSoccer</span>
                    <div class="hidden md:block ml-10">
                        <div class="flex space-x-4">
                            <a href="dashboard.php" class="text-slate-600 hover:text-emerald-600 px-3 py-2 rounded-md font-medium">Dashboard</a>
                            <a href="booking.php" class="text-slate-600 hover:text-emerald-600 px-3 py-2 rounded-md font-medium">Pesan Lapangan</a>
                            <a href="riwayat.php" class="text-slate-600 hover:text-emerald-600 px-3 py-2 rounded-md font-medium">Riwayat</a>
                            <a href="teman.php" class="text-slate-600 hover:text-emerald-600 px-3 py-2 rounded-md font-medium">Cari Teman</a>
                            <a href="profile.php" class="bg-emerald-50 text-emerald-700 px-3 py-2 rounded-md font-medium">Profil Saya</a>
                        </div>
                    </div>
                </div>
                <div class="hidden md:flex items-center">
                    <span class="text-slate-600 mr-3 text-sm font-medium">Halo, <?= htmlspecialchars($user['name']) ?>!</span>
                    <a href="profile.php" title="Profil Saya" aria-label="Profil Saya" class="flex items-center justify-center w-10 h-10 rounded-full bg-emerald-50 hover:bg-emerald-100 text-emerald-600 hover:text-emerald-700 border border-emerald-200 shadow-sm transition-all duration-200 mr-3 hover:scale-105 active:scale-95 focus:outline-none focus:ring-2 focus:ring-emerald-400">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                            <circle cx="12" cy="7" r="4"></circle>
                        </svg>
                    </a>
                    <a href="../auth/logout.php" class="bg-red-50 text-red-600 hover:bg-red-100 px-4 py-2 rounded-lg font-medium transition text-sm">Logout</a>
                </div>
                <!-- Mobile menu button -->
                <div class="flex items-center md:hidden">
                    <button type="button" onclick="document.getElementById('mobile-menu').classList.toggle('hidden')" class="inline-flex items-center justify-center p-2 rounded-md text-slate-400 hover:text-slate-500 hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-emerald-500">
                        <span class="sr-only">Buka menu utama</span>
                        <svg class="block h-6 w-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>

        <!-- Mobile menu -->
        <div class="hidden md:hidden border-t border-slate-200 bg-white absolute w-full z-50 shadow-lg" id="mobile-menu">
            <div class="px-2 pt-2 pb-3 space-y-1">
                <a href="dashboard.php" class="text-slate-600 hover:bg-slate-50 block px-3 py-2 rounded-md text-base font-medium">Dashboard</a>
                <a href="booking.php" class="text-slate-600 hover:bg-slate-50 block px-3 py-2 rounded-md text-base font-medium">Pesan Lapangan</a>
                <a href="riwayat.php" class="text-slate-600 hover:bg-slate-50 block px-3 py-2 rounded-md text-base font-medium">Riwayat</a>
                <a href="teman.php" class="text-slate-600 hover:bg-slate-50 block px-3 py-2 rounded-md text-base font-medium">Cari Teman</a>
                <a href="profile.php" class="bg-emerald-50 text-emerald-700 block px-3 py-2 rounded-md text-base font-medium">Profil Saya</a>
            </div>
            <div class="pt-4 pb-3 border-t border-slate-200">
                <div class="flex items-center justify-between px-5">
                    <div class="text-base font-medium text-slate-800">Halo, <?= htmlspecialchars($user['name']) ?>!</div>
                    <a href="profile.php" title="Profil Saya" class="flex items-center gap-1.5 bg-emerald-50 text-emerald-700 px-3 py-1.5 rounded-lg border border-emerald-200 text-xs font-semibold">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                            <circle cx="12" cy="7" r="4"></circle>
                        </svg>
                        <span>Profil</span>
                    </a>
                </div>
                <div class="mt-3 px-2 space-y-1">
                    <a href="../auth/logout.php" class="block px-3 py-2 rounded-md text-base font-medium text-red-600 hover:text-red-800 hover:bg-red-50">Logout</a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Main Container -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <!-- Notification Alerts -->
        <?php if ($error !== null): ?>
            <div class="mb-6 bg-red-50 border-l-4 border-red-500 p-4 rounded-xl text-red-700 shadow-sm flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <span class="text-xl">⚠️</span>
                    <span><?= htmlspecialchars($error) ?></span>
                </div>
                <button type="button" onclick="this.parentElement.remove()" class="text-red-500 hover:text-red-700 font-bold text-lg">&times;</button>
            </div>
        <?php endif; ?>

        <?php if ($success !== null): ?>
            <div class="mb-6 bg-emerald-50 border-l-4 border-emerald-500 p-4 rounded-xl text-emerald-800 shadow-sm flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <span class="text-xl">✅</span>
                    <span><?= htmlspecialchars($success) ?></span>
                </div>
                <button type="button" onclick="this.parentElement.remove()" class="text-emerald-600 hover:text-emerald-800 font-bold text-lg">&times;</button>
            </div>
        <?php endif; ?>

        <!-- HERO HEADER (READ) -->
        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden mb-8">
            <div class="h-32 sm:h-40 bg-gradient-to-r from-emerald-600 via-teal-600 to-slate-800 px-6 sm:px-8 flex items-end justify-between relative">
                <div class="absolute top-4 right-4 bg-white/20 backdrop-blur-md text-white text-xs px-3 py-1.5 rounded-full font-medium flex items-center gap-1.5">
                    <span>⚡</span> <span>Profil Akun User (Fitur CRUD Terpadu)</span>
                </div>
            </div>
            
            <div class="px-6 sm:px-8 pb-6 pt-0">
                <div class="flex flex-col sm:flex-row sm:items-end justify-between -mt-14 sm:-mt-16 gap-4 mb-6">
                    <!-- Avatar & Info Utama -->
                    <div class="flex items-end gap-4 sm:gap-5">
                        <div class="relative group">
                            <?php if (!empty($profile['avatar']) && file_exists($avatar_dir . $profile['avatar'])): ?>
                                <img src="<?= $avatar_dir . htmlspecialchars($profile['avatar']) ?>" alt="Avatar" class="w-24 h-24 sm:w-28 sm:h-28 rounded-2xl object-cover border-4 border-white shadow-md bg-white">
                            <?php else: ?>
                                <div class="w-24 h-24 sm:w-28 sm:h-28 rounded-2xl bg-gradient-to-tr from-emerald-600 to-teal-500 text-white flex items-center justify-center font-bold text-3xl sm:text-4xl border-4 border-white shadow-md">
                                    <?= strtoupper(mb_substr($user['name'], 0, 1)) ?>
                                </div>
                            <?php endif; ?>
                            <button type="button" onclick="switchTab('edit_account')" class="absolute bottom-0 right-0 bg-slate-900/80 hover:bg-slate-900 text-white p-1.5 rounded-lg text-xs shadow transition" title="Ganti Foto">
                                📷
                            </button>
                        </div>
                        
                        <div class="pt-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900"><?= htmlspecialchars($user['name']) ?></h1>
                                <span class="bg-emerald-100 text-emerald-800 text-xs font-semibold px-2.5 py-0.5 rounded-full">
                                    <?= strtoupper($user['role']) ?>
                                </span>
                            </div>
                            <p class="text-slate-500 text-xs sm:text-sm mt-0.5"><?= htmlspecialchars($user['email']) ?> &bull; <?= htmlspecialchars($user['phone'] ?? 'Belum ada nomor HP') ?></p>
                            <p class="text-xs text-slate-400 mt-0.5">Member sejak <?= date('d F Y', strtotime($user['created_at'])) ?></p>
                        </div>
                    </div>

                    <!-- Quick Navigation Buttons -->
                    <div class="flex items-center gap-2">
                        <button type="button" onclick="switchTab('overview')" class="px-4 py-2 rounded-xl text-xs sm:text-sm font-semibold transition bg-slate-100 hover:bg-slate-200 text-slate-700">
                            👁️ Lihat Profil (Read)
                        </button>
                        <button type="button" onclick="switchTab('edit_account')" class="bg-emerald-600 hover:bg-emerald-700 text-white font-semibold px-4 py-2 rounded-xl text-xs sm:text-sm shadow-sm transition flex items-center gap-1.5">
                            <span>✏️</span> Edit Profil (CRUD)
                        </button>
                    </div>
                </div>

                <!-- Stats Bar (READ) -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-4 border-t border-slate-100">
                    <div class="bg-slate-50 p-3.5 rounded-xl flex items-center gap-3.5 border border-slate-100">
                        <div class="w-10 h-10 rounded-lg bg-emerald-100 text-emerald-600 flex items-center justify-center text-lg">📅</div>
                        <div>
                            <p class="text-[11px] text-slate-500 uppercase font-semibold">Total Pesanan</p>
                            <p class="text-lg font-bold text-slate-900"><?= $total_bookings ?> Booking</p>
                        </div>
                    </div>
                    <div class="bg-slate-50 p-3.5 rounded-xl flex items-center gap-3.5 border border-slate-100">
                        <div class="w-10 h-10 rounded-lg bg-indigo-100 text-indigo-600 flex items-center justify-center text-lg">⚽</div>
                        <div>
                            <p class="text-[11px] text-slate-500 uppercase font-semibold">Booking Berhasil</p>
                            <p class="text-lg font-bold text-slate-900"><?= $completed_bookings ?> Selesai/Lunas</p>
                        </div>
                    </div>
                    <div class="bg-slate-50 p-3.5 rounded-xl flex items-center gap-3.5 border border-slate-100">
                        <div class="w-10 h-10 rounded-lg bg-amber-100 text-amber-600 flex items-center justify-center text-lg">📢</div>
                        <div>
                            <p class="text-[11px] text-slate-500 uppercase font-semibold">Postingan Mabar</p>
                            <p class="text-lg font-bold text-slate-900"><?= $total_mabar ?> Pengumuman</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB NAVIGATION (DALAM SATU FITUR PROFIL) -->
        <div class="flex flex-wrap gap-2 border-b border-slate-200 pb-3 mb-8">
            <button type="button" onclick="switchTab('overview')" id="btn-tab-overview" class="tab-btn px-4 py-2 rounded-xl text-xs sm:text-sm font-bold transition flex items-center gap-1.5 <?= $active_tab === 'overview' ? 'bg-emerald-600 text-white shadow-sm' : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200' ?>">
                <span>👁️</span> 1. Ringkasan Profil (Read)
            </button>
            <button type="button" onclick="switchTab('edit_account')" id="btn-tab-edit_account" class="tab-btn px-4 py-2 rounded-xl text-xs sm:text-sm font-bold transition flex items-center gap-1.5 <?= $active_tab === 'edit_account' ? 'bg-emerald-600 text-white shadow-sm' : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200' ?>">
                <span>👤</span> 2. Edit Akun & Foto (Update/Delete)
            </button>
            <button type="button" onclick="switchTab('edit_player')" id="btn-tab-edit_player" class="tab-btn px-4 py-2 rounded-xl text-xs sm:text-sm font-bold transition flex items-center gap-1.5 <?= $active_tab === 'edit_player' ? 'bg-emerald-600 text-white shadow-sm' : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200' ?>">
                <span>⚽</span> 3. Biodata Pemain (Create/Update/Delete)
            </button>
            <button type="button" onclick="switchTab('edit_contacts')" id="btn-tab-edit_contacts" class="tab-btn px-4 py-2 rounded-xl text-xs sm:text-sm font-bold transition flex items-center gap-1.5 <?= $active_tab === 'edit_contacts' ? 'bg-emerald-600 text-white shadow-sm' : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200' ?>">
                <span>📞</span> 4. Kontak & Sosmed (CRUD)
            </button>
            <button type="button" onclick="switchTab('edit_password')" id="btn-tab-edit_password" class="tab-btn px-4 py-2 rounded-xl text-xs sm:text-sm font-bold transition flex items-center gap-1.5 <?= $active_tab === 'edit_password' ? 'bg-emerald-600 text-white shadow-sm' : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200' ?>">
                <span>🔒</span> 5. Ganti Password (Update)
            </button>
            <button type="button" onclick="switchTab('delete_account')" id="btn-tab-delete_account" class="tab-btn px-4 py-2 rounded-xl text-xs sm:text-sm font-bold transition flex items-center gap-1.5 <?= $active_tab === 'delete_account' ? 'bg-red-600 text-white shadow-sm' : 'bg-white text-red-600 hover:bg-red-50 border border-red-200' ?>">
                <span>⚠️</span> 6. Hapus Akun (Delete)
            </button>
        </div>

        <!-- ====================================================================== -->
        <!-- TAB 1: RINGKASAN PROFIL (READ OVERVIEW) -->
        <!-- ====================================================================== -->
        <div id="tab-overview" class="tab-pane <?= $active_tab === 'overview' ? '' : 'hidden' ?> space-y-8">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <!-- Left 2 Cols: Biodata Pemain & Kontak -->
                <div class="lg:col-span-2 space-y-8">
                    <!-- Kartu Biodata Pemain (READ) -->
                    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 sm:p-8">
                        <div class="flex items-center justify-between pb-4 border-b border-slate-100 mb-6">
                            <div>
                                <h2 class="text-lg font-bold text-slate-900 flex items-center gap-2">
                                    <span>🏃‍♂️</span> Biodata Pemain Mini Soccer
                                </h2>
                                <p class="text-xs text-slate-500 mt-0.5">Informasi posisi, nomor punggung jersey, dan catatan pemain.</p>
                            </div>
                            <button type="button" onclick="switchTab('edit_player')" class="text-xs bg-slate-100 hover:bg-emerald-50 hover:text-emerald-700 text-slate-700 px-3 py-1.5 rounded-lg font-semibold transition border border-slate-200">
                                <?= $has_player_profile ? '✏️ Edit Biodata (Update)' : '+ Buat Biodata (Create)' ?>
                            </button>
                        </div>

                        <?php if ($has_player_profile): ?>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6">
                                <div class="bg-slate-50 p-4 rounded-xl border border-slate-100">
                                    <span class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider">Posisi Bermain</span>
                                    <div class="text-base font-bold text-emerald-700 mt-1 flex items-center gap-2">
                                        <span>🎯</span> <?= htmlspecialchars($profile['position'] ?: 'Belum diatur') ?>
                                    </div>
                                </div>
                                <div class="bg-slate-50 p-4 rounded-xl border border-slate-100">
                                    <span class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider">Nomor Punggung Jersey</span>
                                    <div class="text-base font-bold text-slate-900 mt-1 flex items-center gap-2">
                                        <span class="inline-block bg-emerald-600 text-white rounded-md px-2.5 py-0.5 text-xs font-black shadow-sm">
                                            #<?= htmlspecialchars($profile['jersey_number'] ? (string)$profile['jersey_number'] : '-') ?>
                                        </span>
                                    </div>
                                </div>
                                <div class="bg-slate-50 p-4 rounded-xl border border-slate-100">
                                    <span class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider">Kaki Dominan</span>
                                    <div class="text-sm font-semibold text-slate-800 mt-1 flex items-center gap-2">
                                        <span>👟</span> <?= htmlspecialchars(ucfirst($profile['preferred_foot'] ?? 'Belum diatur')) ?>
                                    </div>
                                </div>
                                <div class="bg-slate-50 p-4 rounded-xl border border-slate-100">
                                    <span class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider">Alamat Domisili</span>
                                    <div class="text-sm font-semibold text-slate-800 mt-1 flex items-center gap-2">
                                        <span>📍</span> <?= htmlspecialchars($profile['address'] ?: 'Belum dicantumkan') ?>
                                    </div>
                                </div>
                            </div>

                            <div class="bg-emerald-50/50 p-4 rounded-xl border border-emerald-100">
                                <span class="text-[11px] font-semibold text-emerald-800 uppercase tracking-wider">Bio / Slogan Pemain</span>
                                <p class="text-slate-700 text-sm mt-1.5 italic">
                                    "<?= nl2br(htmlspecialchars($profile['bio'] ?: 'Belum ada slogan atau catatan diri.')) ?>"
                                </p>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-8 px-4 bg-slate-50 rounded-2xl border-2 border-dashed border-slate-200">
                                <div class="w-14 h-14 bg-emerald-100 text-emerald-600 rounded-full flex items-center justify-center text-2xl mx-auto mb-3">
                                    ⚽
                                </div>
                                <h3 class="text-base font-bold text-slate-800 mb-1">Belum Ada Biodata Pemain</h3>
                                <p class="text-xs text-slate-500 max-w-sm mx-auto mb-4">
                                    Lengkapi posisi favorit, nomor punggung, dan slogan Anda sekarang (Operasi Create).
                                </p>
                                <button type="button" onclick="switchTab('edit_player')" class="inline-flex items-center gap-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold px-5 py-2.5 rounded-xl shadow-sm text-xs transition">
                                    <span>+</span> Buat Biodata Pemain (Create)
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Kartu Kontak Darurat & Sosmed (READ) -->
                    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 sm:p-8">
                        <div class="flex items-center justify-between pb-4 border-b border-slate-100 mb-6">
                            <div>
                                <h2 class="text-lg font-bold text-slate-900 flex items-center gap-2">
                                    <span>📞</span> Kontak Darurat & Media Sosial
                                </h2>
                                <p class="text-xs text-slate-500 mt-0.5">Daftar kontak alternatif atau nomor darurat pemain.</p>
                            </div>
                            <button type="button" onclick="switchTab('edit_contacts')" class="text-xs bg-emerald-600 hover:bg-emerald-700 text-white px-3 py-1.5 rounded-lg font-semibold transition flex items-center gap-1 shadow-sm">
                                <span>+</span> Kelola Kontak (CRUD)
                            </button>
                        </div>

                        <?php if (count($contacts) > 0): ?>
                            <div class="divide-y divide-slate-100">
                                <?php foreach ($contacts as $c): ?>
                                    <div class="py-3 flex items-center justify-between hover:bg-slate-50 px-3 rounded-lg transition">
                                        <div class="flex items-center gap-3">
                                            <span class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-700 flex items-center justify-center text-xs font-bold">
                                                <?= htmlspecialchars(mb_substr($c['type'], 0, 2)) ?>
                                            </span>
                                            <div>
                                                <p class="font-bold text-slate-800 text-xs sm:text-sm"><?= htmlspecialchars($c['title']) ?></p>
                                                <p class="text-[11px] text-slate-500"><?= htmlspecialchars($c['type']) ?>: <span class="font-mono text-slate-700"><?= htmlspecialchars($c['detail']) ?></span></p>
                                            </div>
                                        </div>
                                        <button type="button" onclick="switchTab('edit_contacts')" class="text-xs text-emerald-600 hover:text-emerald-800 font-medium">
                                            Kelola &rarr;
                                        </button>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <p class="text-center py-6 text-xs text-slate-400">
                                Belum ada kontak darurat atau sosmed yang ditambahkan.
                            </p>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Right 1 Col: Account Details & CRUD Legend -->
                <div class="space-y-6">
                    <!-- Kartu Informasi Akun (READ) -->
                    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6">
                        <h3 class="text-base font-bold text-slate-900 pb-3 border-b border-slate-100 mb-4 flex items-center gap-2">
                            <span>🔐</span> Data Akun Pengguna
                        </h3>
                        <div class="space-y-3 text-xs">
                            <div>
                                <span class="text-[10px] font-semibold text-slate-400 block uppercase">Nama Lengkap</span>
                                <span class="font-semibold text-slate-800 text-sm"><?= htmlspecialchars($user['name']) ?></span>
                            </div>
                            <div>
                                <span class="text-[10px] font-semibold text-slate-400 block uppercase">Alamat Email</span>
                                <span class="font-medium text-slate-800"><?= htmlspecialchars($user['email']) ?></span>
                            </div>
                            <div>
                                <span class="text-[10px] font-semibold text-slate-400 block uppercase">Nomor HP / WhatsApp</span>
                                <span class="font-medium text-slate-800"><?= htmlspecialchars($user['phone'] ?? '-') ?></span>
                            </div>
                            <div>
                                <span class="text-[10px] font-semibold text-slate-400 block uppercase">Status Password</span>
                                <span class="text-[10px] bg-emerald-50 text-emerald-700 px-2 py-0.5 rounded font-mono font-bold">Aman (Bcrypt)</span>
                            </div>
                        </div>

                        <div class="mt-5 pt-4 border-t border-slate-100 space-y-2">
                            <button type="button" onclick="switchTab('edit_account')" class="w-full text-center block bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold py-2 px-3 rounded-xl transition text-xs">
                                ✏️ Edit Akun & Foto (Update)
                            </button>
                            <button type="button" onclick="switchTab('edit_password')" class="w-full text-center block bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold py-2 px-3 rounded-xl transition text-xs">
                                🔒 Ganti Kata Sandi (Update)
                            </button>
                        </div>
                    </div>

                    <!-- CRUD Feature Summary -->
                    <div class="bg-gradient-to-br from-slate-900 to-slate-800 text-white rounded-2xl p-6 shadow-sm">
                        <h3 class="text-sm font-bold mb-1 flex items-center gap-2">
                            <span class="text-emerald-400">⚡</span> Panduan CRUD Fitur Profil
                        </h3>
                        <p class="text-[11px] text-slate-300 mb-3 leading-relaxed">
                            Semua operasi CRUD terintegrasi langsung di halaman ini:
                        </p>
                        <ul class="text-xs space-y-2 text-slate-200">
                            <li class="flex items-center gap-2">
                                <span class="w-4 h-4 rounded bg-emerald-500/20 text-emerald-400 flex items-center justify-center font-bold text-[9px]">C</span>
                                <span><strong>Create:</strong> Tambah biodata pemain, kontak, & foto</span>
                            </li>
                            <li class="flex items-center gap-2">
                                <span class="w-4 h-4 rounded bg-blue-500/20 text-blue-400 flex items-center justify-center font-bold text-[9px]">R</span>
                                <span><strong>Read:</strong> Lihat profil, detail kartu, & statistik</span>
                            </li>
                            <li class="flex items-center gap-2">
                                <span class="w-4 h-4 rounded bg-amber-500/20 text-amber-400 flex items-center justify-center font-bold text-[9px]">U</span>
                                <span><strong>Update:</strong> Edit nama, email, hp, foto, bio, & sandi</span>
                            </li>
                            <li class="flex items-center gap-2">
                                <span class="w-4 h-4 rounded bg-red-500/20 text-red-400 flex items-center justify-center font-bold text-[9px]">D</span>
                                <span><strong>Delete:</strong> Hapus foto, reset bio, hapus kontak & akun</span>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <!-- ====================================================================== -->
        <!-- TAB 2: EDIT AKUN & FOTO PROFIL (UPDATE & DELETE FOTO) -->
        <!-- ====================================================================== -->
        <div id="tab-edit_account" class="tab-pane <?= $active_tab === 'edit_account' ? '' : 'hidden' ?> space-y-8">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                <!-- Foto Profil (Avatar Upload & Delete) -->
                <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
                        <h2 class="text-sm font-bold text-slate-900 flex items-center gap-1.5">
                            <span>🖼️</span> Foto Profil (Avatar)
                        </h2>
                        <span class="bg-blue-100 text-blue-800 text-[9px] font-bold px-2 py-0.5 rounded-full uppercase">Update / Delete</span>
                    </div>

                    <div class="flex flex-col items-center text-center">
                        <div class="relative mb-4">
                            <?php if (!empty($profile['avatar']) && file_exists($avatar_dir . $profile['avatar'])): ?>
                                <img id="avatar-preview" src="<?= $avatar_dir . htmlspecialchars($profile['avatar']) ?>" alt="Avatar" class="w-28 h-28 rounded-2xl object-cover border-4 border-slate-100 shadow-md">
                            <?php else: ?>
                                <div id="avatar-preview-fallback" class="w-28 h-28 rounded-2xl bg-gradient-to-tr from-emerald-600 to-teal-500 text-white flex items-center justify-center font-bold text-4xl shadow-md border-4 border-slate-100">
                                    <?= strtoupper(mb_substr($user['name'], 0, 1)) ?>
                                </div>
                                <img id="avatar-preview" src="" alt="Avatar" class="w-28 h-28 rounded-2xl object-cover border-4 border-slate-100 shadow-md hidden">
                            <?php endif; ?>
                        </div>

                        <!-- Form Upload Foto (CREATE / UPDATE) -->
                        <form method="POST" action="" enctype="multipart/form-data" class="w-full space-y-3">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="action" value="upload_avatar">

                            <label class="block w-full cursor-pointer">
                                <input type="file" name="avatar" id="avatar-input" accept="image/jpeg,image/png,image/webp" required onchange="previewImage(event)" class="block w-full text-xs text-slate-500 file:mr-2 file:py-2 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100 cursor-pointer">
                            </label>
                            <p class="text-[11px] text-slate-400">JPG, PNG, WEBP (Maksimal 2 MB)</p>

                            <button type="submit" class="w-full bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-2 px-3 rounded-xl text-xs transition shadow-sm">
                                📤 Unggah / Ganti Foto (Update)
                            </button>
                        </form>

                        <!-- Form Hapus Foto (DELETE) -->
                        <?php if (!empty($profile['avatar'])): ?>
                            <form method="POST" action="" class="w-full mt-2.5" onsubmit="return confirm('Hapus foto profil dan kembali ke inisial nama default? (Delete)')">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="action" value="delete_avatar">
                                <button type="submit" class="w-full bg-red-50 hover:bg-red-100 text-red-600 font-semibold py-2 px-3 rounded-xl text-xs transition border border-red-100">
                                    🗑️ Hapus Foto Profil (Delete)
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Form Edit Data Akun Utama (UPDATE) -->
                <div class="md:col-span-2 bg-white p-6 sm:p-8 rounded-2xl shadow-sm border border-slate-200">
                    <div class="flex items-center justify-between pb-4 border-b border-slate-100 mb-6">
                        <div>
                            <h2 class="text-base font-bold text-slate-900 flex items-center gap-2">
                                <span>📝</span> Edit Data Akun Dasar (Update)
                            </h2>
                            <p class="text-xs text-slate-500 mt-0.5">Ubah nama lengkap, email login, dan nomor HP pengguna.</p>
                        </div>
                        <span class="bg-amber-100 text-amber-800 text-[10px] font-bold px-2 py-0.5 rounded-full uppercase">Update</span>
                    </div>

                    <form method="POST" action="" class="space-y-4">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="update_account">

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Nama Lengkap</label>
                            <input type="text" name="name" value="<?= htmlspecialchars($user['name']) ?>" required class="w-full px-4 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:border-emerald-500 focus:bg-white text-sm outline-none transition">
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Alamat Email</label>
                            <input type="email" name="email" value="<?= htmlspecialchars($user['email']) ?>" required class="w-full px-4 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:border-emerald-500 focus:bg-white text-sm outline-none transition">
                            <span class="text-[11px] text-slate-400 mt-1 block">Digunakan saat login ke sistem.</span>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Nomor Telepon / WhatsApp</label>
                            <input type="text" name="phone" value="<?= htmlspecialchars($user['phone'] ?? '') ?>" placeholder="081234567890" class="w-full px-4 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:border-emerald-500 focus:bg-white text-sm outline-none transition">
                        </div>

                        <div class="pt-4 border-t border-slate-100 flex items-center justify-end gap-2">
                            <button type="button" onclick="switchTab('overview')" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-100 font-semibold text-xs transition">
                                Batal
                            </button>
                            <button type="submit" class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold px-5 py-2.5 rounded-xl shadow-md text-xs transition flex items-center gap-1.5">
                                <span>💾</span> Simpan Perubahan Akun (Update)
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- ====================================================================== -->
        <!-- TAB 3: BIODATA PEMAIN (CREATE, UPDATE, DELETE) -->
        <!-- ====================================================================== -->
        <div id="tab-edit_player" class="tab-pane <?= $active_tab === 'edit_player' ? '' : 'hidden' ?> space-y-6">
            <div class="bg-white p-6 sm:p-8 rounded-2xl shadow-sm border border-slate-200">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-4 border-b border-slate-100 mb-6 gap-3">
                    <div>
                        <h2 class="text-base sm:text-lg font-bold text-slate-900 flex items-center gap-2">
                            <span>⚽</span> Kelola Biodata Pemain Mini Soccer (Create / Update / Delete)
                        </h2>
                        <p class="text-xs text-slate-500 mt-0.5">
                            <?= $has_player_profile ? 'Anda sudah memiliki biodata pemain. Silakan lakukan <strong>Update</strong> atau <strong>Delete</strong> di bawah.' : 'Biodata pemain belum dibuat. Silakan isi form di bawah untuk melakukan <strong>Create</strong> biodata baru.' ?>
                        </p>
                    </div>

                    <?php if ($has_player_profile): ?>
                        <span class="self-start sm:self-auto bg-emerald-100 text-emerald-800 text-xs font-bold px-3 py-1 rounded-full flex items-center gap-1">
                            <span>✔</span> Sudah Dibuat (Update / Delete)
                        </span>
                    <?php else: ?>
                        <span class="self-start sm:self-auto bg-amber-100 text-amber-800 text-xs font-bold px-3 py-1 rounded-full flex items-center gap-1">
                            <span>➕</span> Belum Ada (Silakan Create)
                        </span>
                    <?php endif; ?>
                </div>

                <form method="POST" action="" class="space-y-5">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="save_player_profile">

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Posisi Bermain Favorit</label>
                            <select name="position" class="w-full px-4 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:border-emerald-500 focus:bg-white text-sm outline-none transition">
                                <option value="">-- Pilih Posisi --</option>
                                <?php
                                $positions = ['Penyerang (Striker / Pivot)', 'Gelandang (Midfielder / Flank)', 'Bek (Defender / Anchor)', 'Kiper (Goalkeeper)', 'Bebas / Fleksibel'];
                                $current_pos = $profile['position'] ?? '';
                                foreach ($positions as $pos) {
                                    $selected = ($current_pos === $pos) ? 'selected' : '';
                                    echo "<option value=\"$pos\" $selected>$pos</option>";
                                }
                                ?>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Nomor Jersey Favorit</label>
                            <input type="number" name="jersey_number" min="1" max="99" value="<?= htmlspecialchars($profile['jersey_number'] ?? '') ?>" placeholder="Contoh: 10" class="w-full px-4 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:border-emerald-500 focus:bg-white text-sm outline-none transition">
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Kaki Dominan</label>
                            <select name="preferred_foot" class="w-full px-4 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:border-emerald-500 focus:bg-white text-sm outline-none transition">
                                <option value="kanan" <?= (($profile['preferred_foot'] ?? 'kanan') === 'kanan') ? 'selected' : '' ?>>Kaki Kanan</option>
                                <option value="kiri" <?= (($profile['preferred_foot'] ?? '') === 'kiri') ? 'selected' : '' ?>>Kaki Kiri</option>
                                <option value="keduanya" <?= (($profile['preferred_foot'] ?? '') === 'keduanya') ? 'selected' : '' ?>>Kedua Kaki (Ambidextrous)</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Alamat Domisili / Kota</label>
                        <input type="text" name="address" value="<?= htmlspecialchars($profile['address'] ?? '') ?>" placeholder="Contoh: Jakarta Barat, DKI Jakarta" class="w-full px-4 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:border-emerald-500 focus:bg-white text-sm outline-none transition">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Bio / Slogan Pemain</label>
                        <textarea name="bio" rows="3" placeholder="Tuliskan bio atau moto bermain sepak bola Anda..." class="w-full px-4 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:border-emerald-500 focus:bg-white text-sm outline-none transition"><?= htmlspecialchars($profile['bio'] ?? '') ?></textarea>
                    </div>

                    <div class="pt-4 border-t border-slate-100 flex flex-wrap items-center justify-between gap-4">
                        <?php if ($has_player_profile): ?>
                            <!-- DELETE Tombol Hapus Biodata -->
                            <button type="submit" name="action" value="delete_player_profile" onclick="return confirm('Hapus seluruh biodata pemain ini? (Delete Profile)')" class="bg-red-50 hover:bg-red-100 text-red-600 font-bold px-4 py-2.5 rounded-xl transition text-xs flex items-center gap-1.5 border border-red-200">
                                <span>🗑️</span> Hapus Biodata Pemain (Delete)
                            </button>
                        <?php else: ?>
                            <div></div>
                        <?php endif; ?>

                        <!-- CREATE / UPDATE Tombol Simpan -->
                        <div class="flex items-center gap-2">
                            <button type="button" onclick="switchTab('overview')" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-100 font-semibold text-xs transition">
                                Batal
                            </button>
                            <button type="submit" class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold px-5 py-2.5 rounded-xl shadow-md transition text-xs flex items-center gap-1.5">
                                <span>💾</span> <?= $has_player_profile ? 'Perbarui Biodata (Update)' : 'Buat Biodata Pemain (Create)' ?>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- ====================================================================== -->
        <!-- TAB 4: KONTAK DARURAT & SOSIAL MEDIA (CRUD LENGKAP) -->
        <!-- ====================================================================== -->
        <div id="tab-edit_contacts" class="tab-pane <?= $active_tab === 'edit_contacts' ? '' : 'hidden' ?> space-y-8">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <!-- FORM CREATE KONTAK -->
                <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
                        <h2 class="text-sm font-bold text-slate-900 flex items-center gap-1.5">
                            <span>➕</span> Tambah Kontak Baru (Create)
                        </h2>
                        <span class="bg-emerald-100 text-emerald-800 text-[9px] font-bold px-2 py-0.5 rounded-full uppercase">Create</span>
                    </div>
                    <p class="text-xs text-slate-500 mb-4">Tambahkan nomor darurat atau akun media sosial pemain.</p>

                    <form method="POST" action="" class="space-y-3.5">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="create_contact">

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Jenis Kontak</label>
                            <select name="contact_type" required class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 focus:border-emerald-500 focus:bg-white text-xs outline-none">
                                <option value="Kontak Darurat">Kontak Darurat</option>
                                <option value="WhatsApp Cadangan">WhatsApp Cadangan</option>
                                <option value="Instagram">Instagram</option>
                                <option value="Nomor Teman / Tim">Nomor Teman / Tim</option>
                                <option value="Lainnya">Lainnya</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Nama / Label</label>
                            <input type="text" name="contact_title" placeholder="Contoh: Ayah / @username_ig" required class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 focus:border-emerald-500 focus:bg-white text-xs outline-none">
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Nomor HP / Username</label>
                            <input type="text" name="contact_detail" placeholder="081298765432" required class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 focus:border-emerald-500 focus:bg-white text-xs outline-none">
                        </div>

                        <button type="submit" class="w-full bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-2.5 px-4 rounded-xl text-xs transition shadow-sm flex items-center justify-center gap-1.5 mt-2">
                            <span>+</span> Tambah Kontak Baru (Create)
                        </button>
                    </form>
                </div>

                <!-- DAFTAR KONTAK (READ, UPDATE, DELETE) -->
                <div class="lg:col-span-2 bg-white p-6 sm:p-8 rounded-2xl shadow-sm border border-slate-200">
                    <div class="flex items-center justify-between pb-4 border-b border-slate-100 mb-6">
                        <div>
                            <h2 class="text-base font-bold text-slate-900 flex items-center gap-2">
                                <span>📋</span> Daftar Kontak Tersimpan (Read & Action)
                            </h2>
                            <p class="text-xs text-slate-500 mt-0.5">Lihat, ubah (Update), atau hapus (Delete) kontak Anda.</p>
                        </div>
                        <span class="bg-blue-100 text-blue-800 text-[10px] font-bold px-2.5 py-0.5 rounded-full uppercase"><?= count($contacts) ?> Item</span>
                    </div>

                    <?php if (count($contacts) > 0): ?>
                        <div class="divide-y divide-slate-100">
                            <?php foreach ($contacts as $c): ?>
                                <div class="py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-xl bg-slate-100 text-emerald-700 flex items-center justify-center font-bold text-xs">
                                            <?= htmlspecialchars(mb_substr($c['type'], 0, 2)) ?>
                                        </div>
                                        <div>
                                            <p class="font-bold text-slate-900 text-xs sm:text-sm"><?= htmlspecialchars($c['title']) ?></p>
                                            <p class="text-[11px] text-slate-500 font-mono mt-0.5">
                                                <span class="bg-slate-100 px-1.5 py-0.5 rounded text-slate-700 font-sans"><?= htmlspecialchars($c['type']) ?>:</span>
                                                <?= htmlspecialchars($c['detail']) ?>
                                            </p>
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-2 self-end sm:self-auto">
                                        <!-- Edit Contact (UPDATE) -->
                                        <button type="button" onclick="openEditContactModal(<?= $c['id'] ?>, '<?= htmlspecialchars(addslashes($c['type'])) ?>', '<?= htmlspecialchars(addslashes($c['title'])) ?>', '<?= htmlspecialchars(addslashes($c['detail'])) ?>')" class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-emerald-50 hover:text-emerald-700 text-slate-700 text-xs font-semibold transition border border-slate-200">
                                            ✏️ Edit (Update)
                                        </button>

                                        <!-- Delete Contact (DELETE) -->
                                        <form method="POST" action="" onsubmit="return confirm('Hapus kontak ini? (Delete)')">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="action" value="delete_contact">
                                            <input type="hidden" name="contact_id" value="<?= $c['id'] ?>">
                                            <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-red-50 hover:bg-red-100 text-red-600 text-xs font-semibold transition border border-red-100">
                                                🗑️ Hapus (Delete)
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-8 bg-slate-50 rounded-xl border border-dashed border-slate-200">
                            <span class="text-2xl block mb-2">📭</span>
                            <p class="text-xs text-slate-500 font-medium">Belum ada kontak tambahan.</p>
                            <p class="text-[11px] text-slate-400 mt-0.5">Gunakan form di samping untuk menambah kontak (Create).</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ====================================================================== -->
        <!-- TAB 5: GANTI KATA SANDI (UPDATE PASSWORD) -->
        <!-- ====================================================================== -->
        <div id="tab-edit_password" class="tab-pane <?= $active_tab === 'edit_password' ? '' : 'hidden' ?> max-w-xl mx-auto">
            <div class="bg-white p-6 sm:p-8 rounded-2xl shadow-sm border border-slate-200">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100 mb-6">
                    <div>
                        <h2 class="text-base font-bold text-slate-900 flex items-center gap-2">
                            <span>🔒</span> Ganti Kata Sandi (Update Password)
                        </h2>
                        <p class="text-xs text-slate-500 mt-0.5">Perbarui kata sandi akun untuk menjaga keamanan.</p>
                    </div>
                    <span class="bg-amber-100 text-amber-800 text-[9px] font-bold px-2 py-0.5 rounded-full uppercase">Update</span>
                </div>

                <form method="POST" action="" class="space-y-4">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="update_password">

                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Kata Sandi Lama</label>
                        <input type="password" name="old_password" required placeholder="Kata sandi saat ini" class="w-full px-4 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:border-emerald-500 focus:bg-white text-sm outline-none transition">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Kata Sandi Baru</label>
                        <input type="password" name="new_password" required minlength="6" placeholder="Minimal 6 karakter" class="w-full px-4 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:border-emerald-500 focus:bg-white text-sm outline-none transition">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Ulangi Kata Sandi Baru</label>
                        <input type="password" name="confirm_password" required minlength="6" placeholder="Ulangi kata sandi baru" class="w-full px-4 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:border-emerald-500 focus:bg-white text-sm outline-none transition">
                    </div>

                    <div class="pt-4 border-t border-slate-100 flex items-center justify-end gap-2">
                        <button type="button" onclick="switchTab('overview')" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-100 font-semibold text-xs transition">
                            Batal
                        </button>
                        <button type="submit" class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold px-5 py-2.5 rounded-xl shadow-md text-xs transition flex items-center gap-1.5">
                            <span>🔑</span> Simpan Sandi Baru (Update)
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ====================================================================== -->
        <!-- TAB 6: HAPUS AKUN USER (DELETE USER ACCOUNT) -->
        <!-- ====================================================================== -->
        <div id="tab-delete_account" class="tab-pane <?= $active_tab === 'delete_account' ? '' : 'hidden' ?> max-w-xl mx-auto">
            <div class="bg-white p-6 sm:p-8 rounded-2xl shadow-sm border border-red-200">
                <div class="flex items-center gap-3 pb-4 border-b border-red-100 mb-6 text-red-600">
                    <span class="text-3xl">⚠️</span>
                    <div>
                        <h2 class="text-base sm:text-lg font-bold text-red-700">Hapus Akun Pengguna (Delete Account)</h2>
                        <p class="text-xs text-red-500 mt-0.5">Operasi ini menghapus akun dan semua data terkait secara permanen.</p>
                    </div>
                </div>

                <div class="bg-red-50 p-4 rounded-xl text-xs text-red-700 leading-relaxed mb-5 border border-red-100">
                    <p class="font-bold mb-1">Konsekuensi Penghapusan Akun:</p>
                    <ul class="list-disc list-inside space-y-0.5">
                        <li>Data akun, profil pemain, dan foto profil akan dihapus permanen.</li>
                        <li>Seluruh riwayat booking, status pembayaran, dan posting mabar akan dihapus.</li>
                        <li>Sesi login Anda akan langsung dihentikan.</li>
                    </ul>
                </div>

                <form method="POST" action="" class="space-y-4" onsubmit="return confirm('Apakah Anda yakin 100% ingin menghapus akun ini secara permanen?')">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="delete_account">

                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Konfirmasi Kata Sandi Akun</label>
                        <input type="password" name="delete_confirm_password" required placeholder="Masukkan kata sandi untuk konfirmasi" class="w-full px-4 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:border-red-500 focus:bg-white text-sm outline-none transition">
                    </div>

                    <div class="flex items-start gap-2 pt-1">
                        <input type="checkbox" id="agree_delete" name="agree_delete" required class="mt-1 rounded text-red-600 focus:ring-red-500 cursor-pointer">
                        <label for="agree_delete" class="text-xs text-slate-600 cursor-pointer">
                            Saya memahami dan menyetujui bahwa akun saya akan dihapus permanen dari sistem.
                        </label>
                    </div>

                    <div class="pt-4 border-t border-slate-100 flex items-center justify-end gap-2">
                        <button type="button" onclick="switchTab('overview')" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-100 font-semibold text-xs transition">
                            Batal
                        </button>
                        <button type="submit" class="bg-red-600 hover:bg-red-700 text-white font-bold px-5 py-2.5 rounded-xl shadow-md text-xs transition flex items-center gap-1.5">
                            <span>🗑️</span> Hapus Akun Permanen (Delete)
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </main>

    <!-- Modal Edit Contact (UPDATE) -->
    <div id="edit-contact-modal" class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-50 flex items-center justify-center hidden p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-slate-200 animate-in fade-in duration-200">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
                <h3 class="font-bold text-slate-900 flex items-center gap-2 text-sm">
                    <span>✏️</span> Edit Kontak (Update)
                </h3>
                <button type="button" onclick="closeEditContactModal()" class="text-slate-400 hover:text-slate-600 font-bold text-lg">&times;</button>
            </div>

            <form method="POST" action="" class="space-y-3.5">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="update_contact">
                <input type="hidden" name="contact_id" id="modal-contact-id">

                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Jenis Kontak</label>
                    <select name="contact_type" id="modal-contact-type" required class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 focus:border-emerald-500 focus:bg-white text-xs outline-none">
                        <option value="Kontak Darurat">Kontak Darurat</option>
                        <option value="WhatsApp Cadangan">WhatsApp Cadangan</option>
                        <option value="Instagram">Instagram</option>
                        <option value="Nomor Teman / Tim">Nomor Teman / Tim</option>
                        <option value="Lainnya">Lainnya</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Label / Nama Kontak</label>
                    <input type="text" name="contact_title" id="modal-contact-title" required class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 focus:border-emerald-500 focus:bg-white text-xs outline-none">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Nomor HP / Username / Link</label>
                    <input type="text" name="contact_detail" id="modal-contact-detail" required class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 focus:border-emerald-500 focus:bg-white text-xs outline-none">
                </div>

                <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                    <button type="button" onclick="closeEditContactModal()" class="px-3.5 py-1.5 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-100 font-semibold text-xs transition">
                        Batal
                    </button>
                    <button type="submit" class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-1.5 px-4 rounded-xl text-xs transition shadow-sm">
                        Simpan Perubahan (Update)
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Script for Tab Switching, Image Preview, and Modal -->
    <script>
        function switchTab(tabId) {
            document.querySelectorAll('.tab-pane').forEach(el => el.classList.add('hidden'));
            document.querySelectorAll('.tab-btn').forEach(btn => {
                btn.className = 'tab-btn px-4 py-2 rounded-xl text-xs sm:text-sm font-bold transition flex items-center gap-1.5 bg-white text-slate-600 hover:bg-slate-100 border border-slate-200';
            });

            const targetPane = document.getElementById('tab-' + tabId);
            const targetBtn = document.getElementById('btn-tab-' + tabId);

            if (targetPane) {
                targetPane.classList.remove('hidden');
            }
            if (targetBtn) {
                if (tabId === 'delete_account') {
                    targetBtn.className = 'tab-btn px-4 py-2 rounded-xl text-xs sm:text-sm font-bold transition flex items-center gap-1.5 bg-red-600 text-white shadow-sm';
                } else {
                    targetBtn.className = 'tab-btn px-4 py-2 rounded-xl text-xs sm:text-sm font-bold transition flex items-center gap-1.5 bg-emerald-600 text-white shadow-sm';
                }
            }
        }

        function previewImage(event) {
            const input = event.target;
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const preview = document.getElementById('avatar-preview');
                    const fallback = document.getElementById('avatar-preview-fallback');
                    if (preview) {
                        preview.src = e.target.result;
                        preview.classList.remove('hidden');
                    }
                    if (fallback) {
                        fallback.classList.add('hidden');
                    }
                }
                reader.readAsDataURL(input.files[0]);
            }
        }

        function openEditContactModal(id, type, title, detail) {
            document.getElementById('modal-contact-id').value = id;
            document.getElementById('modal-contact-type').value = type;
            document.getElementById('modal-contact-title').value = title;
            document.getElementById('modal-contact-detail').value = detail;
            document.getElementById('edit-contact-modal').classList.remove('hidden');
        }

        function closeEditContactModal() {
            document.getElementById('edit-contact-modal').classList.add('hidden');
        }
    </script>
</body>
</html>
