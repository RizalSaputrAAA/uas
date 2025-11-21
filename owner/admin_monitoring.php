<?php
session_start();

// Cek auth - redirect ke login_no_hash.php
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'owner') {
    header("Location: ../login.php");
    exit();
}

include '../config.php';

// Set default date range
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
$admin_id = isset($_GET['admin_id']) ? $_GET['admin_id'] : 'all';

// Validasi tanggal
if (!strtotime($start_date) || !strtotime($end_date)) {
    $start_date = date('Y-m-01');
    $end_date = date('Y-m-d');
}

if (strtotime($start_date) > strtotime($end_date)) {
    $temp = $start_date;
    $start_date = $end_date;
    $end_date = $temp;
}

// Build query conditions
$conditions = ["DATE(t.created_at) BETWEEN ? AND ?"];
$params = [$start_date, $end_date];
$types = "ss";

if ($admin_id != 'all') {
    $conditions[] = "t.cashier_id = ?";
    $params[] = $admin_id;
    $types .= "i";
}

$where_clause = implode(' AND ', $conditions);

// Get all admins
$admins_query = "SELECT id, username, nama_lengkap, status, created_at 
                 FROM users 
                 WHERE role = 'admin' 
                 ORDER BY nama_lengkap";
$admins_result = mysqli_query($conn, $admins_query);

// Overall performance summary
$overall_query = "SELECT 
                    COUNT(DISTINCT t.cashier_id) as total_admins,
                    COUNT(*) as total_transactions,
                    COALESCE(SUM(t.total), 0) as total_revenue,
                    COALESCE(AVG(t.total), 0) as avg_transaction,
                    COALESCE(MAX(t.total), 0) as max_transaction,
                    COUNT(DISTINCT DATE(t.created_at)) as active_days,
                    SUM(CASE WHEN LOWER(t.payment_method) = 'qris' THEN 1 ELSE 0 END) as qris_count,
                    SUM(CASE WHEN LOWER(t.payment_method) = 'cash' OR t.payment_method IS NULL OR t.payment_method = '' THEN 1 ELSE 0 END) as cash_count
                  FROM transactions t
                  WHERE $where_clause";

$stmt = mysqli_prepare($conn, $overall_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $overall_result = mysqli_stmt_get_result($stmt);
    $overall = mysqli_fetch_assoc($overall_result);
    mysqli_stmt_close($stmt);
} else {
    $overall = [
        'total_admins' => 0,
        'total_transactions' => 0,
        'total_revenue' => 0,
        'avg_transaction' => 0,
        'max_transaction' => 0,
        'active_days' => 0,
        'qris_count' => 0,
        'cash_count' => 0
    ];
}

// Individual admin performance
$admin_performance_query = "SELECT 
                            u.id,
                            u.nama_lengkap,
                            u.username,
                            u.status,
                            COUNT(t.id) as transaction_count,
                            COALESCE(SUM(t.total), 0) as total_revenue,
                            COALESCE(AVG(t.total), 0) as avg_transaction,
                            COALESCE(MAX(t.total), 0) as max_transaction,
                            MIN(t.created_at) as first_transaction,
                            MAX(t.created_at) as last_transaction,
                            COUNT(DISTINCT DATE(t.created_at)) as active_days,
                            SUM(CASE WHEN LOWER(t.payment_method) = 'qris' THEN 1 ELSE 0 END) as qris_count,
                            SUM(CASE WHEN LOWER(t.payment_method) = 'cash' OR t.payment_method IS NULL OR t.payment_method = '' THEN 1 ELSE 0 END) as cash_count
                          FROM users u
                          LEFT JOIN transactions t ON u.id = t.cashier_id AND $where_clause
                          WHERE u.role = 'admin'
                          GROUP BY u.id
                          ORDER BY total_revenue DESC";

$stmt = mysqli_prepare($conn, $admin_performance_query);
if ($stmt) {
    if ($admin_id != 'all') {
        mysqli_stmt_bind_param($stmt, "ssi", $start_date, $end_date, $admin_id);
    } else {
        mysqli_stmt_bind_param($stmt, "ss", $start_date, $end_date);
    }
    mysqli_stmt_execute($stmt);
    $admin_performance_result = mysqli_stmt_get_result($stmt);
} else {
    $admin_performance_result = false;
}

// Daily performance trend
$daily_trend_query = "SELECT 
                        DATE(t.created_at) as date,
                        COUNT(*) as transaction_count,
                        COALESCE(SUM(t.total), 0) as daily_revenue,
                        COUNT(DISTINCT t.cashier_id) as active_admins
                      FROM transactions t
                      WHERE $where_clause
                      GROUP BY DATE(t.created_at)
                      ORDER BY date DESC
                      LIMIT 30";

$stmt = mysqli_prepare($conn, $daily_trend_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $daily_trend_result = mysqli_stmt_get_result($stmt);
    
    $chart_labels = [];
    $chart_transactions = [];
    $chart_revenue = [];
    $chart_admins = [];

    while ($row = mysqli_fetch_assoc($daily_trend_result)) {
        $chart_labels[] = date('d M', strtotime($row['date']));
        $chart_transactions[] = $row['transaction_count'];
        $chart_revenue[] = $row['daily_revenue'];
        $chart_admins[] = $row['active_admins'];
    }
    mysqli_stmt_close($stmt);
} else {
    $chart_labels = [];
    $chart_transactions = [];
    $chart_revenue = [];
    $chart_admins = [];
}

// Top performing admins (by revenue)
$top_admins_query = "SELECT 
                        u.nama_lengkap,
                        COUNT(t.id) as transaction_count,
                        COALESCE(SUM(t.total), 0) as total_revenue,
                        COALESCE(AVG(t.total), 0) as avg_transaction
                      FROM users u
                      JOIN transactions t ON u.id = t.cashier_id
                      WHERE $where_clause
                      GROUP BY u.id
                      ORDER BY total_revenue DESC
                      LIMIT 5";

$stmt = mysqli_prepare($conn, $top_admins_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $top_admins_result = mysqli_stmt_get_result($stmt);
} else {
    $top_admins_result = false;
}

// Admin activity by hour
$hourly_activity_query = "SELECT 
                            HOUR(t.created_at) as hour,
                            COUNT(*) as transaction_count,
                            COALESCE(SUM(t.total), 0) as total_revenue,
                            COUNT(DISTINCT t.cashier_id) as active_admins
                          FROM transactions t
                          WHERE $where_clause
                          GROUP BY HOUR(t.created_at)
                          ORDER BY hour";

$stmt = mysqli_prepare($conn, $hourly_activity_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $hourly_activity_result = mysqli_stmt_get_result($stmt);
    
    $hourly_labels = [];
    $hourly_transactions = [];
    $hourly_revenue = [];

    while ($row = mysqli_fetch_assoc($hourly_activity_result)) {
        $hourly_labels[] = $row['hour'] . ':00';
        $hourly_transactions[] = $row['transaction_count'];
        $hourly_revenue[] = $row['total_revenue'];
    }
    mysqli_stmt_close($stmt);
} else {
    $hourly_labels = [];
    $hourly_transactions = [];
    $hourly_revenue = [];
}

// Recent transactions for selected admin
$recent_transactions_query = "SELECT 
                                t.*,
                                u.nama_lengkap as cashier_name,
                                CASE 
                                    WHEN LOWER(t.payment_method) = 'qris' THEN 'QRIS'
                                    WHEN LOWER(t.payment_method) = 'cash' THEN 'Cash'
                                    WHEN t.payment_method IS NULL OR t.payment_method = '' THEN 'Cash'
                                    ELSE 'Cash'
                                END as payment_display
                              FROM transactions t
                              LEFT JOIN users u ON t.cashier_id = u.id
                              WHERE $where_clause
                              ORDER BY t.created_at DESC
                              LIMIT 10";

$stmt = mysqli_prepare($conn, $recent_transactions_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $recent_transactions_result = mysqli_stmt_get_result($stmt);
} else {
    $recent_transactions_result = false;
}

// Calculate performance metrics
$total_admins = mysqli_num_rows($admins_result);
$active_admins = 0;
$performance_data = [];

if ($admin_performance_result) {
    while ($admin = mysqli_fetch_assoc($admin_performance_result)) {
        $performance_data[] = $admin;
        if ($admin['transaction_count'] > 0) {
            $active_admins++;
        }
    }
    // Reset pointer
    mysqli_data_seek($admin_performance_result, 0);
}

// Ensure all values are set and not null
$overall['total_admins'] = $overall['total_admins'] ?? 0;
$overall['total_transactions'] = $overall['total_transactions'] ?? 0;
$overall['total_revenue'] = $overall['total_revenue'] ?? 0;
$overall['avg_transaction'] = $overall['avg_transaction'] ?? 0;
$overall['max_transaction'] = $overall['max_transaction'] ?? 0;
$overall['active_days'] = $overall['active_days'] ?? 0;
$overall['qris_count'] = $overall['qris_count'] ?? 0;
$overall['cash_count'] = $overall['cash_count'] ?? 0;
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monitoring Admin - Owner</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
                    <i class="fas fa-user-shield text-2xl"></i>
                    <h1 class="text-xl font-bold">Monitoring Admin - Owner</h1>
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
        <!-- Filter Section -->
        <div class="bg-white rounded-lg shadow p-6 mb-6">
            <h2 class="text-xl font-bold text-gray-800 mb-4 flex items-center">
                <i class="fas fa-filter mr-2 text-blue-500"></i>Filter Monitoring
            </h2>
            
            <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <!-- Tanggal Mulai -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">
                        <i class="fas fa-calendar-start mr-1 text-green-500"></i>Tanggal Mulai
                    </label>
                    <input type="date" name="start_date" value="<?php echo $start_date; ?>" 
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                </div>

                <!-- Tanggal Akhir -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">
                        <i class="fas fa-calendar-end mr-1 text-red-500"></i>Tanggal Akhir
                    </label>
                    <input type="date" name="end_date" value="<?php echo $end_date; ?>" 
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                </div>

                <!-- Pilih Admin -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">
                        <i class="fas fa-user mr-1 text-blue-500"></i>Pilih Admin
                    </label>
                    <select name="admin_id" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                        <option value="all" <?php echo $admin_id == 'all' ? 'selected' : ''; ?>>Semua Admin</option>
                        <?php 
                        mysqli_data_seek($admins_result, 0);
                        if (mysqli_num_rows($admins_result) > 0): ?>
                            <?php while ($admin = mysqli_fetch_assoc($admins_result)): ?>
                                <option value="<?php echo $admin['id']; ?>" <?php echo $admin_id == $admin['id'] ? 'selected' : ''; ?>>
                                    <?php echo $admin['nama_lengkap']; ?> (<?php echo $admin['username']; ?>)
                                </option>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </select>
                </div>

                <!-- Action Buttons -->
                <div class="flex items-end space-x-2">
                    <button type="submit" class="w-full bg-purple-500 hover:bg-purple-600 text-white py-2 px-4 rounded-md transition duration-200 flex items-center justify-center">
                        <i class="fas fa-search mr-2"></i>Terapkan Filter
                    </button>
                    <button type="button" onclick="printReport()" class="bg-blue-500 hover:bg-blue-600 text-white py-2 px-4 rounded-md transition duration-200 flex items-center justify-center">
                        <i class="fas fa-print mr-2"></i>Print
                    </button>
                </div>
            </form>

            <!-- Quick Date Filters -->
            <div class="mt-4 flex space-x-2">
                <button type="button" onclick="setDateRange('today')" class="bg-gray-500 hover:bg-gray-600 text-white px-3 py-1 rounded text-sm">
                    Hari Ini
                </button>
                <button type="button" onclick="setDateRange('week')" class="bg-gray-500 hover:bg-gray-600 text-white px-3 py-1 rounded text-sm">
                    7 Hari Terakhir
                </button>
                <button type="button" onclick="setDateRange('month')" class="bg-gray-500 hover:bg-gray-600 text-white px-3 py-1 rounded text-sm">
                    Bulan Ini
                </button>
            </div>
        </div>

        <!-- Payment Method Summary -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
            <!-- QRIS Transactions -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-blue-100 text-blue-600">
                        <i class="fas fa-qrcode text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Transaksi QRIS</h3>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo $overall['qris_count']; ?></p>
                        <p class="text-sm text-blue-600">
                            <?php echo $overall['total_transactions'] > 0 ? number_format(($overall['qris_count'] / $overall['total_transactions']) * 100, 1) : 0; ?>% dari total
                        </p>
                    </div>
                </div>
            </div>

            <!-- Cash Transactions -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-green-100 text-green-600">
                        <i class="fas fa-money-bill-wave text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Transaksi Cash</h3>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo $overall['cash_count']; ?></p>
                        <p class="text-sm text-green-600">
                            <?php echo $overall['total_transactions'] > 0 ? number_format(($overall['cash_count'] / $overall['total_transactions']) * 100, 1) : 0; ?>% dari total
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Overall Performance Summary -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
            <!-- Total Admin -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-blue-100 text-blue-600">
                        <i class="fas fa-users text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Total Admin</h3>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo $total_admins; ?></p>
                        <p class="text-sm text-green-600">
                            <?php echo $active_admins; ?> admin aktif
                        </p>
                    </div>
                </div>
            </div>

            <!-- Total Transaksi -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-green-100 text-green-600">
                        <i class="fas fa-shopping-cart text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Total Transaksi</h3>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo $overall['total_transactions']; ?></p>
                        <p class="text-sm text-gray-600">
                            <?php echo $overall['active_days']; ?> hari aktif
                        </p>
                    </div>
                </div>
            </div>

            <!-- Total Pendapatan -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-purple-100 text-purple-600">
                        <i class="fas fa-money-bill-wave text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Total Pendapatan</h3>
                        <p class="text-2xl font-semibold text-gray-800">Rp <?php echo number_format($overall['total_revenue'], 0, ',', '.'); ?></p>
                        <p class="text-sm text-gray-600">
                            Rata-rata: Rp <?php echo number_format($overall['avg_transaction'], 0, ',', '.'); ?>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Transaksi Tertinggi -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-orange-100 text-orange-600">
                        <i class="fas fa-trophy text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Transaksi Tertinggi</h3>
                        <p class="text-2xl font-semibold text-gray-800">Rp <?php echo number_format($overall['max_transaction'], 0, ',', '.'); ?></p>
                        <p class="text-sm text-gray-600">
                            oleh <?php echo $overall['total_admins']; ?> admin
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts Section -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
            <!-- Performance Trend -->
            <div class="bg-white rounded-lg shadow p-6">
                <h3 class="text-lg font-semibold mb-4 flex items-center">
                    <i class="fas fa-chart-line mr-2 text-green-500"></i>Trend Performa 30 Hari
                </h3>
                <?php if (!empty($chart_labels)): ?>
                    <canvas id="performanceChart" height="250"></canvas>
                <?php else: ?>
                    <div class="text-center py-8 text-gray-500">
                        Tidak ada data
                    </div>
                <?php endif; ?>
            </div>

            <!-- Hourly Activity -->
            <div class="bg-white rounded-lg shadow p-6">
                <h3 class="text-lg font-semibold mb-4 flex items-center">
                    <i class="fas fa-clock mr-2 text-blue-500"></i>Aktivitas per Jam
                </h3>
                <?php if (!empty($hourly_labels)): ?>
                    <canvas id="hourlyChart" height="250"></canvas>
                <?php else: ?>
                    <div class="text-center py-8 text-gray-500">
                        Tidak ada data
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Top Performing Admins -->
        <div class="bg-white rounded-lg shadow p-6 mb-6">
            <h3 class="text-lg font-semibold mb-4 flex items-center">
                <i class="fas fa-trophy mr-2 text-yellow-500"></i>5 Admin Terbaik
            </h3>
            <div class="overflow-x-auto">
                <table class="w-full table-auto">
                    <thead>
                        <tr class="bg-gray-50">
                            <th class="px-4 py-2 text-left">Peringkat</th>
                            <th class="px-4 py-2 text-left">Admin</th>
                            <th class="px-4 py-2 text-center">Transaksi</th>
                            <th class="px-4 py-2 text-right">Total Pendapatan</th>
                            <th class="px-4 py-2 text-right">Rata-rata</th>
                            <th class="px-4 py-2 text-center">Hari Aktif</th>
                            <th class="px-4 py-2 text-right">% Kontribusi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($top_admins_result && mysqli_num_rows($top_admins_result) > 0): 
                            $rank = 1;
                            while ($admin = mysqli_fetch_assoc($top_admins_result)): 
                                $total_revenue = floatval($admin['total_revenue'] ?? 0);
                                $overall_revenue = floatval($overall['total_revenue'] ?? 0);
                                $contribution = $overall_revenue > 0 ? ($total_revenue / $overall_revenue) * 100 : 0;
                        ?>
                        <tr class="border-b border-gray-200 hover:bg-gray-50">
                            <td class="px-4 py-3 text-center">
                                <span class="inline-flex items-center justify-center w-6 h-6 bg-yellow-500 text-white rounded-full text-xs font-bold">
                                    <?php echo $rank++; ?>
                                </span>
                            </td>
                            <td class="px-4 py-3 font-semibold"><?php echo $admin['nama_lengkap']; ?></td>
                            <td class="px-4 py-3 text-center"><?php echo $admin['transaction_count']; ?></td>
                            <td class="px-4 py-3 text-right font-semibold text-green-600">
                                Rp <?php echo number_format($total_revenue, 0, ',', '.'); ?>
                            </td>
                            <td class="px-4 py-3 text-right">Rp <?php echo number_format(floatval($admin['avg_transaction'] ?? 0), 0, ',', '.'); ?></td>
                            <td class="px-4 py-3 text-center">
                                <?php 
                                $active_days_query = "SELECT COUNT(DISTINCT DATE(created_at)) as days 
                                                     FROM transactions 
                                                     WHERE cashier_id = (SELECT id FROM users WHERE nama_lengkap = ? LIMIT 1)
                                                     AND DATE(created_at) BETWEEN ? AND ?";
                                $stmt_days = mysqli_prepare($conn, $active_days_query);
                                mysqli_stmt_bind_param($stmt_days, "sss", $admin['nama_lengkap'], $start_date, $end_date);
                                mysqli_stmt_execute($stmt_days);
                                $active_days_result = mysqli_stmt_get_result($stmt_days);
                                $active_days_row = mysqli_fetch_assoc($active_days_result);
                                $active_days = $active_days_row['days'] ?? 0;
                                echo $active_days;
                                mysqli_stmt_close($stmt_days);
                                ?>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <span class="px-2 py-1 bg-blue-100 text-blue-800 rounded-full text-xs font-semibold">
                                    <?php echo number_format($contribution, 1); ?>%
                                </span>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="px-4 py-8 text-center text-gray-500">
                                    Tidak ada data
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Detailed Admin Performance -->
        <div class="bg-white rounded-lg shadow p-6 mb-6">
            <h3 class="text-lg font-semibold mb-4 flex items-center justify-between">
                <div class="flex items-center">
                    <i class="fas fa-list-alt mr-2 text-purple-500"></i>
                    Detail Performa Admin
                </div>
                <div class="text-sm text-gray-600">
                    Menampilkan <?php echo count($performance_data); ?> admin
                </div>
            </h3>
            
            <div class="overflow-x-auto">
                <table class="w-full table-auto">
                    <thead>
                        <tr class="bg-gray-50">
                            <th class="px-4 py-2 text-left">Admin</th>
                            <th class="px-4 py-2 text-center">Status</th>
                            <th class="px-4 py-2 text-center">Transaksi</th>
                            <th class="px-4 py-2 text-center">QRIS</th>
                            <th class="px-4 py-2 text-center">Cash</th>
                            <th class="px-4 py-2 text-right">Total Pendapatan</th>
                            <th class="px-4 py-2 text-right">Rata-rata</th>
                            <th class="px-4 py-2 text-right">Maksimal</th>
                            <th class="px-4 py-2 text-center">Hari Aktif</th>
                            <th class="px-4 py-2 text-left">Transaksi Terakhir</th>
                            <th class="px-4 py-2 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($performance_data) > 0): ?>
                            <?php foreach ($performance_data as $admin): 
                                $total_revenue = floatval($admin['total_revenue'] ?? 0);
                                $avg_transaction = floatval($admin['avg_transaction'] ?? 0);
                                $max_transaction = floatval($admin['max_transaction'] ?? 0);
                                $qris_count = $admin['qris_count'] ?? 0;
                                $cash_count = $admin['cash_count'] ?? 0;
                                $total_transactions = $admin['transaction_count'] ?? 0;
                            ?>
                            <tr class="border-b border-gray-200 hover:bg-gray-50">
                                <td class="px-4 py-3">
                                    <div class="font-semibold"><?php echo $admin['nama_lengkap']; ?></div>
                                    <div class="text-sm text-gray-600">@<?php echo $admin['username']; ?></div>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <span class="px-2 py-1 rounded-full text-xs <?php echo $admin['status'] == 'active' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                                        <?php echo $admin['status'] == 'active' ? 'Aktif' : 'Nonaktif'; ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-center font-semibold"><?php echo $total_transactions; ?></td>
                                <td class="px-4 py-3 text-center">
                                    <span class="px-2 py-1 bg-blue-100 text-blue-800 rounded text-xs">
                                        <?php echo $qris_count; ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <span class="px-2 py-1 bg-green-100 text-green-800 rounded text-xs">
                                        <?php echo $cash_count; ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right font-semibold text-green-600">
                                    Rp <?php echo number_format($total_revenue, 0, ',', '.'); ?>
                                </td>
                                <td class="px-4 py-3 text-right">Rp <?php echo number_format($avg_transaction, 0, ',', '.'); ?></td>
                                <td class="px-4 py-3 text-right">Rp <?php echo number_format($max_transaction, 0, ',', '.'); ?></td>
                                <td class="px-4 py-3 text-center"><?php echo $admin['active_days'] ?? 0; ?></td>
                                <td class="px-4 py-3 text-gray-600">
                                    <?php echo $admin['last_transaction'] ? date('d M H:i', strtotime($admin['last_transaction'])) : 'Belum ada'; ?>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <button onclick="viewAdminDetail(<?php echo $admin['id']; ?>, '<?php echo $admin['nama_lengkap']; ?>')" 
                                            class="bg-blue-500 hover:bg-blue-600 text-white px-3 py-1 rounded text-sm transition duration-200">
                                        <i class="fas fa-eye mr-1"></i>Detail
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="11" class="px-4 py-8 text-center text-gray-500">
                                    Tidak ada data
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Recent Transactions -->
        <div class="bg-white rounded-lg shadow p-6">
            <h3 class="text-lg font-semibold mb-4 flex items-center">
                <i class="fas fa-history mr-2 text-gray-500"></i>Transaksi Terbaru
            </h3>
            
            <div class="overflow-x-auto">
                <table class="w-full table-auto">
                    <thead>
                        <tr class="bg-gray-50">
                            <th class="px-4 py-2 text-left">Kode</th>
                            <th class="px-4 py-2 text-left">Admin</th>
                            <th class="px-4 py-2 text-left">Customer</th>
                            <th class="px-4 py-2 text-center">Pembayaran</th>
                            <th class="px-4 py-2 text-right">Total</th>
                            <th class="px-4 py-2 text-left">Waktu</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($recent_transactions_result && mysqli_num_rows($recent_transactions_result) > 0): ?>
                            <?php while ($transaction = mysqli_fetch_assoc($recent_transactions_result)): 
                                $total_amount = floatval($transaction['total'] ?? 0);
                                $payment_display = $transaction['payment_display'] ?? 'Cash';
                                $payment_class = $payment_display == 'QRIS' ? 'bg-blue-100 text-blue-800' : 'bg-green-100 text-green-800';
                            ?>
                            <tr class="border-b border-gray-200 hover:bg-gray-50">
                                <td class="px-4 py-3 font-semibold"><?php echo $transaction['kode_transaksi']; ?></td>
                                <td class="px-4 py-3">
                                    <div class="font-semibold"><?php echo $transaction['cashier_name']; ?></div>
                                </td>
                                <td class="px-4 py-3"><?php echo $transaction['customer_name']; ?></td>
                                <td class="px-4 py-3 text-center">
                                    <span class="px-2 py-1 rounded-full text-xs <?php echo $payment_class; ?>">
                                        <?php echo $payment_display; ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right font-semibold text-green-600">
                                    Rp <?php echo number_format($total_amount, 0, ',', '.'); ?>
                                </td>
                                <td class="px-4 py-3 text-gray-600"><?php echo date('d M H:i', strtotime($transaction['created_at'])); ?></td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-gray-500">
                                    Tidak ada data transaksi
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Admin Detail Modal -->
    <div id="adminDetailModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden flex items-center justify-center z-50 p-4">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-2xl max-h-[90vh] overflow-y-auto">
            <div class="p-6">
                <div class="flex justify-between items-center mb-4">
                    <h3 id="modalAdminName" class="text-lg font-semibold text-gray-800"></h3>
                    <button onclick="closeAdminModal()" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
                
                <div id="adminDetailContent">
                </div>
                
                <div class="mt-6 flex justify-end space-x-3 pt-4 border-t">
                    <button onclick="closeAdminModal()" class="px-4 py-2 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50 transition duration-200">
                        <i class="fas fa-times mr-2"></i>Tutup
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        <?php if (!empty($chart_labels)): ?>
        const performanceCtx = document.getElementById('performanceChart').getContext('2d');
        const performanceChart = new Chart(performanceCtx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode($chart_labels); ?>,
                datasets: [
                    {
                        label: 'Jumlah Transaksi',
                        data: <?php echo json_encode($chart_transactions); ?>,
                        borderColor: '#3B82F6',
                        backgroundColor: 'rgba(59, 130, 246, 0.1)',
                        borderWidth: 2,
                        fill: true,
                        tension: 0.4,
                        yAxisID: 'y'
                    },
                    {
                        label: 'Pendapatan (Rp)',
                        data: <?php echo json_encode($chart_revenue); ?>,
                        borderColor: '#10B981',
                        backgroundColor: 'rgba(16, 185, 129, 0.1)',
                        borderWidth: 2,
                        fill: true,
                        tension: 0.4,
                        yAxisID: 'y1'
                    }
                ]
            },
            options: {
                responsive: true,
                interaction: {
                    mode: 'index',
                    intersect: false,
                },
                scales: {
                    y: {
                        type: 'linear',
                        display: true,
                        position: 'left',
                        title: {
                            display: true,
                            text: 'Jumlah Transaksi'
                        }
                    },
                    y1: {
                        type: 'linear',
                        display: true,
                        position: 'right',
                        title: {
                            display: true,
                            text: 'Pendapatan (Rp)'
                        },
                        ticks: {
                            callback: function(value) {
                                if (value >= 1000000) {
                                    return 'Rp ' + (value / 1000000).toFixed(1) + 'JT';
                                } else if (value >= 1000) {
                                    return 'Rp ' + (value / 1000).toFixed(0) + 'RB';
                                }
                                return 'Rp ' + value;
                            }
                        },
                        grid: {
                            drawOnChartArea: false,
                        },
                    }
                }
            }
        });
        <?php endif; ?>

        <?php if (!empty($hourly_labels)): ?>
        const hourlyCtx = document.getElementById('hourlyChart').getContext('2d');
        const hourlyChart = new Chart(hourlyCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($hourly_labels); ?>,
                datasets: [{
                    label: 'Jumlah Transaksi',
                    data: <?php echo json_encode($hourly_transactions); ?>,
                    backgroundColor: 'rgba(139, 92, 246, 0.7)',
                    borderColor: '#8B5CF6',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        display: true,
                        position: 'top'
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Jumlah Transaksi'
                        }
                    },
                    x: {
                        title: {
                            display: true,
                            text: 'Jam'
                        }
                    }
                }
            }
        });
        <?php endif; ?>

        function setDateRange(range) {
            const today = new Date();
            let startDate, endDate;

            switch(range) {
                case 'today':
                    startDate = endDate = today.toISOString().split('T')[0];
                    break;
                case 'week':
                    startDate = new Date(today.setDate(today.getDate() - 7)).toISOString().split('T')[0];
                    endDate = new Date().toISOString().split('T')[0];
                    break;
                case 'month':
                    startDate = new Date(today.getFullYear(), today.getMonth(), 1).toISOString().split('T')[0];
                    endDate = new Date(today.getFullYear(), today.getMonth() + 1, 0).toISOString().split('T')[0];
                    break;
            }

            document.querySelector('input[name="start_date"]').value = startDate;
            document.querySelector('input[name="end_date"]').value = endDate;
            
            document.querySelector('form').submit();
        }

        function viewAdminDetail(adminId, adminName) {
            document.getElementById('modalAdminName').textContent = 'Detail Performa - ' + adminName;
            document.getElementById('adminDetailModal').classList.remove('hidden');
            
            fetch(`admin_detail.php?admin_id=${adminId}&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>`)
                .then(response => response.text())
                .then(data => {
                    document.getElementById('adminDetailContent').innerHTML = data;
                })
                .catch(error => {
                    document.getElementById('adminDetailContent').innerHTML = '<p class="text-red-500">Gagal memuat data admin</p>';
                });
        }

        function closeAdminModal() {
            document.getElementById('adminDetailModal').classList.add('hidden');
        }

        function printReport() {
            // Data untuk print
            const printData = {
                header: {
                    title: "LAPORAN MONITORING ADMIN TOKOKITA",
                    periode: "<?php echo date('d F Y', strtotime($start_date)); ?> - <?php echo date('d F Y', strtotime($end_date)); ?>",
                    printedBy: "<?php echo $_SESSION['nama_lengkap']; ?>",
                    printTime: "<?php echo date('d F Y H:i'); ?>",
                    <?php if ($admin_id != 'all'): ?>
                    filterAdmin: "<?php 
                        $selected_admin_query = mysqli_query($conn, "SELECT nama_lengkap FROM users WHERE id = '$admin_id'");
                        $selected_admin = mysqli_fetch_assoc($selected_admin_query);
                        echo $selected_admin['nama_lengkap'];
                    ?>"
                    <?php endif; ?>
                },
                summary: {
                    totalAdmins: "<?php echo $total_admins; ?>",
                    activeAdmins: "<?php echo $active_admins; ?>",
                    totalTransactions: "<?php echo $overall['total_transactions']; ?>",
                    activeDays: "<?php echo $overall['active_days']; ?>",
                    totalRevenue: "Rp <?php echo number_format($overall['total_revenue'], 0, ',', '.'); ?>",
                    avgTransaction: "Rp <?php echo number_format($overall['avg_transaction'], 0, ',', '.'); ?>",
                    maxTransaction: "Rp <?php echo number_format($overall['max_transaction'], 0, ',', '.'); ?>",
                    qrisCount: "<?php echo $overall['qris_count']; ?>",
                    cashCount: "<?php echo $overall['cash_count']; ?>",
                    qrisPercentage: "<?php echo $overall['total_transactions'] > 0 ? number_format(($overall['qris_count'] / $overall['total_transactions']) * 100, 1) : 0; ?>",
                    cashPercentage: "<?php echo $overall['total_transactions'] > 0 ? number_format(($overall['cash_count'] / $overall['total_transactions']) * 100, 1) : 0; ?>"
                },
                topAdmins: [
                    <?php 
                    if ($top_admins_result && mysqli_num_rows($top_admins_result) > 0): 
                        mysqli_data_seek($top_admins_result, 0);
                        $rank = 1;
                        while ($admin = mysqli_fetch_assoc($top_admins_result)): 
                            $total_revenue = floatval($admin['total_revenue'] ?? 0);
                            $overall_revenue = floatval($overall['total_revenue'] ?? 0);
                            $contribution = $overall_revenue > 0 ? ($total_revenue / $overall_revenue) * 100 : 0;
                    ?>
                    {
                        rank: <?php echo $rank++; ?>,
                        name: "<?php echo $admin['nama_lengkap']; ?>",
                        transactions: "<?php echo $admin['transaction_count']; ?>",
                        revenue: "Rp <?php echo number_format($total_revenue, 0, ',', '.'); ?>",
                        average: "Rp <?php echo number_format(floatval($admin['avg_transaction'] ?? 0), 0, ',', '.'); ?>",
                        activeDays: "<?php 
                            $active_days_query = "SELECT COUNT(DISTINCT DATE(created_at)) as days 
                                                 FROM transactions 
                                                 WHERE cashier_id = (SELECT id FROM users WHERE nama_lengkap = ? LIMIT 1)
                                                 AND DATE(created_at) BETWEEN ? AND ?";
                            $stmt_days = mysqli_prepare($conn, $active_days_query);
                            mysqli_stmt_bind_param($stmt_days, "sss", $admin['nama_lengkap'], $start_date, $end_date);
                            mysqli_stmt_execute($stmt_days);
                            $active_days_result = mysqli_stmt_get_result($stmt_days);
                            $active_days_row = mysqli_fetch_assoc($active_days_result);
                            $active_days = $active_days_row['days'] ?? 0;
                            echo $active_days;
                            mysqli_stmt_close($stmt_days);
                        ?>",
                        contribution: "<?php echo number_format($contribution, 1); ?>"
                    },
                    <?php endwhile; ?>
                    <?php endif; ?>
                ],
                allAdmins: [
                    <?php if (count($performance_data) > 0): ?>
                        <?php foreach ($performance_data as $admin): 
                            $total_revenue = floatval($admin['total_revenue'] ?? 0);
                            $avg_transaction = floatval($admin['avg_transaction'] ?? 0);
                            $max_transaction = floatval($admin['max_transaction'] ?? 0);
                            $qris_count = $admin['qris_count'] ?? 0;
                            $cash_count = $admin['cash_count'] ?? 0;
                        ?>
                        {
                            name: "<?php echo $admin['nama_lengkap']; ?>",
                            username: "<?php echo $admin['username']; ?>",
                            status: "<?php echo $admin['status'] == 'active' ? 'Aktif' : 'Nonaktif'; ?>",
                            transactions: "<?php echo $admin['transaction_count'] ?? 0; ?>",
                            qris: "<?php echo $qris_count; ?>",
                            cash: "<?php echo $cash_count; ?>",
                            revenue: "Rp <?php echo number_format($total_revenue, 0, ',', '.'); ?>",
                            average: "Rp <?php echo number_format($avg_transaction, 0, ',', '.'); ?>",
                            max: "Rp <?php echo number_format($max_transaction, 0, ',', '.'); ?>",
                            activeDays: "<?php echo $admin['active_days'] ?? 0; ?>",
                            lastTransaction: "<?php echo $admin['last_transaction'] ? date('d M H:i', strtotime($admin['last_transaction'])) : '-'; ?>"
                        },
                        <?php endforeach; ?>
                    <?php endif; ?>
                ],
                recentTransactions: [
                    <?php 
                    if ($recent_transactions_result && mysqli_num_rows($recent_transactions_result) > 0): 
                        mysqli_data_seek($recent_transactions_result, 0);
                        while ($transaction = mysqli_fetch_assoc($recent_transactions_result)): 
                            $total_amount = floatval($transaction['total'] ?? 0);
                            $payment_display = $transaction['payment_display'] ?? 'Cash';
                    ?>
                    {
                        code: "<?php echo $transaction['kode_transaksi']; ?>",
                        admin: "<?php echo $transaction['cashier_name']; ?>",
                        customer: "<?php echo $transaction['customer_name']; ?>",
                        payment: "<?php echo $payment_display; ?>",
                        total: "Rp <?php echo number_format($total_amount, 0, ',', '.'); ?>",
                        time: "<?php echo date('d M H:i', strtotime($transaction['created_at'])); ?>"
                    },
                    <?php endwhile; ?>
                    <?php endif; ?>
                ]
            };

            const printContents = `
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Laporan Monitoring Admin</title>
                    <style>
                        body { 
                            font-family: Arial, sans-serif; 
                            margin: 15px; 
                            font-size: 12px;
                            color: #333;
                        }
                        .header { 
                            text-align: center; 
                            margin-bottom: 20px; 
                            border-bottom: 2px solid #333; 
                            padding-bottom: 15px; 
                        }
                        .header h1 {
                            margin: 0 0 10px 0;
                            font-size: 18px;
                            color: #2d3748;
                        }
                        .header p {
                            margin: 3px 0;
                            color: #4a5568;
                        }
                        .summary-section {
                            margin: 20px 0;
                            padding: 15px;
                            border: 1px solid #ddd;
                            border-radius: 8px;
                            background: #f9fafb;
                        }
                        .summary-grid {
                            display: grid;
                            grid-template-columns: repeat(2, 1fr);
                            gap: 15px;
                            margin-bottom: 15px;
                        }
                        .summary-item {
                            padding: 10px;
                            border: 1px solid #e5e7eb;
                            border-radius: 6px;
                            background: white;
                        }
                        .summary-item h3 {
                            margin: 0 0 8px 0;
                            font-size: 11px;
                            color: #666;
                            font-weight: normal;
                        }
                        .summary-item .value {
                            font-size: 14px;
                            font-weight: bold;
                            margin: 5px 0;
                            color: #2d3748;
                        }
                        .section-title {
                            font-size: 14px;
                            font-weight: bold;
                            margin: 20px 0 10px 0;
                            padding-bottom: 5px;
                            border-bottom: 1px solid #ddd;
                            color: #2d3748;
                        }
                        table { 
                            width: 100%; 
                            border-collapse: collapse; 
                            margin: 10px 0;
                            font-size: 10px;
                        }
                        th, td { 
                            border: 1px solid #ddd; 
                            padding: 6px 8px; 
                            text-align: left; 
                        }
                        th { 
                            background-color: #f8f9fa; 
                            font-weight: bold; 
                            font-size: 10px;
                        }
                        .text-right { text-align: right; }
                        .text-center { text-align: center; }
                        .footer {
                            margin-top: 25px;
                            padding-top: 10px;
                            border-top: 1px solid #ddd;
                            text-align: center;
                            font-size: 9px;
                            color: #718096;
                        }
                        @media print {
                            body { margin: 10mm; }
                            .no-print { display: none; }
                        }
                    </style>
                </head>
                <body>
                    <div class="header">
                        <h1>${printData.header.title}</h1>
                        <p>Periode: ${printData.header.periode}</p>
                        <p>Dicetak oleh: ${printData.header.printedBy} pada ${printData.header.printTime}</p>
                        ${printData.header.filterAdmin ? `<p>Filter Admin: ${printData.header.filterAdmin}</p>` : ''}
                    </div>
                    
                    <!-- Ringkasan Statistik -->
                    <div class="summary-section">
                        <div class="summary-grid">
                            <div class="summary-item">
                                <h3>Total Admin</h3>
                                <div class="value">${printData.summary.totalAdmins}</div>
                                <div style="color: #10B981; font-size: 10px;">${printData.summary.activeAdmins} aktif</div>
                            </div>
                            <div class="summary-item">
                                <h3>Total Transaksi</h3>
                                <div class="value">${printData.summary.totalTransactions}</div>
                                <div style="color: #666; font-size: 10px;">${printData.summary.activeDays} hari aktif</div>
                            </div>
                            <div class="summary-item">
                                <h3>Total Pendapatan</h3>
                                <div class="value" style="color: #10B981;">${printData.summary.totalRevenue}</div>
                                <div style="color: #666; font-size: 10px;">Rata: ${printData.summary.avgTransaction}</div>
                            </div>
                            <div class="summary-item">
                                <h3>Transaksi Tertinggi</h3>
                                <div class="value" style="color: #F59E0B;">${printData.summary.maxTransaction}</div>
                            </div>
                            <div class="summary-item">
                                <h3>Transaksi QRIS</h3>
                                <div class="value">${printData.summary.qrisCount}</div>
                                <div style="color: #3B82F6; font-size: 10px;">${printData.summary.qrisPercentage}% dari total</div>
                            </div>
                            <div class="summary-item">
                                <h3>Transaksi Cash</h3>
                                <div class="value">${printData.summary.cashCount}</div>
                                <div style="color: #10B981; font-size: 10px;">${printData.summary.cashPercentage}% dari total</div>
                            </div>
                        </div>
                    </div>

                    <!-- 5 Admin Terbaik -->
                    <div class="section-title">5 ADMIN TERBAIK</div>
                    <table>
                        <thead>
                            <tr>
                                <th width="8%">Rank</th>
                                <th width="25%">Nama Admin</th>
                                <th width="12%" class="text-center">Transaksi</th>
                                <th width="18%" class="text-right">Total Pendapatan</th>
                                <th width="15%" class="text-right">Rata-rata</th>
                                <th width="12%" class="text-center">Hari Aktif</th>
                                <th width="10%" class="text-center">Kontribusi</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${printData.topAdmins.length > 0 ? 
                                printData.topAdmins.map(admin => `
                                    <tr>
                                        <td class="text-center">${admin.rank}</td>
                                        <td>${admin.name}</td>
                                        <td class="text-center">${admin.transactions}</td>
                                        <td class="text-right">${admin.revenue}</td>
                                        <td class="text-right">${admin.average}</td>
                                        <td class="text-center">${admin.activeDays}</td>
                                        <td class="text-center">${admin.contribution}%</td>
                                    </tr>
                                `).join('') : 
                                '<tr><td colspan="7" class="text-center">Tidak ada data</td></tr>'
                            }
                        </tbody>
                    </table>

                    <!-- Detail Semua Admin -->
                    <div class="section-title">DETAIL SEMUA ADMIN (${printData.allAdmins.length} Admin)</div>
                    <table>
                        <thead>
                            <tr>
                                <th width="20%">Nama Admin</th>
                                <th width="8%" class="text-center">Status</th>
                                <th width="8%" class="text-center">Transaksi</th>
                                <th width="8%" class="text-center">QRIS</th>
                                <th width="8%" class="text-center">Cash</th>
                                <th width="14%" class="text-right">Total Pendapatan</th>
                                <th width="12%" class="text-right">Rata-rata</th>
                                <th width="12%" class="text-right">Maksimal</th>
                                <th width="10%" class="text-center">Hari Aktif</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${printData.allAdmins.length > 0 ? 
                                printData.allAdmins.map(admin => `
                                    <tr>
                                        <td>${admin.name}</td>
                                        <td class="text-center">${admin.status}</td>
                                        <td class="text-center">${admin.transactions}</td>
                                        <td class="text-center">${admin.qris}</td>
                                        <td class="text-center">${admin.cash}</td>
                                        <td class="text-right">${admin.revenue}</td>
                                        <td class="text-right">${admin.average}</td>
                                        <td class="text-right">${admin.max}</td>
                                        <td class="text-center">${admin.activeDays}</td>
                                    </tr>
                                `).join('') : 
                                '<tr><td colspan="9" class="text-center">Tidak ada data</td></tr>'
                            }
                        </tbody>
                    </table>

                    <!-- Transaksi Terbaru -->
                    <div class="section-title">TRANSAKSI TERBARU</div>
                    <table>
                        <thead>
                            <tr>
                                <th width="15%">Kode Transaksi</th>
                                <th width="20%">Admin</th>
                                <th width="20%">Customer</th>
                                <th width="12%" class="text-center">Pembayaran</th>
                                <th width="18%" class="text-right">Total</th>
                                <th width="15%" class="text-center">Waktu</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${printData.recentTransactions.length > 0 ? 
                                printData.recentTransactions.map(transaction => `
                                    <tr>
                                        <td>${transaction.code}</td>
                                        <td>${transaction.admin}</td>
                                        <td>${transaction.customer}</td>
                                        <td class="text-center">${transaction.payment}</td>
                                        <td class="text-right">${transaction.total}</td>
                                        <td class="text-center">${transaction.time}</td>
                                    </tr>
                                `).join('') : 
                                '<tr><td colspan="6" class="text-center">Tidak ada data transaksi</td></tr>'
                            }
                        </tbody>
                    </table>

                    <div class="footer">
                        <p><strong>Laporan dihasilkan oleh Sistem POS TokoKita</strong></p>
                        <p>Halaman 1 dari 1 | ${new Date().toLocaleString('id-ID')}</p>
                    </div>
                </body>
                </html>
            `;
            
            const printWindow = window.open('', '_blank');
            printWindow.document.write(printContents);
            printWindow.document.close();
            
            setTimeout(() => {
                printWindow.print();
                printWindow.close();
            }, 500);
        }

        document.getElementById('adminDetailModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeAdminModal();
            }
        });
    </script>
</body>
</html>