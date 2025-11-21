<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../login.php");
    exit();
}

include '../config.php';

// Fungsi untuk validasi gambar
function validateImage($file) {
    $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
    $max_size = 2 * 1024 * 1024; 
    
    if (!in_array($file['type'], $allowed_types)) {
        return "Format file tidak didukung. Gunakan JPG, PNG, atau GIF.";
    }
    
    if ($file['size'] > $max_size) {
        return "Ukuran file terlalu besar. Maksimal 2MB.";
    }
    
    return true;
}

// Fungsi untuk upload gambar
function uploadImage($file, $prefix = 'temp') {
    $upload_dir = "../uploads/products/";
    
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }
    
    $file_extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $file_name = $prefix . '_' . time() . '_' . uniqid() . '.' . $file_extension;
    $file_path = $upload_dir . $file_name;
    
    if (move_uploaded_file($file['tmp_name'], $file_path)) {
        return "uploads/products/" . $file_name;
    }
    
    return false;
}

// Fungsi untuk hapus gambar
function deleteImage($image_path) {
    if ($image_path && file_exists("../" . $image_path)) {
        unlink("../" . $image_path);
        return true;
    }
    return false;
}

$success = '';
$error = '';

// Tambah Produk
if (isset($_POST['add_product'])) {
    $kode_produk = cleanInput($_POST['kode_produk']);

    $nama_produk = cleanInput($_POST['nama_produk']);

    $harga = str_replace('.', '', cleanInput($_POST['harga'])); 

    $stok = cleanInput($_POST['stok']);
    $gambar_path = null;

    if (isset($_FILES['gambar']) && $_FILES['gambar']['error'] === UPLOAD_ERR_OK) {
        $validation = validateImage($_FILES['gambar']);
        if ($validation === true) {
            $temp_gambar_path = uploadImage($_FILES['gambar'], 'temp');
            if ($temp_gambar_path) {
                $gambar_path = $temp_gambar_path;
            }
        } else {
            $error = $validation;
        }
    }

    $query = "INSERT INTO products (kode_produk, nama_produk, harga, stok, gambar) 
              VALUES ('$kode_produk', '$nama_produk', '$harga', '$stok', " . ($gambar_path ? "'$gambar_path'" : "NULL") . ")";

    if (mysqli_query($conn, $query)) {
        $product_id = mysqli_insert_id($conn);
        
        if ($gambar_path) {
            $new_gambar_path = "uploads/products/product_" . $product_id . "_" . time() . "." . pathinfo($gambar_path, PATHINFO_EXTENSION);
            rename("../" . $gambar_path, "../" . $new_gambar_path);
            
            $update_query = "UPDATE products SET gambar = '$new_gambar_path' WHERE id = '$product_id'";
            mysqli_query($conn, $update_query);
        }
        $success = "Produk <strong>$nama_produk</strong> berhasil ditambahkan!";
    } else {
        if ($gambar_path && file_exists("../" . $gambar_path)) {
            unlink("../" . $gambar_path);
        }
        $error = "Gagal menambah produk: " . mysqli_error($conn);
    }
}

// Edit Produk
if (isset($_POST['edit_product'])) {
    
    $id = cleanInput($_POST['product_id']);
    $kode_produk = cleanInput($_POST['kode_produk']);
    $nama_produk = cleanInput($_POST['nama_produk']);
    $harga = str_replace('.', '', cleanInput($_POST['harga']));
    $stok = cleanInput($_POST['stok']);
    $current_image_query = "SELECT gambar FROM products WHERE id = '$id'";
    $current_image_result = mysqli_query($conn, $current_image_query);
    $current_image = mysqli_fetch_assoc($current_image_result)['gambar'];
    $gambar_path = $current_image;
    if (isset($_FILES['gambar']) && $_FILES['gambar']['error'] === UPLOAD_ERR_OK) {
        $validation = validateImage($_FILES['gambar']);
        if ($validation === true) {
            if ($current_image) {
                deleteImage($current_image);
            }

            $new_gambar_path = uploadImage($_FILES['gambar'], $id);
            if ($new_gambar_path) {
                $gambar_path = $new_gambar_path;
            }
        } else {
            $error = $validation;
        }
    }
    if (isset($_POST['hapus_gambar']) && $_POST['hapus_gambar'] == '1') {
        if ($current_image) {
            deleteImage($current_image);
            $gambar_path = null;
        }
    } 
    $query = "UPDATE products SET 
              kode_produk = '$kode_produk', 
              nama_produk = '$nama_produk', 
              harga = '$harga', 
              stok = '$stok',
              gambar = " . ($gambar_path ? "'$gambar_path'" : "NULL") . "
              WHERE id = '$id'";
    
    if (mysqli_query($conn, $query)) {
        $success = "Produk <strong>$nama_produk</strong> berhasil diupdate!";
    } else {
        $error = "Gagal update produk: " . mysqli_error($conn);
    }
}

// Hapus Produk
if (isset($_GET['delete'])) {
    $id = cleanInput($_GET['delete']);
    
    // Ambil data produk
    $query = "SELECT nama_produk, gambar FROM products WHERE id = '$id'";
    $result = mysqli_query($conn, $query);
    $product = mysqli_fetch_assoc($result);

    if ($product) {
        // Mulai transaction
        mysqli_begin_transaction($conn);
        
        try {
            $delete_items = "DELETE FROM transaction_items WHERE product_id = '$id'";
            mysqli_query($conn, $delete_items);
            
            $delete_logs = "DELETE FROM inventory_log WHERE product_id = '$id'";
            mysqli_query($conn, $delete_logs);
            
            if (!empty($product['gambar'])) {
                deleteImage($product['gambar']);
            }

            $delete_query = "DELETE FROM products WHERE id = '$id'";
            mysqli_query($conn, $delete_query);

            mysqli_commit($conn);
            $success = "Produk <strong>{$product['nama_produk']}</strong> berhasil dihapus!";
            
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $error = "Gagal menghapus produk: " . $e->getMessage();
        }
    } else {
        $error = "Produk tidak ditemukan!";
    }
}

$query = "SELECT * FROM products ORDER BY created_at DESC";
$products_result = mysqli_query($conn, $query);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Produk - Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
    .alert {
        transition: all 0.6s ease;
        opacity: 1;
        transform: translateX(0);
        margin-bottom: 1.5rem;
    }
    .alert.hide {
        opacity: 0;
        transform: translateX(-60px);
        margin-bottom: 0; 
    }
    </style>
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
                    <i class="fas fa-boxes text-2xl"></i>
                    <h1 class="text-xl font-bold">Kelola Produk</h1>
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
            <div class="alert bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded-lg mb-6 flex items-center shadow">
                <i class="fas fa-check-circle mr-2"></i>
                <span><?php echo $success; ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="alert bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-lg mb-6 flex items-center shadow">
                <i class="fas fa-exclamation-triangle mr-2"></i>
                <span><?php echo $error; ?></span>
            </div>
        <?php endif; ?>

        <!-- Header dengan Search & Tombol Tambah -->
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-8 gap-4">
            <div class="w-full sm:w-auto">
                <h2 class="text-3xl font-bold text-gray-800">Daftar Produk</h2>
                <p class="text-gray-600 mt-2">Kelola inventory produk toko Anda</p>
            </div>

            <div class="flex flex-col sm:flex-row items-center gap-3 w-full sm:w-auto">
                <!-- Search Input -->
                <div class="relative w-full sm:w-72">
                    <input type="text" id="searchInput" placeholder="Cari produk..." 
                        class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-green-500 focus:border-transparent outline-none transition duration-200" 
                        oninput="filterProducts()">
                    <i class="fas fa-search absolute left-3 top-2.5 text-gray-400"></i>
                </div>

                <!-- Tombol Tambah Produk -->
                <button onclick="openModal('add')" 
                        class="bg-green-500 hover:bg-green-600 text-white px-6 py-3 rounded-lg flex items-center transition duration-200 shadow-lg hover:shadow-xl">
                    <i class="fas fa-plus mr-2"></i>Tambah Produk Baru
                </button>
            </div>
        </div>

        <!-- Products Grid -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
            <?php if (mysqli_num_rows($products_result) > 0): ?>
                <?php while ($product = mysqli_fetch_assoc($products_result)): 
                    $stock_class = $product['stok'] > 10 ? 'bg-green-100 text-green-800' : 
                                  ($product['stok'] > 0 ? 'bg-yellow-100 text-yellow-800' : 'bg-red-100 text-red-800');
                    $stock_text = $product['stok'] > 10 ? 'Tersedia' : 
                                 ($product['stok'] > 0 ? 'Stok Menipis' : 'Habis');
                ?>
                <div class="product-card bg-white border border-gray-200 rounded-lg overflow-hidden hover:border-green-400 transition duration-200"
                        data-name="<?php echo strtolower($product['nama_produk']); ?>"
                        data-code="<?php echo strtolower($product['kode_produk']); ?>">

                    <!-- Product Image -->
                    <div class="relative w-full h-48 bg-gray-100">
                        <?php if ($product['gambar']): ?>
                            <img src="../<?php echo $product['gambar']; ?>" 
                                alt="<?php echo $product['nama_produk']; ?>" 
                                class="w-full h-full object-cover">
                        <?php else: ?>
                            <div class="w-full h-full flex items-center justify-center text-gray-400">
                                <i class="fas fa-image text-3xl"></i>
                            </div>
                        <?php endif; ?>

                        <!-- Edit / Delete Icons -->
                        <div class="absolute top-2 right-2 flex space-x-2">
                            <button onclick="openModal('edit', <?php echo $product['id']; ?>, '<?php echo $product['kode_produk']; ?>', '<?php echo addslashes($product['nama_produk']); ?>', <?php echo $product['harga']; ?>, <?php echo $product['stok']; ?>, '<?php echo $product['gambar']; ?>')" 
                                    class="bg-white/80 hover:bg-orange-100 text-orange-600 rounded-full p-1 transition">
                                <i class="fas fa-edit text-sm"></i>
                            </button>
                            <button onclick="confirmDelete(<?php echo $product['id']; ?>, '<?php echo addslashes($product['nama_produk']); ?>')" 
                                    class="bg-white/80 hover:bg-red-100 text-red-600 rounded-full p-1 transition">
                                <i class="fas fa-trash text-sm"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Product Info -->
                    <div class="p-3">
                        <h3 class="text-sm font-medium text-gray-800 line-clamp-2 h-10 mb-1">
                            <?php echo $product['nama_produk']; ?>
                        </h3>
                        <div class="text-green-700 font-semibold text-base mb-1">
                            Rp <?php echo number_format($product['harga'], 0, ',', '.'); ?>
                        </div>
                        <div class="flex justify-between text-xs text-gray-500 ">
                            <span>Stok: <?php echo $product['stok']; ?> pcs</span>
                            <span class="text-right">Kode: <?php echo $product['kode_produk']; ?></span>
                        </div>
                    </div>
                </div>

                <?php endwhile; ?>
            <?php else: ?>
                <!-- Empty State -->
                <div class="col-span-full">
                    <div class="bg-white rounded-xl shadow-lg p-12 text-center">
                        <div class="bg-gray-100 rounded-full p-6 inline-block mb-4">
                            <i class="fas fa-box-open text-5xl text-gray-400"></i>
                        </div>
                        <h3 class="text-2xl font-bold text-gray-700 mb-2">Belum ada produk</h3>
                        <p class="text-gray-500 mb-6">Mulai dengan menambahkan produk pertama Anda</p>
                        <button onclick="openModal('add')" 
                                class="bg-green-500 hover:bg-green-600 text-white px-8 py-3 rounded-lg font-semibold transition duration-200 inline-flex items-center">
                            <i class="fas fa-plus mr-2"></i>Tambah Produk Pertama
                        </button>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Product Count -->
        <?php if (mysqli_num_rows($products_result) > 0): ?>
        <div class="mt-8 text-center">
            <div class="inline-flex items-center bg-white rounded-lg shadow px-6 py-3">
                <i class="fas fa-info-circle text-blue-500 mr-2"></i>
                <span class="text-gray-700">
                    Menampilkan <strong><?php echo mysqli_num_rows($products_result); ?></strong> produk
                </span>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Add/Edit Modal -->
    <div id="productModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden flex items-center justify-center z-50 p-4">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-2xl max-h-[90vh] overflow-y-auto">
            <div class="p-6">
                <div class="flex justify-between items-center mb-4">
                    <h3 id="modalTitle" class="text-lg font-semibold text-gray-800"></h3>
                    <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
                
                <form id="productForm" method="POST" enctype="multipart/form-data">
                    <input type="hidden" id="product_id" name="product_id">
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- Kode Produk -->
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                <i class="fas fa-barcode mr-1 text-blue-500"></i>Kode Produk *
                            </label>
                            <input type="text" id="kode_produk" name="kode_produk" required 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-transparent transition duration-200"
                                   placeholder="Kode produk unik">
                        </div>

                        <!-- Nama Produk -->
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                <i class="fas fa-tag mr-1 text-blue-500"></i>Nama Produk *
                            </label>
                            <input type="text" id="nama_produk" name="nama_produk" required 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-transparent transition duration-200"
                                   placeholder="Nama produk">
                        </div>

                        <!-- Harga -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                <i class="fas fa-money-bill-wave mr-1 text-green-500"></i>Harga *
                            </label>
                            <input type="text" id="harga" name="harga" required 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-transparent transition duration-200"
                                   placeholder="0"
                                   oninput="formatCurrency(this)">
                        </div>

                        <!-- Stok -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                <i class="fas fa-boxes mr-1 text-orange-500"></i>Stok *
                            </label>
                            <input type="number" id="stok" name="stok" required min="0"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-transparent transition duration-200"
                                   placeholder="0">
                        </div>

                        <!-- Upload Gambar -->
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                <i class="fas fa-image mr-1 text-purple-500"></i>Gambar Produk
                            </label>
                            <input type="file" id="gambar" name="gambar" 
                                   accept="image/*"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-transparent transition duration-200 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100">
                            <p class="text-xs text-gray-500 mt-1">Format: JPG, PNG, GIF (Maks. 2MB)</p>
                            
                            <!-- Preview Gambar -->
                            <div id="imagePreview" class="mt-3 hidden">
                                <label class="block text-sm font-medium text-gray-700 mb-2">Preview Gambar:</label>
                                <div class="flex items-center space-x-4">
                                    <img id="previewImage" src="" alt="Preview" class="h-20 w-20 object-cover rounded-lg border border-gray-200">
                                    <div id="currentImageInfo" class="text-sm text-gray-600"></div>
                                    <button type="button" onclick="removeImage()" class="text-red-500 hover:text-red-700 text-sm">
                                        <i class="fas fa-trash mr-1"></i>Hapus Gambar
                                    </button>
                                    <input type="hidden" id="hapus_gambar" name="hapus_gambar" value="0">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mt-6 flex justify-end space-x-3 pt-4 border-t">
                        <button type="button" onclick="closeModal()" class="px-4 py-2 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50 transition duration-200">
                            <i class="fas fa-times mr-2"></i>Batal
                        </button>
                        <button type="submit" id="submitBtn" class="px-4 py-2 bg-green-500 text-white rounded-md hover:bg-green-600 transition duration-200 flex items-center">
                            <i class="fas fa-save mr-2"></i>
                            <span id="submitText">Simpan Produk</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        let currentAction = 'add';
        let currentImage = '';

        function openModal(action, id = null, kode = '', nama = '', harga = '', stok = '', gambar = '') {
            currentAction = action;
            const modal = document.getElementById('productModal');
            const form = document.getElementById('productForm');
            const title = document.getElementById('modalTitle');
            const submitBtn = document.getElementById('submitBtn');
            const submitText = document.getElementById('submitText');
            const imagePreview = document.getElementById('imagePreview');
            const previewImage = document.getElementById('previewImage');
            const currentImageInfo = document.getElementById('currentImageInfo');
            const hapusGambar = document.getElementById('hapus_gambar');
            
            // Reset form
            form.reset();
            imagePreview.classList.add('hidden');
            hapusGambar.value = '0';
            currentImage = gambar;
            
            if (action === 'add') {
                title.textContent = 'Tambah Produk Baru';
                submitText.textContent = 'Simpan Produk';
                submitBtn.name = 'add_product';
                document.getElementById('product_id').value = '';
                
                const timestamp = new Date().getTime().toString().slice(-6);
                document.getElementById('kode_produk').value = 'PRD' + timestamp;
            } else {
                title.textContent = 'Edit Produk';
                submitText.textContent = 'Update Produk';
                submitBtn.name = 'edit_product';
                document.getElementById('product_id').value = id;
                document.getElementById('kode_produk').value = kode;
                document.getElementById('nama_produk').value = nama;
                document.getElementById('harga').value = formatNumber(harga);
                document.getElementById('stok').value = stok;
                
                // Tampilkan gambar jika ada
                if (gambar) {
                    previewImage.src = '../' + gambar;
                    currentImageInfo.innerHTML = `Gambar saat ini: <span class="font-semibold">${gambar.split('/').pop()}</span>`;
                    imagePreview.classList.remove('hidden');
                }
            }
            
            modal.classList.remove('hidden');
        }

        function closeModal() {
            document.getElementById('productModal').classList.add('hidden');
        }

        function removeImage() {
            const imagePreview = document.getElementById('imagePreview');
            const previewImage = document.getElementById('previewImage');
            const hapusGambar = document.getElementById('hapus_gambar');
            
            previewImage.src = '';
            imagePreview.classList.add('hidden');
            hapusGambar.value = '1';
            currentImage = '';
        }

        function confirmDelete(id, productName) {
            Swal.fire({
                title: 'Hapus Produk?',
                html: `Apakah Anda yakin ingin menghapus produk <strong>"${productName}"</strong>?<br><br>`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#3085d6',
                confirmButtonText: 'Ya, Hapus!',
                cancelButtonText: 'Batal',
                background: '#fff',
                backdrop: 'rgba(0,0,0,0.8)',
                customClass: {
                    popup: 'rounded-lg shadow-2xl',
                    title: 'text-xl font-bold text-gray-800',
                    htmlContainer: 'text-gray-600'
                },
                buttonsStyling: true,
                reverseButtons: true
            }).then((result) => {
                if (result.isConfirmed) {
                    Swal.fire({
                        title: 'Menghapus...',
                        text: 'Sedang menghapus produk',
                        allowOutsideClick: false,
                        didOpen: () => {
                            Swal.showLoading();
                        }
                    });
                    
                    window.location.href = 'products.php?delete=' + id;
                }
            });
        }

        function formatNumber(num) {
            return parseInt(num).toLocaleString('id-ID');
        }

        function formatCurrency(input) {
            let value = input.value.replace(/\D/g, '');
            if (value) {
                input.value = formatNumber(value);
            }
        }

        // Preview gambar saat dipilih
        document.getElementById('gambar').addEventListener('change', function(e) {
            const file = e.target.files[0];
            const imagePreview = document.getElementById('imagePreview');
            const previewImage = document.getElementById('previewImage');
            const currentImageInfo = document.getElementById('currentImageInfo');
            
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    previewImage.src = e.target.result;
                    currentImageInfo.innerHTML = `Gambar baru: <span class="font-semibold">${file.name}</span>`;
                    imagePreview.classList.remove('hidden');
                }
                reader.readAsDataURL(file);
            }
        });

        document.getElementById('productModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });

        document.getElementById('productForm').addEventListener('submit', function(e) {
            const harga = document.getElementById('harga').value.replace(/\D/g, '');
            const stok = document.getElementById('stok').value;
            
            if (!harga || parseInt(harga) < 0) {
                e.preventDefault();
                alert('Harga harus diisi dan tidak boleh negatif!');
                return;
            }
            
            if (!stok || parseInt(stok) < 0) {
                e.preventDefault();
                alert('Stok harus diisi dan tidak boleh negatif!');
                return;
            }
            
            document.getElementById('harga').value = harga;
        });

        document.getElementById('productModal').addEventListener('shown', function() {
            document.getElementById('kode_produk').focus();
        });

        // script search
        function filterProducts() {
            const query = document.getElementById('searchInput').value.toLowerCase();
            const cards = document.querySelectorAll('.product-card');

            cards.forEach(card => {
                const name = card.getAttribute('data-name').toLowerCase();
                const code = card.getAttribute('data-code').toLowerCase();
                if (name.includes(query) || code.includes(query)) {
                    card.classList.remove('hidden');
                } else {
                    card.classList.add('hidden');
                }
            });
        }

        // animasi alert hilang
        window.addEventListener('DOMContentLoaded', () => {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    alert.classList.add('hide');
                    setTimeout(() => alert.remove(), 600);
                }, 1000);
            });
        });
    </script>
</body>
</html>