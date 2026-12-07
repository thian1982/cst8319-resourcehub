<?php
declare(strict_types=1);
// Shared admin sidebar. Set $activeAdminPage (dashboard, users, resources, categories,
// reservations or maintenance) before including it.
$adminNavigation = [
    'dashboard' => ['label' => 'Dashboard', 'href' => '/admin/admin-dashboard.php', 'icon' => 'bi-speedometer2'],
    'users' => ['label' => 'Manage Users', 'href' => '/admin/admin-users.php', 'icon' => 'bi-people'],
    'resources' => ['label' => 'Manage Resources', 'href' => '/admin/admin-resources.php', 'icon' => 'bi-boxes'],
    'categories' => ['label' => 'Manage Categories', 'href' => '/admin/admin-categories.php', 'icon' => 'bi-tags'],
    'reservations' => ['label' => 'Reservations', 'href' => '/admin/admin-reservations.php', 'icon' => 'bi-calendar-check'],
    'maintenance' => ['label' => 'Maintenance', 'href' => '/admin/admin-maintenance.php', 'icon' => 'bi-tools'],
];
$activeAdminPage = $activeAdminPage ?? '';
?>
<a class="visually-hidden-focusable skip-link" href="#main">Skip to main content</a>
<aside class="col-md-3 col-lg-2 admin-sidebar p-3" aria-label="Administrator navigation">
    <a class="admin-brand mb-4" href="/admin/admin-dashboard.php">
        <i class="bi bi-box-seam me-2" aria-hidden="true"></i>ResourceHub
    </a>
    <div class="small text-uppercase text-white-50 mb-2">Administration</div>
    <nav class="admin-nav" aria-label="Admin pages">
        <?php foreach ($adminNavigation as $key => $item): ?>
            <a href="<?= rh_h($item['href']) ?>"
               class="<?= $key === $activeAdminPage ? 'active' : '' ?>"
               <?= $key === $activeAdminPage ? 'aria-current="page"' : '' ?>>
                <i class="bi <?= rh_h($item['icon']) ?> me-2" aria-hidden="true"></i><?= rh_h($item['label']) ?>
            </a>
        <?php endforeach; ?>
    </nav>
    <hr class="border-light opacity-25">
    <a class="admin-home-link" href="/"><i class="bi bi-house me-2" aria-hidden="true"></i>Public Homepage</a>
</aside>
