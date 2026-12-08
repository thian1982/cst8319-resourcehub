<?php
declare(strict_types=1);
require __DIR__ . '/_auth.php';
$pageTitle = 'ResourceHub | Admin Dashboard';
$stats = [];
$reservations = [];
$now = new DateTimeImmutable();
$databaseError = false;

try {
    $pdo = rh_pdo();
    $reservationRepo = new ReservationRepository($pdo);
    $resourceCounts = (new ResourceRepository($pdo))->countByStatus();
    $now = $reservationRepo->now();

    $stats = [
        ['label' => 'Total Resources', 'value' => array_sum($resourceCounts), 'icon' => 'bi-box-seam', 'detail' => 'Resources in inventory'],
        ['label' => 'Active Reservations', 'value' => $reservationRepo->countByStatus()['active'], 'icon' => 'bi-calendar-check', 'detail' => 'Reservations with active status'],
        ['label' => 'Registered Users', 'value' => (new UserRepository($pdo))->countAll(), 'icon' => 'bi-people', 'detail' => 'All registered accounts'],
        ['label' => 'Under Maintenance', 'value' => $resourceCounts['maintenance'], 'icon' => 'bi-tools', 'detail' => 'Resources in maintenance status'],
    ];
    $reservations = $reservationRepo->findRecent(10);
} catch (Throwable $exception) {
    error_log('ResourceHub admin dashboard database error: ' . $exception->getMessage());
    $databaseError = true;
    http_response_code(503);
}
$badges = ['Upcoming' => 'text-bg-primary', 'In Progress' => 'text-bg-info', 'Completed' => 'text-bg-success', 'Cancelled' => 'text-bg-secondary'];
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="description" content="ResourceHub administration dashboard.">
<title><?= rh_h($pageTitle) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

<link href="/assets/css/admin.css" rel="stylesheet">
</head>
<body class="admin-page">
<div class="admin-layout">
<?php $activeAdminPage = 'dashboard'; require dirname(__DIR__) . '/includes/admin-sidebar.php'; ?>
<main class="admin-main" id="main">
<?php if ($databaseError): ?><div class="alert alert-danger" role="alert">Dashboard data is temporarily unavailable. Please try again later.</div><?php endif; ?>
   <div class="mb-4"><h1 class="fw-bold mb-1">Administrator Dashboard</h1><p class="text-secondary mb-0">Overview of ResourceHub operations — live database data.</p></div>
   <?php if (!$databaseError): ?>
   <section aria-label="Dashboard statistics" class="row g-3 mb-4">
    <?php foreach ($stats as $stat): ?>
    <div class="col-sm-6 col-xl-3"><div class="stat-card">
     <div class="d-flex justify-content-between align-items-start mb-3"><span class="text-secondary small fw-semibold"><?= rh_h($stat['label']) ?></span><span class="stat-icon"><i class="bi <?= rh_h($stat['icon']) ?>" aria-hidden="true"></i></span></div>
     <div class="stat-value"><?= (int)$stat['value'] ?></div><div class="text-secondary small"><?= rh_h($stat['detail']) ?></div>
    </div></div>
    <?php endforeach; ?>
   </section>
   <section class="panel mb-4" aria-labelledby="recentHeading">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"><h2 id="recentHeading" class="h5 fw-bold mb-0">Recent Reservations</h2><span class="badge text-bg-light border">Latest 10 records</span></div>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0">
     <thead><tr><th scope="col">Booking ID</th><th scope="col">User</th><th scope="col">Resource</th><th scope="col">Start</th><th scope="col">End</th><th scope="col">Status</th></tr></thead>
     <tbody>
     <?php if (!$reservations): ?><tr><td colspan="6" class="text-center text-secondary py-4">No reservations found.</td></tr><?php endif; ?>
     <?php foreach ($reservations as $booking): $label = $booking->displayStatus($now); ?>
      <tr><td class="fw-semibold">RES-<?= $booking->getId() ?></td><td><?= rh_h($booking->getUserName()) ?></td><td><?= rh_h($booking->getResourceName()) ?></td><td><?= rh_h($booking->getStart()->format('Y-m-d H:i')) ?></td><td><?= rh_h($booking->getEnd()->format('Y-m-d H:i')) ?></td><td><span class="badge <?= $badges[$label] ?? 'text-bg-light' ?>"><?= rh_h($label) ?></span></td></tr>
     <?php endforeach; ?>
     </tbody>
    </table></div>
   </section>
   <?php endif; ?>
   <section class="panel" aria-labelledby="actionsHeading">
     <h2 id="actionsHeading" class="h5 fw-bold mb-3">Administrative Modules</h2>
     <p class="text-secondary mb-3">Choose a module to manage accounts, resources, reservations, or maintenance.</p>
     <div class="row g-3">
      <?php foreach ([
       ['icon'=>'bi-people','label'=>'Users','url'=>'/admin/admin-users.php'],
       ['icon'=>'bi-box-seam','label'=>'Resources','url'=>'/admin/admin-resources.php'],
       ['icon'=>'bi-tags','label'=>'Categories','url'=>'/admin/admin-categories.php'],
       ['icon'=>'bi-calendar-check','label'=>'Reservations','url'=>'/admin/admin-reservations.php'],
       ['icon'=>'bi-tools','label'=>'Maintenance','url'=>'/admin/admin-maintenance.php']
      ] as $module): ?>
      <div class="col-sm-6 col-xl">
       <a class="d-block border rounded-3 p-3 h-100 text-center text-decoration-none text-dark" href="<?= rh_h($module['url']) ?>">
        <i class="bi <?= rh_h($module['icon']) ?> fs-3 text-primary" aria-hidden="true"></i>
        <div class="fw-semibold mt-2"><?= rh_h($module['label']) ?></div>
        <small class="text-primary">Open module <i class="bi bi-arrow-right" aria-hidden="true"></i></small>
       </a>
      </div>
      <?php endforeach; ?>
     </div>
    </section>
  </main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
