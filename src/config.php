<?php
declare(strict_types=1);

function loadEnv(string $path): void {
    if (!is_file($path)) {
        return;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        $pos = strpos($line, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($line, 0, $pos));
        $val = trim(substr($line, $pos + 1));
        if (getenv($key) === false) {
            putenv("$key=$val");
        }
    }
}

loadEnv(dirname(__DIR__) . '/.env');

function env(string $key, string $default = ''): string {
    $v = getenv($key);
    return $v === false ? $default : $v;
}

const APP_NAME = 'KaryaAkses';
const APP_SUBTITLE = 'Portal Seleksi Beasiswa & Manajemen Akun';
const ROLES = ['admin', 'koordinator', 'reviewer', 'mahasiswa'];
const ROLE_LABELS = [
    'admin' => 'Admin',
    'koordinator' => 'Koordinator',
    'reviewer' => 'Reviewer',
    'mahasiswa' => 'Mahasiswa',
];
const SKEMA_LIST = [
    'Beasiswa Prestasi Akademik',
    'Beasiswa Riset & Teknologi',
    'Beasiswa Kepemimpinan & Sosial',
    'Beasiswa Afirmasi Daerah',
];
const MAX_UPLOAD_BYTES = 1048576; // 1 MB
