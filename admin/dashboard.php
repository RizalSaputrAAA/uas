<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../login.php");
    exit();
}

include '../config.php';

// Reset Pendapatan
if (isset($_POST['reset_pendapatan'])) {
    $query = "UPDATE transactions SET total = 0 WHERE DATE(created_at) = CURDATE()";
    if (mysqli_query($conn, $query)) {
        $success = "Pendapatan hari ini berhasil direset!";
    } else {
        $error = "Gagal mereset pendapatan: " . mysqli_error($conn);
    }
}

// Reset Semua Data 
if (isset($_POST['reset_semua_data'])) {
    // Konfirmasi 
    if ($_POST['konfirmasi_reset'] === 'RESET_SEMUA') {
        mysqli_query($conn, "SET FOREIGN_KEY_CHECKS = 0");
        
        // Reset transactions 
        $query1 = "DELETE FROM transactions";
        $query2 = "DELETE FROM transaction_items";
        $query3 = "DELETE FROM inventory_log";
        $query4 = "UPDATE products SET stok = 0";
        
        $success1 = mysqli_query($conn, $query1);
        $success2 = mysqli_query($conn, $query2);
        $success3 = mysqli_query($conn, $query3);
        $success4 = mysqli_query($conn, $query4);
        
        mysqli_query($conn, "SET FOREIGN_KEY_CHECKS = 1");
        
        if ($success1 && $success2 && $success3 && $success4) {
            $success = "Semua data berhasil direset!";
        } else {
            $error = "Gagal mereset data: " . mysqli_error($conn);
        }
    } else {
        $error = "Kode konfirmasi tidak valid!";
    }
}

// Hapus transaksi 
if (isset($_POST['hapus_transaksi']) && !empty($_POST['selected_transactions'])) {
    $transaction_ids = json_decode($_POST['selected_transactions'], true);
    if (is_array($transaction_ids) && count($transaction_ids) > 0) {
        $success_count = 0;
        $error_count = 0;
        foreach ($transaction_ids as $transaction_id) {
            $transaction_id = intval($transaction_id);
            if ($transaction_id > 0) {
                mysqli_begin_transaction($conn);
                try {
                    $delete_items = "DELETE FROM transaction_items WHERE transaction_id = $transaction_id";
                    mysqli_query($conn, $delete_items);
                    $delete_transaction = "DELETE FROM transactions WHERE id = $transaction_id";
                    if (mysqli_query($conn, $delete_transaction)) {
                        mysqli_commit($conn);
                        $success_count++;
                    } else {
                        throw new Exception("Gagal menghapus transaksi ID: $transaction_id");
                    }           
                } catch (Exception $e) {
                    mysqli_rollback($conn);
                    $error_count++;
                }
            }
        }
        if ($success_count > 0) {
            $success = "$success_count transaksi berhasil dihapus!";
        }
        if ($error_count > 0) {
            $error = "$error_count transaksi gagal dihapus.";
        }
    }
}
$query_pendapatan = "SELECT COALESCE(SUM(total), 0) as total FROM transactions WHERE DATE(created_at) = CURDATE()";
$result_pendapatan = mysqli_query($conn, $query_pendapatan);
$pendapatan_hari_ini = mysqli_fetch_assoc($result_pendapatan)['total'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Projek UAS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        .alert-auto-hide {
            animation: slideIn 0.5s ease-out, slideOut 0.5s ease-in 2.5s forwards;
        }
        
        @keyframes slideIn {
            from {
                transform: translateY(-100%);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }
        
        @keyframes slideOut {
            from {
                transform: translateY(0);
                opacity: 1;
            }
            to {
                transform: translateY(-100%);
                opacity: 0;
            }
        }
        
        .welcome-alert {
            animation: welcomeSlideIn 0.8s ease-out;
        }
        
        @keyframes welcomeSlideIn {
            from {
                transform: translateX(-100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }
    </style>
</head>
<body class="bg-gray-100">
    <!-- Navigation -->
    <nav class="bg-green-600 text-white shadow-lg">
        <div class="container mx-auto px-4">
            <div class="flex justify-between items-center py-4">
                <div class="flex items-center space-x-4">
                    <i class="fas fa-user-shield text-2xl"></i>
                    <h1 class="text-xl font-bold">Projek UAS-Rizal Saputra(H1051241095)</h1>
                </div>
                <div class="flex items-center space-x-4">
                    <span>Hai, <?php echo $_SESSION['nama_lengkap']; ?></span>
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
            <div id="successAlert" class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded-lg mb-6 flex items-center alert-auto-hide">
                <i class="fas fa-check-circle mr-2"></i>
                <span><?php echo $success; ?></span>
                <button onclick="hideAlert('successAlert')" class="ml-auto text-green-500 hover:text-green-700">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div id="errorAlert" class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-lg mb-6 flex items-center alert-auto-hide">
                <i class="fas fa-exclamation-triangle mr-2"></i>
                <span><?php echo $error; ?></span>
                <button onclick="hideAlert('errorAlert')" class="ml-auto text-red-500 hover:text-red-700">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        <?php endif; ?>

        <!-- Welcome Alert -->
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded-lg mb-6 welcome-alert">
            <div class="flex items-center">
                <i class="fas fa-user-shield text-xl mr-3"></i>
                <div>
                    <h2 class="font-bold text-lg">Selamat Datang, Admin!</h2>
                    <p>Anda login sebagai Administrator dengan akses penuh ke sistem POS.</p>
                </div>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <!-- Total Produk -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-blue-100 text-blue-600">
                        <i class="fas fa-boxes text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Total Produk</h3>
                        <?php
                        $query = "SELECT COUNT(*) as total FROM products";
                        $result = mysqli_query($conn, $query);
                        $total_products = mysqli_fetch_assoc($result)['total'];
                        ?>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo $total_products; ?></p>
                    </div>
                </div>
            </div>

            <!-- Transaksi Hari Ini -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-green-100 text-green-600">
                        <i class="fas fa-shopping-cart text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Transaksi Hari Ini</h3>
                        <?php
                        $query = "SELECT COUNT(*) as total FROM transactions WHERE DATE(created_at) = CURDATE()";
                        $result = mysqli_query($conn, $query);
                        $total_transactions = mysqli_fetch_assoc($result)['total'];
                        ?>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo $total_transactions; ?></p>
                    </div>
                </div>
            </div>

            <!-- Pendapatan Hari Ini -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-yellow-100 text-yellow-600">
                        <i class="fas fa-money-bill-wave text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Pendapatan Hari Ini</h3>
                        <?php
                        $query = "SELECT COALESCE(SUM(total), 0) as total FROM transactions WHERE DATE(created_at) = CURDATE()";
                        $result = mysqli_query($conn, $query);
                        $revenue = mysqli_fetch_assoc($result)['total'];
                        ?>
                        <div class="text-left">
                            <p class="text-sm text-gray-500">Pendapatan Hari Ini</p>
                            <p class="text-2xl font-semibold text-gray-800 mb-2">
                                Rp <?php echo number_format($revenue, 0, ',', '.'); ?>
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Stok Menipis -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-red-100 text-red-600">
                        <i class="fas fa-exclamation-triangle text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Stok Menipis</h3>
                        <?php
                        $query = "SELECT COUNT(*) as total FROM products WHERE stok < 10";
                        $result = mysqli_query($conn, $query);
                        $low_stock = mysqli_fetch_assoc($result)['total'];
                        ?>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo $low_stock; ?></p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="bg-white rounded-lg shadow p-6 mb-8">
            <div class="flex justify-between items-center mb-4">
                <h2 class="text-xl font-bold text-gray-800">Menu Admin</h2>
                <div class="flex items-center space-x-3">
                    <!-- Tombol Reset Pendapatan -->
                    <button type="button" onclick="confirmResetPendapatan()" 
                            class="bg-yellow-500 hover:bg-yellow-600 text-white px-4 py-2 rounded-lg flex items-center transition">
                        <i class="fas fa-undo mr-2"></i>Reset Pendapatan
                    </button>

                    <!-- Tombol Reset Semua Data -->
                    <button onclick="openResetModal()" 
                            class="bg-red-500 hover:bg-red-600 text-white px-4 py-2 rounded-lg flex items-center transition">
                        <i class="fas fa-trash-alt mr-2"></i>Reset Semua Data
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                <a href="products.php" class="bg-blue-500 hover:bg-blue-600 text-white p-4 rounded-lg text-center transition transform hover:scale-105">
                    <i class="fas fa-boxes text-2xl mb-2"></i>
                    <p class="font-semibold">Kelola Produk</p>
                    <p class="text-sm opacity-90">Tambah, edit, hapus produk</p>
                </a>
                
                <a href="transactions.php" class="bg-green-500 hover:bg-green-600 text-white p-4 rounded-lg text-center transition transform hover:scale-105">
                    <i class="fas fa-cash-register text-2xl mb-2"></i>
                    <p class="font-semibold">Transaksi</p>
                    <p class="text-sm opacity-90">Input penjualan baru</p>
                </a>

                <a href="sales_report.php" class="bg-purple-500 hover:bg-purple-600 text-white p-4 rounded-lg text-center transition transform hover:scale-105">
                    <i class="fas fa-chart-bar text-2xl mb-2"></i>
                    <p class="font-semibold">Laporan</p>
                    <p class="text-sm opacity-90">Lihat laporan penjualan</p>
                </a>

                <a href="inventory.php" class="bg-orange-500 hover:bg-orange-600 text-white p-4 rounded-lg text-center transition transform hover:scale-105">
                    <i class="fas fa-warehouse text-2xl mb-2"></i>
                    <p class="font-semibold">Inventory</p>
                    <p class="text-sm opacity-90">Kelola stok barang</p>
                </a>
            </div>
        </div>

        <!-- Recent Activity -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
<!-- Transaksi Terbaru -->
<div class="bg-white rounded-lg shadow">
    <div class="p-6">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-semibold flex items-center">
                <i class="fas fa-clock mr-2 text-blue-500"></i>Transaksi Terbaru
            </h3>
            <div class="flex items-center space-x-2">
                <button type="button" onclick="selectAllTransactions()" class="text-xs bg-gray-500 hover:bg-gray-600 text-white px-3 py-1 rounded transition">
                    <i class="fas fa-check-square mr-1"></i>Pilih Semua
                </button>
                <button type="button" onclick="deselectAllTransactions()" class="text-xs bg-gray-400 hover:bg-gray-500 text-white px-3 py-1 rounded transition">
                    <i class="fas fa-times-circle mr-1"></i>Batal Pilih
                </button>
            </div>
        </div>
        
        <form method="POST" action="" id="deleteTransactionForm">
            <input type="hidden" name="selected_transactions" id="selectedTransactions">
            <input type="hidden" name="hapus_transaksi" value="1">
            <div class="space-y-3" id="transactionsList">
                <?php
                $query = "SELECT * FROM transactions ORDER BY created_at DESC LIMIT 10";
                $result = mysqli_query($conn, $query);
                
                if (mysqli_num_rows($result) > 0):
                    while ($transaction = mysqli_fetch_assoc($result)):
                ?>
                <div class="transaction-item flex justify-between items-center p-3 bg-gray-50 rounded-lg hover:bg-gray-100 border border-transparent hover:border-gray-300 transition-all duration-200">
                    <div class="flex items-center space-x-3 flex-1">
                        <input type="checkbox" name="transaction_checkbox" value="<?php echo $transaction['id']; ?>" 
                               class="transaction-checkbox text-green-600 focus:ring-green-500 h-4 w-4 rounded"
                               data-code="<?php echo $transaction['kode_transaksi']; ?>"
                               data-customer="<?php echo $transaction['customer_name']; ?>"
                               data-date="<?php echo date('d M Y H:i', strtotime($transaction['created_at'])); ?>"
                               data-total="<?php echo $transaction['total']; ?>"
                               data-method="<?php echo $transaction['payment_method']; ?>">
                        <div class="flex-1">
                            <p class="font-semibold text-gray-800"><?php echo $transaction['kode_transaksi']; ?></p>
                            <p class="text-sm text-gray-600"><?php echo $transaction['customer_name']; ?></p>
                            <p class="text-xs text-gray-500"><?php echo date('d M Y H:i', strtotime($transaction['created_at'])); ?></p>
                        </div>
                    </div>
                    <div class="text-right">
                        <p class="font-semibold text-green-600">Rp <?php echo number_format($transaction['total'], 0, ',', '.'); ?></p>
                        <span class="text-xs px-2 py-1 rounded-full <?php echo $transaction['payment_method'] == 'cash' ? 'bg-green-100 text-green-800' : 'bg-blue-100 text-blue-800'; ?>">
                            <?php echo strtoupper($transaction['payment_method']); ?>
                        </span>
                    </div>
                </div>
                <?php 
                    endwhile;
                else:
                ?>
                <div class="text-center py-8 text-gray-500">
                    <i class="fas fa-receipt text-4xl mb-3 text-gray-300"></i>
                    <p class="text-lg">Belum ada transaksi</p>
                    <p class="text-sm mt-1">Transaksi yang dilakukan akan muncul di sini</p>
                </div>
                <?php endif; ?>
            </div>

            <?php if (mysqli_num_rows($result) > 0): ?>
            <div class="mt-4 flex justify-between items-center">
                <div class="text-sm text-gray-600">
                    <span id="selectedCount">0</span> transaksi terpilih
                </div>
                <div class="space-x-2">
                    <button type="button" onclick="confirmDeleteTransactions()" 
                            class="bg-red-500 hover:bg-red-600 text-white px-4 py-2 rounded-lg transition duration-200 flex items-center disabled:bg-gray-400 disabled:cursor-not-allowed"
                            id="deleteButton" disabled>
                        <i class="fas fa-trash-alt mr-2"></i>Hapus (<span id="deleteCount">0</span>)
                    </button>
                </div>
            </div>
            <?php endif; ?>
        </form>
    </div>
</div>

            <!-- Produk Stok Menipis -->
            <div class="bg-white rounded-lg shadow">
                <div class="p-6">
                    <h3 class="text-lg font-semibold mb-4 flex items-center">
                        <i class="fas fa-exclamation-triangle mr-2 text-red-500"></i>Stok Menipis
                    </h3>
                    <div class="space-y-3">
                        <?php
                        $query = "SELECT * FROM products WHERE stok < 10 ORDER BY stok ASC LIMIT 5";
                        $result = mysqli_query($conn, $query);
                        
                        if (mysqli_num_rows($result) > 0):
                            while ($product = mysqli_fetch_assoc($result)):
                        ?>
                        <div class="flex justify-between items-center p-3 bg-red-50 rounded-lg">
                            <div>
                                <p class="font-semibold"><?php echo $product['nama_produk']; ?></p>
                                <p class="text-sm text-gray-600"><?php echo $product['kode_produk']; ?></p>
                            </div>
                            <div class="text-right">
                                <p class="font-semibold text-red-600"><?php echo $product['stok']; ?> pcs</p>
                                <p class="text-sm">Rp <?php echo number_format($product['harga'], 0, ',', '.'); ?></p>
                            </div>
                        </div>
                        <?php 
                            endwhile;
                        else:
                        ?>
                        <div class="text-center py-4 text-gray-500">
                            <i class="fas fa-check-circle text-3xl mb-2 text-green-500"></i>
                            <p>Semua stok aman</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <form method="POST" id="resetPendapatanForm" style="display: none;">
        <input type="hidden" name="reset_pendapatan" value="1">
    </form>

    <!-- Modal Reset Semua Data -->
    <div id="resetModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden flex items-center justify-center z-50 p-4">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-md">
            <div class="p-6">
                <div class="flex justify-between items-center mb-4">
                    <h3 class="text-lg font-semibold text-gray-800">Reset Semua Data</h3>
                    <button onclick="closeResetModal()" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
                
                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
                    <div class="flex items-center">
                        <i class="fas fa-exclamation-triangle mr-2"></i>
                        <span class="font-semibold">PERINGATAN!</span>
                    </div>
                    <p class="text-sm mt-1">Tindakan ini akan menghapus SEMUA data transaksi dan mengosongkan stok produk. Tindakan ini tidak dapat dibatalkan!</p>
                </div>

                <form method="POST" id="resetForm">
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            Ketik <code class="bg-gray-200 px-2 py-1 rounded">RESET_SEMUA</code> untuk konfirmasi:
                        </label>
                        <input type="text" id="konfirmasi_reset" name="konfirmasi_reset" 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-red-500"
                               placeholder="RESET_SEMUA" required>
                    </div>

                    <div class="flex justify-end space-x-3 pt-4 border-t">
                        <button type="button" onclick="closeResetModal()" class="px-4 py-2 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50">
                            Batal
                        </button>
                        <button type="submit" name="reset_semua_data" 
                                class="px-4 py-2 bg-red-500 text-white rounded-md hover:bg-red-600 flex items-center">
                            <i class="fas fa-trash-alt mr-2"></i>Reset Semua Data
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function confirmResetPendapatan() {
            const pendapatanHariIni = 'Rp <?php echo number_format($pendapatan_hari_ini, 0, ',', '.'); ?>';
            
            Swal.fire({
                title: 'Reset Pendapatan Hari Ini?',
                html: `
                    <div class="text-left">
                        <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4 mb-4">
                            <div class="flex justify-between items-center">
                                <span class="font-semibold">Pendapatan Hari Ini:</span>
                                <span class="text-lg font-bold text-yellow-600">${pendapatanHariIni}</span>
                            </div>
                        </div>
                    </div>
                `,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#3085d6',
                confirmButtonText: 'Ya, Reset Sekarang!',
                cancelButtonText: 'Batal',
                background: '#fff',
                backdrop: 'rgba(0,0,0,0.8)',
                customClass: {
                    popup: 'rounded-lg shadow-2xl',
                    title: 'text-xl font-bold text-gray-800',
                    htmlContainer: 'text-gray-600'
                },
                buttonsStyling: true,
                reverseButtons: true,
                width: '500px'
            }).then((result) => {
                if (result.isConfirmed) {
                    // Show loading indicator
                    Swal.fire({
                        title: 'Mereset...',
                        text: 'Sedang mereset pendapatan hari ini',
                        allowOutsideClick: false,
                        didOpen: () => {
                            Swal.showLoading();
                        }
                    });
                    setTimeout(() => {
                        document.getElementById('resetPendapatanForm').submit();
                    }, 1500);
                }
            });
        }

        // Modal functions untuk reset semua data
        function openResetModal() {
            document.getElementById('resetModal').classList.remove('hidden');
        }

        function closeResetModal() {
            document.getElementById('resetModal').classList.add('hidden');
            document.getElementById('resetForm').reset();
        }
        document.getElementById('resetModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeResetModal();
            }
        });

        function autoHideAlerts() {
            const successAlert = document.getElementById('successAlert');
            const errorAlert = document.getElementById('errorAlert');
            
            if (successAlert) {
                setTimeout(() => {
                    hideAlert('successAlert');
                }, 3000);
            }
            
            if (errorAlert) {
                setTimeout(() => {
                    hideAlert('errorAlert');
                }, 3000);
            }
        }

        // Manual hide 
        function hideAlert(alertId) {
            const alert = document.getElementById(alertId);
            if (alert) {
                alert.style.animation = 'slideOut 0.5s ease-in forwards';
                setTimeout(() => {
                    alert.remove();
                }, 500);
            }
        }

// Fungsi untuk multiple selection
function updateSelectionCount() {
    const checkboxes = document.querySelectorAll('.transaction-checkbox:checked');
    const selectedCount = checkboxes.length;
    const deleteButton = document.getElementById('deleteButton');
    const selectedCountElement = document.getElementById('selectedCount');
    const deleteCountElement = document.getElementById('deleteCount');
    
    selectedCountElement.textContent = selectedCount;
    deleteCountElement.textContent = selectedCount;

    if (selectedCount > 0) {
        deleteButton.disabled = false;
    } else {
        deleteButton.disabled = true;
    }
    const selectedIds = Array.from(checkboxes).map(checkbox => checkbox.value);
    document.getElementById('selectedTransactions').value = JSON.stringify(selectedIds);
}

function selectAllTransactions() {
    const checkboxes = document.querySelectorAll('.transaction-checkbox');
    checkboxes.forEach(checkbox => {
        checkbox.checked = true;
    });
    updateSelectionCount();
}

function deselectAllTransactions() {
    const checkboxes = document.querySelectorAll('.transaction-checkbox');
    checkboxes.forEach(checkbox => {
        checkbox.checked = false;
    });
    updateSelectionCount();
}

// Fungsi untuk konfirmasi hapus 
function confirmDeleteTransactions() {
    const checkboxes = document.querySelectorAll('.transaction-checkbox:checked');
    
    if (checkboxes.length === 0) {
        Swal.fire({
            title: 'Pilih Transaksi',
            text: 'Silakan pilih transaksi yang ingin dihapus terlebih dahulu!',
            icon: 'warning',
            confirmButtonColor: '#3085d6',
            confirmButtonText: 'OK',
            background: '#fff',
            backdrop: 'rgba(0,0,0,0.8)',
            customClass: {
                popup: 'rounded-lg shadow-2xl',
                title: 'text-xl font-bold text-gray-800'
            }
        });
        return;
    }

    let transactionList = '';
    let totalAmount = 0;
    
    checkboxes.forEach((checkbox, index) => {
        const code = checkbox.getAttribute('data-code');
        const customer = checkbox.getAttribute('data-customer');
        const date = checkbox.getAttribute('data-date');
        const amount = parseInt(checkbox.getAttribute('data-total'));
        const method = checkbox.getAttribute('data-method');
        
        totalAmount += amount;
        
        transactionList += `
            <div class="border-b border-gray-200 pb-2 mb-2 ${index < checkboxes.length - 1 ? '' : 'border-b-0'}">
                <div class="flex justify-between text-sm">
                    <span class="font-semibold">${code}</span>
                    <span class="text-red-600 font-bold">Rp ${formatNumber(amount)}</span>
                </div>
                <div class="flex justify-between text-xs text-gray-600">
                    <span>${customer}</span>
                    <span>${date}</span>
                </div>
            </div>
        `;
    });

    Swal.fire({
        title: `Hapus ${checkboxes.length} Transaksi?`,
        html: `
            <div class="text-left">
                <div class="bg-red-50 border border-red-200 rounded-lg p-4 mb-4 max-h-60 overflow-y-auto">
                    <div class="space-y-2 text-sm">
                        ${transactionList}
                    </div>
                    <div class="mt-3 pt-2 border-t border-red-200">
                        <div class="flex justify-between font-semibold">
                            <span>Total:</span>
                            <span class="text-red-600">Rp ${formatNumber(totalAmount)}</span>
                        </div>
                    </div>
                </div>
                <p class="text-red-600 font-semibold text-center text-sm">
                    ${checkboxes.length} transaksi akan dihapus permanen dan tidak dapat dikembalikan!
                </p>
            </div>
        `,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: `Ya, Hapus ${checkboxes.length} Transaksi!`,
        cancelButtonText: 'Batal',
        background: '#fff',
        backdrop: 'rgba(0,0,0,0.8)',
        customClass: {
            popup: 'rounded-lg shadow-2xl',
            title: 'text-xl font-bold text-gray-800',
            htmlContainer: 'text-gray-600'
        },
        buttonsStyling: true,
        reverseButtons: true,
        width: '600px'
    }).then((result) => {
        if (result.isConfirmed) {
            // Show loading indicator
            Swal.fire({
                title: 'Menghapus...',
                text: `Sedang menghapus ${checkboxes.length} transaksi`,
                allowOutsideClick: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });
            
            // Submit form
            document.getElementById('deleteTransactionForm').submit();
        }
    });
}
function formatNumber(num) {
    return parseInt(num).toLocaleString('id-ID');
}
document.addEventListener('DOMContentLoaded', function() {
    const checkboxes = document.querySelectorAll('.transaction-checkbox');
    checkboxes.forEach(checkbox => {
        checkbox.addEventListener('change', updateSelectionCount);
    });

    updateSelectionCount();
});

        document.addEventListener('DOMContentLoaded', function() {
            autoHideAlerts();
        });
    </script>
</body>
</html>