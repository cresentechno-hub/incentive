<!doctype html>
<html lang="en" data-bs-theme="light">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= isset($pageTitle) ? e($pageTitle) . ' — ' : '' ?><?= APP_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-icons/1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
  :root {
    --bs-font-sans-serif: 'Inter', sans-serif;
    --sidebar-w: 240px;
    --topbar-h: 56px;
  }
  body { font-family: var(--bs-font-sans-serif); background: #f8f9fb; }

  /* ── Sidebar ─────────────────────────── */
  #sidebar {
    width: var(--sidebar-w);
    min-height: 100vh;
    background: #1a1f2e;
    color: #adb5bd;
    position: fixed;
    top: 0; left: 0;
    display: flex;
    flex-direction: column;
    z-index: 1040;
    transition: transform .25s ease;
  }
  #sidebar .brand {
    height: var(--topbar-h);
    display: flex;
    align-items: center;
    padding: 0 1.25rem;
    color: #fff;
    font-weight: 700;
    font-size: 1rem;
    border-bottom: 1px solid rgba(255,255,255,.07);
    text-decoration: none;
  }
  #sidebar .brand i { font-size: 1.4rem; margin-right: .6rem; color: #7c5cfc; }
  #sidebar .nav-label {
    font-size: .68rem;
    letter-spacing: .08em;
    text-transform: uppercase;
    color: #6c757d;
    padding: 1rem 1.25rem .25rem;
  }
  #sidebar .nav-link {
    color: #adb5bd;
    padding: .45rem 1.25rem;
    border-radius: .375rem;
    margin: .1rem .5rem;
    font-size: .875rem;
    display: flex;
    align-items: center;
    gap: .55rem;
    transition: background .15s, color .15s;
  }
  #sidebar .nav-link:hover, #sidebar .nav-link.active {
    background: rgba(124,92,252,.18);
    color: #c5b8fd;
  }
  #sidebar .nav-link i { font-size: 1rem; width: 1.1rem; text-align: center; }
  #sidebar .sidebar-footer {
    margin-top: auto;
    padding: 1rem 1.25rem;
    border-top: 1px solid rgba(255,255,255,.07);
    font-size: .8rem;
  }

  /* ── Main content ────────────────────── */
  #main { margin-left: var(--sidebar-w); min-height: 100vh; }
  #topbar {
    height: var(--topbar-h);
    background: #fff;
    border-bottom: 1px solid #e9ecef;
    display: flex;
    align-items: center;
    padding: 0 1.5rem;
    position: sticky;
    top: 0;
    z-index: 1030;
  }
  .page-content { padding: 1.75rem 1.5rem; }

  /* ── Cards ───────────────────────────── */
  .stat-card { border: none; border-radius: .75rem; padding: 1.25rem 1.5rem; }
  .stat-card .stat-icon {
    width: 48px; height: 48px;
    border-radius: .6rem;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.4rem;
    flex-shrink: 0;
  }
  .stat-card .stat-value { font-size: 1.6rem; font-weight: 700; line-height: 1.1; }
  .stat-card .stat-label { font-size: .78rem; color: #6c757d; margin-top: .15rem; }

  /* ── Tables ──────────────────────────── */
  .table { font-size: .875rem; }
  .table th { font-weight: 600; color: #495057; border-top: none; }
  .badge { font-size: .75rem; }

  /* ── Mobile menu ─────────────────────── */
  .menu-btn, .sidebar-close {
    display: none;
    align-items: center;
    justify-content: center;
    border: 0;
    touch-action: manipulation;
    -webkit-tap-highlight-color: transparent;
  }
  .menu-btn {
    width: 44px; height: 44px;
    margin-left: -.5rem; margin-right: .5rem;
    border-radius: .5rem;
    background: #7c5cfc; color: #fff;
    font-size: 1.6rem; line-height: 1;
  }
  .sidebar-close {
    position: absolute; top: 6px; right: 8px;
    width: 44px; height: 44px;
    background: transparent; color: #adb5bd;
    font-size: 1.5rem;
  }
  #sidebarBackdrop {
    display: none;
    position: fixed; inset: 0;
    background: rgba(0,0,0,.5);
    z-index: 1035;
  }

  /* ── Responsive sidebar ──────────────── */
  @media (max-width: 767.98px) {
    #sidebar {
      transform: translateX(-100%);
      height: 100vh; height: 100dvh;
      min-height: 0;
      overflow-y: auto;
      -webkit-overflow-scrolling: touch;
      box-shadow: none;
    }
    #sidebar.show { transform: translateX(0); box-shadow: 4px 0 24px rgba(0,0,0,.35); }
    #sidebar .brand { padding-right: 3.5rem; }
    #main { margin-left: 0; }
    #topbar { padding: 0 1rem; }
    .menu-btn, .sidebar-close { display: inline-flex; }
    #sidebarBackdrop.show { display: block; }
    body.menu-open { overflow: hidden; }
  }
</style>
</head>
<body>

<?php if (Auth::check()): ?>

<!-- ── Sidebar ──────────────────────────────────────── -->
<nav id="sidebar" aria-label="Main menu">
  <a class="brand" href="<?= url('dashboard') ?>">
    <i class="bi bi-graph-up-arrow"></i>
    <?= APP_NAME ?>
  </a>
  <button type="button" class="sidebar-close" id="sidebarClose" aria-label="Close menu">
    <i class="bi bi-x-lg"></i>
  </button>

  <div class="mt-2">
    <span class="nav-label">Main</span>
    <?php if (Auth::allowsAny('dashboard.own', 'dashboard.all')): ?>
    <a class="nav-link <?= str_contains($_SERVER['REQUEST_URI'], 'dashboard') || str_ends_with(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/') ? 'active' : '' ?>"
       href="<?= url('dashboard') ?>">
      <i class="bi bi-speedometer2"></i> Dashboard
    </a>
    <?php endif; ?>

    <?php if (Auth::allows('agents.view')): ?>
    <a class="nav-link <?= str_contains($_SERVER['REQUEST_URI'], '/agents') ? 'active' : '' ?>"
       href="<?= url('agents') ?>">
      <i class="bi bi-people"></i> Agents
    </a>
    <?php endif; ?>
    <?php if (Auth::allows('teams.view')): ?>
    <a class="nav-link <?= str_contains($_SERVER['REQUEST_URI'], '/teams') ? 'active' : '' ?>"
       href="<?= url('teams') ?>">
      <i class="bi bi-diagram-3"></i> Teams
    </a>
    <?php endif; ?>
    <?php if (Auth::isAdmin()): ?>
    <a class="nav-link <?= str_contains($_SERVER['REQUEST_URI'], '/roles') ? 'active' : '' ?>"
       href="<?= url('roles') ?>">
      <i class="bi bi-shield-lock"></i> Roles
    </a>
    <?php endif; ?>

    <?php if (Auth::allowsAny('deals.view_own', 'deals.view_all')): ?>
    <a class="nav-link <?= str_contains($_SERVER['REQUEST_URI'], '/deals') ? 'active' : '' ?>"
       href="<?= url('deals') ?>">
      <i class="bi bi-briefcase"></i> Deals
    </a>
    <?php endif; ?>

    <?php if (Auth::allows('quotations.view')): ?>
    <a class="nav-link <?= str_contains($_SERVER['REQUEST_URI'], '/quotations') ? 'active' : '' ?>"
       href="<?= url('quotations') ?>">
      <i class="bi bi-receipt"></i> Quotations
    </a>
    <?php endif; ?>

    <?php if (Auth::allowsAny('rules.view', 'review.view', 'calculate.run', 'ledger.own', 'ledger.all')): ?>
    <span class="nav-label">Incentives</span>
    <?php endif; ?>
    <?php if (Auth::allows('rules.view')): ?>
    <a class="nav-link <?= str_contains($_SERVER['REQUEST_URI'], 'incentives/rules') ? 'active' : '' ?>"
       href="<?= url('incentives/rules') ?>">
      <i class="bi bi-sliders"></i> Rules
    </a>
    <?php endif; ?>
    <?php if (Auth::allows('review.view')): ?>
    <a class="nav-link <?= str_contains($_SERVER['REQUEST_URI'], '/review') ? 'active' : '' ?>"
       href="<?= url('review') ?>">
      <i class="bi bi-clipboard-check"></i> Manager Review
    </a>
    <?php endif; ?>
    <?php if (Auth::allows('calculate.run')): ?>
    <a class="nav-link <?= str_contains($_SERVER['REQUEST_URI'], 'incentives/calculate') ? 'active' : '' ?>"
       href="<?= url('incentives/calculate') ?>">
      <i class="bi bi-calculator"></i> Calculate
    </a>
    <?php endif; ?>
    <?php if (Auth::allowsAny('ledger.own', 'ledger.all')): ?>
    <a class="nav-link <?= str_contains($_SERVER['REQUEST_URI'], 'incentives/ledger') ? 'active' : '' ?>"
       href="<?= url('incentives/ledger') ?>">
      <i class="bi bi-journal-text"></i> Ledger
    </a>
    <?php endif; ?>

    <?php if (Auth::allows('payouts.view')): ?>
    <span class="nav-label">Finance</span>
    <a class="nav-link <?= str_contains($_SERVER['REQUEST_URI'], '/payouts') ? 'active' : '' ?>"
       href="<?= url('payouts') ?>">
      <i class="bi bi-cash-stack"></i> Payouts
    </a>
    <?php endif; ?>

    <span class="nav-label">Support</span>
    <a class="nav-link <?= str_contains($_SERVER['REQUEST_URI'], '/help') ? 'active' : '' ?>"
       href="<?= url('help') ?>">
      <i class="bi bi-question-circle"></i> Help
    </a>
  </div>

  <div class="sidebar-footer">
    <div class="d-flex align-items-center gap-2">
      <div class="bg-secondary rounded-circle d-flex align-items-center justify-content-center"
           style="width:30px;height:30px;font-size:.8rem;color:#fff;flex-shrink:0">
        <?= strtoupper(substr(Auth::user()['name'] ?? 'U', 0, 1)) ?>
      </div>
      <div style="line-height:1.2">
        <div class="text-white" style="font-size:.8rem;font-weight:500"><?= e(Auth::user()['name'] ?? '') ?></div>
        <div style="font-size:.7rem;color:#6c757d"><?= e(Auth::role()) ?></div>
      </div>
    </div>
    <a href="<?= url('logout') ?>" class="btn btn-sm btn-outline-secondary mt-2 w-100">
      <i class="bi bi-box-arrow-right"></i> Logout
    </a>
  </div>
</nav>
<div id="sidebarBackdrop"></div>

<!-- ── Main wrapper ─────────────────────────────────── -->
<div id="main">
  <header id="topbar">
    <button type="button" class="menu-btn" id="sidebarToggle"
            aria-label="Open menu" aria-controls="sidebar" aria-expanded="false">
      <i class="bi bi-list"></i>
    </button>
    <span class="fw-semibold"><?= isset($pageTitle) ? e($pageTitle) : '' ?></span>
    <div class="ms-auto d-flex align-items-center gap-3 text-secondary" style="font-size:.85rem">
      <span><i class="bi bi-calendar3 me-1"></i><?= date('d M Y') ?></span>
    </div>
  </header>

  <!-- Flash messages -->
  <div class="px-4 pt-3">
  <?php foreach (['success','warning','danger','info'] as $t): ?>
    <?php foreach (Session::getFlash($t) as $msg): ?>
    <div class="alert alert-<?= $t ?> alert-dismissible fade show py-2" role="alert">
      <?= e($msg) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endforeach; ?>
  <?php endforeach; ?>
  </div>

  <div class="page-content">

<?php else: ?>
<!-- Login page — no sidebar wrapper needed; views/auth/login.php renders full page -->
<?php endif; ?>
