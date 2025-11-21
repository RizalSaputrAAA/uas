<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../login.php");
    exit();
}

include '../config.php';
$success = '';
$error = '';

// Handle tambah stok
if (isset($_POST['tambah_stok'])) {
    $product_id = cleanInput($_POST['product_id']);
    $jumlah = cleanInput($_POST['jumlah']);
    $keterangan = cleanInput($_POST['keterangan']);
    
    // Update stok produk
    $query = "UPDATE products SET stok = stok + $jumlah WHERE id = '$product_id'";
    
    if (mysqli_query($conn, $query)) {
        $log_query = "INSERT INTO inventory_log (product_id, type, quantity, keterangan, user_id) 
                     VALUES ('$product_id', 'in', '$jumlah', '$keterangan', '{$_SESSION['user_id']}')";
        mysqli_query($conn, $log_query);
        
        $success = "Stok berhasil ditambahkan!";
    } else {
        $error = "Gagal menambah stok: " . mysqli_error($conn);
    }
}

// Handle kurangi stok
if (isset($_POST['kurangi_stok'])) {
    $product_id = cleanInput($_POST['product_id']);
    $jumlah = cleanInput($_POST['jumlah']);
    $keterangan = cleanInput($_POST['keterangan']);
    
    // Cek stok cukup
    $check_query = "SELECT stok, nama_produk FROM products WHERE id = '$product_id'";
    $check_result = mysqli_query($conn, $check_query);
    $product = mysqli_fetch_assoc($check_result);
    
    if ($product['stok'] >= $jumlah) {
        $query = "UPDATE products SET stok = stok - $jumlah WHERE id = '$product_id'";
        
        if (mysqli_query($conn, $query)) {
            $log_query = "INSERT INTO inventory_log (product_id, type, quantity, keterangan, user_id) 
                         VALUES ('$product_id', 'out', '$jumlah', '$keterangan', '{$_SESSION['user_id']}')";
            mysqli_query($conn, $log_query);
            
            $success = "Stok berhasil dikurangi!";
        } else {
            $error = "Gagal mengurangi stok: " . mysqli_error($conn);
        }
    } else {
        $error = "Stok tidak mencukupi! Stok " . $product['nama_produk'] . " hanya " . $product['stok'];
    }
}
if (isset($_POST['adjust_stok'])) {
    $product_id = cleanInput($_POST['product_id']);
    $stok_baru = cleanInput($_POST['stok_baru']);

    $current_query = "SELECT stok, nama_produk FROM products WHERE id = '$product_id'";
    $current_result = mysqli_query($conn, $current_query);
    $product = mysqli_fetch_assoc($current_result);
    
    $selisih = $stok_baru - $product['stok'];
    $type = $selisih > 0 ? 'in' : 'out';
    $jumlah = abs($selisih);
    
    // Update stok produk
    $query = "UPDATE products SET stok = '$stok_baru' WHERE id = '$product_id'";
    
    if (mysqli_query($conn, $query)) {
        // Catat di inventory log
        $keterangan = "Adjust stok: {$product['stok']} → $stok_baru";
        $log_query = "INSERT INTO inventory_log (product_id, type, quantity, keterangan, user_id) 
                     VALUES ('$product_id', '$type', '$jumlah', '$keterangan', '{$_SESSION['user_id']}')";
        mysqli_query($conn, $log_query);
        
        $success = "Stok berhasil diadjust!";
    } else {
        $error = "Gagal adjust stok: " . mysqli_error($conn);
    }
}

// Buat tabel inventory
$create_log_table = "
CREATE TABLE IF NOT EXISTS inventory_log (
    id INT PRIMARY KEY AUTO_INCREMENT,
    product_id INT NOT NULL,
    type ENUM('in', 'out') NOT NULL,
    quantity INT NOT NULL,
    keterangan TEXT,
    user_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id),
    FOREIGN KEY (user_id) REFERENCES users(id)
)";

mysqli_query($conn, $create_log_table);
$products_query = "SELECT * FROM products ORDER BY nama_produk";
$products_result = mysqli_query($conn, $products_query);

$log_query = "SELECT il.*, p.nama_produk, p.kode_produk, u.nama_lengkap 
              FROM inventory_log il 
              JOIN products p ON il.product_id = p.id 
              JOIN users u ON il.user_id = u.id 
              ORDER BY il.created_at DESC 
              LIMIT 50";
$log_result = mysqli_query($conn, $log_query);

$low_stock_query = "SELECT * FROM products WHERE stok < 10 ORDER BY stok ASC";
$low_stock_result = mysqli_query($conn, $low_stock_query);

$stats_query = "SELECT 
                COUNT(*) as total_products,
                COALESCE(SUM(stok), 0) as total_stock,
                COALESCE(SUM(stok * harga), 0) as total_value,
                COUNT(CASE WHEN stok < 10 THEN 1 END) as low_stock_count
                FROM products";
$stats_result = mysqli_query($conn, $stats_query);
$stats = mysqli_fetch_assoc($stats_result);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory Management - Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
                    <i class="fas fa-warehouse text-2xl"></i>
                    <h1 class="text-xl font-bold">Manajemen Inventory</h1>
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

        <!-- Statistics Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <!-- Total Products -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-blue-100 text-blue-600">
                        <i class="fas fa-boxes text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Total Produk</h3>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo $stats['total_products']; ?></p>
                    </div>
                </div>
            </div>

            <!-- Total Stock -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-green-100 text-green-600">
                        <i class="fas fa-layer-group text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Total Stok</h3>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo number_format($stats['total_stock']); ?> pcs</p>
                    </div>
                </div>
            </div>

            <!-- Inventory Value -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-purple-100 text-purple-600">
                        <i class="fas fa-money-bill-wave text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Nilai Inventory</h3>
                        <p class="text-2xl font-semibold text-gray-800">Rp <?php echo number_format($stats['total_value'], 0, ',', '.'); ?></p>
                    </div>
                </div>
            </div>

            <!-- Low Stock Alert -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-red-100 text-red-600">
                        <i class="fas fa-exclamation-triangle text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Stok Menipis</h3>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo $stats['low_stock_count']; ?></p>
                    </div>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 space-y-6">
                <!-- Stock Management Forms -->
                <div class="bg-white rounded-lg shadow p-6">
                    <h2 class="text-xl font-bold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-edit mr-2 text-blue-500"></i>Kelola Stok Produk
                    </h2>
                    
                    <!-- Product Selection -->
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            <i class="fas fa-box mr-1 text-blue-500"></i>Pilih Produk
                        </label>
                        <select id="productSelect" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-green-500 focus:border-transparent">
                            <option value="">-- Pilih Produk --</option>
                            <?php 
                            // Reset products result
                            mysqli_data_seek($products_result, 0);
                            if (mysqli_num_rows($products_result) > 0): ?>
                                <?php while ($product = mysqli_fetch_assoc($products_result)): ?>
                                    <option value="<?php echo $product['id']; ?>" 
                                            data-stock="<?php echo $product['stok']; ?>"
                                            data-name="<?php echo htmlspecialchars($product['nama_produk']); ?>">
                                        <?php echo $product['kode_produk']; ?> - <?php echo $product['nama_produk']; ?> (Stok: <?php echo $product['stok']; ?>)
                                    </option>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <option value="" disabled>Tidak ada produk</option>
                            <?php endif; ?>
                        </select>
                    </div>

                    <!-- Current Stock Info -->
                    <div id="currentStockInfo" class="mb-4 p-3 bg-gray-50 rounded-lg hidden">
                        <div class="flex justify-between items-center">
                            <span class="font-semibold" id="productName"></span>
                            <span class="text-lg font-bold text-blue-600" id="currentStock"></span>
                        </div>
                    </div>

                    <!-- Tab Navigation -->
                    <div class="mb-4">
                        <div class="flex space-x-1 bg-gray-100 p-1 rounded-lg">
                            <button type="button" onclick="showTab('tambah')" class="flex-1 py-2 px-4 rounded-md transition duration-200 tab-btn active" data-tab="tambah">
                                <i class="fas fa-plus mr-2"></i>Tambah Stok
                            </button>
                            <button type="button" onclick="showTab('kurangi')" class="flex-1 py-2 px-4 rounded-md transition duration-200 tab-btn" data-tab="kurangi">
                                <i class="fas fa-minus mr-2"></i>Kurangi Stok
                            </button>
                            <button type="button" onclick="showTab('adjust')" class="flex-1 py-2 px-4 rounded-md transition duration-200 tab-btn" data-tab="adjust">
                                <i class="fas fa-sliders-h mr-2"></i>Adjust Stok
                            </button>
                        </div>
                    </div>

                    <!-- Tambah Stok Form -->
                    <form id="tambahForm" method="POST" class="tab-content">
                        <input type="hidden" name="product_id" id="tambahProductId">
                        <div class="space-y-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-plus-circle mr-1 text-green-500"></i>Jumlah Tambah Stok
                                </label>
                                <input type="number" name="jumlah" min="1" required 
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-green-500 focus:border-transparent"
                                       placeholder="Masukkan jumlah">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-sticky-note mr-1 text-blue-500"></i>Keterangan
                                </label>
                                <input type="text" name="keterangan" required 
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-green-500 focus:border-transparent"
                                       placeholder="Contoh: Restok dari supplier" value="Restok dari supplier">
                            </div>
                            <button type="submit" name="tambah_stok" 
                                    class="w-full bg-green-500 hover:bg-green-600 text-white py-3 rounded-lg font-semibold transition duration-200">
                                <i class="fas fa-check-circle mr-2"></i>Proses Tambah Stok
                            </button>
                        </div>
                    </form>

                    <!-- Kurangi Stok Form -->
                    <form id="kurangiForm" method="POST" class="tab-content hidden">
                        <input type="hidden" name="product_id" id="kurangiProductId">
                        <div class="space-y-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-minus-circle mr-1 text-red-500"></i>Jumlah Kurangi Stok
                                </label>
                                <input type="number" name="jumlah" min="1" required 
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-green-500 focus:border-transparent"
                                       placeholder="Masukkan jumlah">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-sticky-note mr-1 text-blue-500"></i>Keterangan
                                </label>
                                <input type="text" name="keterangan" required 
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-green-500 focus:border-transparent"
                                       placeholder="Contoh: Barang rusak, sample, dll" value="Barang rusak">
                            </div>
                            <button type="submit" name="kurangi_stok" 
                                    class="w-full bg-red-500 hover:bg-red-600 text-white py-3 rounded-lg font-semibold transition duration-200">
                                <i class="fas fa-check-circle mr-2"></i>Proses Kurangi Stok
                            </button>
                        </div>
                    </form>

                    <!-- Adjust Stok Form -->
                    <form id="adjustForm" method="POST" class="tab-content hidden">
                        <input type="hidden" name="product_id" id="adjustProductId">
                        <div class="space-y-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-sliders-h mr-1 text-orange-500"></i>Stok Baru
                                </label>
                                <input type="number" name="stok_baru" min="0" required 
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-green-500 focus:border-transparent"
                                       placeholder="Masukkan stok baru">
                            </div>
                            <div class="p-3 bg-yellow-50 border border-yellow-200 rounded-lg">
                                <i class="fas fa-exclamation-triangle text-yellow-500 mr-2"></i>
                                <span class="text-sm text-yellow-700">Adjust stok akan mengubah stok secara manual tanpa keterangan detail</span>
                            </div>
                            <button type="submit" name="adjust_stok" 
                                    class="w-full bg-orange-500 hover:bg-orange-600 text-white py-3 rounded-lg font-semibold transition duration-200">
                                <i class="fas fa-check-circle mr-2"></i>Update Stok
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Low Stock Alert -->
                <div class="bg-white rounded-lg shadow p-6">
                    <h3 class="text-lg font-semibold mb-4 flex items-center">
                        <i class="fas fa-exclamation-triangle mr-2 text-red-500"></i>Stok Menipis
                    </h3>
                    <div class="space-y-3">
                        <?php 
                        // Reset pointer result
                        mysqli_data_seek($low_stock_result, 0);
                        if (mysqli_num_rows($low_stock_result) > 0): ?>
                            <?php while ($product = mysqli_fetch_assoc($low_stock_result)): 
                                $stock_class = $product['stok'] == 0 ? 'bg-red-100 text-red-800' : 'bg-yellow-100 text-yellow-800';
                            ?>
                            <div class="flex justify-between items-center p-3 <?php echo $stock_class; ?> rounded-lg">
                                <div>
                                    <p class="font-semibold"><?php echo $product['nama_produk']; ?></p>
                                    <p class="text-sm"><?php echo $product['kode_produk']; ?></p>
                                </div>
                                <div class="text-right">
                                    <p class="font-semibold"><?php echo $product['stok']; ?> pcs</p>
                                    <p class="text-sm">Rp <?php echo number_format($product['harga'], 0, ',', '.'); ?></p>
                                </div>
                            </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <div class="text-center py-4 text-gray-500">
                                <i class="fas fa-check-circle text-3xl mb-2 text-green-500"></i>
                                <p>Semua stok aman</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Right Column - Activity Log -->
            <div class="space-y-6">
                <!-- Inventory Log -->
                <div class="bg-white rounded-lg shadow p-6">
                    <h3 class="text-lg font-semibold mb-4 flex items-center">
                        <i class="fas fa-history mr-2 text-purple-500"></i>Riwayat Inventory
                    </h3>
                    <div class="space-y-3 max-h-96 overflow-y-auto">
                        <?php if (mysqli_num_rows($log_result) > 0): ?>
                            <?php while ($log = mysqli_fetch_assoc($log_result)): 
                                $type_class = $log['type'] == 'in' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800';
                                $type_icon = $log['type'] == 'in' ? 'fa-arrow-down' : 'fa-arrow-up';
                            ?>
                            <div class="border-l-4 <?php echo $log['type'] == 'in' ? 'border-green-500' : 'border-red-500'; ?> pl-4 py-2">
                                <div class="flex justify-between items-start">
                                    <div class="flex-1">
                                        <p class="font-semibold text-sm"><?php echo $log['nama_produk']; ?></p>
                                        <p class="text-xs text-gray-600"><?php echo $log['keterangan']; ?></p>
                                        <p class="text-xs text-gray-500">Oleh: <?php echo $log['nama_lengkap']; ?></p>
                                    </div>
                                    <div class="text-right">
                                        <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold <?php echo $type_class; ?>">
                                            <i class="fas <?php echo $type_icon; ?> mr-1"></i>
                                            <?php echo $log['quantity']; ?>
                                        </span>
                                        <p class="text-xs text-gray-500 mt-1"><?php echo date('H:i', strtotime($log['created_at'])); ?></p>
                                    </div>
                                </div>
                            </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <div class="text-center py-4 text-gray-500">
                                <i class="fas fa-history text-3xl mb-2"></i>
                                <p>Belum ada riwayat</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Quick Actions -->
                <div class="bg-white rounded-lg shadow p-6">
                    <h3 class="text-lg font-semibold mb-4 flex items-center">
                        <i class="fas fa-bolt mr-2 text-yellow-500"></i>Aksi Cepat
                    </h3>
                    <div class="space-y-3">
                        <a href="products.php" class="w-full bg-blue-500 hover:bg-blue-600 text-white py-3 rounded-lg transition duration-200 flex items-center justify-center">
                            <i class="fas fa-boxes mr-2"></i>Kelola Produk
                        </a>
                        <button onclick="printStockList()" class="w-full bg-purple-500 hover:bg-purple-600 text-white py-3 rounded-lg transition duration-200 flex items-center justify-center">
                            <i class="fas fa-print mr-2"></i>Print Daftar Stok
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        let currentProductId = null;
        let currentStock = 0;

        // Product selection 
        document.getElementById('productSelect').addEventListener('change', function(e) {
            const selectedOption = this.options[this.selectedIndex];
            currentProductId = this.value;
            
            if (currentProductId) {
                currentStock = parseInt(selectedOption.getAttribute('data-stock'));
                const productName = selectedOption.getAttribute('data-name');
                
                // Update current stock info
                document.getElementById('currentStockInfo').classList.remove('hidden');
                document.getElementById('productName').textContent = productName;
                document.getElementById('currentStock').textContent = currentStock + ' pcs';
                document.getElementById('tambahProductId').value = currentProductId;
                document.getElementById('kurangiProductId').value = currentProductId;
                document.getElementById('adjustProductId').value = currentProductId;
                document.querySelector('#adjustForm input[name="stok_baru"]').value = currentStock;
            } else {
                document.getElementById('currentStockInfo').classList.add('hidden');
            }
        });

        // Tab navigation
        function showTab(tabName) {
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.add('hidden');
            });
            document.querySelectorAll('.tab-btn').forEach(btn => {
                btn.classList.remove('active', 'bg-white', 'text-gray-800');
                btn.classList.add('text-gray-600');
            });
            
            document.getElementById(tabName + 'Form').classList.remove('hidden');
            
            document.querySelector(`[data-tab="${tabName}"]`).classList.add('active', 'bg-white', 'text-gray-800');
            document.querySelector(`[data-tab="${tabName}"]`).classList.remove('text-gray-600');
        }

        document.getElementById('tambahForm').addEventListener('submit', function(e) {
            if (!currentProductId) {
                e.preventDefault();
                alert('Pilih produk terlebih dahulu!');
                return;
            }
        });

        document.getElementById('kurangiForm').addEventListener('submit', function(e) {
            if (!currentProductId) {
                e.preventDefault();
                alert('Pilih produk terlebih dahulu!');
                return;
            }
            
            const jumlah = parseInt(this.querySelector('input[name="jumlah"]').value);
            if (jumlah > currentStock) {
                e.preventDefault();
                alert('Jumlah pengurangan melebihi stok yang tersedia!');
                return;
            }
        });

        document.getElementById('adjustForm').addEventListener('submit', function(e) {
            if (!currentProductId) {
                e.preventDefault();
                alert('Pilih produk terlebih dahulu!');
                return;
            }
        });
        // Print function
        function printStockList() {
            const originalContents = document.body.innerHTML;
            const printContents = `
                <div class="p-8">
                    <h1 class="text-2xl font-bold text-center mb-6">Laporan Stok Inventory</h1>
                    <p class="text-center mb-4">Periode: ${new Date().toLocaleDateString('id-ID')}</p>
                    <table class="w-full border-collapse border border-gray-300">
                        <thead>
                            <tr class="bg-gray-100">
                                <th class="border border-gray-300 px-4 py-2">Kode Produk</th>
                                <th class="border border-gray-300 px-4 py-2">Nama Produk</th>
                                <th class="border border-gray-300 px-4 py-2">Stok</th>
                                <th class="border border-gray-300 px-4 py-2">Harga</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $print_query = "SELECT * FROM products ORDER BY nama_produk";
                            $print_result = mysqli_query($conn, $print_query);
                            while ($product = mysqli_fetch_assoc($print_result)): 
                            ?>
                            <tr>
                                <td class="border border-gray-300 px-4 py-2"><?php echo $product['kode_produk']; ?></td>
                                <td class="border border-gray-300 px-4 py-2"><?php echo $product['nama_produk']; ?></td>
                                <td class="border border-gray-300 px-4 py-2 text-center"><?php echo $product['stok']; ?></td>
                                <td class="border border-gray-300 px-4 py-2 text-right">Rp <?php echo number_format($product['harga'], 0, ',', '.'); ?></td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            `;
            
            document.body.innerHTML = printContents;
            window.print();
            document.body.innerHTML = originalContents;
            location.reload();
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

    <style>
        .tab-btn.active {
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .tab-content {
            animation: fadeIn 0.3s ease-in;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
    </style>
</body>
</html>