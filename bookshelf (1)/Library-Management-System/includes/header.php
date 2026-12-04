<?php
/**
 * Shared Page Header and Role-Based Navigation Bar
 */

declare(strict_types=1);

$currentUser = current_user();
$flashes = get_flashes();
$currentScript = basename($_SERVER['SCRIPT_NAME'] ?? '');
$currentUri = $_SERVER['REQUEST_URI'] ?? '';

$pageTitle = $pageTitle ?? 'BookShelf';
$libraryDisplayName = APP_NAME;
try {
    $pdoHeader = get_db_connection();
    if (function_exists('get_library_settings')) {
        $libSettingsHeader = get_library_settings($pdoHeader);
        $libraryDisplayName = $libSettingsHeader['library_name'] ?? APP_NAME;
    }
} catch (Throwable $e) {
    $libraryDisplayName = APP_NAME;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>
  <link rel="stylesheet" href="<?= e(url('assets/vendor/bootstrap/css/bootstrap.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(url('assets/vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body class="d-flex flex-column min-vh-100 bg-light-subtle">

<header>
  <nav class="navbar navbar-expand-lg navbar-dark bookshelf-navbar border-bottom" aria-label="Primary navigation">
    <div class="container">
      <a class="navbar-brand fw-semibold d-flex align-items-center gap-2" href="<?= e(url($currentUser ? dashboard_path_for_role($currentUser['role_name']) : 'index.php')) ?>">
        <i class="bi bi-journal-bookmark-fill" aria-hidden="true"></i>
        <span><?= e(APP_NAME) ?></span>
      </a>

      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar" aria-controls="mainNavbar" aria-expanded="false" aria-label="Toggle navigation">
        <span class="navbar-toggler-icon"></span>
      </button>

      <div class="collapse navbar-collapse" id="mainNavbar">
        <ul class="navbar-nav me-auto mb-2 mb-lg-0">
          <?php if (!$currentUser): ?>
            <li class="nav-item">
              <a class="nav-link <?= $currentScript === 'index.php' ? 'active' : '' ?>" href="<?= e(url('index.php')) ?>">
                <i class="bi bi-house-door me-1" aria-hidden="true"></i>Home
              </a>
            </li>
            <li class="nav-item">
              <a class="nav-link <?= $currentScript === 'catalog.php' ? 'active' : '' ?>" href="<?= e(url('catalog.php')) ?>">
                <i class="bi bi-search me-1" aria-hidden="true"></i>Catalogue
              </a>
            </li>
          <?php elseif ($currentUser['role_name'] === 'member'): ?>
            <li class="nav-item">
              <a class="nav-link <?= strpos($currentUri, '/member/dashboard.php') !== false ? 'active' : '' ?>" href="<?= e(url('member/dashboard.php')) ?>">
                <i class="bi bi-speedometer2 me-1" aria-hidden="true"></i>Dashboard
              </a>
            </li>
            <li class="nav-item">
              <a class="nav-link <?= $currentScript === 'catalog.php' || $currentScript === 'book-details.php' ? 'active' : '' ?>" href="<?= e(url('catalog.php')) ?>">
                <i class="bi bi-search me-1" aria-hidden="true"></i>Browse Books
              </a>
            </li>
            <li class="nav-item">
              <a class="nav-link <?= strpos($currentUri, '/member/loans.php') !== false ? 'active' : '' ?>" href="<?= e(url('member/loans.php')) ?>">
                <i class="bi bi-book me-1" aria-hidden="true"></i>My Loans
              </a>
            </li>
            <li class="nav-item">
              <a class="nav-link <?= strpos($currentUri, '/member/reservations.php') !== false ? 'active' : '' ?>" href="<?= e(url('member/reservations.php')) ?>">
                <i class="bi bi-bookmark-check me-1" aria-hidden="true"></i>Reservations
              </a>
            </li>
            <li class="nav-item">
              <a class="nav-link <?= strpos($currentUri, '/member/fines.php') !== false ? 'active' : '' ?>" href="<?= e(url('member/fines.php')) ?>">
                <i class="bi bi-cash-coin me-1" aria-hidden="true"></i>Fines
              </a>
            </li>
          <?php else: ?>
            <!-- Librarian & Admin Navigation -->
            <li class="nav-item">
              <a class="nav-link <?= strpos($currentUri, '/staff/dashboard.php') !== false ? 'active' : '' ?>" href="<?= e(url('staff/dashboard.php')) ?>">
                <i class="bi bi-speedometer2 me-1" aria-hidden="true"></i>Dashboard
              </a>
            </li>
            <li class="nav-item">
              <a class="nav-link <?= strpos($currentUri, '/staff/loans.php') !== false ? 'active' : '' ?>" href="<?= e(url('staff/loans.php')) ?>">
                <i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i>Circulation
              </a>
            </li>
            <li class="nav-item">
              <a class="nav-link <?= (strpos($currentUri, '/staff/books.php') !== false || strpos($currentUri, '/staff/book-copies.php') !== false) ? 'active' : '' ?>" href="<?= e(url('staff/books.php')) ?>">
                <i class="bi bi-bookshelf me-1" aria-hidden="true"></i>Books
              </a>
            </li>
            <li class="nav-item">
              <a class="nav-link <?= strpos($currentUri, '/staff/members.php') !== false ? 'active' : '' ?>" href="<?= e(url('staff/members.php')) ?>">
                <i class="bi bi-people me-1" aria-hidden="true"></i>Members
              </a>
            </li>
            <li class="nav-item">
              <a class="nav-link <?= strpos($currentUri, '/staff/reservations.php') !== false ? 'active' : '' ?>" href="<?= e(url('staff/reservations.php')) ?>">
                <i class="bi bi-bookmark-star me-1" aria-hidden="true"></i>Reservations
              </a>
            </li>
            <li class="nav-item">
              <a class="nav-link <?= strpos($currentUri, '/staff/fines.php') !== false ? 'active' : '' ?>" href="<?= e(url('staff/fines.php')) ?>">
                <i class="bi bi-receipt me-1" aria-hidden="true"></i>Fines
              </a>
            </li>
            <li class="nav-item">
              <a class="nav-link <?= strpos($currentUri, '/staff/reports.php') !== false ? 'active' : '' ?>" href="<?= e(url('staff/reports.php')) ?>">
                <i class="bi bi-bar-chart-line me-1" aria-hidden="true"></i>Reports
              </a>
            </li>
            <?php if ($currentUser['role_name'] === 'admin'): ?>
              <li class="nav-item dropdown">
                <a class="nav-link dropdown-toggle <?= strpos($currentUri, '/admin/') !== false ? 'active' : '' ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                  <i class="bi bi-shield-lock me-1" aria-hidden="true"></i>Admin
                </a>
                <ul class="dropdown-menu">
                  <li><a class="dropdown-item" href="<?= e(url('admin/librarians.php')) ?>"><i class="bi bi-person-badge me-2" aria-hidden="true"></i>Librarian Accounts</a></li>
                  <li><a class="dropdown-item" href="<?= e(url('admin/settings.php')) ?>"><i class="bi bi-sliders me-2" aria-hidden="true"></i>Library Rules & Settings</a></li>
                  <li><a class="dropdown-item" href="<?= e(url('admin/audit-log.php')) ?>"><i class="bi bi-journal-text me-2" aria-hidden="true"></i>Audit Log</a></li>
                </ul>
              </li>
            <?php endif; ?>
          <?php endif; ?>
        </ul>

        <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-2">
          <?php if ($currentUser): ?>
            <li class="nav-item">
              <a class="nav-link <?= $currentScript === 'catalog.php' ? 'active' : '' ?>" href="<?= e(url('catalog.php')) ?>">
                <i class="bi bi-search me-1" aria-hidden="true"></i>Catalogue
              </a>
            </li>
            <li class="nav-item dropdown">
              <a class="nav-link dropdown-toggle d-flex align-items-center gap-1" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-person-circle" aria-hidden="true"></i>
                <span><?= e($currentUser['full_name']) ?></span>
                <?php
                  $badgeLabel = $currentUser['role_name'] === 'member'
                      ? ucfirst($currentUser['member_type'] ?? 'member')
                      : ucfirst($currentUser['role_name']);
                  if (!empty($currentUser['department'])) {
                      $badgeLabel .= ' · ' . $currentUser['department'];
                  }
                ?>
                <span class="badge bg-light text-dark ms-1"><?= e($badgeLabel) ?></span>
              </a>
              <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item" href="<?= e(url('profile.php')) ?>"><i class="bi bi-person-gear me-2" aria-hidden="true"></i>My Profile</a></li>
                <li><hr class="dropdown-divider"></li>
                <li>
                  <form method="post" action="<?= e(url('logout.php')) ?>" class="px-3 py-1">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-outline-danger w-100">
                      <i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i>Sign Out
                    </button>
                  </form>
                </li>
              </ul>
            </li>
          <?php else: ?>
            <li class="nav-item">
              <a class="nav-link <?= ($currentScript === 'login.php' && (($_GET['type'] ?? 'student') === 'student')) ? 'active' : '' ?>" href="<?= e(url('login.php?type=student')) ?>">Student Login</a>
            </li>
            <li class="nav-item">
              <a class="nav-link <?= ($currentScript === 'login.php' && (($_GET['type'] ?? '') === 'teacher')) ? 'active' : '' ?>" href="<?= e(url('login.php?type=teacher')) ?>">Teacher Login</a>
            </li>
            <li class="nav-item">
              <a class="nav-link <?= ($currentScript === 'login.php' && (($_GET['type'] ?? '') === 'staff')) ? 'active' : '' ?>" href="<?= e(url('login.php?type=staff')) ?>">Staff Login</a>
            </li>
            <li class="nav-item">
              <a class="btn btn-sm btn-light fw-medium px-3" href="<?= e(url('register.php')) ?>">Register</a>
            </li>
          <?php endif; ?>
        </ul>
      </div>
    </div>
  </nav>
</header>

<main class="flex-grow-1 py-4">
  <div class="container">
    <?php foreach ($flashes as $flash): ?>
      <?php
        $alertType = $flash['type'] ?? 'info';
        $iconClass = match ($alertType) {
            'success' => 'bi-check-circle-fill',
            'danger'  => 'bi-exclamation-triangle-fill',
            'warning' => 'bi-exclamation-circle-fill',
            default   => 'bi-info-circle-fill',
        };
      ?>
      <div class="alert alert-<?= e($alertType) ?> alert-dismissible fade show d-flex align-items-center gap-2" role="alert">
        <i class="bi <?= e($iconClass) ?>" aria-hidden="true"></i>
        <div><?= e($flash['message']) ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
    <?php endforeach; ?>
