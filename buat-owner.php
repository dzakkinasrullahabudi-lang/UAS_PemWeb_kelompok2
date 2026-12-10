<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../config/database.php';
if ($argc < 3) { fwrite(STDERR, "Cara pakai: php cli/buat-owner.php \"Nama Owner\" username\n"); exit(1); }
$nama=trim($argv[1]);$username=trim($argv[2]);
if($nama===''||strlen($nama)>100||!preg_match('/^[A-Za-z0-9_.-]{3,50}$/',$username)){fwrite(STDERR,"Nama atau username tidak valid.\n");exit(1);}
fwrite(STDOUT,"Masukkan kata sandi (minimal 8 karakter): ");
$password=trim((string)fgets(STDIN));
if(strlen($password)<8){fwrite(STDERR,"Kata sandi minimal 8 karakter.\n");exit(1);}
try{$stmt=$pdo->prepare("INSERT INTO users(nama,username,password_hash,role,aktif) VALUES(?,?,?,'owner',1)");$stmt->execute([$nama,$username,password_hash($password,PASSWORD_DEFAULT)]);fwrite(STDOUT,"Akun owner berhasil dibuat.\n");}
catch(Throwable $e){fwrite(STDERR,"Gagal membuat akun. Pastikan username belum dipakai dan database siap.\n");exit(1);}
