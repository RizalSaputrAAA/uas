<?php

session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../login.php");
    exit();
}
include '../config.php';

// transaksi baru
if (isset($_POST['process_transaction'])) {
    $payment_method = cleanInput($_POST['payment_method']);
    $customer_name = cleanInput($_POST['customer_name']);
    $total = cleanInput($_POST['total_amount']);
    
    $items_json = $_POST['items'];
    $items = json_decode($items_json, true);
    
    if (json_last_error() === JSON_ERROR_NONE && is_array($items)) {
        $kode_transaksi = 'TRX' . date('YmdHis') . rand(100, 999);
        
        $query = "INSERT INTO transactions (kode_transaksi, total, payment_method, customer_name, cashier_id) 
                  VALUES ('$kode_transaksi', '$total', '$payment_method', '$customer_name', '{$_SESSION['user_id']}')";
        
        if (mysqli_query($conn, $query)) {
            $transaction_id = mysqli_insert_id($conn);
            
            // Simpan items transaksi
            foreach ($items as $item) {
                $product_id = cleanInput($item['productId']);
                $quantity = cleanInput($item['quantity']);
                $harga_satuan = cleanInput($item['price']);
                $subtotal = cleanInput($item['subtotal']);
                
                $item_query = "INSERT INTO transaction_items (transaction_id, product_id, quantity, harga_satuan, subtotal) 
                               VALUES ('$transaction_id', '$product_id', '$quantity', '$harga_satuan', '$subtotal')";
                mysqli_query($conn, $item_query);
                
                // Update stok produk
                $update_stock = "UPDATE products SET stok = stok - $quantity WHERE id = '$product_id'";
                mysqli_query($conn, $update_stock);
            }
            
            $success = "Transaksi berhasil! Kode: $kode_transaksi";
            $_SESSION['last_transaction'] = $kode_transaksi;
        } else {
            $error = "Gagal memproses transaksi: " . mysqli_error($conn);
        }
    } else {
        $error = "Format data keranjang tidak valid!";
    }
}

$products_query = "SELECT * FROM products WHERE stok > 0 ORDER BY nama_produk";
$products_result = mysqli_query($conn, $products_query);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transaksi - Admin</title>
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
                    <i class="fas fa-cash-register text-2xl"></i>
                    <h1 class="text-xl font-bold">Transaksi Penjualan</h1>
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
                <?php if (isset($_SESSION['last_transaction'])): ?>
                <button onclick="printReceipt('<?php echo $_SESSION['last_transaction']; ?>')" class="ml-4 bg-blue-500 hover:bg-blue-600 text-white px-3 py-1 rounded text-sm">
                    <i class="fas fa-print mr-1"></i>Print Struk
                </button>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-lg mb-6 flex items-center">
                <i class="fas fa-exclamation-triangle mr-2"></i>
                <span><?php echo $error; ?></span>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2">
                <div class="bg-white rounded-lg shadow p-6">
                    <h2 class="text-xl font-bold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-boxes mr-2 text-blue-500"></i>Daftar Produk
                    </h2>
                    
                    <!-- Search Bar -->
                    <div class="mb-4">
                        <input type="text" id="searchProduct" placeholder="Cari produk..." 
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-green-500 focus:border-transparent">
                    </div>

                    <!-- Products Table -->
                    <div class="max-h-96 overflow-y-auto">
                        <table class="w-full table-auto">
                            <thead class="bg-gray-50 sticky top-0">
                                <tr>
                                    <th class="px-4 py-3 text-left text-sm font-semibold text-gray-700">Produk</th>
                                    <th class="px-4 py-3 text-left text-sm font-semibold text-gray-700">Kode</th>
                                    <th class="px-4 py-3 text-right text-sm font-semibold text-gray-700">Harga</th>
                                    <th class="px-4 py-3 text-center text-sm font-semibold text-gray-700">Stok</th>
                                    <th class="px-4 py-3 text-center text-sm font-semibold text-gray-700">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="productsTableBody">
                                <?php if (mysqli_num_rows($products_result) > 0): ?>
                                    <?php while ($product = mysqli_fetch_assoc($products_result)): ?>
                                    <tr class="product-row border-b border-gray-200 hover:bg-gray-50" 
                                        data-product-id="<?php echo $product['id']; ?>"
                                        data-product-name="<?php echo htmlspecialchars($product['nama_produk']); ?>"
                                        data-product-price="<?php echo $product['harga']; ?>"
                                        data-product-stock="<?php echo $product['stok']; ?>">
                                        <td class="px-4 py-3">
                                            <div class="font-semibold text-gray-800"><?php echo $product['nama_produk']; ?></div>
                                        </td>
                                        <td class="px-4 py-3">
                                            <span class="bg-blue-100 text-blue-800 text-xs px-2 py-1 rounded"><?php echo $product['kode_produk']; ?></span>
                                        </td>
                                        <td class="px-4 py-3 text-right">
                                            <span class="text-green-600 font-bold">Rp <?php echo number_format($product['harga'], 0, ',', '.'); ?></span>
                                        </td>
                                        <td class="px-4 py-3 text-center">
                                            <span class="text-xs text-gray-500 bg-gray-200 px-2 py-1 rounded"><?php echo $product['stok']; ?> pcs</span>
                                        </td>
                                        <td class="px-4 py-3 text-center">
                                            <button onclick="addToCart(<?php echo $product['id']; ?>, '<?php echo htmlspecialchars($product['nama_produk']); ?>', <?php echo $product['harga']; ?>, <?php echo $product['stok']; ?>)" 
                                                    class="bg-green-500 hover:bg-green-600 text-white px-3 py-2 rounded-lg text-sm font-semibold transition duration-200">
                                                <i class="fas fa-plus mr-1"></i>Tambah
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="5" class="px-4 py-8 text-center text-gray-500">
                                            <i class="fas fa-box-open text-4xl mb-3 text-gray-300"></i>
                                            <p>Tidak ada produk yang tersedia</p>
                                            <a href="products.php" class="text-blue-500 hover:underline">Tambah produk dulu</a>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Keranjang & Checkout -->
            <div class="space-y-6">
                <!-- Keranjang Belanja -->
                <div class="bg-white rounded-lg shadow p-6">
                    <h2 class="text-xl font-bold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-shopping-cart mr-2 text-orange-500"></i>Keranjang Belanja
                    </h2>
                    
                    <div id="cartItems" class="space-y-3 max-h-64 overflow-y-auto mb-4">
                        <div class="text-center text-gray-500 py-8">
                            <i class="fas fa-cart-plus text-3xl mb-2"></i>
                            <p>Keranjang kosong</p>
                            <p class="text-sm">Pilih produk dari daftar</p>
                        </div>
                    </div>

                    <!-- Total -->
                    <div class="border-t pt-4 space-y-3">
                        <div class="flex justify-between items-center text-lg font-semibold">
                            <span>Total:</span>
                            <span id="cartTotal">Rp 0</span>
                        </div>
                        
                        <button onclick="clearCart()" class="w-full bg-gray-500 hover:bg-gray-600 text-white py-2 rounded-lg transition duration-200">
                            <i class="fas fa-trash mr-2"></i>Kosongkan Keranjang
                        </button>
                    </div>
                </div>

                <!-- Checkout Form -->
                <div class="bg-white rounded-lg shadow p-6">
                    <h2 class="text-xl font-bold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-credit-card mr-2 text-purple-500"></i>Checkout
                    </h2>
                    
                    <form id="checkoutForm" method="POST">
                        <input type="hidden" name="total_amount" id="totalAmount">
                        <input type="hidden" name="items" id="itemsData">
                        
                        <div class="space-y-4">
                            <!-- Nama Customer -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-user mr-1 text-blue-500"></i>Nama Customer
                                </label>
                                <input type="text" name="customer_name" value="Pelanggan" 
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-green-500 focus:border-transparent">
                            </div>

                            <!-- Payment -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-money-bill-wave mr-1 text-green-500"></i>Metode Pembayaran
                                </label>
                                <div class="grid grid-cols-2 gap-2">
                                    <label class="flex items-center p-3 border border-gray-300 rounded-lg cursor-pointer hover:bg-gray-50">
                                        <input type="radio" name="payment_method" value="cash" class="mr-2" checked>
                                        <div>
                                            <i class="fas fa-money-bill text-green-500"></i>
                                            <span class="ml-1">Cash</span>
                                        </div>
                                    </label>
                                    <label class="flex items-center p-3 border border-gray-300 rounded-lg cursor-pointer hover:bg-gray-50">
                                        <input type="radio" name="payment_method" value="qris" class="mr-2">
                                        <div>
                                            <i class="fas fa-qrcode text-blue-500"></i>
                                            <span class="ml-1">QRIS</span>
                                        </div>
                                    </label>
                                </div>
                            </div>

                            <!-- Checkout Button -->
                            <button type="submit" name="process_transaction" 
                                    class="w-full bg-green-500 hover:bg-green-600 text-white py-3 rounded-lg font-semibold text-lg transition duration-200 flex items-center justify-center">
                                <i class="fas fa-check-circle mr-2"></i>Proses Transaksi
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Receipt Modal -->
    <div id="receiptModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden flex items-center justify-center z-50 p-4">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-md">
            <div class="p-6">
                <div class="flex justify-between items-center mb-4">
                    <h3 class="text-lg font-semibold">Struk Transaksi</h3>
                    <button onclick="closeReceipt()" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
                
                <div id="receiptContent" class="receipt-content font-mono text-sm">
                </div>
                
                <div class="mt-6 flex justify-between space-x-3">
                    <button onclick="closeReceipt()" class="flex-1 bg-gray-500 hover:bg-gray-600 text-white py-2 rounded-lg transition duration-200">
                        Tutup
                    </button>
                    <button onclick="printReceiptContent()" class="flex-1 bg-blue-500 hover:bg-blue-600 text-white py-2 rounded-lg transition duration-200 flex items-center justify-center">
                        <i class="fas fa-print mr-2"></i>Print
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        let cart = [];
        let cartTotal = 0;

        // Add product 
        function addToCart(productId, productName, price, stock) {
            const existingItem = cart.find(item => item.productId === productId);
            
            if (existingItem) {
                if (existingItem.quantity < stock) {
                    existingItem.quantity++;
                    existingItem.subtotal = existingItem.quantity * price;
                } else {
                    alert('Stok tidak mencukupi!');
                    return;
                }
            } else {
                cart.push({
                    productId: productId,
                    productName: productName,
                    price: price,
                    quantity: 1,
                    subtotal: price
                });
            }
            
            updateCartDisplay();
        }

        // Update quantity
        function updateQuantity(productId, change) {
            const item = cart.find(item => item.productId === productId);
            if (item) {
                const newQuantity = item.quantity + change;
                if (newQuantity > 0) {
                    item.quantity = newQuantity;
                    item.subtotal = newQuantity * item.price;
                } else {
                    removeFromCart(productId);
                }
                updateCartDisplay();
            }
        }

        function removeFromCart(productId) {
            cart = cart.filter(item => item.productId !== productId);
            updateCartDisplay();
        }

        function clearCart() {
            if (cart.length > 0) {
                if (confirm('Kosongkan keranjang?')) {
                    cart = [];
                    updateCartDisplay();
                }
            }
        }

        // Update cart 
        function updateCartDisplay() {
            const cartItems = document.getElementById('cartItems');
            const cartTotalElement = document.getElementById('cartTotal');
            const totalAmount = document.getElementById('totalAmount');
            
            cartTotal = cart.reduce((total, item) => total + item.subtotal, 0);
            
            if (cart.length === 0) {
                cartItems.innerHTML = `
                    <div class="text-center text-gray-500 py-8">
                        <i class="fas fa-cart-plus text-3xl mb-2"></i>
                        <p>Keranjang kosong</p>
                        <p class="text-sm">Pilih produk dari daftar</p>
                    </div>
                `;
            } else {
                cartItems.innerHTML = cart.map(item => `
                    <div class="flex items-center justify-between p-3 bg-gray-50 rounded-lg">
                        <div class="flex-1">
                            <div class="font-semibold text-sm">${item.productName}</div>
                            <div class="text-xs text-gray-600">Rp ${formatNumber(item.price)} x ${item.quantity}</div>
                        </div>
                        <div class="flex items-center space-x-2">
                            <div class="text-right">
                                <div class="font-semibold text-green-600">Rp ${formatNumber(item.subtotal)}</div>
                                <div class="flex space-x-1 mt-1">
                                    <button onclick="updateQuantity(${item.productId}, -1)" class="w-6 h-6 bg-red-500 text-white rounded text-xs flex items-center justify-center">-</button>
                                    <span class="text-xs px-2">${item.quantity}</span>
                                    <button onclick="updateQuantity(${item.productId}, 1)" class="w-6 h-6 bg-green-500 text-white rounded text-xs flex items-center justify-center">+</button>
                                </div>
                            </div>
                            <button onclick="removeFromCart(${item.productId})" class="text-red-500 hover:text-red-700">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>
                `).join('');
            }
            
            cartTotalElement.textContent = `Rp ${formatNumber(cartTotal)}`;
            totalAmount.value = cartTotal;
            document.getElementById('itemsData').value = JSON.stringify(cart);
        }

        function formatNumber(num) {
            return parseInt(num).toLocaleString('id-ID');
        }

        // Search products
        document.getElementById('searchProduct').addEventListener('input', function(e) {
            const searchTerm = e.target.value.toLowerCase();
            const productRows = document.querySelectorAll('.product-row');
            
            productRows.forEach(row => {
                const productName = row.getAttribute('data-product-name').toLowerCase();
                if (productName.includes(searchTerm)) {
                    row.style.display = 'table-row';
                } else {
                    row.style.display = 'none';
                }
            });
        });

        document.getElementById('checkoutForm').addEventListener('submit', function(e) {
            if (cart.length === 0) {
                e.preventDefault();
                alert('Keranjang belanja kosong!');
                return;
            }
            
            if (cartTotal === 0) {
                e.preventDefault();
                alert('Total transaksi tidak boleh 0!');
                return;
            }
        });

        function printReceipt(transactionCode) {
            const receiptData = {
                code: transactionCode,
                date: new Date().toLocaleString('id-ID'),
                items: cart,
                total: cartTotal,
                paymentMethod: document.querySelector('input[name="payment_method"]:checked').value
            };
            
            showReceipt(receiptData);
        }

        function showReceipt(data) {
            const receiptContent = document.getElementById('receiptContent');
            receiptContent.innerHTML = `
                <div class="text-center border-b border-gray-300 pb-3 mb-3">
                    <h2 class="font-bold text-lg">TOKO KITA</h2>
                    <p class="text-xs">Jl. Contoh No. 123</p>
                    <p class="text-xs">Telp: 0812-3456-7890</p>
                </div>
                
                <div class="space-y-2 text-xs">
                    <div class="flex justify-between">
                        <span>Kode:</span>
                        <span>${data.code}</span>
                    </div>
                    <div class="flex justify-between">
                        <span>Tanggal:</span>
                        <span>${data.date}</span>
                    </div>
                    <div class="flex justify-between">
                        <span>Kasir:</span>
                        <span><?php echo $_SESSION['nama_lengkap']; ?></span>
                    </div>
                </div>
                
                <div class="border-t border-gray-300 my-3 pt-3">
                    <div class="space-y-1 text-xs">
                        ${data.items.map(item => `
                            <div class="flex justify-between">
                                <span>${item.productName}</span>
                                <span>${item.quantity} x Rp ${formatNumber(item.price)}</span>
                            </div>
                            <div class="flex justify-between text-gray-600">
                                <span></span>
                                <span>Rp ${formatNumber(item.subtotal)}</span>
                            </div>
                        `).join('')}
                    </div>
                </div>
                
                <div class="border-t border-gray-300 pt-3 space-y-1 text-sm font-semibold">
                    <div class="flex justify-between">
                        <span>TOTAL:</span>
                        <span>Rp ${formatNumber(data.total)}</span>
                    </div>
                    <div class="flex justify-between text-xs">
                        <span>Pembayaran:</span>
                        <span>${data.paymentMethod.toUpperCase()}</span>
                    </div>
                </div>
                
                <div class="border-t border-gray-300 mt-3 pt-3 text-center text-xs">
                    <p>Terima kasih atas kunjungan Anda</p>
                    <p>Barang yang sudah dibeli tidak dapat ditukar</p>
                </div>
            `;
            
            document.getElementById('receiptModal').classList.remove('hidden');
        }

        function closeReceipt() {
            document.getElementById('receiptModal').classList.add('hidden');
        }

        function printReceiptContent() {
            const receiptContent = document.getElementById('receiptContent').innerHTML;
            const printWindow = window.open('', '_blank');
            printWindow.document.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Struk Toko Kita</title>
                    <style>
                        body { 
                            font-family: 'Courier New', monospace; 
                            font-size: 12px; 
                            margin: 0; 
                            padding: 10px;
                        }
                        .receipt-content { max-width: 80mm; }
                        @media print {
                            body { margin: 0; padding: 0; }
                        }
                    </style>
                </head>
                <body>
                    <div class="receipt-content">${receiptContent}</div>
                    <script>
                        window.onload = function() {
                            window.print();
                            setTimeout(function() {
                                window.close();
                            }, 500);
                        }
                    <\/script>
                </body>
                </html>
            `);
            printWindow.document.close();
        }
    </script>
</body>
</html>