<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Makassar');
ini_set('session.use_strict_mode', '1');
session_set_cookie_params(['httponly'=>true, 'secure'=>!empty($_SERVER['HTTPS']), 'samesite'=>'Lax', 'path'=>'/']);
session_start();
try {
    require_once __DIR__ . '/../config/database.php';
} catch (Throwable $error) {
    error_log((string)$error);
    http_response_code(500);
    exit('Database aplikasi belum siap. Periksa konfigurasi dan impor database.sql.');
}
set_exception_handler(static function (Throwable $error): void {
    error_log((string)$error);
    http_response_code(500);
    exit('Terjadi kesalahan pada sistem. Silakan hubungi pengelola aplikasi.');
});
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function csrf(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function verify_csrf(): void { if ($_SERVER['REQUEST_METHOD'] === 'POST') { $t=(string)($_POST['csrf']??''); if (!$t || !hash_equals($_SESSION['csrf']??'', $t)) { http_response_code(400); exit('Permintaan tidak valid. Muat ulang halaman.'); } } }
function post_token(): string { return '<input type="hidden" name="csrf" value="'.e(csrf()).'">'; }
function user(): ?array { return $_SESSION['user'] ?? null; }
function require_login(): void { if (!user()) { header('Location: ?page=login'); exit; } }
function require_owner(): void { require_login(); if (user()['role'] !== 'owner') { http_response_code(403); exit('Akses tidak diizinkan.'); } }
function flash(string $msg): void { $_SESSION['flash']=$msg; }
function money($n): string { return 'Rp '.number_format((float)$n,0,',','.'); }
function redirect(string $to='dashboard'): never { header('Location: ?page='.rawurlencode($to)); exit; }
function valid_date(string $d): bool { $x=DateTime::createFromFormat('!Y-m-d',$d); return $x && $x->format('Y-m-d')===$d; }
verify_csrf();
