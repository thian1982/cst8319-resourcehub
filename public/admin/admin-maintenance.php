<?php
declare(strict_types=1);
require __DIR__ . '/_auth.php';
$pageTitle = 'ResourceHub | Maintenance Management';
function redirectMaintenance(string $message): void {
    $_SESSION['maintenance_flash'] = $message;
    header('Location: /admin/admin-maintenance.php', true, 303);
    exit;
}
$error = '';
$search = rh_query('q');
$status = rh_query('status');
if (!in_array($status, ['open', 'completed'], true)) { $status = ''; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!rh_csrf_valid($_POST['csrf_token'] ?? null)) {
            http_response_code(400);
            throw new DomainException('Security verification failed. Refresh the page and try again.');
        }
        $maintenance = new MaintenanceService(rh_pdo());
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'create') {
            $resourceId = filter_var($_POST['resource_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$resourceId) { throw new DomainException('Select a resource.'); }
            $maintenance->startMaintenance($resourceId, (int)$adminUser['user_id'], (string)($_POST['note'] ?? ''));
            redirectMaintenance('Maintenance record created successfully.');
        } elseif ($action === 'complete') {
            $noteId = filter_var($_POST['maintenance_note_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$noteId) { throw new DomainException('Invalid maintenance record.'); }
            $maintenance->endMaintenance($noteId);
            redirectMaintenance('Maintenance record marked completed.');
        } else {
            throw new DomainException('Unknown action.');
        }
    } catch (DomainException $ex) {
        $error = $ex->getMessage();
    } catch (Throwable $ex) {
        error_log('ResourceHub maintenance: ' . $ex->getMessage());
        $error = 'Unable to complete the request. Please try again or check the server log.';
    }
}

$records = [];
$resources = [];
$counts = ['open' => 0, 'completed' => 0];
$pager = new Pager(1, 20, 0);
try {
    $pdo = rh_pdo();
    $notes = new MaintenanceRepository($pdo);
    $counts = $notes->countOpenAndCompleted();
    $pager = Pager::fromQuery($_GET['page'] ?? null, 20, $notes->count($search, $status));
    $records = $notes->findPage($search, $status, $pager->limit(), $pager->offset());
    $resources = array_filter((new ResourceRepository($pdo))->findAllForAdmin(), static fn($r) => $r->getStatus() !== 'inactive');
    usort($resources, static fn($a, $b) => strcasecmp($a->getName(), $b->getName()));
} catch (Throwable $ex) {
    error_log('ResourceHub maintenance listing: ' . $ex->getMessage());
    $error = $error ?: 'Unable to load maintenance records. Please try again later.';
}
$flash = $_SESSION['maintenance_flash'] ?? null;
unset($_SESSION['maintenance_flash']);
$pageParams = ['q' => $search, 'status' => $status];
$pagerLabel = 'Maintenance record pages';
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow"><title><?= rh_h($pageTitle) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="/assets/css/admin.css" rel="stylesheet"></head><body class="admin-page">
<div class="admin-layout">
<?php $activeAdminPage = 'maintenance'; require dirname(__DIR__) . '/includes/admin-sidebar.php'; ?>
<main class="admin-main" id="main">
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4"><div><p class="text-secondary mb-1">Administrator / Maintenance</p><h1 class="fw-bold h2">Maintenance Management</h1><p class="text-secondary mb-0">Track equipment issues and maintenance activity.</p></div><button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addMaintenance"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add Maintenance Record</button></div>
<?php if ($error): ?><div class="alert alert-danger" role="alert"><?= rh_h($error) ?></div><?php endif; ?>
<?php if ($flash): ?><div class="alert alert-success" role="status"><?= rh_h($flash) ?></div><?php endif; ?>
<div class="row g-3 mb-4">
<?php foreach ([['All Records', $counts['open'] + $counts['completed'], 'bi-clipboard-data'], ['Open Maintenance', $counts['open'], 'bi-tools'], ['Completed', $counts['completed'], 'bi-check-circle']] as $stat): ?>
<div class="col-sm-6 col-xl-4"><div class="stat h-100 d-flex justify-content-between align-items-center"><div><div class="text-secondary small mb-2"><?= rh_h($stat[0]) ?></div><strong><?= (int)$stat[1] ?></strong></div><i class="bi <?= rh_h($stat[2]) ?>" aria-hidden="true"></i></div></div>
<?php endforeach; ?></div>
<section class="panel" aria-labelledby="maintenanceHeading"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h2 id="maintenanceHeading" class="h5 fw-bold mb-0">Maintenance Records</h2><span class="small text-secondary">Showing <?= $pager->firstItem() ?>–<?= $pager->lastItem() ?> of <?= $pager->getTotal() ?> records</span></div>
<form method="get" class="row g-3 mb-4"><div class="col-md-6"><label for="searchInput" class="form-label">Search records</label><input id="searchInput" name="q" type="search" class="form-control" value="<?= rh_h($search) ?>" placeholder="Resource, note, reporter, or record ID"></div><div class="col-md-3"><label for="statusFilter" class="form-label">Status</label><select id="statusFilter" name="status" class="form-select"><option value="">All Statuses</option><option value="open"<?= $status === 'open' ? ' selected' : '' ?>>Open</option><option value="completed"<?= $status === 'completed' ? ' selected' : '' ?>>Completed</option></select></div><div class="col-md-3 d-flex align-items-end gap-2"><button type="submit" class="btn btn-primary w-100">Filter</button><a href="/admin/admin-maintenance.php" class="btn btn-outline-secondary w-100">Reset</a></div></form>
<div class="table-responsive"><table class="table table-hover align-middle"><thead class="table-light"><tr><th scope="col">Record ID</th><th scope="col">Resource</th><th scope="col">Maintenance Notes</th><th scope="col">Reported By</th><th scope="col">Started</th><th scope="col">Completed</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead><tbody>
<?php foreach ($records as $record): $open = $record->isOpen(); ?>
<tr><td class="fw-semibold">MNT-<?= $record->getId() ?></td><td><?= rh_h($record->getResourceName()) ?></td><td style="min-width:220px;white-space:pre-wrap"><?= rh_h($record->getNote()) ?></td><td><?= rh_h($record->getReportedBy() ?: 'Removed account') ?></td><td class="text-nowrap"><?= rh_h($record->getStartedAt()->format('Y-m-d H:i')) ?></td><td class="text-nowrap"><?= $open ? '—' : rh_h($record->getEndedAt()->format('Y-m-d H:i')) ?></td><td><span class="badge <?= $open ? 'text-bg-warning' : 'text-bg-success' ?>"><?= $open ? 'Open' : 'Completed' ?></span></td><td>
<?php if ($open): ?><form method="post" onsubmit="return confirm('Mark this maintenance record completed?');"><input type="hidden" name="csrf_token" value="<?= rh_h(rh_csrf()) ?>"><input type="hidden" name="action" value="complete"><input type="hidden" name="maintenance_note_id" value="<?= $record->getId() ?>"><button class="btn btn-sm btn-outline-success" type="submit">Complete<span class="visually-hidden"> MNT-<?= $record->getId() ?></span></button></form><?php else: ?><span class="text-secondary small">Closed</span><?php endif; ?></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php if (!$records): ?><div class="alert alert-light border" role="status">No maintenance records match your filters.</div><?php endif; ?>
<?php require dirname(__DIR__) . '/includes/pagination.php'; ?>
</section><footer class="small text-secondary mt-4">&copy; <?= date('Y') ?> ResourceHub — Equipment &amp; Resources Reservation System</footer>
</main></div>
<div class="modal fade" id="addMaintenance" tabindex="-1" aria-labelledby="addMaintenanceTitle" aria-hidden="true"><div class="modal-dialog"><div class="modal-content"><form method="post"><div class="modal-header"><h2 class="modal-title fs-5" id="addMaintenanceTitle">Add Maintenance Record</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body"><input type="hidden" name="csrf_token" value="<?= rh_h(rh_csrf()) ?>"><input type="hidden" name="action" value="create"><div class="mb-3"><label class="form-label" for="resource_id">Resource</label><select class="form-select" id="resource_id" name="resource_id" required><option value="">Select resource</option><?php foreach ($resources as $resource): ?><option value="<?= $resource->getId() ?>"><?= rh_h($resource->getName()) ?> (<?= rh_h($resource->getStatus()) ?>)</option><?php endforeach; ?></select></div><div><label class="form-label" for="note">Issue / Maintenance Notes</label><textarea class="form-control" id="note" name="note" rows="4" maxlength="2000" required></textarea></div><p class="small text-secondary mt-3 mb-0">Starting maintenance changes the resource status to Maintenance. Resources with active or upcoming bookings cannot be newly placed into maintenance.</p></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save Record</button></div></form></div></div></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>
