<?php

if (session_status() === PHP_SESSION_NONE) {
    if (headers_sent($file, $line)) {
        error_log("OUTPUT SENT BEFORE SESSION: {$file}:{$line}");
    }

    session_start();
}

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): bool
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return true;
    }
    $token = $_POST['csrf_token'] ?? '';
    return is_string($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message,
    ];
}

function get_flash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function redirect(string $url): void
{
    header("Location: " . $url);
    exit;
}

function require_role(string $role, string $base): void
{
    if (!isset($_SESSION['id_user']) || !isset($_SESSION['role']) || $_SESSION['role'] !== $role) {
        set_flash('error', 'Silakan login terlebih dahulu untuk mengakses halaman ini.');
        redirect($base . '/auth/login.php');
    }
}

function badge_class(string $status): string
{
    return match ($status) {
        'dibuka', 'valid', 'verified', 'diterima', 'assessed' => 'badge-success',
        'submitted', 'pending' => 'badge-info',
        'revision', 'draft' => 'badge-warning',
        'ditutup', 'invalid', 'rejected', 'ditolak' => 'badge-danger',
        default => 'badge-neutral',
    };
}

function label_status(string $status): string
{
    return match ($status) {
        'draft' => 'Draft',
        'dibuka' => 'Dibuka',
        'ditutup' => 'Ditutup',
        'submitted' => 'Diajukan',
        'revision' => 'Perlu Revisi',
        'verified' => 'Terverifikasi',
        'rejected' => 'Ditolak',
        'assessed' => 'Sudah Dinilai',
        'pending' => 'Menunggu',
        'valid' => 'Valid',
        'invalid' => 'Ditolak',
        'diterima' => 'Diterima',
        'ditolak' => 'Ditolak',
        default => ucfirst($status),
    };
}
