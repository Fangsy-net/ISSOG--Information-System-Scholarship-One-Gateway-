<?php
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/includes/helpers.php";

if (!isset($_SESSION['id_user']) || !isset($_SESSION['role'])) {
    http_response_code(403);
    exit("Akses ditolak. Silakan login terlebih dahulu.");
}

$id_document = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id_document <= 0) {
    http_response_code(400);
    exit("Dokumen tidak valid.");
}

$sql = "SELECT ad.nama_file, ad.path_file, ap.id_user
        FROM application_documents ad
        JOIN applications a ON ad.id_application = a.id_application
        JOIN applicants ap ON a.id_applicant = ap.id_applicant
        WHERE ad.id_document = ?";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $id_document);
mysqli_stmt_execute($stmt);
$doc = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$doc) {
    http_response_code(404);
    exit("Dokumen tidak ditemukan.");
}

$is_admin = ($_SESSION['role'] === 'admin');
$is_owner = ($_SESSION['role'] === 'applicant' && (int) $doc['id_user'] === (int) $_SESSION['id_user']);

if (!$is_admin && !$is_owner) {
    http_response_code(403);
    exit("Anda tidak memiliki izin mengakses dokumen ini.");
}

$base_dir = realpath(__DIR__ . "/uploads/dokumen");
$file_path = realpath(__DIR__ . "/" . $doc['path_file']);

if (!$base_dir || !$file_path || strpos($file_path, $base_dir) !== 0 || !is_file($file_path)) {
    http_response_code(404);
    exit("File fisik dokumen tidak ditemukan.");
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($file_path) ?: 'application/octet-stream';

$allowed_mimes = ['application/pdf', 'image/jpeg', 'image/png'];
if (!in_array($mime, $allowed_mimes, true)) {
    $mime = 'application/octet-stream';
}

$safe_name = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($doc['nama_file']));

header("Content-Type: " . $mime);
header("Content-Length: " . filesize($file_path));
header('Content-Disposition: inline; filename="' . $safe_name . '"');
header("X-Content-Type-Options: nosniff");

readfile($file_path);
exit;
