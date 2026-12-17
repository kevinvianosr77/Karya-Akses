<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("Skrip ini hanya dapat dijalankan melalui CLI.
");
}

require_once dirname(__DIR__) . '/src/db.php';

$name = $argv[1] ?? '';
$email = $argv[2] ?? '';
$password = $argv[3] ?? '';

if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
    exit("Penggunaan: php scripts/create-admin.php "Nama Admin" admin@contoh.com Password123!
");
}

$db = getDb();
$stmt = $db->prepare('INSERT INTO users (name, email, password_hash, role, auth_version) VALUES (?, ?, ?, ?, 1)');
$stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), 'admin']);
echo "Admin berhasil dibuat: $email
";
