<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

$servername = "localhost";
$username = "root";
$password = "";
$database = "toko_system2";

// Koneksi database
$conn = mysqli_connect($servername, $username, $password, $database);

if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

function cleanInput($data) {
    global $conn;
    return mysqli_real_escape_string($conn, trim($data));
}

// Fungsi login
function simpleLogin($username, $password) {
    global $conn;
    
    $username = cleanInput($username);
    $password = cleanInput($password);
    
    $query = "SELECT * FROM users WHERE username = '$username' AND password = '$password' AND status = 'active'";
    $result = mysqli_query($conn, $query);
    
    if ($result && mysqli_num_rows($result) == 1) {
        return mysqli_fetch_assoc($result);
    }
    
    return false;
}
?>