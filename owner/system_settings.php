<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'owner') {
    header("Location: ../login.php");
    exit();
}

include '../config.php';

$success = '';
$error = '';

$create_table_query = "CREATE TABLE IF NOT EXISTS system_settings (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    value TEXT NOT NULL,
    description TEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)";

if (!mysqli_query($conn, $create_table_query)) {
    $error = "Gagal membuat tabel system_settings: " . mysqli_error($conn);
}
$check_settings = "SELECT COUNT(*) as count FROM system_settings";
$result = mysqli_query($conn, $check_settings);
$row = mysqli_fetch_assoc($result);

if ($row['count'] == 0) {
    // Insert default settings
    $default_settings = [
        "INSERT INTO system_settings (name, value, description) VALUES ('site_name', 'Sistem Manajemen User', 'Nama website/aplikasi')",
        "INSERT INTO system_settings (name, value, description) VALUES ('site_description', 'Sistem manajemen user dengan fitur lengkap', 'Deskripsi website/aplikasi')",
        "INSERT INTO system_settings (name, value, description) VALUES ('admin_email', 'admin@example.com', 'Email administrator')",
        "INSERT INTO system_settings (name, value, description) VALUES ('max_login_attempts', '3', 'Maksimal percobaan login gagal')",
        "INSERT INTO system_settings (name, value, description) VALUES ('session_timeout', '30', 'Timeout session dalam menit')",
        "INSERT INTO system_settings (name, value, description) VALUES ('maintenance_mode', '0', 'Mode maintenance (1=aktif, 0=nonaktif)')",
        "INSERT INTO system_settings (name, value, description) VALUES ('user_registration', '1', 'Pendaftaran user baru (1=aktif, 0=nonaktif)')"
    ];
    
    foreach ($default_settings as $query) {
        if (!mysqli_query($conn, $query)) {
            $error = "Gagal insert default settings: " . mysqli_error($conn);
        }
    }
}

if (isset($_POST['save_settings'])) {
    $site_name = cleanInput($_POST['site_name']);
    $site_description = cleanInput($_POST['site_description']);
    $admin_email = cleanInput($_POST['admin_email']);
    $max_login_attempts = cleanInput($_POST['max_login_attempts']);
    $session_timeout = cleanInput($_POST['session_timeout']);
    $maintenance_mode = isset($_POST['maintenance_mode']) ? 1 : 0;
    $user_registration = isset($_POST['user_registration']) ? 1 : 0;
    $settings_updated = true;
    
    $queries = [
        "UPDATE system_settings SET value = '$site_name' WHERE name = 'site_name'",
        "UPDATE system_settings SET value = '$site_description' WHERE name = 'site_description'",
        "UPDATE system_settings SET value = '$admin_email' WHERE name = 'admin_email'",
        "UPDATE system_settings SET value = '$max_login_attempts' WHERE name = 'max_login_attempts'",
        "UPDATE system_settings SET value = '$session_timeout' WHERE name = 'session_timeout'",
        "UPDATE system_settings SET value = '$maintenance_mode' WHERE name = 'maintenance_mode'",
        "UPDATE system_settings SET value = '$user_registration' WHERE name = 'user_registration'"
    ];
    
    foreach ($queries as $query) {
        if (!mysqli_query($conn, $query)) {
            $settings_updated = false;
            $error = "Gagal menyimpan pengaturan: " . mysqli_error($conn);
            break;
        }
    }
    
    if ($settings_updated) {
        $success = "Pengaturan sistem berhasil diperbarui!";
    }
}

if (isset($_POST['reset_settings'])) {
    $default_settings = [
        "UPDATE system_settings SET value = 'Sistem Manajemen User' WHERE name = 'site_name'",
        "UPDATE system_settings SET value = 'Sistem manajemen user dengan fitur lengkap' WHERE name = 'site_description'",
        "UPDATE system_settings SET value = 'admin@example.com' WHERE name = 'admin_email'",
        "UPDATE system_settings SET value = '3' WHERE name = 'max_login_attempts'",
        "UPDATE system_settings SET value = '30' WHERE name = 'session_timeout'",
        "UPDATE system_settings SET value = '0' WHERE name = 'maintenance_mode'",
        "UPDATE system_settings SET value = '1' WHERE name = 'user_registration'"
    ];
    
    $reset_success = true;
    foreach ($default_settings as $query) {
        if (!mysqli_query($conn, $query)) {
            $reset_success = false;
            $error = "Gagal reset pengaturan: " . mysqli_error($conn);
            break;
        }
    }
    
    if ($reset_success) {
        $success = "Pengaturan berhasil direset ke nilai default!";
    }
}

// Ambil pengaturan saat ini
$settings_query = "SELECT name, value FROM system_settings";
$settings_result = mysqli_query($conn, $settings_query);
$settings = [];
while ($row = mysqli_fetch_assoc($settings_result)) {
    $settings[$row['name']] = $row['value'];
}

// Get system 
$stats_query = "SELECT 
                (SELECT COUNT(*) FROM users) as total_users,
                (SELECT COUNT(*) FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)) as new_users_week,
                (SELECT COUNT(*) FROM users WHERE status = 'active') as active_users,
                (SELECT COUNT(*) FROM users WHERE status = 'inactive') as inactive_users";
$stats_result = mysqli_query($conn, $stats_query);
$system_stats = mysqli_fetch_assoc($stats_result);
$activities_query = "SELECT username, 'Login' as action, created_at as timestamp FROM users 
                    ORDER BY created_at DESC LIMIT 5";
$activities_result = mysqli_query($conn, $activities_query);


?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Settings - Owner</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-gray-100">
    <!-- Navigation -->
    <nav class="bg-purple-600 text-white shadow-lg">
        <div class="container mx-auto px-4">
            <div class="flex justify-between items-center py-4">
                <div class="flex items-center space-x-4">
                    <a href="dashboard.php" class="flex items-center space-x-2 hover:text-purple-200">
                        <i class="fas fa-arrow-left"></i>
                        <span>Kembali ke Dashboard</span>
                    </a>
                    <i class="fas fa-cog text-2xl"></i>
                    <h1 class="text-xl font-bold">System Settings</h1>
                </div>
                <div class="flex items-center space-x-4">
                    <span><?php echo $_SESSION['nama_lengkap']; ?></span>
                    <span class="bg-purple-500 px-3 py-1 rounded-full text-sm">Owner</span>
                    <a href="../logout.php" class="bg-red-500 hover:bg-red-600 px-4 py-2 rounded-lg transition">
                        <i class="fas fa-sign-out-alt mr-2"></i>Logout
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="container mx-auto px-4 py-8">
        <!-- Notifications -->
        <?php if (!empty($success)): ?>
            <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded-lg mb-6 flex items-center">
                <i class="fas fa-check-circle mr-2"></i>
                <span><?php echo $success; ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-lg mb-6 flex items-center">
                <i class="fas fa-exclamation-triangle mr-2"></i>
                <span><?php echo $error; ?></span>
            </div>
        <?php endif; ?>

        <!-- System Statistics -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <!-- Total Users -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-blue-100 text-blue-600">
                        <i class="fas fa-users text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Total Users</h3>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo $system_stats['total_users']; ?></p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-green-100 text-green-600">
                        <i class="fas fa-user-plus text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">User Baru (7 Hari)</h3>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo $system_stats['new_users_week']; ?></p>
                    </div>
                </div>
            </div>

            <!-- Active Users -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-purple-100 text-purple-600">
                        <i class="fas fa-user-check text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">User Aktif</h3>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo $system_stats['active_users']; ?></p>
                    </div>
                </div>
            </div>

            <!-- Inactive Users -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-orange-100 text-orange-600">
                        <i class="fas fa-user-times text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">User Nonaktif</h3>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo $system_stats['inactive_users']; ?></p>
                    </div>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <div class="lg:col-span-2">
                <div class="bg-white rounded-lg shadow">
                    <div class="px-6 py-4 border-b border-gray-200">
                        <h2 class="text-xl font-semibold text-gray-800">Pengaturan Sistem</h2>
                        <p class="text-gray-600 text-sm">Kelola konfigurasi dan preferensi sistem</p>
                    </div>
                    
                    <form method="POST" class="p-6 space-y-6">
                        <div class="space-y-4">
                            <h3 class="text-lg font-medium text-gray-900 border-b pb-2">
                                <i class="fas fa-globe mr-2 text-blue-500"></i>Pengaturan Umum
                            </h3>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-signature mr-1 text-blue-500"></i>Nama Situs *
                                </label>
                                <input type="text" name="site_name" value="<?php echo htmlspecialchars($settings['site_name']); ?>" required 
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent"
                                       placeholder="Nama website/aplikasi">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-align-left mr-1 text-green-500"></i>Deskripsi Situs
                                </label>
                                <textarea name="site_description" rows="3"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent"
                                       placeholder="Deskripsi website/aplikasi"><?php echo htmlspecialchars($settings['site_description']); ?></textarea>
                            </div>

                            <!-- Admin Email -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-envelope mr-1 text-purple-500"></i>Email Administrator *
                                </label>
                                <input type="email" name="admin_email" value="<?php echo htmlspecialchars($settings['admin_email']); ?>" required 
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent"
                                       placeholder="admin@example.com">
                            </div>
                        </div>

                        <!-- Security Settings -->
                        <div class="space-y-4">
                            <h3 class="text-lg font-medium text-gray-900 border-b pb-2">
                                <i class="fas fa-shield-alt mr-2 text-red-500"></i>Pengaturan Keamanan
                            </h3>
                            
                            <!-- Max Login Attempts -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-lock mr-1 text-red-500"></i>Maksimal Percobaan Login
                                </label>
                                <input type="number" name="max_login_attempts" value="<?php echo $settings['max_login_attempts']; ?>" min="1" max="10"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent"
                                       placeholder="3">
                                <p class="text-xs text-gray-500 mt-1">Jumlah maksimal percobaan login gagal sebelum akun terkunci</p>
                            </div>

                            <!-- Session Timeout -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-clock mr-1 text-orange-500"></i>Session Timeout (menit)
                                </label>
                                <input type="number" name="session_timeout" value="<?php echo $settings['session_timeout']; ?>" min="5" max="480"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent"
                                       placeholder="30">
                                <p class="text-xs text-gray-500 mt-1">Waktu timeout session dalam menit</p>
                            </div>
                        </div>

                        <!-- System Features -->
                        <div class="space-y-4">
                            <h3 class="text-lg font-medium text-gray-900 border-b pb-2">
                                <i class="fas fa-sliders-h mr-2 text-purple-500"></i>Fitur Sistem
                            </h3>
                            
                            <!-- Maintenance Mode -->
                            <div class="flex items-center justify-between p-4 bg-gray-50 rounded-lg">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">
                                        <i class="fas fa-tools mr-1 text-yellow-500"></i>Maintenance Mode
                                    </label>
                                    <p class="text-xs text-gray-500">Nonaktifkan akses publik ke sistem</p>
                                </div>
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="checkbox" name="maintenance_mode" value="1" 
                                           <?php echo $settings['maintenance_mode'] == '1' ? 'checked' : ''; ?> 
                                           class="sr-only peer">
                                    <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-purple-600"></div>
                                </label>
                            </div>

                            <!-- User Registration -->
                            <div class="flex items-center justify-between p-4 bg-gray-50 rounded-lg">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">
                                        <i class="fas fa-user-plus mr-1 text-green-500"></i>Pendaftaran User Baru
                                    </label>
                                    <p class="text-xs text-gray-500">Izinkan pendaftaran user baru</p>
                                </div>
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="checkbox" name="user_registration" value="1" 
                                           <?php echo $settings['user_registration'] == '1' ? 'checked' : ''; ?> 
                                           class="sr-only peer">
                                    <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-purple-600"></div>
                                </label>
                            </div>
                        </div>

                        <!-- Action Buttons -->
                        <div class="flex justify-between pt-6 border-t">
                            <button type="submit" name="reset_settings" 
                                    onclick="return confirmReset()"
                                    class="px-6 py-2 border border-gray-300 text-gray-700 rounded-md hover:bg-gray-50 transition duration-200">
                                <i class="fas fa-undo mr-2"></i>Reset to Default
                            </button>
                            <div class="space-x-3">
                                <button type="button" onclick="window.location.href='dashboard.php'" 
                                        class="px-6 py-2 border border-gray-300 text-gray-700 rounded-md hover:bg-gray-50 transition duration-200">
                                    <i class="fas fa-times mr-2"></i>Batal
                                </button>
                                <button type="submit" name="save_settings" 
                                        class="px-6 py-2 bg-purple-500 text-white rounded-md hover:bg-purple-600 transition duration-200">
                                    <i class="fas fa-save mr-2"></i>Simpan Pengaturan
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
            <div class="space-y-6">
                <!-- System Information -->
                <div class="bg-white rounded-lg shadow">
                    <div class="px-6 py-4 border-b border-gray-200">
                        <h3 class="text-lg font-semibold text-gray-800">
                            <i class="fas fa-info-circle mr-2 text-blue-500"></i>Informasi Sistem
                        </h3>
                    </div>
                    <div class="p-6 space-y-4">
                        <div class="flex justify-between items-center">
                            <span class="text-sm text-gray-600">PHP Version</span>
                            <span class="text-sm font-medium text-gray-900"><?php echo phpversion(); ?></span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-sm text-gray-600">Database</span>
                            <span class="text-sm font-medium text-gray-900">MySQL</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-sm text-gray-600">Server Time</span>
                            <span class="text-sm font-medium text-gray-900"><?php echo date('Y-m-d H:i:s'); ?></span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-sm text-gray-600">Maintenance Mode</span>
                            <span class="text-sm font-medium <?php echo $settings['maintenance_mode'] == '1' ? 'text-red-600' : 'text-green-600'; ?>">
                                <?php echo $settings['maintenance_mode'] == '1' ? 'AKTIF' : 'Nonaktif'; ?>
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Quick Actions -->
                <div class="bg-white rounded-lg shadow">
                    <div class="px-6 py-4 border-b border-gray-200">
                        <h3 class="text-lg font-semibold text-gray-800">
                            <i class="fas fa-bolt mr-2 text-yellow-500"></i>Quick Actions
                        </h3>
                    </div>
                    <div class="p-6 space-y-3">
                        <a href="users.php" class="flex items-center p-3 bg-purple-50 text-purple-700 rounded-lg hover:bg-purple-100 transition duration-200">
                            <i class="fas fa-users mr-3"></i>
                            <span>Kelola Users</span>
                        </a>
                    </div>
                </div>

                <!-- Recent Activities -->
                <div class="bg-white rounded-lg shadow">
                    <div class="px-6 py-4 border-b border-gray-200">
                        <h3 class="text-lg font-semibold text-gray-800">
                            <i class="fas fa-history mr-2 text-gray-500"></i>Aktivitas Terbaru
                        </h3>
                    </div>
                    <div class="p-4 max-h-80 overflow-y-auto">
                        <?php if (mysqli_num_rows($activities_result) > 0): ?>
                            <div class="space-y-3">
                                <?php while ($activity = mysqli_fetch_assoc($activities_result)): ?>
                                <div class="flex items-start space-x-3 p-3 bg-gray-50 rounded-lg">
                                    <div class="flex-shrink-0 w-8 h-8 bg-purple-100 rounded-full flex items-center justify-center">
                                        <i class="fas fa-user text-purple-600 text-sm"></i>
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="text-sm font-medium text-gray-900"><?php echo $activity['username']; ?></p>
                                        <p class="text-sm text-gray-600"><?php echo $activity['action']; ?></p>
                                        <p class="text-xs text-gray-400"><?php echo date('M j, H:i', strtotime($activity['timestamp'])); ?></p>
                                    </div>
                                </div>
                                <?php endwhile; ?>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-8 text-gray-500">
                                <i class="fas fa-info-circle text-3xl mb-3 text-gray-300"></i>
                                <p class="text-sm">Belum ada aktivitas</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Auto-hide alerts
        setTimeout(() => {
            const alerts = document.querySelectorAll('.bg-green-100, .bg-red-100');
            alerts.forEach(alert => {
                alert.style.transition = 'opacity 0.5s ease';
                alert.style.opacity = '0';
                setTimeout(() => {
                    if (alert.parentNode) {
                        alert.remove();
                    }
                }, 500);
            });
        }, 5000);

        // Confirm reset settings
        function confirmReset() {
            return confirm('Yakin ingin mereset semua pengaturan ke nilai default?');
        }

        // Toggle
        document.querySelectorAll('input[type="checkbox"]').forEach(checkbox => {
            checkbox.addEventListener('change', function() {
                const parent = this.closest('label');
                if (this.checked) {
                    parent.querySelector('div').classList.add('peer-checked:bg-purple-600');
                } else {
                    parent.querySelector('div').classList.remove('peer-checked:bg-purple-600');
                }
            });
        });
    </script>
</body>
</html>