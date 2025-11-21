<?php
session_start();

// Cek auth 
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'owner') {
    header("Location: ../login.php");
    exit();
}

include '../config.php';

$success = '';
$error = '';

// Tambah User Baru
if (isset($_POST['add_user'])) {
    $username = cleanInput($_POST['username']);
    $password = cleanInput($_POST['password']);
    $nama_lengkap = cleanInput($_POST['nama_lengkap']);
    $role = cleanInput($_POST['role']);
    $usia = cleanInput($_POST['usia']);
    $tempat_tinggal = cleanInput($_POST['tempat_tinggal']);
    $nik = cleanInput($_POST['nik']);
    
    $check_query = "SELECT id FROM users WHERE username = '$username'";
    $check_result = mysqli_query($conn, $check_query);
    
    if (mysqli_num_rows($check_result) > 0) {
        $error = "Username sudah digunakan!";
    } else {
        $query = "INSERT INTO users (username, password, nama_lengkap, role, status, usia, tempat_tinggal, nik) 
                  VALUES ('$username', '$password', '$nama_lengkap', '$role', 'active', '$usia', '$tempat_tinggal', '$nik')";
        
        if (mysqli_query($conn, $query)) {
            $success = "User <strong>$nama_lengkap</strong> berhasil ditambahkan!";
        } else {
            $error = "Gagal menambah user: " . mysqli_error($conn);
        }
    }
}

// Edit User
if (isset($_POST['edit_user'])) {
    $id = cleanInput($_POST['user_id']);
    $username = cleanInput($_POST['username']);
    $nama_lengkap = cleanInput($_POST['nama_lengkap']);
    $role = cleanInput($_POST['role']);
    $status = cleanInput($_POST['status']);
    $usia = cleanInput($_POST['usia']);
    $tempat_tinggal = cleanInput($_POST['tempat_tinggal']);
    $nik = cleanInput($_POST['nik']);
    
    $check_query = "SELECT id FROM users WHERE username = '$username' AND id != '$id'";
    $check_result = mysqli_query($conn, $check_query);
    
    if (mysqli_num_rows($check_result) > 0) {
        $error = "Username sudah digunakan oleh user lain!";
    } else {
        $password_update = '';
        if (!empty($_POST['password'])) {
            $new_password = cleanInput($_POST['password']);
            $password_update = ", password = '$new_password'";
        }
        
        $query = "UPDATE users SET 
                  username = '$username', 
                  nama_lengkap = '$nama_lengkap', 
                  role = '$role', 
                  status = '$status',
                  usia = '$usia',
                  tempat_tinggal = '$tempat_tinggal',
                  nik = '$nik'
                  $password_update
                  WHERE id = '$id'";
        
        if (mysqli_query($conn, $query)) {
            $success = "User <strong>$nama_lengkap</strong> berhasil diupdate!";
        } else {
            $error = "Gagal update user: " . mysqli_error($conn);
        }
    }
}

// Hapus User
if (isset($_GET['delete'])) {
    $id = cleanInput($_GET['delete']);
    
    if ($id == $_SESSION['user_id']) {
        $error = "Tidak bisa menghapus akun sendiri!";
    } else {
        $query = "SELECT nama_lengkap FROM users WHERE id = '$id'";
        $result = mysqli_query($conn, $query);
        $user = mysqli_fetch_assoc($result);
        
        if ($user) {
            $delete_query = "DELETE FROM users WHERE id = '$id'";
            if (mysqli_query($conn, $delete_query)) {
                $success = "User <strong>{$user['nama_lengkap']}</strong> berhasil dihapus!";
            } else {
                $error = "Gagal menghapus user: " . mysqli_error($conn);
            }
        }
    }
}

$users_query = "SELECT * FROM users ORDER BY created_at DESC LIMIT 20";
$users_result = mysqli_query($conn, $users_query);

$stats_query = "SELECT 
                COUNT(*) as total_users,
                COUNT(CASE WHEN role = 'admin' THEN 1 END) as total_admins,
                COUNT(CASE WHEN role = 'owner' THEN 1 END) as total_owners,
                COUNT(CASE WHEN status = 'active' THEN 1 END) as active_users
                FROM users";
$stats_result = mysqli_query($conn, $stats_query);
$stats = mysqli_fetch_assoc($stats_result);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola User - Owner</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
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
                    <i class="fas fa-users text-2xl"></i>
                    <h1 class="text-xl font-bold">Kelola User</h1>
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

        <!-- Statistics Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <!-- Total Users -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-blue-100 text-blue-600">
                        <i class="fas fa-users text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Total User</h3>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo $stats['total_users']; ?></p>
                    </div>
                </div>
            </div>

            <!-- Total Admins -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-green-100 text-green-600">
                        <i class="fas fa-user-shield text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Total Admin</h3>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo $stats['total_admins']; ?></p>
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
                        <p class="text-2xl font-semibold text-gray-800"><?php echo $stats['active_users']; ?></p>
                    </div>
                </div>
            </div>

            <!-- Total Owners -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-orange-100 text-orange-600">
                        <i class="fas fa-crown text-xl"></i>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-sm font-medium text-gray-500">Total Owner</h3>
                        <p class="text-2xl font-semibold text-gray-800"><?php echo $stats['total_owners']; ?></p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Header with Add Button -->
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 gap-4">
            <div>
                <h2 class="text-2xl font-bold text-gray-800">Manajemen User Sistem</h2>
                <p class="text-gray-600">Kelola akses user dan permissions</p>
            </div>
            <button onclick="openModal('add')" 
                    class="bg-purple-500 hover:bg-purple-600 text-white px-6 py-3 rounded-lg flex items-center transition duration-200">
                <i class="fas fa-user-plus mr-2"></i>Tambah User Baru
            </button>
        </div>

<div class="bg-white rounded-lg shadow overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full table-auto">
            <thead class="bg-gray-50 sticky top-0 z-10">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">User</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Usia</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tempat Tinggal</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">NIK</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Role</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tanggal Dibuat</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Aksi</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200 max-h-96 overflow-y-auto" id="usersTableBody">
                <?php 
                mysqli_data_seek($users_result, 0);
                $user_count = 0;
                if (mysqli_num_rows($users_result) > 0): 
                    while ($user = mysqli_fetch_assoc($users_result)): 
                        $user_count++;
                        $role_class = $user['role'] == 'owner' ? 'bg-orange-100 text-orange-800' : 'bg-green-100 text-green-800';
                        $status_class = $user['status'] == 'active' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800';
                ?>
                <tr class="hover:bg-gray-50 transition duration-150">
                    <td class="px-6 py-4 whitespace-nowrap">
                        <div class="flex items-center">
                            <div class="flex-shrink-0 h-10 w-10 bg-purple-100 rounded-full flex items-center justify-center">
                                <i class="fas fa-user text-purple-600"></i>
                            </div>
                            <div class="ml-4">
                                <div class="text-sm font-medium text-gray-900"><?php echo $user['nama_lengkap']; ?></div>
                                <div class="text-sm text-gray-500">@<?php echo $user['username']; ?></div>
                            </div>
                        </div>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                        <?php echo $user['usia'] ? $user['usia'] . ' tahun' : '-'; ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                        <?php echo $user['tempat_tinggal'] ?: '-'; ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 font-mono">
                        <?php echo $user['nik'] ?: '-'; ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $role_class; ?>">
                            <i class="fas <?php echo $user['role'] == 'owner' ? 'fa-crown' : 'fa-user-shield'; ?> mr-1"></i>
                            <?php echo ucfirst($user['role']); ?>
                        </span>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $status_class; ?>">
                            <i class="fas <?php echo $user['status'] == 'active' ? 'fa-check-circle' : 'fa-times-circle'; ?> mr-1"></i>
                            <?php echo ucfirst($user['status']); ?>
                        </span>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                        <?php echo date('d M Y', strtotime($user['created_at'])); ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                        <div class="flex space-x-2">
                            <button onclick="openModal('edit', <?php echo $user['id']; ?>, '<?php echo $user['username']; ?>', '<?php echo addslashes($user['nama_lengkap']); ?>', '<?php echo $user['role']; ?>', '<?php echo $user['status']; ?>', '<?php echo $user['usia']; ?>', '<?php echo addslashes($user['tempat_tinggal']); ?>', '<?php echo $user['nik']; ?>')" 
                                    class="text-blue-600 hover:text-blue-900 transition duration-150">
                                <i class="fas fa-edit mr-1"></i>Edit
                            </button>
                            <?php if ($user['id'] != $_SESSION['user_id']): ?>
                            <button onclick="confirmDelete(<?php echo $user['id']; ?>, '<?php echo addslashes($user['nama_lengkap']); ?>')" 
                                    class="text-red-600 hover:text-red-900 transition duration-150">
                                <i class="fas fa-trash mr-1"></i>Hapus
                            </button>
                            <?php else: ?>
                            <span class="text-gray-400 cursor-not-allowed">
                                <i class="fas fa-trash mr-1"></i>Hapus
                            </span>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php 
                    endwhile;
                else: 
                ?>
                <tr>
                    <td colspan="8" class="px-6 py-12 text-center">
                        <div class="bg-gray-50 rounded-lg p-8">
                            <i class="fas fa-users text-4xl text-gray-300 mb-4"></i>
                            <h3 class="text-lg font-medium text-gray-700 mb-2">Belum ada user</h3>
                            <p class="text-gray-500 mb-4">Mulai dengan menambahkan user pertama</p>
                            <button onclick="openModal('add')" 
                                    class="bg-purple-500 hover:bg-purple-600 text-white px-6 py-2 rounded-lg transition duration-200">
                                <i class="fas fa-user-plus mr-2"></i>Tambah User Pertama
                            </button>
                        </div>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    
    <!-- User Info -->
    <?php if (mysqli_num_rows($users_result) > 0): ?>
    <div class="border-t border-gray-200 bg-gray-50 px-6 py-3">
        <div class="flex justify-between items-center">
            <div class="text-sm text-gray-600">
                Menampilkan <span class="font-semibold"><?php echo $user_count; ?></span> user
                <?php 
                $total_users_query = "SELECT COUNT(*) as total FROM users";
                $total_users_result = mysqli_query($conn, $total_users_query);
                $total_users = mysqli_fetch_assoc($total_users_result)['total'];
                if ($user_count < $total_users): 
                ?>
                <span class="text-xs text-gray-500 ml-2">
                    (scroll untuk melihat lebih banyak)
                </span>
                <?php endif; ?>
            </div>
            <div class="text-xs text-gray-500">
                <i class="fas fa-info-circle mr-1"></i>
                Tampil: 5 data pertama
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
    </div>

    <!-- Add/Edit Modal -->
    <div id="userModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden flex items-center justify-center z-50 p-4">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-2xl">
            <div class="p-6">
                <div class="flex justify-between items-center mb-4">
                    <h3 id="modalTitle" class="text-lg font-semibold text-gray-800"></h3>
                    <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
                
                <form id="userForm" method="POST">
                    <input type="hidden" id="user_id" name="user_id">
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- Kolom 1 -->
                        <div class="space-y-4">
                            <!-- Username -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-user mr-1 text-blue-500"></i>Username *
                                </label>
                                <input type="text" id="username" name="username" required 
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent"
                                       placeholder="Username untuk login">
                            </div>

                            <!-- Password -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-lock mr-1 text-green-500"></i>Password
                                    <span id="passwordRequired" class="text-red-500">*</span>
                                </label>
                                <input type="password" id="password" name="password" 
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent"
                                       placeholder="Masukkan password">
                                <p id="passwordHelp" class="text-xs text-gray-500 mt-1">Kosongkan jika tidak ingin mengubah password</p>
                            </div>

                            <!-- Full Name -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-id-card mr-1 text-purple-500"></i>Nama Lengkap *
                                </label>
                                <input type="text" id="nama_lengkap" name="nama_lengkap" required 
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent"
                                       placeholder="Nama lengkap user">
                            </div>

                            <!-- Usia -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-birthday-cake mr-1 text-pink-500"></i>Usia
                                </label>
                                <input type="number" id="usia" name="usia" min="1" max="120"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent"
                                       placeholder="Usia dalam tahun">
                            </div>
                        </div>

                        <!-- Kolom 2 -->
                        <div class="space-y-4">
                            <!-- Tempat Tinggal -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-home mr-1 text-indigo-500"></i>Tempat Tinggal
                                </label>
                                <input type="text" id="tempat_tinggal" name="tempat_tinggal"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent"
                                       placeholder="Alamat tempat tinggal">
                            </div>

                            <!-- NIK -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-id-card-alt mr-1 text-red-500"></i>NIK
                                </label>
                                <input type="text" id="nik" name="nik"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent"
                                       placeholder="Nomor Induk Kependudukan">
                            </div>

                            <!-- Role -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-user-tag mr-1 text-orange-500"></i>Role *
                                </label>
                                <select id="role" name="role" required 
                                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                                    <option value="admin">Admin</option>
                                    <option value="owner">Owner</option>
                                </select>
                            </div>

                            <!-- Status -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="fas fa-circle mr-1 text-green-500"></i>Status *
                                </label>
                                <select id="status" name="status" required 
                                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="mt-6 flex justify-end space-x-3 pt-4 border-t">
                        <button type="button" onclick="closeModal()" class="px-4 py-2 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50 transition duration-200">
                            <i class="fas fa-times mr-2"></i>Batal
                        </button>
                        <button type="submit" id="submitBtn" class="px-4 py-2 bg-purple-500 text-white rounded-md hover:bg-purple-600 transition duration-200 flex items-center">
                            <i class="fas fa-save mr-2"></i>
                            <span id="submitText">Simpan User</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        let currentAction = 'add';

        function openModal(action, id = null, username = '', nama_lengkap = '', role = 'admin', status = 'active', usia = '', tempat_tinggal = '', nik = '') {
            currentAction = action;
            const modal = document.getElementById('userModal');
            const form = document.getElementById('userForm');
            const title = document.getElementById('modalTitle');
            const submitBtn = document.getElementById('submitBtn');
            const submitText = document.getElementById('submitText');
            const passwordRequired = document.getElementById('passwordRequired');
            const passwordHelp = document.getElementById('passwordHelp');
            
            // Reset form
            form.reset();
            
            if (action === 'add') {
                title.textContent = 'Tambah User Baru';
                submitText.textContent = 'Simpan User';
                submitBtn.name = 'add_user';
                document.getElementById('user_id').value = '';
                passwordRequired.style.display = 'inline';
                passwordHelp.textContent = 'Password wajib diisi untuk user baru';
                document.getElementById('password').required = true;
            } else {
                title.textContent = 'Edit User';
                submitText.textContent = 'Update User';
                submitBtn.name = 'edit_user';
                document.getElementById('user_id').value = id;
                document.getElementById('username').value = username;
                document.getElementById('nama_lengkap').value = nama_lengkap;
                document.getElementById('role').value = role;
                document.getElementById('status').value = status;
                document.getElementById('usia').value = usia;
                document.getElementById('tempat_tinggal').value = tempat_tinggal;
                document.getElementById('nik').value = nik;
                passwordRequired.style.display = 'none';
                passwordHelp.textContent = 'Kosongkan jika tidak ingin mengubah password';
                document.getElementById('password').required = false;
            }
            
            modal.classList.remove('hidden');
        }

        function closeModal() {
            document.getElementById('userModal').classList.add('hidden');
        }

        function confirmDelete(id, userName) {
            Swal.fire({
                title: 'Hapus User?',
                html: `Apakah Anda yakin ingin menghapus user <strong>"${userName}"</strong>?<br><br>
                      <div class="bg-red-50 border border-red-200 rounded-lg p-3 text-sm text-red-700">
                          <i class="fas fa-exclamation-triangle mr-2"></i>
                          User yang dihapus tidak dapat dikembalikan!
                      </div>`,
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
                        text: 'Sedang menghapus user',
                        allowOutsideClick: false,
                        didOpen: () => {
                            Swal.showLoading();
                        }
                    });
                    
                    window.location.href = 'users.php?delete=' + id;
                }
            });
        }

        document.getElementById('userModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });

        setTimeout(() => {
            const alerts = document.querySelectorAll('.bg-green-100.border-green-400, .bg-red-100.border-red-400');
            alerts.forEach(alert => {
                if (alert.classList.contains('px-4') && alert.classList.contains('py-3') && alert.classList.contains('rounded-lg')) {
                    alert.style.transition = 'opacity 0.5s ease';
                    alert.style.opacity = '0';
                    setTimeout(() => {
                        if (alert.parentNode) {
                            alert.remove();
                        }
                    }, 500);
                }
            });
        }, 5000);
    </script>
</body>
</html>