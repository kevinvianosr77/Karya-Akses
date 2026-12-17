<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function getDb(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $driver = strtolower(env('DB_DRIVER', 'sqlite'));
    if ($driver === 'mysql') {
        $host = env('DB_HOST', '127.0.0.1');
        $port = env('DB_PORT', '3306');
        $name = env('DB_NAME', 'karyaakses');
        $user = env('DB_USER', 'root');
        $pass = env('DB_PASS', '');
        $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        return $pdo;
    }

    $sqliteRel = env('SQLITE_PATH', 'database/karyaakses.sqlite');
    $sqlitePath = str_starts_with($sqliteRel, '/') ? $sqliteRel : dirname(__DIR__) . '/' . $sqliteRel;
    $dir = dirname($sqlitePath);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    $isNew = !is_file($sqlitePath);
    $pdo = new PDO('sqlite:' . $sqlitePath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON;');

    if ($isNew) {
        $schema = file_get_contents(dirname(__DIR__) . '/database/sqlite.sql');
        if ($schema !== false) {
            $pdo->exec($schema);
        }
        seedSqliteDemo($pdo);
    }
    return $pdo;
}

function seedSqliteDemo(PDO $db): void {
    $demoUsers = [
        ['Raka Pratama', 'admin@karyaakses.test', 'Admin123!', 'admin'],
        ['Nadia Kusuma', 'koordinator@karyaakses.test', 'Koord123!', 'koordinator'],
        ['Bima Mahendra', 'reviewer@karyaakses.test', 'Review123!', 'reviewer'],
        ['Ayu Lestari', 'ayu@karyaakses.test', 'Mhs123!', 'mahasiswa'],
        ['Dimas Saputra', 'dimas@karyaakses.test', 'Mhs123!', 'mahasiswa'],
    ];

    $stmt = $db->prepare('INSERT INTO users (name, email, password_hash, role, auth_version) VALUES (?, ?, ?, ?, 1)');
    $ids = [];
    foreach ($demoUsers as $u) {
        $stmt->execute([$u[0], $u[1], password_hash($u[2], PASSWORD_DEFAULT), $u[3]]);
        $ids[$u[1]] = (int)$db->lastInsertId();
    }

    $samplePdf = "%PDF-1.4
1 0 obj<<>>endobj
trailer<<>>
%%EOF
";

    // Mahasiswa 1: Ayu (Menunggu)
    $db->prepare('INSERT INTO mahasiswa (user_id, nim, phone) VALUES (?, ?, ?)')
        ->execute([$ids['ayu@karyaakses.test'], '202601001', '081234567890']);
    $db->prepare('INSERT INTO pendaftaran (user_id, skema, file_name, mime_type, file_data, status, catatan) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([
            $ids['ayu@karyaakses.test'],
            'Beasiswa Prestasi Akademik',
            'berkas-ayu-transkrip.pdf',
            'application/pdf',
            $samplePdf,
            'Menunggu',
            null,
        ]);

    // Mahasiswa 2: Dimas (Perlu revisi)
    $db->prepare('INSERT INTO mahasiswa (user_id, nim, phone) VALUES (?, ?, ?)')
        ->execute([$ids['dimas@karyaakses.test'], '202601002', '081298765432']);
    $db->prepare('INSERT INTO pendaftaran (user_id, skema, file_name, mime_type, file_data, status, catatan) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([
            $ids['dimas@karyaakses.test'],
            'Beasiswa Riset & Teknologi',
            'proposal-dimas-v1.pdf',
            'application/pdf',
            $samplePdf,
            'Perlu revisi',
            'Harap lampirkan tanda tangan dosen pembimbing pada halaman pengesahan.',
        ]);

    $db->prepare('INSERT INTO activity_logs (actor_id, action, detail) VALUES (?, ?, ?)')
        ->execute([$ids['admin@karyaakses.test'], 'SEED', 'Inisialisasi data contoh KaryaAkses.']);
}

function logActivity(PDO $db, ?int $actorId, string $action, string $detail): void {
    $stmt = $db->prepare('INSERT INTO activity_logs (actor_id, action, detail) VALUES (?, ?, ?)');
    $stmt->execute([$actorId, $action, $detail]);
}
