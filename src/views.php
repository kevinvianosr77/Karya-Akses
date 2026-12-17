<?php
declare(strict_types=1);

function renderLayout(string $title, ?array $actor, string $content): void {
    $flash = getFlash();
    $navLinks = '';
    if ($actor) {
        $role = $actor['role'];
        if ($role === 'admin') {
            $navLinks .= '<li class="nav-item"><a class="nav-link" href="/admin">Dasbor</a></li>';
            $navLinks .= '<li class="nav-item"><a class="nav-link" href="/admin/users">Manajemen Akun</a></li>';
            $navLinks .= '<li class="nav-item"><a class="nav-link" href="/admin/pendaftaran">Pendaftaran</a></li>';
        } elseif ($role === 'koordinator') {
            $navLinks .= '<li class="nav-item"><a class="nav-link" href="/koordinator">Pemantauan</a></li>';
        } elseif ($role === 'reviewer') {
            $navLinks .= '<li class="nav-item"><a class="nav-link" href="/reviewer">Antrean Verifikasi</a></li>';
        } elseif ($role === 'mahasiswa') {
            $navLinks .= '<li class="nav-item"><a class="nav-link" href="/mahasiswa">Pendaftaran Saya</a></li>';
        }
    }
    $csrf = e(csrfToken());
    ?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body { background: #f4f6fa; color: #1e293b; }
    .navbar-brand { font-weight: 700; letter-spacing: -0.3px; }
    .card { border: 1px solid #e2e8f0; border-radius: 0.75rem; box-shadow: 0 1px 2px rgba(15,23,42,.04); }
    .stat-value { font-size: 1.75rem; font-weight: 700; }
    .badge-role-admin { background: #dc2626; }
    .badge-role-koordinator { background: #2563eb; }
    .badge-role-reviewer { background: #7c3aed; }
    .badge-role-mahasiswa { background: #0d9488; }
  </style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark shadow-sm mb-4">
  <div class="container">
    <a class="navbar-brand" href="<?= $actor ? e(roleDashboardPath($actor['role'])) : '/login' ?>"><?= e(APP_NAME) ?></a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="navMenu">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <?= $navLinks ?>
      </ul>
      <?php if ($actor): ?>
        <div class="d-flex align-items-center gap-3 text-white">
          <div class="small text-end">
            <div class="fw-semibold"><?= e($actor['name']) ?></div>
            <div class="text-white-50"><?= e(ROLE_LABELS[$actor['role']] ?? $actor['role']) ?></div>
          </div>
          <form method="post" action="/logout" class="m-0">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <button class="btn btn-outline-light btn-sm" type="submit">Keluar</button>
          </form>
        </div>
      <?php endif; ?>
    </div>
  </div>
</nav>

<main class="container pb-5">
  <?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show" role="alert">
      <?= e($flash['message']) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php endif; ?>
  <?= $content ?>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php
}

function renderErrorPage(int $code, string $message): void {
    $actor = null;
    if (function_exists('getDb') && session_status() === PHP_SESSION_ACTIVE) {
        try {
            $actor = currentActor(getDb());
        } catch (Throwable) {
            $actor = null;
        }
    }
    $back = $actor ? roleDashboardPath($actor['role']) : '/login';
    ob_start();
    ?>
    <div class="row justify-content-center py-5">
      <div class="col-md-6">
        <div class="card p-4 text-center">
          <div class="display-4 fw-bold text-danger mb-2"><?= $code ?></div>
          <h1 class="h4 mb-2"><?= $code === 403 ? 'Akses ditolak' : 'Halaman tidak ditemukan' ?></h1>
          <p class="text-muted mb-4"><?= e($message) ?></p>
          <div><a class="btn btn-dark" href="<?= e($back) ?>">Kembali ke halaman utama</a></div>
        </div>
      </div>
    </div>
    <?php
    renderLayout("Error $code", $actor, (string)ob_get_clean());
}

function statusBadge(string $status): string {
    return match ($status) {
        'Terverifikasi' => '<span class="badge text-bg-success">Terverifikasi</span>',
        'Perlu revisi' => '<span class="badge text-bg-warning">Perlu revisi</span>',
        default => '<span class="badge text-bg-secondary">Menunggu</span>',
    };
}
