<?php
requireLogin();
$role  = $_SESSION['role'];
$uname = $_SESSION['name'];

$currentPage = basename($_SERVER['PHP_SELF']);
function isActive(string $page): string {
    global $currentPage;
    return $currentPage === $page ? 'class="active"' : '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>UNIMY Sports Club</title>
    <link rel="icon" type="image/png" href="../assets/unimy_logo.png">
    <style>
        *{margin:0;padding:0;box-sizing:border-box;}
        body{font-family:'Segoe UI',sans-serif;background:#f0f4f8;color:#1a202c;min-height:100vh;}

        /* ── Navbar ── */
        .navbar{background:linear-gradient(360deg,#1a3a5c,#0f2640);color:#fff;padding:0 20px;display:flex;align-items:center;justify-content:space-between;height:60px;box-shadow:0 2px 10px rgba(0,0,0,.35);position:sticky;top:0;z-index:200;}
        .brand{font-size:16px;font-weight:800;display:flex;align-items:center;gap:8px;white-space:nowrap;}
        .brand span{color:#c61f49;}
        .home-btn {color: inherit;text-decoration:none;}
        .logo-img {height:40px;width:auto;object-fit:contain;}
        .nav-links{display:flex;gap:2px;align-items:center;}
        .nav-links a{color:#cbd5e0;text-decoration:none;padding:8px 11px;border-radius:6px;font-size:13px;transition:all .15s;white-space:nowrap;}
        .nav-links a:hover,.nav-links a.active{background:rgba(255,255,255,.15);color:#fff;}
        .nav-user{display:flex;align-items:center;gap:8px;font-size:13px;}
        .badge-role{background:#f6c90e;color:#1a3a5c;padding:3px 9px;border-radius:12px;font-size:11px;font-weight:800;text-transform:uppercase;}
        .btn-darkmode{}
        .btn-logout{background:rgba(255,255,255,.1);color:#fff;border:1px solid rgba(255,255,255,.2);padding:5px 12px;border-radius:6px;font-size:12px;text-decoration:none;transition:all .2s;}
        .btn-logout:hover{background:#e53e3e;border-color:#e53e3e;}

        /* ── Hamburger ── */
        .hamburger{display:none;flex-direction:column;gap:5px;cursor:pointer;padding:6px;border:none;background:transparent;margin-left:8px;}
        .hamburger span{display:block;width:22px;height:2px;background:#fff;border-radius:2px;transition:all .3s;}
        .hamburger.open span:nth-child(1){transform:translateY(7px) rotate(45deg);}
        .hamburger.open span:nth-child(2){opacity:0;}
        .hamburger.open span:nth-child(3){transform:translateY(-7px) rotate(-45deg);}

        /* ── Mobile drawer ── */
        .mobile-menu{display:none;position:fixed;top:60px;left:0;right:0;bottom:0;background:#0f2640;z-index:199;overflow-y:auto;padding:12px;flex-direction:column;gap:3px;}
        .mobile-menu.open{display:flex;}
        .mobile-menu a{color:#cbd5e0;text-decoration:none;padding:13px 16px;border-radius:8px;font-size:15px;display:block;}
        .mobile-menu a:hover,.mobile-menu a.active{background:rgba(255,255,255,.12);color:#fff;}
        .mob-user{color:#f6c90e;font-size:13px;font-weight:700;padding:8px 16px;}
        .mob-divider{height:1px;background:rgba(255,255,255,.1);margin:6px 0;}
        .mob-logout{color:#fc8181 !important;}

        /* ── Layout ── */
        .main{padding:24px;max-width:1200px;margin:0 auto;}
        .page-title{font-size:22px;font-weight:800;color:#1a3a5c;margin-bottom:18px;padding-bottom:10px;border-bottom:3px solid #f6c90e;display:inline-block;}
        .card{background:#fff;border-radius:10px;padding:22px;box-shadow:0 2px 8px rgba(0,0,0,.06);margin-bottom:20px;}

        /* ── Buttons ── */
        .btn{padding:8px 18px;border-radius:6px;border:none;cursor:pointer;font-size:14px;font-weight:600;text-decoration:none;display:inline-block;transition:all .2s;}
        .btn-primary{background:#1a3a5c;color:#fff;}.btn-primary:hover{background:#0f2640;}
        .btn-success{background:#38a169;color:#fff;}.btn-success:hover{background:#2f855a;}
        .btn-danger{background:#e53e3e;color:#fff;}.btn-danger:hover{background:#c53030;}
        .btn-warning{background:#f6c90e;color:#1a3a5c;}.btn-warning:hover{background:#d4a800;}
        .btn-info{background:#3182ce;color:#fff;}.btn-info:hover{background:#2b6cb0;}
        .btn-sm{padding:4px 11px;font-size:12px;}

        /* ── Tables ── */
        .table-wrap{overflow-x:auto;-webkit-overflow-scrolling:touch;}
        table{width:100%;border-collapse:collapse;font-size:14px;min-width:480px;}
        th{background:#1a3a5c;color:#fff;padding:11px 14px;text-align:left;font-weight:600;font-size:13px;}
        td{padding:10px 14px;border-bottom:1px solid #e2e8f0;vertical-align:middle;}
        tr:last-child td{border-bottom:none;}
        tbody tr:hover td{background:#f7fafc;}

        /* ── Badges ── */
        .badge{padding:3px 10px;border-radius:12px;font-size:12px;font-weight:700;display:inline-block;}
        .badge-success{background:#c6f6d5;color:#276749;}
        .badge-warning{background:#fefcbf;color:#744210;}
        .badge-danger{background:#fed7d7;color:#742a2a;}
        .badge-info{background:#bee3f8;color:#2a4365;}

        /* ── Alerts ── */
        .alert{padding:12px 16px;border-radius:8px;margin-bottom:16px;font-size:14px;}
        .alert-success{background:#c6f6d5;color:#276749;border-left:4px solid #38a169;}
        .alert-error{background:#fed7d7;color:#742a2a;border-left:4px solid #e53e3e;}
        .alert-info{background:#bee3f8;color:#2a4365;border-left:4px solid #3182ce;}

        /* ── Forms ── */
        .form-group{margin-bottom:15px;}
        .form-group label{display:block;font-size:12px;font-weight:700;color:#4a5568;margin-bottom:4px;text-transform:uppercase;letter-spacing:.4px;}
        .form-group input,.form-group select,.form-group textarea{width:100%;padding:10px 12px;border:1.5px solid #cbd5e0;border-radius:6px;font-size:15px;transition:border .2s;}
        .form-group input:focus,.form-group select:focus,.form-group textarea:focus{outline:none;border-color:#1a3a5c;}

        /* ── Stats ── */
        .stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:14px;margin-bottom:20px;}
        .stat-card{background:#fff;border-radius:10px;padding:18px;box-shadow:0 2px 8px rgba(0,0,0,.06);border-left:4px solid #1a3a5c;}
        .stat-card.yellow{border-color:#f6c90e;}.stat-card.green{border-color:#38a169;}.stat-card.red{border-color:#e53e3e;}
        .stat-num{font-size:28px;font-weight:900;color:#1a3a5c;}
        .stat-lbl{font-size:12px;color:#718096;margin-top:4px;font-weight:600;}

        .grid-2{display:grid;grid-template-columns:1fr 1fr;gap:20px;}

        /* ── Mobile ── */
        @media(max-width:768px){
            .nav-links,.nav-user .uname,.badge-role,.btn-logout{display:none;}
            .hamburger{display:flex;}
            .main{padding:14px;}
            .grid-2{grid-template-columns:1fr;}
            .stats-grid{grid-template-columns:1fr 1fr;}
            .page-title{font-size:18px;}
            .card{padding:14px;}
            th,td{padding:8px 10px;}
            .btn{padding:9px 14px;}
        }
        @media(max-width:360px){
            .stats-grid{grid-template-columns:1fr;}
        }

        /* ── Dark Mode ── */
        body.dark-mode {
            background:#0f1923;
            color:#e2e8f0;
        }
        body.dark-mode .navbar {
            background:linear-gradient(360deg,#0a1628,#071020);
        }
        body.dark-mode .card {
            background:#1a2535;
            box-shadow:0 2px 8px rgba(0,0,0,.3);
        }
        body.dark-mode .page-title { color:#90cdf4; }
        body.dark-mode th { background:#0a1628; }
        body.dark-mode td { border-bottom-color:#2d3748; }
        body.dark-mode tbody tr:hover td { background:#1e2d40; }
        body.dark-mode .stat-card { background:#1a2535; }
        body.dark-mode .stat-num { color:#90cdf4; }
        body.dark-mode .stat-lbl { color:#a0aec0; }
        body.dark-mode .form-group input,
        body.dark-mode .form-group select,
        body.dark-mode .form-group textarea {
            background:#0f1923;
            border-color:#2d3748;
            color:#e2e8f0;
        }
        body.dark-mode .form-group label { color:#a0aec0; }
        body.dark-mode h3 { color:#90cdf4 !important; }
        body.dark-mode [style*="color:#1a3a5c"] { color:#90cdf4 !important; }
        body.dark-mode [style*="color:#4a5568"] { color:#a0aec0 !important; }
        body.dark-mode [style*="color:#718096"] { color:#718096 !important; }
        body.dark-mode [style*="background:#fff"] { background:#1a2535 !important; }
        body.dark-mode [style*="background:white"] { background:#1a2535 !important; }
        body.dark-mode [style*="border-bottom:1px solid #e2e8f0"] { border-bottom-color:#2d3748 !important; }
        body.dark-mode [style*="border:1px solid #e2e8f0"] { border-color:#2d3748 !important; }

        .dark-toggle {
            background: rgba(255,255,255,.1);
            border: 1px solid rgba(255,255,255,.2);
            color: #fff;
            padding: 5px 10px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            transition: all .2s;
            line-height: 1;
        }
        .dark-toggle:hover { background: rgba(255,255,255,.2); }
    </style>
</head>
<body>
<nav class="navbar">
    <a class="home-btn" href="dashboard.php"<?= isActive('dashboard.php') ?>>
        <div class="brand"><img src="../assets/unimy_logo.png" alt="unimy_logo.png" class="logo-img"><span>UNIMY</span> Sports Club</div>
    </a>

    <div class="nav-links">
        <a href="dashboard.php" <?= isActive('dashboard.php') ?>>Dashboard</a>
        <a href="profile.php"   <?= isActive('profile.php') ?>>Profile</a>
        
        <?php if ($role === 'student'): ?>
            <a href="events.php"          <?= isActive('events.php') ?>>Events</a>
            <a href="attendance_view.php" <?= isActive('attendance_view.php') ?>>Attendance</a>
            <a href="announcements.php"   <?= isActive('announcements.php') ?>>Announcements</a>
            <a href="clubs.php"           <?= isActive('clubs.php') ?>>Clubs</a>

        <?php elseif ($role === 'admin'): ?>
            <a href="members.php"         <?= isActive('members.php') ?>>Members</a>
            <a href="clubs.php"           <?= isActive('clubs.php') ?>>Clubs</a>
            <a href="events.php"          <?= isActive('events.php') ?>>Events</a>
            <a href="attendance.php"      <?= isActive('attendance.php') ?>>Attendance</a>
            <a href="announcements.php"   <?= isActive('announcements.php') ?>>Announcements</a>
            <a href="reports.php"         <?= isActive('reports.php') ?>>Reports</a>
        
        <?php elseif ($role === 'coach'): ?>
            <a href="members.php"         <?= isActive('members.php') ?>>Members</a>
            <a href="attendance.php"      <?= isActive('attendance.php') ?>>Attendance</a>
            <a href="clubs.php"           <?= isActive('clubs.php') ?>>Clubs</a>
        
        <?php elseif ($role === 'management'): ?>
            <a href="reports.php"         <?= isActive('reports.php') ?>>Reports</a>
            <a href="clubs.php"           <?= isActive('clubs.php') ?>>Clubs</a>
        <?php endif; ?>
    </div>

    <div class="nav-user">
        <span class="uname"><?= e($uname) ?></span>
        <span class="badge-role"><?= ucfirst($role) ?></span>
        <button class="dark-toggle" id="darkToggle" title="Toggle dark mode">🌙</button>
        <a href="logout.php" class="btn-logout">Logout</a>
        <button class="hamburger" id="hamburger" aria-label="Menu">
            <span></span><span></span><span></span>
        </button>
    </div>
</nav>

<!-- Mobile menu -->
<div class="mobile-menu" id="mobileMenu">
    <div class="mob-user">👤 <?= e($uname) ?> (<?= ucfirst($role) ?>)</div>
    <div class="mob-divider"></div>
    <a href="dashboard.php" <?= isActive('dashboard.php') ?>>🏠 Dashboard</a>
    <a href="profile.php"   <?= isActive('profile.php') ?>>👤 My Profile</a>
    <?php if ($role === 'student'): ?>
        <a href="events.php"          <?= isActive('events.php') ?>>📅 Events</a>
        <a href="attendance_view.php" <?= isActive('attendance_view.php') ?>>📋 Attendance</a>
        <a href="announcements.php"   <?= isActive('announcements.php') ?>>📢 Announcements</a>
        <a href="clubs.php"           <?= isActive('clubs.php') ?>>🏅 Clubs</a>
    <?php elseif ($role === 'admin'): ?>
        <a href="members.php"         <?= isActive('members.php') ?>>👥 Members</a>
        <a href="clubs.php"           <?= isActive('clubs.php') ?>>🏅 Clubs</a>
        <a href="events.php"          <?= isActive('events.php') ?>>📅 Events</a>
        <a href="attendance.php"      <?= isActive('attendance.php') ?>>📋 Attendance</a>
        <a href="announcements.php"   <?= isActive('announcements.php') ?>>📢 Announcements</a>
        <a href="reports.php"         <?= isActive('reports.php') ?>>📊 Reports</a>
    <?php elseif ($role === 'coach'): ?>
        <a href="members.php"         <?= isActive('members.php') ?>>👥 Members</a>
        <a href="attendance.php"      <?= isActive('attendance.php') ?>>📋 Attendance</a>
        <a href="clubs.php"           <?= isActive('clubs.php') ?>>🏅 Clubs</a>
    <?php elseif ($role === 'management'): ?>
        <a href="reports.php"         <?= isActive('reports.php') ?>>📊 Reports</a>
        <a href="clubs.php"           <?= isActive('clubs.php') ?>>🏅 Clubs</a>
    <?php endif; ?>
    <div class="mob-divider"></div>
    <a href="logout.php" class="mob-logout">🚪 Logout</a>
</div>

<script>
const ham = document.getElementById('hamburger');
const mob = document.getElementById('mobileMenu');
ham.addEventListener('click', () => {
    ham.classList.toggle('open');
    mob.classList.toggle('open');
    document.body.style.overflow = mob.classList.contains('open') ? 'hidden' : '';
});
mob.querySelectorAll('a').forEach(a => a.addEventListener('click', () => {
    ham.classList.remove('open');
    mob.classList.remove('open');
    document.body.style.overflow = '';
}));

// Dark mode toggle
const darkToggle = document.getElementById('darkToggle');
const savedTheme = localStorage.getItem('theme');
if (savedTheme === 'dark') {
    document.body.classList.add('dark-mode');
    darkToggle.textContent = '☀️';
}
darkToggle.addEventListener('click', () => {
    document.body.classList.toggle('dark-mode');
    const isDark = document.body.classList.contains('dark-mode');
    darkToggle.textContent = isDark ? '☀️' : '🌙';
    localStorage.setItem('theme', isDark ? 'dark' : 'light');
});
</script>

<div class="main">