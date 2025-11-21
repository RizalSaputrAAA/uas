<?php
session_start();

// Cek auth
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'owner') {
    header("Location: ../login.php");
    exit();
}

include '../config.php';

// Get parameters
$admin_id = isset($_GET['admin_id']) ? intval($_GET['admin_id']) : 0;
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');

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

// Get admin details
$admin_query = "SELECT id, username, nama_lengkap, status, created_at 
                FROM users 
                WHERE id = ? AND role = 'admin'";
$stmt = mysqli_prepare($conn, $admin_query);
mysqli_stmt_bind_param($stmt, "i", $admin_id);
mysqli_stmt_execute($stmt);
$admin_result = mysqli_stmt_get_result($stmt);
$admin = mysqli_fetch_assoc($admin_result);
mysqli_stmt_close($stmt);

if (!$admin) {
    echo '<div class="text-red-500 text-center py-4">Admin tidak ditemukan</div>';
    exit();
}

$performance_query = "SELECT 
                        COUNT(*) as total_transactions,
                        COALESCE(SUM(total), 0) as total_revenue,
                        COALESCE(AVG(total), 0) as avg_transaction,
                        COALESCE(MAX(total), 0) as max_transaction,
                        COALESCE(MIN(total), 0) as min_transaction,
                        COUNT(DISTINCT DATE(created_at)) as active_days,
                        MIN(created_at) as first_transaction,
                        MAX(created_at) as last_transaction
                      FROM transactions 
                      WHERE cashier_id = ? 
                      AND DATE(created_at) BETWEEN ? AND ?";

$stmt = mysqli_prepare($conn, $performance_query);
mysqli_stmt_bind_param($stmt, "iss", $admin_id, $start_date, $end_date);
mysqli_stmt_execute($stmt);
$performance_result = mysqli_stmt_get_result($stmt);
$performance = mysqli_fetch_assoc($performance_result);
mysqli_stmt_close($stmt);

$performance['total_transactions'] = $performance['total_transactions'] ?? 0;
$performance['total_revenue'] = $performance['total_revenue'] ?? 0;
$performance['avg_transaction'] = $performance['avg_transaction'] ?? 0;
$performance['max_transaction'] = $performance['max_transaction'] ?? 0;
$performance['min_transaction'] = $performance['min_transaction'] ?? 0;
$performance['active_days'] = $performance['active_days'] ?? 0;

$daily_query = "SELECT 
                    DATE(created_at) as date,
                    COUNT(*) as transaction_count,
                    COALESCE(SUM(total), 0) as daily_revenue
                FROM transactions 
                WHERE cashier_id = ? 
                AND DATE(created_at) BETWEEN ? AND ?
                GROUP BY DATE(created_at)
                ORDER BY date DESC
                LIMIT 15";

$stmt = mysqli_prepare($conn, $daily_query);
mysqli_stmt_bind_param($stmt, "iss", $admin_id, $start_date, $end_date);
mysqli_stmt_execute($stmt);
$daily_result = mysqli_stmt_get_result($stmt);

$hourly_query = "SELECT 
                    HOUR(created_at) as hour,
                    COUNT(*) as transaction_count,
                    COALESCE(SUM(total), 0) as hourly_revenue
                FROM transactions 
                WHERE cashier_id = ? 
                AND DATE(created_at) BETWEEN ? AND ?
                GROUP BY HOUR(created_at)
                ORDER BY hour";

$stmt = mysqli_prepare($conn, $hourly_query);
mysqli_stmt_bind_param($stmt, "iss", $admin_id, $start_date, $end_date);
mysqli_stmt_execute($stmt);
$hourly_result = mysqli_stmt_get_result($stmt);

$recent_query = "SELECT 
                    kode_transaksi,
                    customer_name,
                    payment_method,
                    COALESCE(total, 0) as total,
                    created_at
                FROM transactions 
                WHERE cashier_id = ? 
                AND DATE(created_at) BETWEEN ? AND ?
                ORDER BY created_at DESC
                LIMIT 10";

$stmt = mysqli_prepare($conn, $recent_query);
mysqli_stmt_bind_param($stmt, "iss", $admin_id, $start_date, $end_date);
mysqli_stmt_execute($stmt);
$recent_result = mysqli_stmt_get_result($stmt);
?>

<div class="space-y-6">
    <!-- Admin Info -->
    <div class="bg-white rounded-lg shadow p-6">
        <h4 class="text-lg font-semibold mb-4 text-gray-800">Informasi Admin</h4>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="text-sm font-medium text-gray-600">Nama Lengkap</label>
                <p class="font-semibold"><?php echo htmlspecialchars($admin['nama_lengkap']); ?></p>
            </div>
            <div>
                <label class="text-sm font-medium text-gray-600">Username</label>
                <p class="font-semibold">@<?php echo htmlspecialchars($admin['username']); ?></p>
            </div>
            <div>
                <label class="text-sm font-medium text-gray-600">Status</label>
                <span class="px-2 py-1 rounded-full text-xs <?php echo $admin['status'] == 'active' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                    <?php echo $admin['status'] == 'active' ? 'Aktif' : 'Nonaktif'; ?>
                </span>
            </div>
            <div>
                <label class="text-sm font-medium text-gray-600">Bergabung Sejak</label>
                <p class="font-semibold"><?php echo date('d M Y', strtotime($admin['created_at'])); ?></p>
            </div>
        </div>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- Total Transaksi -->
        <div class="bg-white rounded-lg shadow p-4">
            <div class="flex items-center">
                <div class="p-2 rounded-full bg-blue-100 text-blue-600">
                    <i class="fas fa-shopping-cart"></i>
                </div>
                <div class="ml-3">
                    <h3 class="text-sm font-medium text-gray-500">Total Transaksi</h3>
                    <p class="text-xl font-semibold text-gray-800"><?php echo $performance['total_transactions']; ?></p>
                </div>
            </div>
        </div>

        <!-- Total Pendapatan -->
        <div class="bg-white rounded-lg shadow p-4">
            <div class="flex items-center">
                <div class="p-2 rounded-full bg-green-100 text-green-600">
                    <i class="fas fa-money-bill-wave"></i>
                </div>
                <div class="ml-3">
                    <h3 class="text-sm font-medium text-gray-500">Total Pendapatan</h3>
                    <p class="text-xl font-semibold text-gray-800">Rp <?php echo number_format(floatval($performance['total_revenue']), 0, ',', '.'); ?></p>
                </div>
            </div>
        </div>

        <!-- Rata-rata Transaksi -->
        <div class="bg-white rounded-lg shadow p-4">
            <div class="flex items-center">
                <div class="p-2 rounded-full bg-purple-100 text-purple-600">
                    <i class="fas fa-chart-bar"></i>
                </div>
                <div class="ml-3">
                    <h3 class="text-sm font-medium text-gray-500">Rata-rata</h3>
                    <p class="text-xl font-semibold text-gray-800">Rp <?php echo number_format(floatval($performance['avg_transaction']), 0, ',', '.'); ?></p>
                </div>
            </div>
        </div>

        <!-- Hari Aktif -->
        <div class="bg-white rounded-lg shadow p-4">
            <div class="flex items-center">
                <div class="p-2 rounded-full bg-orange-100 text-orange-600">
                    <i class="fas fa-calendar-day"></i>
                </div>
                <div class="ml-3">
                    <h3 class="text-sm font-medium text-gray-500">Hari Aktif</h3>
                    <p class="text-xl font-semibold text-gray-800"><?php echo $performance['active_days']; ?></p>
                </div>
            </div>
        </div>
    </div>

    <!-- Transaction Range -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <!-- Transaksi Tertinggi -->
        <div class="bg-white rounded-lg shadow p-4">
            <h4 class="text-sm font-medium text-gray-600 mb-2">Transaksi Tertinggi</h4>
            <p class="text-lg font-semibold text-green-600">Rp <?php echo number_format(floatval($performance['max_transaction']), 0, ',', '.'); ?></p>
        </div>

        <!-- Transaksi Terendah -->
        <div class="bg-white rounded-lg shadow p-4">
            <h4 class="text-sm font-medium text-gray-600 mb-2">Transaksi Terendah</h4>
            <p class="text-lg font-semibold text-blue-600">Rp <?php echo number_format(floatval($performance['min_transaction']), 0, ',', '.'); ?></p>
        </div>
    </div>

    <!-- Transaction Timeline -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <!-- Transaksi Pertama -->
        <div class="bg-white rounded-lg shadow p-4">
            <h4 class="text-sm font-medium text-gray-600 mb-2">Transaksi Pertama</h4>
            <p class="text-sm font-semibold">
                <?php echo $performance['first_transaction'] ? date('d M Y H:i', strtotime($performance['first_transaction'])) : 'Belum ada transaksi'; ?>
            </p>
        </div>
        <div class="bg-white rounded-lg shadow p-4">
            <h4 class="text-sm font-medium text-gray-600 mb-2">Transaksi Terakhir</h4>
            <p class="text-sm font-semibold">
                <?php echo $performance['last_transaction'] ? date('d M Y H:i', strtotime($performance['last_transaction'])) : 'Belum ada transaksi'; ?>
            </p>
        </div>
    </div>
    <div class="bg-white rounded-lg shadow p-6">
        <h4 class="text-lg font-semibold mb-4 text-gray-800">10 Transaksi Terbaru</h4>
        <div class="overflow-x-auto">
            <table class="w-full table-auto">
                <thead>
                    <tr class="bg-gray-50">
                        <th class="px-4 py-2 text-left text-sm font-medium text-gray-600">Kode</th>
                        <th class="px-4 py-2 text-left text-sm font-medium text-gray-600">Customer</th>
                        <th class="px-4 py-2 text-center text-sm font-medium text-gray-600">Pembayaran</th>
                        <th class="px-4 py-2 text-right text-sm font-medium text-gray-600">Total</th>
                        <th class="px-4 py-2 text-left text-sm font-medium text-gray-600">Waktu</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (mysqli_num_rows($recent_result) > 0): ?>
                        <?php while ($transaction = mysqli_fetch_assoc($recent_result)): 
                            $total_amount = floatval($transaction['total'] ?? 0);
                        ?>
                        <tr class="border-b border-gray-200 hover:bg-gray-50">
                            <td class="px-4 py-3 text-sm font-semibold"><?php echo htmlspecialchars($transaction['kode_transaksi']); ?></td>
                            <td class="px-4 py-3 text-sm"><?php echo htmlspecialchars($transaction['customer_name']); ?></td>
                            <td class="px-4 py-3 text-center">
                                <span class="px-2 py-1 rounded-full text-xs <?php echo $transaction['payment_method'] == 'cash' ? 'bg-green-100 text-green-800' : 'bg-blue-100 text-blue-800'; ?>">
                                    <?php echo strtoupper($transaction['payment_method']); ?>
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right text-sm font-semibold text-green-600">
                                Rp <?php echo number_format($total_amount, 0, ',', '.'); ?>
                            </td>
                            <td class="px-4 py-3 text-sm text-gray-600"><?php echo date('d M H:i', strtotime($transaction['created_at'])); ?></td>
                        </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-gray-500">
                                Tidak ada transaksi
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="bg-white rounded-lg shadow p-6">
        <h4 class="text-lg font-semibold mb-4 text-gray-800">Performa 15 Hari Terakhir</h4>
        <div class="overflow-x-auto">
            <table class="w-full table-auto">
                <thead>
                    <tr class="bg-gray-50">
                        <th class="px-4 py-2 text-left text-sm font-medium text-gray-600">Tanggal</th>
                        <th class="px-4 py-2 text-center text-sm font-medium text-gray-600">Jumlah Transaksi</th>
                        <th class="px-4 py-2 text-right text-sm font-medium text-gray-600">Pendapatan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (mysqli_num_rows($daily_result) > 0): 
                        mysqli_data_seek($daily_result, 0);
                        while ($daily = mysqli_fetch_assoc($daily_result)): 
                            $daily_revenue = floatval($daily['daily_revenue'] ?? 0);
                    ?>
                    <tr class="border-b border-gray-200 hover:bg-gray-50">
                        <td class="px-4 py-3 text-sm"><?php echo date('d M Y', strtotime($daily['date'])); ?></td>
                        <td class="px-4 py-3 text-center text-sm"><?php echo $daily['transaction_count']; ?></td>
                        <td class="px-4 py-3 text-right text-sm font-semibold text-green-600">
                            Rp <?php echo number_format($daily_revenue, 0, ',', '.'); ?>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="3" class="px-4 py-8 text-center text-gray-500">
                                Tidak ada data harian
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="bg-white rounded-lg shadow p-6">
        <h4 class="text-lg font-semibold mb-4 text-gray-800">Aktivitas per Jam</h4>
        <div class="overflow-x-auto">
            <table class="w-full table-auto">
                <thead>
                    <tr class="bg-gray-50">
                        <th class="px-4 py-2 text-left text-sm font-medium text-gray-600">Jam</th>
                        <th class="px-4 py-2 text-center text-sm font-medium text-gray-600">Jumlah Transaksi</th>
                        <th class="px-4 py-2 text-right text-sm font-medium text-gray-600">Pendapatan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (mysqli_num_rows($hourly_result) > 0): 
                        mysqli_data_seek($hourly_result, 0);
                        while ($hourly = mysqli_fetch_assoc($hourly_result)): 
                            $hourly_revenue = floatval($hourly['hourly_revenue'] ?? 0);
                    ?>
                    <tr class="border-b border-gray-200 hover:bg-gray-50">
                        <td class="px-4 py-3 text-sm"><?php echo $hourly['hour']; ?>:00</td>
                        <td class="px-4 py-3 text-center text-sm"><?php echo $hourly['transaction_count']; ?></td>
                        <td class="px-4 py-3 text-right text-sm font-semibold text-green-600">
                            Rp <?php echo number_format($hourly_revenue, 0, ',', '.'); ?>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="3" class="px-4 py-8 text-center text-gray-500">
                                Tidak ada data per jam
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php
mysqli_close($conn);
?>