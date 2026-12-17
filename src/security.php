<?php
declare(strict_types=1);

function e(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function csrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf(?string $token): void {
    if (!is_string($token) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        renderErrorPage(403, 'Token CSRF tidak valid atau sudah kedaluwarsa. Muat ulang halaman lalu coba kembali.');
        exit;
    }
}

function redirect(string $path): never {
    header('Location: ' . $path);
    exit;
}

function setFlash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array {
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function sessionHash(): string {
    return hash('sha256', session_id());
}

function currentActor(PDO $db): ?array {
    $sid = session_id();
    if ($sid === '') {
        return null;
    }
    $hash = sessionHash();
    $stmt = $db->prepare('
        SELECT u.id, u.name, u.email, u.role, u.auth_version
        FROM app_sessions s
        JOIN users u ON u.id = s.user_id
        WHERE s.session_hash = ? AND s.auth_version = u.auth_version
        LIMIT 1
    ');
    $stmt->execute([$hash]);
    $user = $stmt->fetch();
    if (!$user) {
        return null;
    }
    return $user;
}

function loginUser(PDO $db, array $user): void {
    session_regenerate_id(true);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $hash = sessionHash();
    $stmt = $db->prepare('INSERT INTO app_sessions (session_hash, user_id, auth_version) VALUES (?, ?, ?)');
    $stmt->execute([$hash, (int)$user['id'], (int)$user['auth_version']]);
}

function logoutUser(PDO $db): void {
    $sid = session_id();
    if ($sid !== '') {
        $stmt = $db->prepare('DELETE FROM app_sessions WHERE session_hash = ?');
        $stmt->execute([sessionHash()]);
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool)$params['secure'], (bool)$params['httponly']);
    }
    session_destroy();
}

function requireAuth(PDO $db): array {
    $actor = currentActor($db);
    if (!$actor) {
        redirect('/login');
    }
    return $actor;
}

function requireRole(array $actor, string ...$allowedRoles): void {
    if (!in_array($actor['role'], $allowedRoles, true)) {
        http_response_code(403);
        renderErrorPage(403, 'Akun Anda (' . (ROLE_LABELS[$actor['role']] ?? $actor['role']) . ') tidak memiliki izin untuk membuka halaman ini.');
        exit;
    }
}

function roleDashboardPath(string $role): string {
    return match ($role) {
        'admin' => '/admin',
        'koordinator' => '/koordinator',
        'reviewer' => '/reviewer',
        'mahasiswa' => '/mahasiswa',
        default => '/login',
    };
}
