<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'owner') {
    header("Location: ../login.php");
    exit();
}

include '../config.php';

$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
$report_type = isset($_GET['report_type']) ? $_GET['report_type'] : 'daily';
$payment_method = isset($_GET['payment_method']) ? $_GET['payment_method'] : 'all';
$chart_type = isset($_GET['chart_type']) ? $_GET['chart_type'] : 'revenue';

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
$conditions = ["DATE(created_at) BETWEEN ? AND ?"];
$params = [$start_date, $end_date];
$types = "ss";

if ($payment_method != 'all') {
    $conditions[] = "payment_method = ?";
    $params[] = $payment_method;
    $types .= "s";
}

$where_clause = implode(' AND ', $conditions);
$check_columns_query = "SHOW COLUMNS FROM transactions";
$columns_result = mysqli_query($conn, $check_columns_query);
$columns = [];
while ($row = mysqli_fetch_assoc($columns_result)) {
    $columns[] = $row['Field'];
}
$amount_column = 'total';
if (in_array('total_amount', $columns)) {
    $amount_column = 'total_amount';
} elseif (in_array('amount', $columns)) {
    $amount_column = 'amount';
} elseif (in_array('total_price', $columns)) {
    $amount_column = 'total_price';
}
$summary_query = "SELECT 
                    COUNT(*) as total_transactions,
                    COALESCE(SUM($amount_column), 0) as total_revenue,
                    COALESCE(AVG($amount_column), 0) as average_transaction,
                    COALESCE(MIN($amount_column), 0) as min_transaction,
                    COALESCE(MAX($amount_column), 0) as max_transaction,
                    COALESCE(SUM(CASE WHEN payment_method = 'cash' THEN $amount_column ELSE 0 END), 0) as cash_total,
                    COALESCE(SUM(CASE WHEN payment_method = 'qris' THEN $amount_column ELSE 0 END), 0) as qris_total,
                    COUNT(CASE WHEN payment_method = 'cash' THEN 1 END) as cash_count,
                    COUNT(CASE WHEN payment_method = 'qris' THEN 1 END) as qris_count,
                    COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_count,
                    COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_count,
                    COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed_count
                  FROM transactions 
                  WHERE $where_clause";

$stmt = mysqli_prepare($conn, $summary_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $summary_result = mysqli_stmt_get_result($stmt);
    $summary = mysqli_fetch_assoc($summary_result);
    mysqli_stmt_close($stmt);
} else {
    $summary = [
        'total_transactions' => 0, 
        'total_revenue' => 0, 
        'average_transaction' => 0,
        'min_transaction' => 0,
        'max_transaction' => 0,
        'cash_total' => 0,
        'qris_total' => 0,
        'cash_count' => 0,
        'qris_count' => 0,
        'completed_count' => 0,
        'pending_count' => 0,
        'failed_count' => 0
    ];
}

if ($report_type == 'daily') {
    $report_query = "SELECT 
                        DATE(created_at) as period,
                        COUNT(*) as total_transactions,
                        COALESCE(SUM($amount_column), 0) as total_revenue,
                        COALESCE(AVG($amount_column), 0) as avg_transaction,
                        COALESCE(SUM(CASE WHEN payment_method = 'cash' THEN $amount_column ELSE 0 END), 0) as cash_total,
                        COALESCE(SUM(CASE WHEN payment_method = 'qris' THEN $amount_column ELSE 0 END), 0) as qris_total,
                        COUNT(CASE WHEN payment_method = 'cash' THEN 1 END) as cash_count,
                        COUNT(CASE WHEN payment_method = 'qris' THEN 1 END) as qris_count
                      FROM transactions 
                      WHERE $where_clause
                      GROUP BY DATE(created_at)
                      ORDER BY period DESC";
} elseif ($report_type == 'monthly') {
    $report_query = "SELECT 
                        DATE_FORMAT(created_at, '%Y-%m') as period,
                        COUNT(*) as total_transactions,
                        COALESCE(SUM($amount_column), 0) as total_revenue,
                        COALESCE(AVG($amount_column), 0) as avg_transaction,
                        COALESCE(SUM(CASE WHEN payment_method = 'cash' THEN $amount_column ELSE 0 END), 0) as cash_total,
                        COALESCE(SUM(CASE WHEN payment_method = 'qris' THEN $amount_column ELSE 0 END), 0) as qris_total,
                        COUNT(CASE WHEN payment_method = 'cash' THEN 1 END) as cash_count,
                        COUNT(CASE WHEN payment_method = 'qris' THEN 1 END) as qris_count
                      FROM transactions 
                      WHERE $where_clause
                      GROUP BY DATE_FORMAT(created_at, '%Y-%m')
                      ORDER BY period DESC";
} else {
    // Detail transaksi dengan data admin/kasir
    $report_query = "SELECT 
                        t.*,
                        u.nama_lengkap as cashier_name,
                        u.username as cashier_username
                      FROM transactions t
                      LEFT JOIN users u ON t.user_id = u.id
                      WHERE $where_clause
                      ORDER BY t.created_at DESC";
}

$stmt = mysqli_prepare($conn, $report_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $report_result = mysqli_stmt_get_result($stmt);
} else {
    $report_result = false;
}

// Chart data 
$chart_query = "SELECT 
                    DATE_FORMAT(created_at, '%Y-%m') as month,
                    COALESCE(SUM($amount_column), 0) as revenue,
                    COUNT(*) as transactions,
                    COALESCE(AVG($amount_column), 0) as avg_transaction
                FROM transactions 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
                AND status = 'completed'
                GROUP BY DATE_FORMAT(created_at, '%Y-%m')
                ORDER BY month ASC";

$chart_result = mysqli_query($conn, $chart_query);
$chart_data = [];
while ($row = mysqli_fetch_assoc($chart_result)) {
    $chart_data[] = $row;
}


$check_transaction_items = mysqli_query($conn, "SHOW TABLES LIKE 'transaction_items'");
$has_transaction_items = mysqli_num_rows($check_transaction_items) > 0;

if ($has_transaction_items) {
    $top_products_query = "SELECT 
                            p.nama_produk,
                            p.kode_produk,
                            COALESCE(SUM(ti.quantity), 0) as total_terjual,
                            COALESCE(SUM(ti.subtotal), 0) as total_pendapatan,
                            COALESCE(AVG(ti.quantity), 0) as avg_quantity
                          FROM transaction_items ti
                          JOIN products p ON ti.product_id = p.id
                          JOIN transactions t ON ti.transaction_id = t.id
                          WHERE DATE(t.created_at) BETWEEN ? AND ?
                          AND t.status = 'completed'
                          GROUP BY p.id, p.nama_produk, p.kode_produk
                          ORDER BY total_pendapatan DESC
                          LIMIT 10";

    $stmt = mysqli_prepare($conn, $top_products_query);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "ss", $start_date, $end_date);
        mysqli_stmt_execute($stmt);
        $top_products_result = mysqli_stmt_get_result($stmt);
    } else {
        $top_products_result = false;
    }
} else {
    $top_products_result = false;
}

$prev_start_date = date('Y-m-d', strtotime($start_date . ' -1 month'));
$prev_end_date = date('Y-m-d', strtotime($end_date . ' -1 month'));

$prev_period_query = "SELECT 
                        COALESCE(SUM($amount_column), 0) as total_revenue,
                        COUNT(*) as total_transactions
                      FROM transactions 
                      WHERE DATE(created_at) BETWEEN ? AND ?
                      AND status = 'completed'";

$stmt = mysqli_prepare($conn, $prev_period_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "ss", $prev_start_date, $prev_end_date);
    mysqli_stmt_execute($stmt);
    $prev_period_result = mysqli_stmt_get_result($stmt);
    $prev_period = mysqli_fetch_assoc($prev_period_result);
    mysqli_stmt_close($stmt);
} else {
    $prev_period = ['total_revenue' => 0, 'total_transactions' => 0];
}

$revenue_growth = $prev_period['total_revenue'] > 0 ? 
    (($summary['total_revenue'] - $prev_period['total_revenue']) / $prev_period['total_revenue']) * 100 : 0;

$transaction_growth = $prev_period['total_transactions'] > 0 ? 
    (($summary['total_transactions'] - $prev_period['total_transactions']) / $prev_period['total_transactions']) * 100 : 0;

function formatCurrency($amount) {
    if ($amount === null || $amount === '') {
        return 'Rp 0';
    }
    return 'Rp ' . number_format(floatval($amount), 0, ',', '.');
}

function formatNumber($number) {
    if ($number === null || $number === '') {
        return '0';
    }
    return number_format(floatval($number), 0, ',', '.');
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Keuangan - Owner</title>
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
                    <i class="fas fa-chart-line text-2xl"></i>
                    <h1 class="text-xl font-bold">Laporan Keuangan - Owner</h1>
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
                <i class="fas fa-filter mr-2 text-blue-500"></i>Filter Laporan
            </h2>
            
            <form method="GET" class="grid grid-cols-1 md:grid-cols-5 gap-4">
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

                <!-- Jenis Laporan -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">
                        <i class="fas fa-chart-bar mr-1 text-blue-500"></i>Jenis Laporan
                    </label>
                    <select name="report_type" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                        <option value="daily" <?php echo $report_type == 'daily' ? 'selected' : ''; ?>>Harian</option>
                        <option value="monthly" <?php echo $report_type == 'monthly' ? 'selected' : ''; ?>>Bulanan</option>
                    </select>
                </div>

                <!-- Metode Pembayaran -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">
                        <i class="fas fa-money-bill-wave mr-1 text-green-500"></i>Metode Pembayaran
                    </label>
                    <select name="payment_method" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                        <option value="all" <?php echo $payment_method == 'all' ? 'selected' : ''; ?>>Semua</option>
                        <option value="cash" <?php echo $payment_method == 'cash' ? 'selected' : ''; ?>>Cash</option>
                        <option value="qris" <?php echo $payment_method == 'qris' ? 'selected' : ''; ?>>QRIS</option>
                    </select>
                </div>

                <!-- Action Buttons -->
                <div class="flex items-end space-x-2">
                    <button type="submit" class="w-full bg-purple-500 hover:bg-purple-600 text-white py-2 px-4 rounded-md transition duration-200 flex items-center justify-center">
                        <i class="fas fa-search mr-2"></i>Filter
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
                <button type="button" onclick="setDateRange('year')" class="bg-gray-500 hover:bg-gray-600 text-white px-3 py-1 rounded text-sm">
                    Tahun Ini
                </button>
            </div>
        </div>

        <!-- Summary Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
            <!-- Total Pendapatan -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-green-100 text-green-600">
                        <i class="fas fa-money-bill-wave text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Total Pendapatan</h3>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo formatCurrency($summary['total_revenue']); ?></p>
                        <p class="text-sm <?php echo $revenue_growth >= 0 ? 'text-green-600' : 'text-red-600'; ?>">
                            <i class="fas fa-arrow-<?php echo $revenue_growth >= 0 ? 'up' : 'down'; ?> mr-1"></i>
                            <?php echo number_format(abs($revenue_growth), 1); ?>% vs periode sebelumnya
                        </p>
                    </div>
                </div>
            </div>

            <!-- Total Transaksi -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-blue-100 text-blue-600">
                        <i class="fas fa-shopping-cart text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Total Transaksi</h3>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo formatNumber($summary['total_transactions']); ?></p>
                        <p class="text-sm <?php echo $transaction_growth >= 0 ? 'text-green-600' : 'text-red-600'; ?>">
                            <i class="fas fa-arrow-<?php echo $transaction_growth >= 0 ? 'up' : 'down'; ?> mr-1"></i>
                            <?php echo number_format(abs($transaction_growth), 1); ?>% vs periode sebelumnya
                        </p>
                    </div>
                </div>
            </div>

            <!-- Rata-rata Transaksi -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-purple-100 text-purple-600">
                        <i class="fas fa-chart-line text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Rata-rata Transaksi</h3>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo formatCurrency($summary['average_transaction']); ?></p>
                        <p class="text-sm text-gray-600">
                            Min: <?php echo formatCurrency($summary['min_transaction']); ?>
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
                        <p class="text-2xl font-semibold text-gray-800"><?php echo formatCurrency($summary['max_transaction']); ?></p>
                        <p class="text-sm text-gray-600">
                            <?php echo formatNumber($summary['total_transactions']); ?> transaksi
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Payment -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
            <!-- Payment Stats -->
            <div class="bg-white rounded-lg shadow p-6">
                <h3 class="text-lg font-semibold mb-4 flex items-center">
                    <i class="fas fa-credit-card mr-2 text-purple-500"></i>Statistik Pembayaran
                </h3>
                <div class="space-y-4">
                    <!-- Cash -->
                    <div class="flex justify-between items-center p-3 bg-green-50 rounded-lg">
                        <div class="flex items-center">
                            <i class="fas fa-money-bill text-green-500 mr-3"></i>
                            <div>
                                <p class="font-semibold">Cash</p>
                                <p class="text-sm text-gray-600"><?php echo formatNumber($summary['cash_count']); ?> transaksi</p>
                            </div>
                        </div>
                        <div class="text-right">
                            <p class="font-semibold text-green-600"><?php echo formatCurrency($summary['cash_total']); ?></p>
                            <p class="text-sm text-gray-600">
                                <?php echo $summary['total_revenue'] > 0 ? number_format(($summary['cash_total'] / $summary['total_revenue']) * 100, 1) : 0; ?>%
                            </p>
                        </div>
                    </div>

                    <!-- QRIS -->
                    <div class="flex justify-between items-center p-3 bg-blue-50 rounded-lg">
                        <div class="flex items-center">
                            <i class="fas fa-qrcode text-blue-500 mr-3"></i>
                            <div>
                                <p class="font-semibold">QRIS</p>
                                <p class="text-sm text-gray-600"><?php echo formatNumber($summary['qris_count']); ?> transaksi</p>
                            </div>
                        </div>
                        <div class="text-right">
                            <p class="font-semibold text-blue-600"><?php echo formatCurrency($summary['qris_total']); ?></p>
                            <p class="text-sm text-gray-600">
                                <?php echo $summary['total_revenue'] > 0 ? number_format(($summary['qris_total'] / $summary['total_revenue']) * 100, 1) : 0; ?>%
                            </p>
                        </div>
                    </div>

                    <!-- Payment Method Chart -->
                    <div class="mt-4">
                        <canvas id="paymentChart" height="150"></canvas>
                    </div>
                </div>
            </div>

            <!-- Revenue Trend Chart -->
            <div class="lg:col-span-2 bg-white rounded-lg shadow p-6">
                <div class="flex justify-between items-center mb-4">
                    <h3 class="text-lg font-semibold flex items-center">
                        <i class="fas fa-chart-line mr-2 text-green-500"></i>Trend Pendapatan 12 Bulan
                    </h3>
                    <div class="flex space-x-2">
                        <button onclick="changeChartType('revenue')" class="px-3 py-1 text-sm rounded <?php echo $chart_type == 'revenue' ? 'bg-green-500 text-white' : 'bg-gray-200 text-gray-700'; ?>">
                            Pendapatan
                        </button>
                        <button onclick="changeChartType('transactions')" class="px-3 py-1 text-sm rounded <?php echo $chart_type == 'transactions' ? 'bg-green-500 text-white' : 'bg-gray-200 text-gray-700'; ?>">
                            Transaksi
                        </button>
                    </div>
                </div>
                <canvas id="revenueChart" height="250"></canvas>
            </div>
        </div>

        <!-- Status Transaksi -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
            <!-- Completed -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-green-100 text-green-600">
                        <i class="fas fa-check-circle text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Completed</h3>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo formatNumber($summary['completed_count']); ?></p>
                        <p class="text-sm text-gray-600">
                            <?php echo $summary['total_transactions'] > 0 ? number_format(($summary['completed_count'] / $summary['total_transactions']) * 100, 1) : 0; ?>% dari total
                        </p>
                    </div>
                </div>
            </div>

            <!-- Pending -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-yellow-100 text-yellow-600">
                        <i class="fas fa-clock text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Pending</h3>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo formatNumber($summary['pending_count']); ?></p>
                        <p class="text-sm text-gray-600">
                            <?php echo $summary['total_transactions'] > 0 ? number_format(($summary['pending_count'] / $summary['total_transactions']) * 100, 1) : 0; ?>% dari total
                        </p>
                    </div>
                </div>
            </div>

            <!-- Failed -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-red-100 text-red-600">
                        <i class="fas fa-times-circle text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Failed</h3>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo formatNumber($summary['failed_count']); ?></p>
                        <p class="text-sm text-gray-600">
                            <?php echo $summary['total_transactions'] > 0 ? number_format(($summary['failed_count'] / $summary['total_transactions']) * 100, 1) : 0; ?>% dari total
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Top Products -->
        <?php if ($has_transaction_items && $top_products_result && mysqli_num_rows($top_products_result) > 0): ?>
        <div class="bg-white rounded-lg shadow p-6 mb-6">
            <h3 class="text-lg font-semibold mb-4 flex items-center">
                <i class="fas fa-star mr-2 text-yellow-500"></i>10 Produk Terlaris
            </h3>
            <div class="overflow-x-auto">
                <table class="w-full table-auto">
                    <thead>
                        <tr class="bg-gray-50">
                            <th class="px-4 py-2 text-left">Peringkat</th>
                            <th class="px-4 py-2 text-left">Produk</th>
                            <th class="px-4 py-2 text-center">Kode</th>
                            <th class="px-4 py-2 text-right">Terjual</th>
                            <th class="px-4 py-2 text-right">Rata-rata</th>
                            <th class="px-4 py-2 text-right">Pendapatan</th>
                            <th class="px-4 py-2 text-right">% Kontribusi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                            $rank = 1;
                            while ($product = mysqli_fetch_assoc($top_products_result)): 
                                $contribution = $summary['total_revenue'] > 0 ? ($product['total_pendapatan'] / $summary['total_revenue']) * 100 : 0;
                        ?>
                        <tr class="border-b border-gray-200 hover:bg-gray-50">
                            <td class="px-4 py-3 text-center">
                                <span class="inline-flex items-center justify-center w-6 h-6 bg-yellow-500 text-white rounded-full text-xs font-bold">
                                    <?php echo $rank++; ?>
                                </span>
                            </td>
                            <td class="px-4 py-3 font-semibold"><?php echo $product['nama_produk']; ?></td>
                            <td class="px-4 py-3 text-center"><?php echo $product['kode_produk']; ?></td>
                            <td class="px-4 py-3 text-right"><?php echo formatNumber($product['total_terjual']); ?> pcs</td>
                            <td class="px-4 py-3 text-right"><?php echo number_format($product['avg_quantity'], 1); ?> pcs/trans</td>
                            <td class="px-4 py-3 text-right font-semibold text-green-600">
                                <?php echo formatCurrency($product['total_pendapatan']); ?>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <span class="px-2 py-1 bg-blue-100 text-blue-800 rounded-full text-xs font-semibold">
                                    <?php echo number_format($contribution, 1); ?>%
                                </span>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- Detail Table -->
        <div class="bg-white rounded-lg shadow p-6">
            <h3 class="text-lg font-semibold mb-4 flex items-center justify-between">
                <div class="flex items-center">
                    <i class="fas fa-list mr-2 text-gray-500"></i>
                    <?php echo $report_type == 'daily' ? 'Laporan Harian' : ($report_type == 'monthly' ? 'Laporan Bulanan' : 'Detail Transaksi'); ?>
                </div>
                <div class="text-sm text-gray-600">
                    Periode: <?php echo date('d M Y', strtotime($start_date)); ?> - <?php echo date('d M Y', strtotime($end_date)); ?>
                </div>
            </h3>
            
            <div class="overflow-x-auto">
                <table class="w-full table-auto">
                    <thead>
                        <tr class="bg-gray-50">
                            <?php if ($report_type == 'daily'): ?>
                                <th class="px-4 py-2 text-left">Tanggal</th>
                                <th class="px-4 py-2 text-center">Transaksi</th>
                                <th class="px-4 py-2 text-right">Pendapatan</th>
                                <th class="px-4 py-2 text-right">Rata-rata</th>
                                <th class="px-4 py-2 text-right">Cash</th>
                                <th class="px-4 py-2 text-right">QRIS</th>
                            <?php elseif ($report_type == 'monthly'): ?>
                                <th class="px-4 py-2 text-left">Bulan</th>
                                <th class="px-4 py-2 text-center">Transaksi</th>
                                <th class="px-4 py-2 text-right">Pendapatan</th>
                                <th class="px-4 py-2 text-right">Rata-rata</th>
                                <th class="px-4 py-2 text-right">Cash</th>
                                <th class="px-4 py-2 text-right">QRIS</th>
                            <?php else: ?>
                                <th class="px-4 py-2 text-left">ID</th>
                                <th class="px-4 py-2 text-left">Kasir</th>
                                <th class="px-4 py-2 text-center">Pembayaran</th>
                                <th class="px-4 py-2 text-center">Status</th>
                                <th class="px-4 py-2 text-right">Total</th>
                                <th class="px-4 py-2 text-left">Tanggal</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($report_result && mysqli_num_rows($report_result) > 0): ?>
                            <?php while ($row = mysqli_fetch_assoc($report_result)): ?>
                            <tr class="border-b border-gray-200 hover:bg-gray-50">
                                <?php if ($report_type == 'daily'): ?>
                                    <td class="px-4 py-3 font-semibold"><?php echo date('d M Y', strtotime($row['period'])); ?></td>
                                    <td class="px-4 py-3 text-center"><?php echo formatNumber($row['total_transactions']); ?></td>
                                    <td class="px-4 py-3 text-right font-semibold text-green-600">
                                        <?php echo formatCurrency($row['total_revenue']); ?>
                                    </td>
                                    <td class="px-4 py-3 text-right"><?php echo formatCurrency($row['avg_transaction']); ?></td>
                                    <td class="px-4 py-3 text-right">
                                        <div><?php echo formatCurrency($row['cash_total']); ?></div>
                                        <div class="text-xs text-gray-500">(<?php echo formatNumber($row['cash_count']); ?> trans)</div>
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <div><?php echo formatCurrency($row['qris_total']); ?></div>
                                        <div class="text-xs text-gray-500">(<?php echo formatNumber($row['qris_count']); ?> trans)</div>
                                    </td>
                                <?php elseif ($report_type == 'monthly'): ?>
                                    <td class="px-4 py-3 font-semibold"><?php echo date('F Y', strtotime($row['period'] . '-01')); ?></td>
                                    <td class="px-4 py-3 text-center"><?php echo formatNumber($row['total_transactions']); ?></td>
                                    <td class="px-4 py-3 text-right font-semibold text-green-600">
                                        <?php echo formatCurrency($row['total_revenue']); ?>
                                    </td>
                                    <td class="px-4 py-3 text-right"><?php echo formatCurrency($row['avg_transaction']); ?></td>
                                    <td class="px-4 py-3 text-right">
                                        <div><?php echo formatCurrency($row['cash_total']); ?></div>
                                        <div class="text-xs text-gray-500">(<?php echo formatNumber($row['cash_count']); ?> trans)</div>
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <div><?php echo formatCurrency($row['qris_total']); ?></div>
                                        <div class="text-xs text-gray-500">(<?php echo formatNumber($row['qris_count']); ?> trans)</div>
                                    </td>
                                <?php else: ?>
                                    <td class="px-4 py-3 font-semibold">#<?php echo $row['id']; ?></td>
                                    <td class="px-4 py-3">
                                        <div class="font-semibold"><?php echo $row['cashier_name'] ?: 'Unknown'; ?></div>
                                        <div class="text-xs text-gray-500">@<?php echo $row['cashier_username'] ?: 'unknown'; ?></div>
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        <span class="px-2 py-1 rounded-full text-xs 
                                            <?php 
                                            if ($row['payment_method'] == 'cash') echo 'bg-green-100 text-green-800';
                                            elseif ($row['payment_method'] == 'qris') echo 'bg-blue-100 text-blue-800';
                                            else echo 'bg-gray-100 text-gray-800';
                                            ?>">
                                            <?php echo strtoupper($row['payment_method']); ?>
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        <span class="px-2 py-1 rounded-full text-xs 
                                            <?php 
                                            if ($row['status'] == 'completed') echo 'bg-green-100 text-green-800';
                                            elseif ($row['status'] == 'pending') echo 'bg-yellow-100 text-yellow-800';
                                            else echo 'bg-red-100 text-red-800';
                                            ?>">
                                            <?php echo ucfirst($row['status']); ?>
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-right font-semibold text-green-600">
                                        <?php echo formatCurrency($row[$amount_column]); ?>
                                    </td>
                                    <td class="px-4 py-3 text-gray-600"><?php echo date('d M Y H:i', strtotime($row['created_at'])); ?></td>
                                <?php endif; ?>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="<?php echo $report_type == 'detail' ? '6' : '6'; ?>" class="px-4 py-8 text-center text-gray-500">
                                    <i class="fas fa-receipt text-3xl mb-2"></i>
                                    <p>Tidak ada data laporan</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        // Payment Method Chart
        const paymentCtx = document.getElementById('paymentChart').getContext('2d');
        const paymentChart = new Chart(paymentCtx, {
            type: 'doughnut',
            data: {
                labels: ['Cash', 'QRIS'],
                datasets: [{
                    data: [
                        <?php echo $summary['cash_total']; ?>,
                        <?php echo $summary['qris_total']; ?>
                    ],
                    backgroundColor: [
                        '#10B981',
                        '#3B82F6'
                    ],
                    borderWidth: 2,
                    borderColor: '#ffffff'
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            padding: 20,
                            usePointStyle: true
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const label = context.label || '';
                                const value = context.parsed;
                                const total = <?php echo $summary['cash_total'] + $summary['qris_total']; ?>;
                                const percentage = total > 0 ? ((value / total) * 100).toFixed(1) : 0;
                                return `${label}: Rp ${value.toLocaleString('id-ID')} (${percentage}%)`;
                            }
                        }
                    }
                }
            }
        });
        const revenueCtx = document.getElementById('revenueChart').getContext('2d');
        const revenueChart = new Chart(revenueCtx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode(array_column($chart_data, 'month')); ?>,
                datasets: [{
                    label: 'Pendapatan Bulanan',
                    data: <?php echo json_encode(array_column($chart_data, 'revenue')); ?>,
                    borderColor: '#10B981',
                    backgroundColor: 'rgba(16, 185, 129, 0.1)',
                    borderWidth: 3,
                    fill: true,
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        display: true,
                        position: 'top'
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return 'Pendapatan: Rp ' + context.parsed.y.toLocaleString('id-ID');
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                if (value >= 1000000) {
                                    return 'Rp ' + (value / 1000000).toFixed(1) + 'JT';
                                } else if (value >= 1000) {
                                    return 'Rp ' + (value / 1000).toFixed(0) + 'RB';
                                }
                                return 'Rp ' + value;
                            }
                        }
                    }
                }
            }
        });

        function changeChartType(type) {
            if (type === 'transactions') {
                revenueChart.data.datasets[0].label = 'Jumlah Transaksi Bulanan';
                revenueChart.data.datasets[0].data = <?php echo json_encode(array_column($chart_data, 'transactions')); ?>;
                revenueChart.options.scales.y.ticks.callback = function(value) {
                    return value.toLocaleString('id-ID') + ' trans';
                };
            } else {
                revenueChart.data.datasets[0].label = 'Pendapatan Bulanan';
                revenueChart.data.datasets[0].data = <?php echo json_encode(array_column($chart_data, 'revenue')); ?>;
                revenueChart.options.scales.y.ticks.callback = function(value) {
                    if (value >= 1000000) {
                        return 'Rp ' + (value / 1000000).toFixed(1) + 'JT';
                    } else if (value >= 1000) {
                        return 'Rp ' + (value / 1000).toFixed(0) + 'RB';
                    }
                    return 'Rp ' + value;
                };
            }
            revenueChart.update();
            
            const url = new URL(window.location);
            url.searchParams.set('chart_type', type);
            window.history.replaceState({}, '', url);
        }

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
                case 'year':
                    startDate = new Date(today.getFullYear(), 0, 1).toISOString().split('T')[0];
                    endDate = new Date(today.getFullYear(), 11, 31).toISOString().split('T')[0];
                    break;
            }

            document.querySelector('input[name="start_date"]').value = startDate;
            document.querySelector('input[name="end_date"]').value = endDate;
            
            // Auto submit form
            document.querySelector('form').submit();
        }

        function printReport() {
            const originalContents = document.body.innerHTML;
            
            const reportSection = document.querySelector('.bg-white.rounded-lg.shadow.p-6:last-child');
            
            const printContents = `
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Laporan Keuangan - <?php echo date('d M Y', strtotime($start_date)); ?> hingga <?php echo date('d M Y', strtotime($end_date)); ?></title>
                    <style>
                        body { 
                            font-family: Arial, sans-serif; 
                            margin: 20px; 
                            font-size: 12px;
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
                            margin: 5px 0;
                            color: #4a5568;
                        }
                        .summary-list {
                            width: 100%;
                            border-collapse: collapse;
                            margin-bottom: 20px;
                        }
                        .summary-list th,
                        .summary-list td {
                            border: 1px solid #ddd;
                            padding: 8px 12px;
                            text-align: left;
                        }
                        .summary-list th {
                            background-color: #f8f9fa;
                            font-weight: bold;
                            width: 30%;
                        }
                        .summary-list td {
                            width: 70%;
                            font-weight: bold;
                        }
                        .summary-list .positive {
                            color: #27ae60;
                        }
                        .summary-list .negative {
                            color: #e74c3c;
                        }
                        table { 
                            width: 100%; 
                            border-collapse: collapse; 
                            margin-top: 15px;
                            font-size: 11px;
                        }
                        th, td { 
                            border: 1px solid #ddd; 
                            padding: 8px; 
                            text-align: left; 
                        }
                        th { 
                            background-color: #f8f9fa; 
                            font-weight: bold; 
                        }
                        .text-right { 
                            text-align: right; 
                        }
                        .text-center { 
                            text-align: center; 
                        }
                        .payment-breakdown {
                            margin: 15px 0;
                            padding: 10px;
                            border: 1px solid #ddd;
                            border-radius: 4px;
                        }
                        .payment-breakdown h4 {
                            margin: 0 0 10px 0;
                            font-size: 13px;
                        }
                        .payment-item {
                            display: flex;
                            justify-content: space-between;
                            margin-bottom: 5px;
                        }
                        @media print {
                            body { margin: 15mm; }
                            .no-print { display: none; }
                            .summary-list th,
                            .summary-list td {
                                padding: 6px 10px;
                            }
                            th, td {
                                padding: 6px;
                            }
                        }
                        .footer {
                            margin-top: 30px;
                            padding-top: 15px;
                            border-top: 1px solid #ddd;
                            text-align: center;
                            font-size: 10px;
                            color: #718096;
                        }
                    </style>
                </head>
                <body>
                    <div class="header">
                        <h1>LAPORAN KEUANGAN TOKOKITA</h1>
                        <p>Periode: <?php echo date('d F Y', strtotime($start_date)); ?> - <?php echo date('d F Y', strtotime($end_date)); ?></p>
                        <p>Dicetak oleh: <?php echo $_SESSION['nama_lengkap']; ?> pada <?php echo date('d F Y H:i'); ?></p>
                    </div>
                    
                    <!-- Summary List -->
                    <table class="summary-list">
                        <tr>
                            <th>Total Pendapatan</th>
                            <td class="positive"><?php echo formatCurrency($summary['total_revenue']); ?></td>
                        </tr>
                        <tr>
                            <th>Total Transaksi</th>
                            <td><?php echo formatNumber($summary['total_transactions']); ?> transaksi</td>
                        </tr>
                        <tr>
                            <th>Rata-rata Transaksi</th>
                            <td><?php echo formatCurrency($summary['average_transaction']); ?></td>
                        </tr>
                        <tr>
                            <th>Transaksi Tertinggi</th>
                            <td class="positive"><?php echo formatCurrency($summary['max_transaction']); ?></td>
                        </tr>
                        <tr>
                            <th>Transaksi Terendah</th>
                            <td><?php echo formatCurrency($summary['min_transaction']); ?></td>
                        </tr>
                        <tr>
                            <th>Pertumbuhan Pendapatan</th>
                            <td class="<?php echo $revenue_growth >= 0 ? 'positive' : 'negative'; ?>">
                                <?php echo $revenue_growth >= 0 ? '+' : ''; ?><?php echo number_format($revenue_growth, 1); ?>% vs periode sebelumnya
                            </td>
                        </tr>
                        <tr>
                            <th>Pertumbuhan Transaksi</th>
                            <td class="<?php echo $transaction_growth >= 0 ? 'positive' : 'negative'; ?>">
                                <?php echo $transaction_growth >= 0 ? '+' : ''; ?><?php echo number_format($transaction_growth, 1); ?>% vs periode sebelumnya
                            </td>
                        </tr>
                    </table>

                    <!-- Payment Breakdown -->
                    <div class="payment-breakdown">
                        <h4>Breakdown Metode Pembayaran</h4>
                        <div class="payment-item">
                            <span>Cash:</span>
                            <span><?php echo formatCurrency($summary['cash_total']); ?> (<?php echo formatNumber($summary['cash_count']); ?> transaksi)</span>
                        </div>
                        <div class="payment-item">
                            <span>QRIS:</span>
                            <span><?php echo formatCurrency($summary['qris_total']); ?> (<?php echo formatNumber($summary['qris_count']); ?> transaksi)</span>
                        </div>
                    </div>
                    
                    ${reportSection.outerHTML}

                    <div class="footer">
                        <p><strong>Laporan dihasilkan oleh Sistem POS TokoKita</strong></p>
                        <p>Halaman 1 dari 1</p>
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

        setTimeout(() => {
            const alerts = document.querySelectorAll('.bg-green-100, .bg-red-100');
            alerts.forEach(alert => {
                alert.style.transition = 'opacity 0.5s ease';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);
    </script>
</body>
</html>