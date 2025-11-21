<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../login.php");
    exit();
}
include '../config.php';

$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-t');
$payment_method = isset($_GET['payment_method']) ? $_GET['payment_method'] : 'all';

if (!strtotime($start_date) || !strtotime($end_date)) {
    $start_date = date('Y-m-01');
    $end_date = date('Y-m-t');
}

if (strtotime($start_date) > strtotime($end_date)) {
    $temp = $start_date;
    $start_date = $end_date;
    $end_date = $temp;
}

// Pagination settings
$limit = 10; 
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
$offset = ($page - 1) * $limit;

$conditions = ["DATE(created_at) BETWEEN ? AND ?"];
$params = [$start_date, $end_date];
$types = "ss";

if ($payment_method != 'all') {
    $conditions[] = "payment_method = ?";
    $params[] = $payment_method;
    $types .= "s";
}

$where_clause = implode(' AND ', $conditions);

$summary_query = "SELECT 
                    COUNT(*) as total_transactions,
                    COALESCE(SUM(total), 0) as total_revenue,
                    AVG(total) as avg_transaction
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
    $summary = ['total_transactions' => 0, 'total_revenue' => 0, 'avg_transaction' => 0];
}

$payment_query = "SELECT 
                    payment_method,
                    COUNT(*) as count,
                    COALESCE(SUM(total), 0) as total
                  FROM transactions 
                  WHERE DATE(created_at) BETWEEN ? AND ?
                  GROUP BY payment_method";
                  
$stmt = mysqli_prepare($conn, $payment_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "ss", $start_date, $end_date);
    mysqli_stmt_execute($stmt);
    $payment_result = mysqli_stmt_get_result($stmt);
    $payment_stats = [];
    while ($row = mysqli_fetch_assoc($payment_result)) {
        $payment_stats[$row['payment_method']] = $row;
    }
    mysqli_stmt_close($stmt);
} else {
    $payment_stats = [];
}

$top_products_query = "SELECT 
                        p.nama_produk,
                        p.kode_produk,
                        SUM(ti.quantity) as total_terjual,
                        SUM(ti.subtotal) as total_pendapatan
                      FROM transaction_items ti
                      JOIN products p ON ti.product_id = p.id
                      JOIN transactions t ON ti.transaction_id = t.id
                      WHERE DATE(t.created_at) BETWEEN ? AND ?";
                      
if ($payment_method != 'all') {
    $top_products_query .= " AND t.payment_method = ?";
}

$top_products_query .= " GROUP BY p.id
                      ORDER BY total_terjual DESC
                      LIMIT 10";

$stmt = mysqli_prepare($conn, $top_products_query);
if ($stmt) {
    if ($payment_method != 'all') {
        mysqli_stmt_bind_param($stmt, "sss", $start_date, $end_date, $payment_method);
    } else {
        mysqli_stmt_bind_param($stmt, "ss", $start_date, $end_date);
    }
    mysqli_stmt_execute($stmt);
    $top_products_result = mysqli_stmt_get_result($stmt);
} else {
    $top_products_result = false;
}

$daily_sales_query = "SELECT 
                        DATE(created_at) as date,
                        COUNT(*) as transaction_count,
                        COALESCE(SUM(total), 0) as daily_revenue
                      FROM transactions 
                      WHERE $where_clause
                      GROUP BY DATE(created_at)
                      ORDER BY date";
                      
$stmt = mysqli_prepare($conn, $daily_sales_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $daily_sales_result = mysqli_stmt_get_result($stmt);
    
    $chart_labels = [];
    $chart_revenue = [];
    $chart_transactions = [];

    while ($row = mysqli_fetch_assoc($daily_sales_result)) {
        $chart_labels[] = date('d M', strtotime($row['date']));
        $chart_revenue[] = $row['daily_revenue'];
        $chart_transactions[] = $row['transaction_count'];
    }
    mysqli_stmt_close($stmt);
} else {
    $chart_labels = [];
    $chart_revenue = [];
    $chart_transactions = [];
}

$total_query = "SELECT COUNT(*) as total FROM transactions WHERE $where_clause";
$stmt = mysqli_prepare($conn, $total_query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $total_result = mysqli_stmt_get_result($stmt);
    $total_data = mysqli_fetch_assoc($total_result)['total'];
    mysqli_stmt_close($stmt);
} else {
    $total_data = 0;
}
$total_pages = ceil($total_data / $limit);

$transactions_query = "SELECT 
                        transactions.*,
                        u.nama_lengkap as cashier_name
                      FROM transactions
                      LEFT JOIN users u ON transactions.cashier_id = u.id
                      WHERE DATE(transactions.created_at) BETWEEN ? AND ?";
                      
if ($payment_method != 'all') {
    $transactions_query .= " AND transactions.payment_method = ?";
}

$transactions_query .= " ORDER BY transactions.created_at DESC
                      LIMIT ? OFFSET ?";

$stmt = mysqli_prepare($conn, $transactions_query);
if ($stmt) {
    if ($payment_method != 'all') {
        mysqli_stmt_bind_param($stmt, "sssii", $start_date, $end_date, $payment_method, $limit, $offset);
    } else {
        mysqli_stmt_bind_param($stmt, "ssii", $start_date, $end_date, $limit, $offset);
    }
    mysqli_stmt_execute($stmt);
    $transactions_result = mysqli_stmt_get_result($stmt);
} else {
    $transactions_result = false;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Penjualan - Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body class="bg-gray-100">
    <!-- Navigation -->
    <nav class="bg-green-600 text-white shadow-lg">
        <div class="container mx-auto px-4">
            <div class="flex justify-between items-center py-4">
                <div class="flex items-center space-x-4">
                    <a href="dashboard.php" class="flex items-center space-x-2 hover:text-green-200">
                        <i class="fas fa-arrow-left"></i>
                        <span>Kembali ke Dashboard</span>
                    </a>
                    <i class="fas fa-chart-bar text-2xl"></i>
                    <h1 class="text-xl font-bold">Laporan Penjualan</h1>
                </div>
                <div class="flex items-center space-x-4">
                    <span><?php echo $_SESSION['nama_lengkap']; ?></span>
                    <span class="bg-green-500 px-3 py-1 rounded-full text-sm">Admin</span>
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
            
            <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <!-- Tanggal Mulai -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">
                        <i class="fas fa-calendar-start mr-1 text-green-500"></i>Tanggal Mulai
                    </label>
                    <input type="date" name="start_date" value="<?php echo $start_date; ?>" 
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-green-500 focus:border-transparent">
                </div>

                <!-- Tanggal Akhir -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">
                        <i class="fas fa-calendar-end mr-1 text-red-500"></i>Tanggal Akhir
                    </label>
                    <input type="date" name="end_date" value="<?php echo $end_date; ?>" 
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-green-500 focus:border-transparent">
                </div>

                <!-- Metode Pembayaran -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">
                        <i class="fas fa-money-bill-wave mr-1 text-blue-500"></i>Metode Pembayaran
                    </label>
                    <select name="payment_method" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-green-500 focus:border-transparent">
                        <option value="all" <?php echo $payment_method == 'all' ? 'selected' : ''; ?>>Semua</option>
                        <option value="cash" <?php echo $payment_method == 'cash' ? 'selected' : ''; ?>>Cash</option>
                        <option value="qris" <?php echo $payment_method == 'qris' ? 'selected' : ''; ?>>QRIS</option>
                    </select>
                </div>

                <!-- Action Buttons -->
                <div class="flex items-end space-x-2">
                    <button type="submit" class="w-full bg-green-500 hover:bg-green-600 text-white py-2 px-4 rounded-md transition duration-200 flex items-center justify-center">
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
            </div>
        </div>

        <!-- Summary Cards -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
            <!-- Total Transaksi -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-blue-100 text-blue-600">
                        <i class="fas fa-shopping-cart text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Total Transaksi</h3>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo $summary['total_transactions']; ?></p>
                    </div>
                </div>
            </div>

            <!-- Total Pendapatan -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-green-100 text-green-600">
                        <i class="fas fa-money-bill-wave text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Total Pendapatan</h3>
                        <p class="text-2xl font-semibold text-gray-800">Rp <?php echo number_format($summary['total_revenue'], 0, ',', '.'); ?></p>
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
                        <p class="text-2xl font-semibold text-gray-800">Rp <?php echo number_format($summary['avg_transaction'] ?? 0, 0, ',', '.'); ?></p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts Section -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
            <!-- Revenue Chart -->
            <div class="bg-white rounded-lg shadow p-6">
                <h3 class="text-lg font-semibold mb-4 flex items-center">
                    <i class="fas fa-chart-bar mr-2 text-green-500"></i>Grafik Pendapatan Harian
                </h3>
                <canvas id="revenueChart" height="300"></canvas>
            </div>
            
            <!-- Transactions Chart -->
            <div class="bg-white rounded-lg shadow p-6">
                <h3 class="text-lg font-semibold mb-4 flex items-center">
                    <i class="fas fa-shopping-cart mr-2 text-blue-500"></i>Grafik Transaksi Harian
                </h3>
                <canvas id="transactionsChart" height="300"></canvas>
            </div>
        </div>

        <!-- Payment  -->
        <div class="bg-white rounded-lg shadow p-6 mb-6">
            <h3 class="text-lg font-semibold mb-4 flex items-center">
                <i class="fas fa-credit-card mr-2 text-purple-500"></i>Statistik Metode Pembayaran
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <?php
                $total_all_payments = 0;
                foreach ($payment_stats as $method) {
                    $total_all_payments += $method['total'];
                }
                
                if (count($payment_stats) > 0):
                    foreach ($payment_stats as $method => $stats): 
                        $percentage = $total_all_payments > 0 ? ($stats['total'] / $total_all_payments) * 100 : 0;
                ?>
                <div class="border border-gray-200 rounded-lg p-4">
                    <div class="flex justify-between items-center mb-2">
                        <span class="font-semibold capitalize"><?php echo $method; ?></span>
                        <span class="text-lg font-bold text-green-600">Rp <?php echo number_format($stats['total'], 0, ',', '.'); ?></span>
                    </div>
                    <div class="w-full bg-gray-200 rounded-full h-2 mb-2">
                        <div class="bg-green-600 h-2 rounded-full" style="width: <?php echo $percentage; ?>%"></div>
                    </div>
                    <div class="flex justify-between text-sm text-gray-600">
                        <span><?php echo $stats['count']; ?> transaksi</span>
                        <span><?php echo number_format($percentage, 1); ?>%</span>
                    </div>
                </div>
                <?php 
                    endforeach;
                else:
                ?>
                <div class="col-span-2 text-center py-4 text-gray-500">
                    <i class="fas fa-credit-card text-3xl mb-2"></i>
                    <p>Tidak ada data pembayaran</p>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Top Products -->
        <div class="bg-white rounded-lg shadow p-6 mb-6">
            <h3 class="text-lg font-semibold mb-4 flex items-center">
                <i class="fas fa-star mr-2 text-yellow-500"></i>10 Produk Terlaris
            </h3>
            <div class="overflow-x-auto">
                <table class="w-full table-auto">
                    <thead>
                        <tr class="bg-gray-50">
                            <th class="px-4 py-2 text-left">Produk</th>
                            <th class="px-4 py-2 text-center">Kode</th>
                            <th class="px-4 py-2 text-right">Terjual</th>
                            <th class="px-4 py-2 text-right">Pendapatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($top_products_result && mysqli_num_rows($top_products_result) > 0): ?>
                            <?php while ($product = mysqli_fetch_assoc($top_products_result)): ?>
                            <tr class="border-b border-gray-200 hover:bg-gray-50">
                                <td class="px-4 py-3"><?php echo $product['nama_produk']; ?></td>
                                <td class="px-4 py-3 text-center"><?php echo $product['kode_produk']; ?></td>
                                <td class="px-4 py-3 text-right"><?php echo $product['total_terjual']; ?> pcs</td>
                                <td class="px-4 py-3 text-right font-semibold text-green-600">Rp <?php echo number_format($product['total_pendapatan'], 0, ',', '.'); ?></td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" class="px-4 py-8 text-center text-gray-500">
                                    <i class="fas fa-box-open text-3xl mb-2"></i>
                                    <p>Tidak ada data penjualan</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Transactions Table -->
        <div class="bg-white rounded-lg shadow p-6">
            <h3 class="text-lg font-semibold mb-4 flex items-center justify-between">
                <div class="flex items-center">
                    <i class="fas fa-list mr-2 text-gray-500"></i>Daftar Transaksi
                </div>
                <div class="text-sm text-gray-600">
                    Menampilkan <?php echo ($total_data > 0 ? $offset + 1 : 0); ?>-<?php echo min($offset + $limit, $total_data); ?> dari <?php echo $total_data; ?> transaksi
                </div>
            </h3>
            
            <div class="overflow-x-auto">
                <table class="w-full table-auto">
                    <thead>
                        <tr class="bg-gray-50">
                            <th class="px-4 py-2 text-left">Kode</th>
                            <th class="px-4 py-2 text-left">Customer</th>
                            <th class="px-4 py-2 text-left">Kasir</th>
                            <th class="px-4 py-2 text-center">Pembayaran</th>
                            <th class="px-4 py-2 text-right">Total</th>
                            <th class="px-4 py-2 text-left">Tanggal</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($transactions_result && mysqli_num_rows($transactions_result) > 0): ?>
                            <?php while ($transaction = mysqli_fetch_assoc($transactions_result)): ?>
                            <tr class="border-b border-gray-200 hover:bg-gray-50">
                                <td class="px-4 py-3 font-semibold"><?php echo $transaction['kode_transaksi']; ?></td>
                                <td class="px-4 py-3"><?php echo $transaction['customer_name']; ?></td>
                                <td class="px-4 py-3"><?php echo $transaction['cashier_name']; ?></td>
                                <td class="px-4 py-3 text-center">
                                    <span class="px-2 py-1 rounded-full text-xs <?php echo $transaction['payment_method'] == 'cash' ? 'bg-green-100 text-green-800' : 'bg-blue-100 text-blue-800'; ?>">
                                        <?php echo strtoupper($transaction['payment_method']); ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right font-semibold text-green-600">Rp <?php echo number_format($transaction['total'], 0, ',', '.'); ?></td>
                                <td class="px-4 py-3 text-gray-600"><?php echo date('d M Y H:i', strtotime($transaction['created_at'])); ?></td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-gray-500">
                                    <i class="fas fa-receipt text-3xl mb-2"></i>
                                    <p>Tidak ada transaksi</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <div class="mt-6 flex flex-col sm:flex-row justify-between items-center space-y-4 sm:space-y-0">
                <div class="text-sm text-gray-600">
                    Halaman <?php echo $page; ?> dari <?php echo $total_pages; ?>
                </div>
                <div class="flex flex-wrap justify-center items-center space-x-2">
                    <!-- Previous Button -->
                    <?php if ($page > 1): ?>
                        <a href="?<?php 
                            $params = $_GET;
                            $params['page'] = $page - 1;
                            echo http_build_query($params);
                        ?>" class="px-4 py-2 bg-gray-500 text-white rounded-lg hover:bg-gray-600 transition duration-200 flex items-center">
                            <i class="fas fa-chevron-left mr-2"></i> Previous
                        </a>
                    <?php else: ?>
                        <span class="px-4 py-2 bg-gray-300 text-gray-500 rounded-lg flex items-center cursor-not-allowed">
                            <i class="fas fa-chevron-left mr-2"></i> Previous
                        </span>
                    <?php endif; ?>

                    <!-- Page  -->
                    <div class="flex flex-wrap justify-center space-x-1">
                        <?php
                        
                        $start_page = max(1, $page - 2);
                        $end_page = min($total_pages, $page + 2);
                        
                        // Tampilkan first page 
                        if ($start_page > 1) {
                            echo '<a href="?' . http_build_query(array_merge($_GET, ['page' => 1])) . '" class="px-3 py-2 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 transition duration-200">1</a>';
                            if ($start_page > 2) echo '<span class="px-2 py-2">...</span>';
                        }
                        
                        for ($i = $start_page; $i <= $end_page; $i++): 
                        ?>
                            <a href="?<?php 
                                $params = $_GET;
                                $params['page'] = $i;
                                echo http_build_query($params);
                            ?>" class="px-3 py-2 rounded-lg transition duration-200 <?php echo $i == $page ? 'bg-green-500 text-white' : 'bg-gray-200 text-gray-700 hover:bg-gray-300'; ?>">
                                <?php echo $i; ?>
                            </a>
                        <?php endfor; 
                        
                        // Tampilkan last page 
                        if ($end_page < $total_pages) {
                            if ($end_page < $total_pages - 1) echo '<span class="px-2 py-2">...</span>';
                            echo '<a href="?' . http_build_query(array_merge($_GET, ['page' => $total_pages])) . '" class="px-3 py-2 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 transition duration-200">' . $total_pages . '</a>';
                        }
                        ?>
                    </div>

                    <!-- Next Button -->
                    <?php if ($page < $total_pages): ?>
                        <a href="?<?php 
                            $params = $_GET;
                            $params['page'] = $page + 1;
                            echo http_build_query($params);
                        ?>" class="px-4 py-2 bg-gray-500 text-white rounded-lg hover:bg-gray-600 transition duration-200 flex items-center">
                            Next <i class="fas fa-chevron-right ml-2"></i>
                        </a>
                    <?php else: ?>
                        <span class="px-4 py-2 bg-gray-300 text-gray-500 rounded-lg flex items-center cursor-not-allowed">
                            Next <i class="fas fa-chevron-right ml-2"></i>
                        </span>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        const revenueChart = new Chart(
            document.getElementById('revenueChart'),
            {
                type: 'bar',
                data: {
                    labels: <?php echo json_encode($chart_labels); ?>,
                    datasets: [{
                        label: 'Pendapatan Harian',
                        data: <?php echo json_encode($chart_revenue); ?>,
                        backgroundColor: 'rgba(16, 185, 129, 0.7)',
                        borderColor: '#10B981',
                        borderWidth: 2,
                        borderRadius: 4,
                        borderSkipped: false,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: true,
                            position: 'top',
                            labels: {
                                color: '#374151',
                                font: {
                                    size: 12,
                                    weight: '500'
                                },
                                padding: 20,
                                usePointStyle: true
                            }
                        },
                        tooltip: {
                            backgroundColor: 'rgba(0, 0, 0, 0.8)',
                            titleColor: '#ffffff',
                            bodyColor: '#ffffff',
                            borderColor: '#10B981',
                            borderWidth: 1,
                            cornerRadius: 8,
                            displayColors: false,
                            callbacks: {
                                label: function(context) {
                                    return 'Rp ' + context.parsed.y.toLocaleString('id-ID');
                                },
                                title: function(tooltipItems) {
                                    return tooltipItems[0].label;
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: {
                                color: 'rgba(0, 0, 0, 0.1)',
                                drawBorder: false
                            },
                            ticks: {
                                color: '#6B7280',
                                callback: function(value) {
                                    if (value >= 1000000) {
                                        return 'Rp ' + (value / 1000000).toFixed(1) + 'JT';
                                    } else if (value >= 1000) {
                                        return 'Rp ' + (value / 1000).toFixed(0) + 'RB';
                                    }
                                    return 'Rp ' + value.toLocaleString('id-ID');
                                },
                                font: {
                                    size: 11
                                }
                            },
                            title: {
                                display: true,
                                text: 'Jumlah Pendapatan',
                                color: '#374151',
                                font: {
                                    size: 12,
                                    weight: '500'
                                }
                            }
                        },
                        x: {
                            grid: {
                                color: 'rgba(0, 0, 0, 0.1)',
                                drawBorder: false
                            },
                            ticks: {
                                color: '#6B7280',
                                font: {
                                    size: 11
                                },
                                maxRotation: 45,
                                minRotation: 45
                            },
                            title: {
                                display: true,
                                text: 'Tanggal',
                                color: '#374151',
                                font: {
                                    size: 12,
                                    weight: '500'
                                }
                            }
                        }
                    },
                    interaction: {
                        intersect: false,
                        mode: 'index'
                    },
                    animations: {
                        tension: {
                            duration: 1000,
                            easing: 'linear'
                        }
                    }
                }
            }
        );
        // Bar Chart 
        const transactionsChart = new Chart(
            document.getElementById('transactionsChart'),
            {
                type: 'bar',
                data: {
                    labels: <?php echo json_encode($chart_labels); ?>,
                    datasets: [{
                        label: 'Jumlah Transaksi',
                        data: <?php echo json_encode($chart_transactions); ?>,
                        backgroundColor: 'rgba(59, 130, 246, 0.7)',
                        borderColor: '#3B82F6',
                        borderWidth: 2,
                        borderRadius: 4,
                        borderSkipped: false,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: true,
                            position: 'top',
                            labels: {
                                color: '#374151',
                                font: {
                                    size: 12,
                                    weight: '500'
                                },
                                padding: 20,
                                usePointStyle: true
                            }
                        },
                        tooltip: {
                            backgroundColor: 'rgba(0, 0, 0, 0.8)',
                            titleColor: '#ffffff',
                            bodyColor: '#ffffff',
                            borderColor: '#3B82F6',
                            borderWidth: 1,
                            cornerRadius: 8,
                            displayColors: false,
                            callbacks: {
                                label: function(context) {
                                    return context.parsed.y + ' transaksi';
                                },
                                title: function(tooltipItems) {
                                    return tooltipItems[0].label;
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: {
                                color: 'rgba(0, 0, 0, 0.1)',
                                drawBorder: false
                            },
                            ticks: {
                                color: '#6B7280',
                                font: {
                                    size: 11
                                }
                            },
                            title: {
                                display: true,
                                text: 'Jumlah Transaksi',
                                color: '#374151',
                                font: {
                                    size: 12,
                                    weight: '500'
                                }
                            }
                        },
                        x: {
                            grid: {
                                color: 'rgba(0, 0, 0, 0.1)',
                                drawBorder: false
                            },
                            ticks: {
                                color: '#6B7280',
                                font: {
                                    size: 11
                                },
                                maxRotation: 45,
                                minRotation: 45
                            },
                            title: {
                                display: true,
                                text: 'Tanggal',
                                color: '#374151',
                                font: {
                                    size: 12,
                                    weight: '500'
                                }
                            }
                        }
                    },
                    interaction: {
                        intersect: false,
                        mode: 'index'
                    }
                }
            }
        );
        
function printReport() {
    const originalDisplay = [];
    const elementsToHide = [
        'nav', 
        '.bg-white.rounded-lg.shadow.p-6:first-child', 
        '.grid.grid-cols-1.md\\:grid-cols-3.gap-6.mb-6', 
        '.grid.grid-cols-1.lg\\:grid-cols-2.gap-6.mb-6', 
        '.bg-white.rounded-lg.shadow.p-6.mb-6:nth-child(4)', 
        '.bg-white.rounded-lg.shadow.p-6.mb-6:nth-child(5)', 
        '.no-print',
        'button',
        'a[href]',
        '.pagination'
    ];
    
    elementsToHide.forEach(selector => {
        const elements = document.querySelectorAll(selector);
        elements.forEach(element => {
            originalDisplay.push({
                element: element,
                display: element.style.display
            });
            element.style.display = 'none';
        });
    });

    const transactionsSection = document.querySelector('.bg-white.rounded-lg.shadow.p-6:last-child');
    const headerInfo = document.createElement('div');
    headerInfo.className = 'print-header-info';
    headerInfo.innerHTML = `
        <div style="text-align: center; margin-bottom: 20px; border-bottom: 2px solid #333; padding-bottom: 15px;">
            <h1 style="margin: 0 0 10px 0; font-size: 24px; color: #2d3748;">LAPORAN TRANSAKSI TOKOKITA</h1>
            <p style="margin: 5px 0; font-size: 14px; color: #4a5568;">
                Periode: <?php echo date('d F Y', strtotime($start_date)); ?> - <?php echo date('d F Y', strtotime($end_date)); ?>
            </p>
            <p style="margin: 5px 0; font-size: 14px; color: #4a5568;">
                Dicetak pada: ${new Date().toLocaleString('id-ID', { 
                    weekday: 'long', 
                    year: 'numeric', 
                    month: 'long', 
                    day: 'numeric',
                    hour: '2-digit',
                    minute: '2-digit'
                })}
            </p>
            <p style="margin: 5px 0; font-size: 14px; color: #4a5568;">
                Metode Pembayaran: <?php echo $payment_method == 'all' ? 'Semua Metode' : ucfirst($payment_method); ?>
            </p>
        </div>
        <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px; margin-bottom: 20px; padding: 15px; background: #f8f9fa; border-radius: 8px;">
            <div style="text-align: center; padding: 10px; background: white; border-radius: 6px; border: 1px solid #e2e8f0;">
                <strong style="display: block; margin-bottom: 5px;">Total Transaksi</strong>
                <?php echo $summary['total_transactions']; ?> transaksi
            </div>
            <div style="text-align: center; padding: 10px; background: white; border-radius: 6px; border: 1px solid #e2e8f0;">
                <strong style="display: block; margin-bottom: 5px;">Total Pendapatan</strong>
                Rp <?php echo number_format($summary['total_revenue'], 0, ',', '.'); ?>
            </div>
            <div style="text-align: center; padding: 10px; background: white; border-radius: 6px; border: 1px solid #e2e8f0;">
                <strong style="display: block; margin-bottom: 5px;">Rata-rata</strong>
                Rp <?php echo number_format($summary['avg_transaction'] ?? 0, 0, ',', '.'); ?>
            </div>
        </div>
    `;

    transactionsSection.parentNode.insertBefore(headerInfo, transactionsSection);
    const footerInfo = document.createElement('div');
    footerInfo.className = 'print-footer-info';
    footerInfo.innerHTML = `
        <div style="text-align: center; margin-top: 30px; padding-top: 15px; border-top: 1px solid #e2e8f0; font-size: 11px; color: #718096;">
            <p><strong>Laporan dihasilkan oleh Sistem POS TokoKita</strong></p>
            <p>Dicetak oleh: <?php echo $_SESSION['nama_lengkap']; ?> | Halaman 1 dari 1</p>
        </div>
    `;
    transactionsSection.parentNode.insertBefore(footerInfo, transactionsSection.nextSibling);
    const printStyle = document.createElement('style');
    printStyle.innerHTML = `
        @media print {
            body { 
                margin: 15mm !important;
                font-size: 12px !important;
                background: white !important;
            }
            .container { 
                max-width: 100% !important;
                padding: 0 !important;
                margin: 0 !important;
            }
            nav, 
            .bg-white.rounded-lg.shadow.p-6:first-child,
            .grid.grid-cols-1.md\\:grid-cols-3.gap-6.mb-6,
            .grid.grid-cols-1.lg\\:grid-cols-2.gap-6.mb-6,
            .bg-white.rounded-lg.shadow.p-6.mb-6:nth-child(4),
            .bg-white.rounded-lg.shadow.p-6.mb-6:nth-child(5),
            button, 
            a[href],
            .pagination,
            .no-print {
                display: none !important;
            }
            .bg-white.rounded-lg.shadow.p-6:last-child {
                box-shadow: none !important;
                border: none !important;
                padding: 0 !important;
                margin: 0 !important;
            }
            table {
                width: 100% !important;
                border-collapse: collapse !important;
                margin: 15px 0 !important;
                font-size: 11px !important;
            }
            th, td {
                border: 1px solid #ddd !important;
                padding: 8px !important;
                text-align: left !important;
            }
            th { 
                background-color: #4a5568 !important; 
                color: white !important;
                font-weight: bold !important;
            }
            .print-header-info,
            .print-footer-info {
                display: block !important;
            }
            @page {
                size: A4 landscape;
                margin: 15mm;
            }
        }
        
        /* Style untuk tampilan screen saat preview print */
        @media screen {
            .print-header-info,
            .print-footer-info {
                display: block !important;
            }
        }
    `;
    document.head.appendChild(printStyle);

    window.print();
    setTimeout(() => {
        document.head.removeChild(printStyle);
        headerInfo.remove();
        footerInfo.remove();

        originalDisplay.forEach(item => {
            item.element.style.display = item.display;
        });
    }, 100);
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
            }

            document.querySelector('input[name="start_date"]').value = startDate;
            document.querySelector('input[name="end_date"]').value = endDate;
            document.querySelector('form').submit();
        }
        document.addEventListener('DOMContentLoaded', function() {
            const chartContainers = document.querySelectorAll('canvas');
            chartContainers.forEach(chart => {
                chart.style.maxHeight = '400px';
                chart.parentElement.style.minHeight = '450px';
            });
        });
    </script>
</body>
</html>