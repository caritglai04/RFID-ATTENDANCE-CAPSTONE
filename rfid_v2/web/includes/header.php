<?php

if (!isLoggedIn()) {
    header('Location: ' . APP_URL . '/login.php');
    exit;
}
$role   = $_SESSION['role'];
$user   = $_SESSION['user'];
$school = getSetting('school_name', 'RFID Attendance');



$navItems = [];
if ($role === 'admin') {
    $navItems = [
        ['href' => APP_URL.'/admin/dashboard.php',    'icon' => '<i class="bx bxs-dashboard"></i>', 'label' => 'Dashboard'],
        ['href' => APP_URL.'/admin/students.php',     'icon' => '<i class="bx bxs-graduation"></i>', 'label' => 'Students'],
        ['href' => APP_URL.'/admin/faculty.php',      'icon' => '<i class="bx bxs-briefcase"></i>', 'label' => 'Faculty'],
        ['href' => APP_URL.'/admin/subjects.php',     'icon' => '<i class="bx bxs-book-alt"></i>', 'label' => 'Subjects'],
        ['href' => APP_URL.'/admin/school_years.php', 'icon' => '<i class="bx bxs-calendar"></i>', 'label' => 'School Years'],
        ['href' => APP_URL.'/admin/rooms.php',        'icon' => '<i class="bx bxs-building-house"></i>', 'label' => 'Rooms'],
        ['href' => APP_URL.'/admin/schedules.php',    'icon' => '<i class="bx bxs-calendar-event"></i>', 'label' => 'Schedules'],
        ['href' => APP_URL.'/admin/attendance.php',   'icon' => '<i class="bx bxs-check-square"></i>', 'label' => 'Attendance'],
        ['href' => APP_URL.'/admin/rfid_cards.php',   'icon' => '<i class="bx bxs-id-card"></i>', 'label' => 'RFID Cards'],
        ['href' => APP_URL.'/admin/faculty_attendance.php', 'icon' => '<i class="bx bxs-user-check"></i>', 'label' => 'Faculty RFID Attendance'],
        ['href' => APP_URL.'/admin/excuse_requests.php', 'icon' => '<i class="bx bxs-envelope"></i>', 'label' => 'Excuse Requests'],
        ['href' => APP_URL.'/admin/makeup_requests.php', 'icon' => '<i class="bx bxs-calendar-edit"></i>', 'label' => 'Make-up Requests'],
        ['href' => APP_URL.'/admin/reports.php',      'icon' => '<i class="bx bxs-report"></i>', 'label' => 'Reports'],
        ['href' => APP_URL.'/admin/analytics.php',    'icon' => '<i class="bx bxs-chart"></i>', 'label' => 'Analytics'],
        ['href' => APP_URL.'/admin/settings.php',     'icon' => '<i class="bx bxs-cog"></i>',  'label' => 'Settings'],
    ];
} elseif ($role === 'faculty') {
    $navItems = [
        ['href' => APP_URL.'/faculty/dashboard.php',  'icon' => '<i class="bx bxs-dashboard"></i>', 'label' => 'Dashboard'],
        ['href' => APP_URL.'/faculty/schedule.php',   'icon' => '<i class="bx bxs-calendar-event"></i>', 'label' => 'My Schedule'],
        ['href' => APP_URL.'/faculty/profile.php',    'icon' => '<i class="bx bxs-user-detail"></i>', 'label' => 'My Profile'],
        ['href' => APP_URL.'/faculty/attendance.php', 'icon' => '<i class="bx bxs-check-square"></i>', 'label' => 'Attendance'],
        ['href' => APP_URL.'/faculty/rfid_attendance.php', 'icon' => '<i class="bx bxs-id-card"></i>', 'label' => 'My RFID Attendance'],
        ['href' => APP_URL.'/faculty/session_controls.php', 'icon' => '<i class="bx bxs-timer"></i>', 'label' => 'Session Controls'],
        ['href' => APP_URL.'/faculty/remarks.php',    'icon' => '<i class="bx bxs-edit"></i>', 'label' => 'Remarks'],
        ['href' => APP_URL.'/faculty/excuse_requests.php', 'icon' => '<i class="bx bxs-envelope"></i>', 'label' => 'Excuse Requests'],
        ['href' => APP_URL.'/faculty/makeup_requests.php', 'icon' => '<i class="bx bxs-calendar-edit"></i>', 'label' => 'Make-up Requests'],
        ['href' => APP_URL.'/faculty/reports.php',    'icon' => '<i class="bx bxs-report"></i>', 'label' => 'Reports'],
    ];
} elseif ($role === 'student') {
    $navItems = [
        ['href' => APP_URL.'/student/dashboard.php',  'icon' => '<i class="bx bxs-dashboard"></i>', 'label' => 'Dashboard'],
        ['href' => APP_URL.'/student/schedule.php',   'icon' => '<i class="bx bxs-calendar-event"></i>', 'label' => 'My Schedule'],
        ['href' => APP_URL.'/student/attendance.php', 'icon' => '<i class="bx bxs-check-square"></i>', 'label' => 'My Attendance'],
        ['href' => APP_URL.'/student/profile.php',    'icon' => '<i class="bx bxs-user-detail"></i>', 'label' => 'My Profile'],
        ['href' => APP_URL.'/student/remarks.php',    'icon' => '<i class="bx bxs-edit"></i>', 'label' => 'Remarks'],
        ['href' => APP_URL.'/student/excuse.php',     'icon' => '<i class="bx bxs-envelope"></i>', 'label' => 'Excuse Requests'],
    ];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($pageTitle ?? 'Dashboard') ?> — <?= htmlspecialchars($school) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@300;400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= APP_URL ?>/assets/css/app.css">
<link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
<link rel="icon" href="<?= APP_URL ?>/assets/css/images/Logo.jpg">
</head>
<body>

<!-- Sidebar -->
<aside class="sidebar" id="sidebar">
  <div class="sidebar-header">
   <span class="sidebar-logo">
  <img src="<?= APP_URL ?>/assets/css/images/Logo.Jpg" alt="Logo">
</span>
    <div>
      <div class="sidebar-title">RFID Attendance</div>
      <div class="sidebar-sub"><?= htmlspecialchars($school) ?></div>
    </div>
  </div>

  <nav class="sidebar-nav">
    <?php foreach ($navItems as $item): ?>
    <a href="<?= $item['href'] ?>"
       class="nav-item <?= (($activePage ?? '') === $item['label']) ? 'active' : '' ?>">
      <span class="nav-icon"><?= $item['icon'] ?></span>
      <span><?= $item['label'] ?></span>
    </a>
    <?php endforeach; ?>
  </nav>

  <div class="sidebar-footer">
    <div class="user-info">
      <div class="user-avatar"><?= strtoupper(substr($user['username'], 0, 1)) ?></div>
      <div>
        <div class="user-name"><?= htmlspecialchars($user['username']) ?></div>
        <div class="user-role"><?= ucfirst($role) ?></div>
      </div>
    </div>
    <a href="<?= APP_URL ?>/logout.php" class="logout-btn" title="Logout">⏻</a>
  </div>
</aside>

<!-- Main Content Wrapper -->
<div class="main-wrap">
  <!-- Top Bar -->
  <header class="topbar">
    <button class="menu-toggle" onclick="toggleSidebar()" aria-label="Toggle menu">☰</button>
    <div class="topbar-title"><?= htmlspecialchars($pageTitle ?? 'Dashboard') ?></div>
    <div class="topbar-right">
      <span class="role-chip role-<?= $role ?>"><?= ucfirst($role) ?></span>
      <span class="topbar-time" id="topbar-clock"></span>
    </div>
  </header>

  <!-- Page Content starts here -->
  <main class="page-content">
