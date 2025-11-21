<?php
session_start();
// Cek auth dan role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'owner') {
    header("Location: ../login.php");
    exit();
}

include '../config.php';
$current_month = date('Y-m');

// Total Pendapatan Bulan Ini
$revenue_query = "SELECT COALESCE(SUM(total), 0) as total FROM transactions WHERE DATE_FORMAT(created_at, '%Y-%m') = '$current_month'";
$revenue_result = mysqli_query($conn, $revenue_query);
$monthly_revenue = mysqli_fetch_assoc($revenue_result)['total'];

// Total Transaksi Bulan Ini
$transactions_query = "SELECT COUNT(*) as total FROM transactions WHERE DATE_FORMAT(created_at, '%Y-%m') = '$current_month'";
$transactions_result = mysqli_query($conn, $transactions_query);
$monthly_transactions = mysqli_fetch_assoc($transactions_result)['total'];

// Total Produk
$products_query = "SELECT COUNT(*) as total FROM products";
$products_result = mysqli_query($conn, $products_query);
$total_products = mysqli_fetch_assoc($products_result)['total'];

// Total Admin Aktif
$admins_query = "SELECT COUNT(*) as total FROM users WHERE role = 'admin' AND status = 'active'";
$admins_result = mysqli_query($conn, $admins_query);
$total_admins = mysqli_fetch_assoc($admins_result)['total'];

// Data Hari Ini
$today = date('Y-m-d');
$today_revenue_query = "SELECT COALESCE(SUM(total), 0) as revenue, COUNT(*) as transactions FROM transactions WHERE DATE(created_at) = '$today'";
$today_result = mysqli_query($conn, $today_revenue_query);
$today_data = mysqli_fetch_assoc($today_result);

// Rata-rata Pendapatan
$avg_daily_query = "SELECT 
                    COALESCE(AVG(daily_revenue), 0) as avg_revenue
                    FROM (
                        SELECT 
                            DATE(created_at) as date,
                            SUM(total) as daily_revenue
                        FROM transactions 
                        WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
                        GROUP BY DATE(created_at)
                    ) as daily_data";
$avg_daily_result = mysqli_query($conn, $avg_daily_query);
$avg_daily_data = mysqli_fetch_assoc($avg_daily_result);

// admin aktif
$active_admins_today_query = "SELECT COUNT(DISTINCT cashier_id) as active_admins FROM transactions WHERE DATE(created_at) = '$today'";
$active_admins_today_result = mysqli_query($conn, $active_admins_today_query);
$active_admins_today_data = mysqli_fetch_assoc($active_admins_today_result);
$active_admins_today = $active_admins_today_data['active_admins'] ?? 0;

// Transaksi Tertinggi Hari Ini
$highest_transaction_query = "SELECT MAX(total) as highest FROM transactions WHERE DATE(created_at) = '$today'";
$highest_result = mysqli_query($conn, $highest_transaction_query);
$highest_data = mysqli_fetch_assoc($highest_result);
$highest_transaction = $highest_data['highest'] ?? 0;

$today_data['revenue'] = $today_data['revenue'] ?? 0;
$today_data['transactions'] = $today_data['transactions'] ?? 0;
$avg_daily_data['avg_revenue'] = $avg_daily_data['avg_revenue'] ?? 0;
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Owner - TokoKita POS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-gray-100">
    <!-- Navigation -->
    <nav class="bg-purple-600 text-white shadow-lg">
        <div class="container mx-auto px-4">
            <div class="flex justify-between items-center py-4">
                <div class="flex items-center space-x-4">
                    <i class="fas fa-crown text-2xl"></i>
                    <h1 class="text-xl font-bold">Projek UAS-Rizal Saputra(H1051241095)</h1>
                </div>
                <div class="flex items-center space-x-4">
                    <span>Hai, <?php echo $_SESSION['nama_lengkap']; ?></span>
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
        <!-- Welcome Alert -->
        <div class="bg-purple-100 border border-purple-400 text-purple-700 px-4 py-3 rounded-lg mb-6">
            <div class="flex items-center">
                <i class="fas fa-crown text-xl mr-3"></i>
                <div>
                    <h2 class="font-bold text-lg">Selamat Datang, Pemilik Toko!</h2>
                    <p>Anda login sebagai Owner dengan akses super admin ke seluruh sistem.</p>
                </div>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <!-- Total Pendapatan Bulan Ini -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-green-100 text-green-600">
                        <i class="fas fa-money-bill-wave text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Pendapatan Bulan Ini</h3>
                        <p class="text-2xl font-semibold text-gray-800">Rp <?php echo number_format($monthly_revenue, 0, ',', '.'); ?></p>
                    </div>
                </div>
            </div>

            <!-- Total Transaksi Bulan Ini -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-blue-100 text-blue-600">
                        <i class="fas fa-shopping-cart text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Transaksi Bulan Ini</h3>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo number_format($monthly_transactions, 0, ',', '.'); ?></p>
                    </div>
                </div>
            </div>

            <!-- Total Produk -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-orange-100 text-orange-600">
                        <i class="fas fa-boxes text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Total Produk</h3>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo number_format($total_products, 0, ',', '.'); ?></p>
                    </div>
                </div>
            </div>

            <!-- Total Admin -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-red-100 text-red-600">
                        <i class="fas fa-users text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Total Admin</h3>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo number_format($total_admins, 0, ',', '.'); ?></p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Owner Quick Actions -->
        <div class="bg-white rounded-lg shadow p-6 mb-8">
            <h2 class="text-xl font-bold text-gray-800 mb-4">Menu Owner</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                <a href="users.php" class="bg-purple-500 hover:bg-purple-600 text-white p-4 rounded-lg text-center transition transform hover:scale-105">
                    <i class="fas fa-users text-2xl mb-2"></i>
                    <p class="font-semibold">Kelola User</p>
                    <p class="text-sm opacity-90">Tambah/edit user & admin</p>
                </a>
                
                <a href="finance_report.php" class="bg-green-500 hover:bg-green-600 text-white p-4 rounded-lg text-center transition transform hover:scale-105">
                    <i class="fas fa-chart-line text-2xl mb-2"></i>
                    <p class="font-semibold">Laporan Keuangan</p>
                    <p class="text-sm opacity-90">Analisis pendapatan</p>
                </a>

                <a href="admin_monitoring.php" class="bg-blue-500 hover:bg-blue-600 text-white p-4 rounded-lg text-center transition transform hover:scale-105">
                    <i class="fas fa-chart-pie text-2xl mb-2"></i>
                    <p class="font-semibold">Monitoring Admin</p>
                    <p class="text-sm opacity-90">Pantau kinerja staff</p>
                </a>

                <a href="system_settings.php" class="bg-orange-500 hover:bg-orange-600 text-white p-4 rounded-lg text-center transition transform hover:scale-105">
                    <i class="fas fa-cog text-2xl mb-2"></i>
                    <p class="font-semibold">System Settings</p>
                    <p class="text-sm opacity-90">Pengaturan sistem</p>
                </a>
            </div>
        </div>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white rounded-lg shadow">
                <div class="p-6">
                    <h3 class="text-lg font-semibold mb-4 flex items-center">
                        <i class="fas fa-tachometer-alt mr-2 text-green-500"></i>Overview Performa
                    </h3>
                    <div class="space-y-4">
                        <div class="flex justify-between items-center p-3 bg-gray-50 rounded-lg">
                            <div class="flex items-center">
                                <i class="fas fa-trending-up text-green-500 mr-3"></i>
                                <div>
                                    <p class="font-semibold">Pendapatan Harian Rata-rata</p>
                                    <p class="text-sm text-gray-600">7 hari terakhir</p>
                                </div>
                            </div>
                            <span class="bg-green-100 text-green-800 px-3 py-1 rounded-full font-semibold">
                                Rp <?php echo number_format($avg_daily_data['avg_revenue'], 0, ',', '.'); ?>
                            </span>
                        </div>
                        
                        <!-- Hanya Admin Aktif -->
                        <div class="flex justify-between items-center p-3 bg-gray-50 rounded-lg">
                            <div class="flex items-center">
                                <i class="fas fa-users text-blue-500 mr-3"></i>
                                <div>
                                    <p class="font-semibold">Admin Aktif</p>
                                    <p class="text-sm text-gray-600">Staff yang aktif hari ini</p>
                                </div>
                            </div>
                            <span class="bg-blue-100 text-blue-800 px-3 py-1 rounded-full font-semibold">
                                <?php echo $active_admins_today; ?> orang
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow">
                <div class="p-6">
                    <h3 class="text-lg font-semibold mb-4 flex items-center">
                        <i class="fas fa-info-circle mr-2 text-blue-500"></i>Informasi Cepat
                    </h3>
                    <div class="space-y-4">
                        <!-- Hanya Transaksi Tertinggi -->
                        <div class="flex justify-between items-center p-3 bg-gray-50 rounded-lg">
                            <div class="flex items-center">
                                <i class="fas fa-trophy text-yellow-500 mr-3"></i>
                                <div>
                                    <p class="font-semibold">Transaksi Tertinggi</p>
                                    <p class="text-sm text-gray-600">Hari ini</p>
                                </div>
                            </div>
                            <span class="bg-yellow-100 text-yellow-800 px-3 py-1 rounded-full font-semibold">
                                Rp <?php echo number_format($highest_transaction, 0, ',', '.'); ?>
                            </span>
                        </div>

                        <!-- Hanya Transaksi Hari Ini -->
                        <div class="flex justify-between items-center p-3 bg-gray-50 rounded-lg">
                            <div class="flex items-center">
                                <i class="fas fa-shopping-cart text-purple-500 mr-3"></i>
                                <div>
                                    <p class="font-semibold">Transaksi Hari Ini</p>
                                    <p class="text-sm text-gray-600">Sampai <?php echo date('H:i'); ?></p>
                                </div>
                            </div>
                            <span class="bg-purple-100 text-purple-800 px-3 py-1 rounded-full font-semibold">
                                <?php echo $today_data['transactions']; ?> transaksi
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>