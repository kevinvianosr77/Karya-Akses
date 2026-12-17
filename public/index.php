<?php
declare(strict_types=1);

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

require_once dirname(__DIR__) . '/src/config.php';
require_once dirname(__DIR__) . '/src/db.php';
require_once dirname(__DIR__) . '/src/security.php';
require_once dirname(__DIR__) . '/src/views.php';

$db = getDb();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = rtrim($path, '/') ?: '/';

// Root redirect
if ($path === '/') {
    $actor = currentActor($db);
    redirect($actor ? roleDashboardPath($actor['role']) : '/login');
}

// LOGIN
if ($path === '/login') {
    $actor = currentActor($db);
    if ($actor) {
        redirect(roleDashboardPath($actor['role']));
    }
    $error = '';
    if ($method === 'POST') {
        verifyCsrf($_POST['csrf_token'] ?? null);
        $email = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        $stmt = $db->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            loginUser($db, $user);
            logActivity($db, (int)$user['id'], 'LOGIN', 'Masuk sebagai ' . $user['role']);
            redirect(roleDashboardPath($user['role']));
        }
        $error = 'Email atau kata sandi tidak sesuai.';
    }

    ob_start();
    ?>
    <div class="row justify-content-center py-4">
      <div class="col-md-5">
        <div class="card p-4">
          <h1 class="h4 mb-1"><?= e(APP_NAME) ?></h1>
          <p class="text-muted small mb-4"><?= e(APP_SUBTITLE) ?></p>
          <?php if ($error !== ''): ?>
            <div class="alert alert-danger py-2"><?= e($error) ?></div>
          <?php endif; ?>
          <form method="post" action="/login">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <div class="mb-3">
              <label class="form-label">Email</label>
              <input type="email" name="email" class="form-control" required autofocus placeholder="nama@karyaakses.test">
            </div>
            <div class="mb-3">
              <label class="form-label">Kata Sandi</label>
              <input type="password" name="password" class="form-control" required>
            </div>
            <button type="submit" class="btn btn-dark w-100">Masuk</button>
          </form>
        </div>

        <div class="card p-3 mt-3 small">
          <div class="fw-semibold mb-2">Akun demo (SQLite otomatis):</div>
          <ul class="mb-0 ps-3 text-muted">
            <li><strong>Admin:</strong> admin@karyaakses.test / Admin123!</li>
            <li><strong>Koordinator:</strong> koordinator@karyaakses.test / Koord123!</li>
            <li><strong>Reviewer:</strong> reviewer@karyaakses.test / Review123!</li>
            <li><strong>Mahasiswa:</strong> ayu@karyaakses.test / Mhs123!</li>
            <li><strong>Mahasiswa (Revisi):</strong> dimas@karyaakses.test / Mhs123!</li>
          </ul>
        </div>
      </div>
    </div>
    <?php
    renderLayout('Masuk', null, (string)ob_get_clean());
    exit;
}

// LOGOUT
if ($path === '/logout' && $method === 'POST') {
    verifyCsrf($_POST['csrf_token'] ?? null);
    $actor = currentActor($db);
    if ($actor) {
        logActivity($db, (int)$actor['id'], 'LOGOUT', 'Keluar dari sistem');
    }
    logoutUser($db);
    redirect('/login');
}

// DOWNLOAD DOKUMEN (terproteksi)
if (preg_match('#^/dokumen/(\d+)$#', $path, $m)) {
    $actor = requireAuth($db);
    $pendaftaranId = (int)$m[1];

    $stmt = $db->prepare('SELECT id, user_id, file_name, mime_type, file_data FROM pendaftaran WHERE id = ? LIMIT 1');
    $stmt->execute([$pendaftaranId]);
    $doc = $stmt->fetch();
    if (!$doc) {
        http_response_code(404);
        renderErrorPage(404, 'Dokumen tidak ditemukan.');
        exit;
    }

    // Admin & Reviewer boleh mengunduh semua. Mahasiswa hanya milik sendiri. Koordinator tidak diberi akses unduh.
    $allowed = in_array($actor['role'], ['admin', 'reviewer'], true)
        || ($actor['role'] === 'mahasiswa' && (int)$doc['user_id'] === (int)$actor['id']);
    if (!$allowed) {
        http_response_code(403);
        renderErrorPage(403, 'Anda tidak berhak mengunduh dokumen ini.');
        exit;
    }

    $data = is_resource($doc['file_data']) ? stream_get_contents($doc['file_data']) : $doc['file_data'];
    header('Content-Type: ' . $doc['mime_type']);
    header('Content-Disposition: attachment; filename="' . basename($doc['file_name']) . '"');
    header('Content-Length: ' . strlen((string)$data));
    echo $data;
    exit;
}

// ADMIN DASHBOARD
if ($path === '/admin') {
    $actor = requireAuth($db);
    requireRole($actor, 'admin');

    $counts = [];
    foreach (ROLES as $r) {
        $stmt = $db->prepare('SELECT COUNT(*) FROM users WHERE role = ?');
        $stmt->execute([$r]);
        $counts[$r] = (int)$stmt->fetchColumn();
    }
    $totalUsers = array_sum($counts);
    $totalApps = (int)$db->query('SELECT COUNT(*) FROM pendaftaran')->fetchColumn();
    $logs = $db->query('
        SELECT l.*, u.name AS actor_name
        FROM activity_logs l
        LEFT JOIN users u ON u.id = l.actor_id
        ORDER BY l.id DESC
        LIMIT 12
    ')->fetchAll();

    ob_start();
    ?>
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h1 class="h4 mb-0">Dasbor Admin</h1>
      <div class="d-flex gap-2">
        <a href="/admin/users/create" class="btn btn-dark btn-sm">+ Tambah Akun</a>
        <a href="/admin/users" class="btn btn-outline-dark btn-sm">Kelola Akun</a>
      </div>
    </div>

    <div class="row g-3 mb-4">
      <div class="col-6 col-md-3">
        <div class="card p-3">
          <div class="text-muted small">Total Akun</div>
          <div class="stat-value"><?= $totalUsers ?></div>
        </div>
      </div>
      <div class="col-6 col-md-3">
        <div class="card p-3">
          <div class="text-muted small">Admin / Staf</div>
          <div class="stat-value"><?= $counts['admin'] + $counts['koordinator'] + $counts['reviewer'] ?></div>
        </div>
      </div>
      <div class="col-6 col-md-3">
        <div class="card p-3">
          <div class="text-muted small">Mahasiswa</div>
          <div class="stat-value"><?= $counts['mahasiswa'] ?></div>
        </div>
      </div>
      <div class="col-6 col-md-3">
        <div class="card p-3">
          <div class="text-muted small">Pendaftaran Masuk</div>
          <div class="stat-value"><?= $totalApps ?></div>
        </div>
      </div>
    </div>

    <div class="card p-3">
      <h2 class="h6 mb-3">Aktivitas Terbaru</h2>
      <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
          <thead>
            <tr><th>Waktu</th><th>Aktor</th><th>Aksi</th><th>Detail</th></tr>
          </thead>
          <tbody>
          <?php foreach ($logs as $l): ?>
            <tr>
              <td class="text-muted small"><?= e($l['created_at']) ?></td>
              <td><?= e($l['actor_name'] ?? 'Sistem') ?></td>
              <td><span class="badge text-bg-light border"><?= e($l['action']) ?></span></td>
              <td><?= e($l['detail']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php
    renderLayout('Dasbor Admin', $actor, (string)ob_get_clean());
    exit;
}

// ADMIN: DAFTAR USER (search, role filter, pagination 12/halaman)
if ($path === '/admin/users') {
    $actor = requireAuth($db);
    requireRole($actor, 'admin');

    $q = trim((string)($_GET['q'] ?? ''));
    $roleFilter = trim((string)($_GET['role'] ?? ''));
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = 12;

    $where = [];
    $params = [];
    if ($q !== '') {
        if (ctype_digit($q)) {
            $where[] = '(id = ? OR name LIKE ? OR email LIKE ?)';
            $params[] = (int)$q;
            $params[] = "%$q%";
            $params[] = "%$q%";
        } else {
            $where[] = '(name LIKE ? OR email LIKE ?)';
            $params[] = "%$q%";
            $params[] = "%$q%";
        }
    }
    if (in_array($roleFilter, ROLES, true)) {
        $where[] = 'role = ?';
        $params[] = $roleFilter;
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
    $countStmt = $db->prepare("SELECT COUNT(*) FROM users $whereSql");
    $countStmt->execute($params);
    $totalRows = (int)$countStmt->fetchColumn();
    $totalPages = max(1, (int)ceil($totalRows / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $listStmt = $db->prepare("SELECT id, name, email, role, created_at FROM users $whereSql ORDER BY id DESC LIMIT $perPage OFFSET $offset");
    $listStmt->execute($params);
    $users = $listStmt->fetchAll();

    ob_start();
    ?>
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h1 class="h4 mb-0">Manajemen Akun</h1>
      <a href="/admin/users/create" class="btn btn-dark btn-sm">+ Tambah Akun</a>
    </div>

    <form method="get" action="/admin/users" class="card p-3 mb-3">
      <div class="row g-2 align-items-end">
        <div class="col-md-5">
          <label class="form-label small mb-1">Cari Nama, Email, atau ID</label>
          <input type="text" name="q" value="<?= e($q) ?>" class="form-control form-control-sm" placeholder="Contoh: ayu atau 4">
        </div>
        <div class="col-md-3">
          <label class="form-label small mb-1">Filter Peran</label>
          <select name="role" class="form-select form-select-sm">
            <option value="">Semua peran</option>
            <?php foreach (ROLES as $r): ?>
              <option value="<?= e($r) ?>" <?= $roleFilter === $r ? 'selected' : '' ?>><?= e(ROLE_LABELS[$r]) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4 d-flex gap-2">
          <button type="submit" class="btn btn-dark btn-sm">Terapkan</button>
          <a href="/admin/users" class="btn btn-outline-secondary btn-sm">Reset</a>
        </div>
      </div>
    </form>

    <div class="card p-3">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead>
            <tr><th>ID</th><th>Nama</th><th>Email</th><th>Peran</th><th>Dibuat</th><th class="text-end">Tindakan</th></tr>
          </thead>
          <tbody>
          <?php if (!$users): ?>
            <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada akun yang cocok.</td></tr>
          <?php else: foreach ($users as $u): ?>
            <tr>
              <td>#<?= (int)$u['id'] ?></td>
              <td class="fw-semibold"><?= e($u['name']) ?></td>
              <td><?= e($u['email']) ?></td>
              <td><span class="badge badge-role-<?= e($u['role']) ?>"><?= e(ROLE_LABELS[$u['role']] ?? $u['role']) ?></span></td>
              <td class="small text-muted"><?= e($u['created_at']) ?></td>
              <td class="text-end">
                <a href="/admin/users/<?= (int)$u['id'] ?>/edit" class="btn btn-outline-primary btn-sm">Edit</a>
                <form method="post" action="/admin/users/<?= (int)$u['id'] ?>/delete" class="d-inline" onsubmit="return confirm('Yakin ingin menghapus akun <?= e($u['name']) ?>?');">
                  <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                  <button type="submit" class="btn btn-outline-danger btn-sm">Hapus</button>
                </form>
              </td>
            </tr>
          <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
      <?php if ($totalPages > 1): ?>
      <nav class="mt-3">
        <ul class="pagination pagination-sm mb-0 justify-content-end">
          <?php for ($i = 1; $i <= $totalPages; $i++): ?>
            <li class="page-item <?= $i === $page ? 'active' : '' ?>">
              <a class="page-link" href="/admin/users?<?= e(http_build_query(['q' => $q, 'role' => $roleFilter, 'page' => $i])) ?>"><?= $i ?></a>
            </li>
          <?php endfor; ?>
        </ul>
      </nav>
      <?php endif; ?>
    </div>
    <?php
    renderLayout('Manajemen Akun', $actor, (string)ob_get_clean());
    exit;
}

// ADMIN: TAMBAH USER
if ($path === '/admin/users/create') {
    $actor = requireAuth($db);
    requireRole($actor, 'admin');

    $error = '';
    $old = ['name' => '', 'email' => '', 'role' => 'mahasiswa'];
    if ($method === 'POST') {
        verifyCsrf($_POST['csrf_token'] ?? null);
        $name = trim((string)($_POST['name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $role = trim((string)($_POST['role'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $old = ['name' => $name, 'email' => $email, 'role' => $role];

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($role, ROLES, true) || strlen($password) < 6) {
            $error = 'Pastikan nama terisi, email valid, peran sesuai, dan kata sandi minimal 6 karakter.';
        } else {
            $check = $db->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $check->execute([$email]);
            if ($check->fetch()) {
                $error = 'Email sudah digunakan akun lain.';
            } else {
                $stmt = $db->prepare('INSERT INTO users (name, email, password_hash, role, auth_version) VALUES (?, ?, ?, ?, 1)');
                $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role]);
                logActivity($db, (int)$actor['id'], 'CREATE_USER', "Menambah akun $email ($role)");
                setFlash('success', 'Akun berhasil ditambahkan.');
                redirect('/admin/users');
            }
        }
    }

    ob_start();
    ?>
    <div class="row justify-content-center">
      <div class="col-md-6">
        <div class="card p-4">
          <h1 class="h5 mb-3">Tambah Akun Baru</h1>
          <?php if ($error !== ''): ?><div class="alert alert-danger py-2"><?= e($error) ?></div><?php endif; ?>
          <form method="post" action="/admin/users/create">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <div class="mb-3">
              <label class="form-label">Nama Lengkap</label>
              <input type="text" name="name" class="form-control" value="<?= e($old['name']) ?>" required>
            </div>
            <div class="mb-3">
              <label class="form-label">Email</label>
              <input type="email" name="email" class="form-control" value="<?= e($old['email']) ?>" required>
            </div>
            <div class="mb-3">
              <label class="form-label">Peran</label>
              <select name="role" class="form-select" required>
                <?php foreach (ROLES as $r): ?>
                  <option value="<?= e($r) ?>" <?= $old['role'] === $r ? 'selected' : '' ?>><?= e(ROLE_LABELS[$r]) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="mb-3">
              <label class="form-label">Kata Sandi (min. 6 karakter)</label>
              <input type="password" name="password" class="form-control" minlength="6" required>
            </div>
            <div class="d-flex gap-2">
              <button type="submit" class="btn btn-dark">Simpan</button>
              <a href="/admin/users" class="btn btn-outline-secondary">Batal</a>
            </div>
          </form>
        </div>
      </div>
    </div>
    <?php
    renderLayout('Tambah Akun', $actor, (string)ob_get_clean());
    exit;
}

// ADMIN: EDIT USER
if (preg_match('#^/admin/users/(\d+)/edit$#', $path, $m)) {
    $actor = requireAuth($db);
    requireRole($actor, 'admin');
    $userId = (int)$m[1];

    $stmt = $db->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $target = $stmt->fetch();
    if (!$target) {
        http_response_code(404);
        renderErrorPage(404, 'Akun tidak ditemukan.');
        exit;
    }

    $error = '';
    if ($method === 'POST') {
        verifyCsrf($_POST['csrf_token'] ?? null);
        $name = trim((string)($_POST['name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $role = trim((string)($_POST['role'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($role, ROLES, true)) {
            $error = 'Nama, email, dan peran harus valid.';
        } elseif ($password !== '' && strlen($password) < 6) {
            $error = 'Kata sandi baru minimal 6 karakter.';
        } else {
            $check = $db->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
            $check->execute([$email, $userId]);
            if ($check->fetch()) {
                $error = 'Email sudah dipakai oleh akun lain.';
            } elseif ($target['role'] === 'admin' && $role !== 'admin') {
                $adminCount = (int)$db->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
                if ($adminCount <= 1) {
                    $error = 'Tidak dapat mengubah peran Admin terakhir.';
                }
            }
        }

        if ($error === '') {
            $securityChanged = ($email !== $target['email']) || ($role !== $target['role']) || ($password !== '');
            $newHash = $password !== '' ? password_hash($password, PASSWORD_DEFAULT) : $target['password_hash'];
            $newVersion = (int)$target['auth_version'] + ($securityChanged ? 1 : 0);

            $db->beginTransaction();
            $upd = $db->prepare('UPDATE users SET name = ?, email = ?, role = ?, password_hash = ?, auth_version = ? WHERE id = ?');
            $upd->execute([$name, $email, $role, $newHash, $newVersion, $userId]);
            logActivity($db, (int)$actor['id'], 'UPDATE_USER', "Memperbarui akun #$userId ($email)" . ($securityChanged ? ' [sesi lama dicabut]' : ''));
            $db->commit();

            setFlash('success', 'Akun berhasil diperbarui.' . ($securityChanged ? ' Sesi lama akun tersebut telah dicabut.' : ''));
            redirect('/admin/users');
        }
    }

    ob_start();
    ?>
    <div class="row justify-content-center">
      <div class="col-md-6">
        <div class="card p-4">
          <h1 class="h5 mb-3">Edit Akun #<?= $userId ?></h1>
          <?php if ($error !== ''): ?><div class="alert alert-danger py-2"><?= e($error) ?></div><?php endif; ?>
          <form method="post" action="/admin/users/<?= $userId ?>/edit">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <div class="mb-3">
              <label class="form-label">Nama Lengkap</label>
              <input type="text" name="name" class="form-control" value="<?= e($target['name']) ?>" required>
            </div>
            <div class="mb-3">
              <label class="form-label">Email</label>
              <input type="email" name="email" class="form-control" value="<?= e($target['email']) ?>" required>
            </div>
            <div class="mb-3">
              <label class="form-label">Peran</label>
              <select name="role" class="form-select" required>
                <?php foreach (ROLES as $r): ?>
                  <option value="<?= e($r) ?>" <?= $target['role'] === $r ? 'selected' : '' ?>><?= e(ROLE_LABELS[$r]) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="mb-3">
              <label class="form-label">Kata Sandi Baru (kosongkan jika tidak diubah)</label>
              <input type="password" name="password" class="form-control" minlength="6">
            </div>
            <div class="d-flex gap-2">
              <button type="submit" class="btn btn-dark">Simpan Perubahan</button>
              <a href="/admin/users" class="btn btn-outline-secondary">Kembali</a>
            </div>
          </form>
        </div>
      </div>
    </div>
    <?php
    renderLayout('Edit Akun', $actor, (string)ob_get_clean());
    exit;
}

// ADMIN: HAPUS USER
if (preg_match('#^/admin/users/(\d+)/delete$#', $path, $m) && $method === 'POST') {
    $actor = requireAuth($db);
    requireRole($actor, 'admin');
    verifyCsrf($_POST['csrf_token'] ?? null);
    $userId = (int)$m[1];

    if ($userId === (int)$actor['id']) {
        setFlash('warning', 'Tidak dapat menghapus akun yang sedang Anda gunakan.');
        redirect('/admin/users');
    }

    $db->beginTransaction();
    $stmt = $db->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $target = $stmt->fetch();
    if (!$target) {
        $db->rollBack();
        setFlash('danger', 'Akun tidak ditemukan.');
        redirect('/admin/users');
    }

    if ($target['role'] === 'admin') {
        $adminCount = (int)$db->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
        if ($adminCount <= 1) {
            $db->rollBack();
            setFlash('warning', 'Tidak dapat menghapus Admin terakhir.');
            redirect('/admin/users');
        }
    }

    $hasApp = $db->prepare('SELECT COUNT(*) FROM pendaftaran WHERE user_id = ?');
    $hasApp->execute([$userId]);
    if ((int)$hasApp->fetchColumn() > 0) {
        $db->rollBack();
        setFlash('warning', 'Akun memiliki riwayat pendaftaran dan dilindungi oleh ON DELETE RESTRICT.');
        redirect('/admin/users');
    }

    $db->prepare('DELETE FROM mahasiswa WHERE user_id = ?')->execute([$userId]);
    $db->prepare('DELETE FROM users WHERE id = ?')->execute([$userId]);
    logActivity($db, (int)$actor['id'], 'DELETE_USER', "Menghapus akun #$userId ({$target['email']})");
    $db->commit();

    setFlash('success', 'Akun berhasil dihapus.');
    redirect('/admin/users');
}

// ADMIN: SEMUA PENDAFTARAN
if ($path === '/admin/pendaftaran') {
    $actor = requireAuth($db);
    requireRole($actor, 'admin');

    $rows = $db->query('
        SELECT p.id, p.skema, p.file_name, p.status, p.catatan, p.updated_at,
               u.name, u.email, m.nim, m.phone
        FROM pendaftaran p
        JOIN users u ON u.id = p.user_id
        LEFT JOIN mahasiswa m ON m.user_id = p.user_id
        ORDER BY p.id DESC
    ')->fetchAll();

    ob_start();
    ?>
    <h1 class="h4 mb-3">Data & Dokumen Pendaftaran</h1>
    <div class="card p-3">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead>
            <tr><th>Mahasiswa</th><th>NIM / HP</th><th>Skema</th><th>Status</th><th>Dokumen</th></tr>
          </thead>
          <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td><div class="fw-semibold"><?= e($r['name']) ?></div><div class="small text-muted"><?= e($r['email']) ?></div></td>
              <td><div><?= e($r['nim'] ?? '-') ?></div><div class="small text-muted"><?= e($r['phone'] ?? '-') ?></div></td>
              <td><?= e($r['skema']) ?></td>
              <td><?= statusBadge($r['status']) ?></td>
              <td><a href="/dokumen/<?= (int)$r['id'] ?>" class="btn btn-outline-dark btn-sm">Unduh</a></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php
    renderLayout('Data Pendaftaran', $actor, (string)ob_get_clean());
    exit;
}

// KOORDINATOR: PEMANTAUAN TERBATAS
if ($path === '/koordinator') {
    $actor = requireAuth($db);
    requireRole($actor, 'koordinator');

    $statusFilter = trim((string)($_GET['status'] ?? ''));
    $params = [];
    $sql = '
        SELECT u.name, m.nim, p.skema, p.status, p.updated_at
        FROM pendaftaran p
        JOIN users u ON u.id = p.user_id
        LEFT JOIN mahasiswa m ON m.user_id = p.user_id
    ';
    if (in_array($statusFilter, ['Menunggu', 'Terverifikasi', 'Perlu revisi'], true)) {
        $sql .= ' WHERE p.status = ?';
        $params[] = $statusFilter;
    }
    $sql .= ' ORDER BY p.id DESC';
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    ob_start();
    ?>
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h1 class="h4 mb-0">Pemantauan Seleksi (Koordinator)</h1>
      <form method="get" class="d-flex gap-2">
        <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
          <option value="">Semua status</option>
          <?php foreach (['Menunggu', 'Terverifikasi', 'Perlu revisi'] as $st): ?>
            <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
          <?php endforeach; ?>
        </select>
      </form>
    </div>
    <div class="card p-3">
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead><tr><th>Nama Mahasiswa</th><th>NIM</th><th>Skema</th><th>Status</th><th>Diperbarui</th></tr></thead>
          <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="fw-semibold"><?= e($r['name']) ?></td>
              <td><?= e($r['nim'] ?? '-') ?></td>
              <td><?= e($r['skema']) ?></td>
              <td><?= statusBadge($r['status']) ?></td>
              <td class="small text-muted"><?= e($r['updated_at']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php
    renderLayout('Pemantauan Koordinator', $actor, (string)ob_get_clean());
    exit;
}

// REVIEWER: ANTREAN & VERIFIKASI
if ($path === '/reviewer') {
    $actor = requireAuth($db);
    requireRole($actor, 'reviewer');

    if ($method === 'POST') {
        verifyCsrf($_POST['csrf_token'] ?? null);
        $appId = (int)($_POST['id'] ?? 0);
        $status = trim((string)($_POST['status'] ?? ''));
        $catatan = trim((string)($_POST['catatan'] ?? ''));
        if (in_array($status, ['Terverifikasi', 'Perlu revisi'], true)) {
            $upd = $db->prepare('UPDATE pendaftaran SET status = ?, catatan = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
            $upd->execute([$status, $catatan !== '' ? $catatan : null, $appId]);
            logActivity($db, (int)$actor['id'], 'VERIFY', "Pendaftaran #$appId -> $status");
            setFlash('success', "Keputusan verifikasi untuk #$appId disimpan.");
        }
        redirect('/reviewer');
    }

    $rows = $db->query('
        SELECT p.id, p.skema, p.file_name, p.status, p.catatan, u.name, m.nim
        FROM pendaftaran p
        JOIN users u ON u.id = p.user_id
        LEFT JOIN mahasiswa m ON m.user_id = p.user_id
        ORDER BY p.id DESC
    ')->fetchAll();

    ob_start();
    ?>
    <h1 class="h4 mb-3">Antrean Verifikasi (Reviewer)</h1>
    <?php foreach ($rows as $r): ?>
      <div class="card p-3 mb-3">
        <div class="d-flex justify-content-between align-items-start mb-2">
          <div>
            <div class="fw-semibold"><?= e($r['name']) ?> <span class="text-muted fw-normal small">(NIM: <?= e($r['nim'] ?? '-') ?>)</span></div>
            <div class="small text-muted"><?= e($r['skema']) ?></div>
          </div>
          <div class="d-flex align-items-center gap-2">
            <?= statusBadge($r['status']) ?>
            <a href="/dokumen/<?= (int)$r['id'] ?>" class="btn btn-outline-dark btn-sm">Unduh Berkas</a>
          </div>
        </div>
        <form method="post" action="/reviewer" class="row g-2 align-items-end">
          <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
          <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
          <div class="col-md-3">
            <label class="form-label small mb-1">Keputusan</label>
            <select name="status" class="form-select form-select-sm" required>
              <option value="Terverifikasi" <?= $r['status'] === 'Terverifikasi' ? 'selected' : '' ?>>Terverifikasi</option>
              <option value="Perlu revisi" <?= $r['status'] === 'Perlu revisi' ? 'selected' : '' ?>>Perlu revisi</option>
            </select>
          </div>
          <div class="col-md-7">
            <label class="form-label small mb-1">Catatan Reviewer</label>
            <input type="text" name="catatan" class="form-control form-control-sm" value="<?= e($r['catatan'] ?? '') ?>" placeholder="Tulis catatan jika perlu revisi...">
          </div>
          <div class="col-md-2">
            <button type="submit" class="btn btn-dark btn-sm w-100">Simpan</button>
          </div>
        </form>
      </div>
    <?php endforeach; ?>
    <?php
    renderLayout('Antrean Reviewer', $actor, (string)ob_get_clean());
    exit;
}

// MAHASISWA: PENDAFTARAN MANDIRI & REVISI BERKAS
if ($path === '/mahasiswa') {
    $actor = requireAuth($db);
    requireRole($actor, 'mahasiswa');

    $mhsStmt = $db->prepare('SELECT * FROM mahasiswa WHERE user_id = ? LIMIT 1');
    $mhsStmt->execute([(int)$actor['id']]);
    $mhs = $mhsStmt->fetch();

    $appStmt = $db->prepare('SELECT * FROM pendaftaran WHERE user_id = ? LIMIT 1');
    $appStmt->execute([(int)$actor['id']]);
    $app = $appStmt->fetch();

    $error = '';
    if ($method === 'POST') {
        verifyCsrf($_POST['csrf_token'] ?? null);
        $nim = trim((string)($_POST['nim'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $skema = trim((string)($_POST['skema'] ?? ''));

        if ($nim === '' || $phone === '' || !in_array($skema, SKEMA_LIST, true)) {
            $error = 'NIM, nomor telepon, dan pilihan skema beasiswa wajib diisi.';
        } else {
            $hasFile = !empty($_FILES['dokumen']['name']) && $_FILES['dokumen']['error'] === UPLOAD_ERR_OK;
            $fileName = $app['file_name'] ?? '';
            $mimeType = $app['mime_type'] ?? '';
            $fileData = $app['file_data'] ?? null;

            if ($hasFile) {
                $size = (int)$_FILES['dokumen']['size'];
                if ($size > MAX_UPLOAD_BYTES) {
                    $error = 'Ukuran berkas melebihi batas 1 MB.';
                } else {
                    $tmpPath = $_FILES['dokumen']['tmp_name'];
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $detected = $finfo->file($tmpPath) ?: '';
                    $allowedMimes = ['application/pdf', 'image/jpeg', 'image/png'];
                    if (!in_array($detected, $allowedMimes, true)) {
                        $error = 'Format berkas harus PDF, JPG, atau PNG.';
                    } else {
                        $fileName = basename((string)$_FILES['dokumen']['name']);
                        $mimeType = $detected;
                        $fileData = file_get_contents($tmpPath);
                    }
                }
            } elseif (!$app) {
                $error = 'Harap unggah dokumen pendukung (PDF, JPG, atau PNG, maks. 1 MB).';
            }

            if ($error === '') {
                $db->beginTransaction();
                if ($mhs) {
                    $db->prepare('UPDATE mahasiswa SET nim = ?, phone = ? WHERE user_id = ?')
                        ->execute([$nim, $phone, (int)$actor['id']]);
                } else {
                    $db->prepare('INSERT INTO mahasiswa (user_id, nim, phone) VALUES (?, ?, ?)')
                        ->execute([(int)$actor['id'], $nim, $phone]);
                }

                if ($app) {
                    $db->prepare("UPDATE pendaftaran SET skema = ?, file_name = ?, mime_type = ?, file_data = ?, status = 'Menunggu', updated_at = CURRENT_TIMESTAMP WHERE id = ?")
                        ->execute([$skema, $fileName, $mimeType, $fileData, (int)$app['id']]);
                    logActivity($db, (int)$actor['id'], 'RESUBMIT', 'Memperbarui pendaftaran/revisi berkas.');
                } else {
                    $db->prepare("INSERT INTO pendaftaran (user_id, skema, file_name, mime_type, file_data, status) VALUES (?, ?, ?, ?, ?, 'Menunggu')")
                        ->execute([(int)$actor['id'], $skema, $fileName, $mimeType, $fileData]);
                    logActivity($db, (int)$actor['id'], 'SUBMIT', 'Mengirim pendaftaran beasiswa baru.');
                }
                $db->commit();
                setFlash('success', 'Pendaftaran berhasil disimpan dan masuk antrean verifikasi.');
                redirect('/mahasiswa');
            }
        }
    }

    ob_start();
    ?>
    <h1 class="h4 mb-3">Pendaftaran Beasiswa Saya</h1>
    <?php if ($app): ?>
      <div class="card p-3 mb-3">
        <div class="d-flex justify-content-between align-items-center">
          <div>
            <div class="small text-muted">Status saat ini:</div>
            <div class="mt-1"><?= statusBadge($app['status']) ?></div>
          </div>
          <a href="/dokumen/<?= (int)$app['id'] ?>" class="btn btn-outline-dark btn-sm">Unduh Berkas Saat Ini</a>
        </div>
        <?php if (!empty($app['catatan'])): ?>
          <div class="alert alert-warning mt-3 mb-0 py-2 small">
            <strong>Catatan Reviewer:</strong> <?= e($app['catatan']) ?>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <div class="card p-4">
      <?php if ($error !== ''): ?><div class="alert alert-danger py-2"><?= e($error) ?></div><?php endif; ?>
      <form method="post" action="/mahasiswa" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">NIM</label>
            <input type="text" name="nim" class="form-control" value="<?= e($mhs['nim'] ?? '') ?>" required>
          </div>
          <div class="col-md-6">
            <label class="form-label">Nomor Telepon</label>
            <input type="text" name="phone" class="form-control" value="<?= e($mhs['phone'] ?? '') ?>" required>
          </div>
          <div class="col-12">
            <label class="form-label">Skema Beasiswa</label>
            <select name="skema" class="form-select" required>
              <?php foreach (SKEMA_LIST as $sk): ?>
                <option value="<?= e($sk) ?>" <?= ($app['skema'] ?? '') === $sk ? 'selected' : '' ?>><?= e($sk) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label">Dokumen Pendukung (PDF / JPG / PNG, maks. 1 MB)</label>
            <input type="file" name="dokumen" class="form-control" accept=".pdf,.jpg,.jpeg,.png" <?= $app ? '' : 'required' ?>>
          </div>
        </div>
        <button type="submit" class="btn btn-dark mt-4"><?= $app ? 'Kirim Ulang / Perbarui Pendaftaran' : 'Kirim Pendaftaran' ?></button>
      </form>
    </div>
    <?php
    renderLayout('Pendaftaran Saya', $actor, (string)ob_get_clean());
    exit;
}

http_response_code(404);
renderErrorPage(404, 'Halaman yang Anda cari tidak tersedia.');
