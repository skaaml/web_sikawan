<?php
$currentPage = basename($_SERVER['PHP_SELF'] ?? '');
?>
<nav class="dash-navbar" aria-label="Navigasi Utama Warga">
    <div class="dash-brand-group">
        <div class="dash-logo-box" title="Logo SIKAWAN">
            <span class="dash-logo-placeholder">LOGO</span>
        </div>
        <div class="dash-brand-meta">
            <span class="dash-brand-label">SIKAWAN</span>
            <span class="dash-role-pill">Warga</span>
        </div>
    </div>

    <div class="dash-nav-links">
        <a href="dashboard.php" class="dash-nav-link <?= $currentPage === 'dashboard.php' ? 'is-active' : '' ?>">Dashboard</a>
        <a href="data.php" class="dash-nav-link <?= $currentPage === 'data.php' ? 'is-active' : '' ?>">Data Kependudukan</a>
        <a href="bayar_iuran.php" class="dash-nav-link <?= $currentPage === 'bayar_iuran.php' ? 'is-active' : '' ?>">Bayar Iuran</a>
        <a href="akun.php" class="dash-nav-link <?= $currentPage === 'akun.php' ? 'is-active' : '' ?>">Akun</a>
    </div>

    <a href="../logout.php" class="dash-btn-logout">Logout</a>
</nav>