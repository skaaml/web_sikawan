<?php
$currentPage = basename($_SERVER['PHP_SELF'] ?? '');
?>
<nav class="dash-navbar" aria-label="Navigasi Utama Admin">
    <div class="dash-brand-group">
        <div class="dash-logo-box" title="Logo SIKAWAN">
            <span class="dash-logo-placeholder">LOGO</span>
        </div>
        <div class="dash-brand-meta">
            <span class="dash-brand-label">SIKAWAN</span>
            <span class="dash-role-pill">Admin</span>
        </div>
    </div>

    <div class="dash-nav-links">
        <a href="dashboard.php" class="dash-nav-link <?= $currentPage === 'dashboard.php' ? 'is-active' : '' ?>">Dashboard</a>
        <a href="rw.php" class="dash-nav-link <?= $currentPage === 'rw.php' ? 'is-active' : '' ?>">RW</a>
        <a href="rt.php" class="dash-nav-link <?= $currentPage === 'rt.php' ? 'is-active' : '' ?>">RT</a>
        <a href="kategori_kas.php" class="dash-nav-link <?= $currentPage === 'kategori_kas.php' ? 'is-active' : '' ?>">Kas</a>
        <a href="users.php" class="dash-nav-link <?= $currentPage === 'users.php' ? 'is-active' : '' ?>">Users</a>
        <a href="warga.php" class="dash-nav-link <?= $currentPage === 'warga.php' ? 'is-active' : '' ?>">Warga</a>
        <a href="tagihan_iuran.php" class="dash-nav-link <?= $currentPage === 'tagihan_iuran.php' ? 'is-active' : '' ?>">Tagihan Iuran</a>
        <a href="verifikasi_pembayaran.php" class="dash-nav-link <?= $currentPage === 'verifikasi_pembayaran.php' ? 'is-active' : '' ?>">Verifikasi Bayar</a>
        <a href="akun.php" class="dash-nav-link <?= $currentPage === 'akun.php' ? 'is-active' : '' ?>">Akun</a>
    </div>

    <a href="../logout.php" class="dash-btn-logout">Logout</a>
</nav>