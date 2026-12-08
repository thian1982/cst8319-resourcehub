<?php
declare(strict_types=1);
require __DIR__ . '/_auth.php';
$pageTitle = 'ResourceHub | Manage Reservations';
function validDateTime(string $value): ?DateTimeImmutable {
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);
    return $dt && $dt->format('Y-m-d\TH:i') === $value ? $dt : null;
}
$error = '';
$notice = '';
$search = rh_query('q');
$status = rh_query('status');
if (!in_array($status, ['active', 'completed', 'cancelled'], true)) { $status = ''; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!rh_csrf_valid($_POST['csrf_token'] ?? null)) {
            throw new DomainException('Security token expired. Refresh the page and try again.');
        }
        $pdo = rh_pdo();
        $reservationService = new ReservationService($pdo);
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'create') {
            $userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            $resourceId = filter_var($_POST['resource_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            $start = validDateTime((string)($_POST['start_datetime'] ?? ''));
            $end = validDateTime((string)($_POST['end_datetime'] ?? ''));
            if (!$userId || !$resourceId || !$start || !$end || $start >= $end) {
                throw new DomainException('Select a user and resource, and provide a valid start time earlier than the end time.');
            }
            if ($start <= (new ReservationRepository($pdo))->now()) {
                throw new DomainException('New reservations must start in the future.');
            }
            try {
                $reservationService->createReservation($userId, $resourceId, $start, $end, true);
            } catch (BookingException $bookingError) {
                throw new DomainException(match ($bookingError->getReason()) {
                    BookingException::RESOURCE_UNAVAILABLE => 'This resource is not available for new reservations.',
                    BookingException::INACTIVE_USER => 'Select an active user account.',
                    default => 'This resource already has an overlapping active reservation.',
                });
            }
            header('Location: /admin/admin-reservations.php?result=created', true, 303);
            exit;
        } elseif ($action === 'cancel') {
            $id = filter_var($_POST['reservation_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            if (!$id) { throw new DomainException('Invalid reservation.'); }
            if (!$reservationService->cancelAsAdmin($id)) { throw new DomainException('Only active reservations can be cancelled.'); }
            header('Location: /admin/admin-reservations.php?result=cancelled', true, 303);
            exit;
        } else {
            throw new DomainException('Unsupported operation.');
        }
    } catch (DomainException $ex) {
        $error = $ex->getMessage();
    } catch (Throwable $ex) {
        error_log('ResourceHub admin reservations error: ' . $ex->getMessage());
        $error = 'The reservation operation could not be completed. Please try again or contact the administrator.';
    }
}

$rows = [];
$users = [];
$resources = [];
$counts = ['active'=>0, 'completed'=>0, 'cancelled'=>0];
$pager = new Pager(1, 20, 0);
$now = new DateTimeImmutable();
try {
    $pdo = rh_pdo();
    $reservations = new ReservationRepository($pdo);
    $now = $reservations->now();
    $counts = $reservations->countByStatus();
    $pager = Pager::fromQuery($_GET['page'] ?? null, 20, $reservations->countForAdmin($search, $status));
    $rows = $reservations->findPageForAdmin($search, $status, $pager->limit(), $pager->offset());
    $users = array_filter((new UserRepository($pdo))->findAll(), static fn($u) => $u->isActive());
    usort($users, static fn($a, $b) => strcasecmp($a->getFullName(), $b->getFullName()));
    $resources = array_filter((new ResourceRepository($pdo))->findAllForAdmin(), static fn($r) => $r->isAvailable());
    usort($resources, static fn($a, $b) => strcasecmp($a->getName(), $b->getName()));
} catch (Throwable $ex) {
    error_log('ResourceHub reservation listing failed: ' . $ex->getMessage());
    $error = 'Unable to load reservation data. Please try again later.';
}
if (($_GET['result'] ?? '') === 'created') { $notice = 'Reservation created successfully.'; }
if (($_GET['result'] ?? '') === 'cancelled') { $notice = 'Reservation cancelled successfully.'; }
$csrf = rh_csrf();
$badges = ['Upcoming' => 'primary', 'In Progress' => 'info', 'Completed' => 'success', 'Cancelled' => 'secondary'];
$pageParams = ['q' => $search, 'status' => $status];
$pagerLabel = 'Reservation pages';
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><title><?= rh_h($pageTitle) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><link href="/assets/css/admin.css" rel="stylesheet"></head>
<body class="admin-page"><div class="admin-layout">
<?php $activeAdminPage = 'reservations'; require dirname(__DIR__) . '/includes/admin-sidebar.php'; ?>
<main class="admin-main" id="main">
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3"><div><h1 class="h2 fw-bold mb-1">Manage Reservations</h1><p class="text-secondary mb-0">Review and manage ResourceHub reservation records.</p></div><button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#createModal"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Create Reservation</button></div>
<?php if ($notice): ?><div class="alert alert-success" role="status"><?= rh_h($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger" role="alert"><?= rh_h($error) ?></div><?php endif; ?>
<div class="row g-3 mb-4">
<div class="col-sm-6 col-xl-3"><div class="stat"><div class="text-secondary small">Total Reservations</div><div class="value"><?= array_sum($counts) ?></div></div></div>
<div class="col-sm-6 col-xl-3"><div class="stat"><div class="text-secondary small">Active</div><div class="value text-primary"><?= $counts['active'] ?></div></div></div>
<div class="col-sm-6 col-xl-3"><div class="stat"><div class="text-secondary small">Completed</div><div class="value text-success"><?= $counts['completed'] ?></div></div></div>
<div class="col-sm-6 col-xl-3"><div class="stat"><div class="text-secondary small">Cancelled</div><div class="value text-secondary"><?= $counts['cancelled'] ?></div></div></div>
</div>
<section class="panel" aria-labelledby="listTitle"><div class="d-flex justify-content-between flex-wrap gap-2 align-items-center mb-3"><h2 id="listTitle" class="h5 fw-bold mb-0">Reservation Directory</h2><span class="small text-secondary">Showing <?= $pager->firstItem() ?>–<?= $pager->lastItem() ?> of <?= $pager->getTotal() ?> reservations</span></div>
<form method="get" class="row g-3 mb-3"><div class="col-md-6"><label class="form-label" for="search">Search reservations</label><input id="search" name="q" type="search" class="form-control" value="<?= rh_h($search) ?>" placeholder="ID, user, or resource"></div><div class="col-md-3"><label class="form-label" for="status">Reservation status</label><select id="status" name="status" class="form-select"><option value="">All Statuses</option><?php foreach (['active' => 'Active', 'completed' => 'Completed', 'cancelled' => 'Cancelled'] as $value => $label): ?><option value="<?= $value ?>"<?= $status === $value ? ' selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></div><div class="col-md-3 d-flex align-items-end gap-2"><button type="submit" class="btn btn-primary w-100">Filter</button><a href="/admin/admin-reservations.php" class="btn btn-outline-secondary w-100">Reset</a></div></form>
<div class="table-responsive"><table class="table table-hover align-middle"><thead class="table-light"><tr><th scope="col">Reservation ID</th><th scope="col">User</th><th scope="col">Resource</th><th scope="col">Start</th><th scope="col">End</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead><tbody>
<?php foreach ($rows as $r): $label = $r->displayStatus($now); ?>
<tr><td class="fw-semibold">RES-<?= $r->getId() ?></td><td><?= rh_h($r->getUserName()) ?></td><td><?= rh_h($r->getResourceName()) ?></td><td class="text-nowrap"><?= rh_h($r->getStart()->format('Y-m-d H:i')) ?></td><td class="text-nowrap"><?= rh_h($r->getEnd()->format('Y-m-d H:i')) ?></td><td><span class="badge text-bg-<?= $badges[$label] ?? 'secondary' ?>"><?= rh_h($label) ?></span></td><td>
<?php if ($r->getStatus() === 'active'): ?><form method="post" onsubmit="return confirm('Cancel this reservation? This action cannot be undone.');"><input type="hidden" name="csrf_token" value="<?= rh_h($csrf) ?>"><input type="hidden" name="action" value="cancel"><input type="hidden" name="reservation_id" value="<?= $r->getId() ?>"><button type="submit" class="btn btn-sm btn-outline-danger">Cancel<span class="visually-hidden"> RES-<?= $r->getId() ?></span></button></form><?php else: ?><span class="text-secondary small">No actions</span><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<?php if (!$rows): ?><div class="alert alert-info" role="status">No reservations match the selected filters.</div><?php endif; ?>
<?php require dirname(__DIR__) . '/includes/pagination.php'; ?>
</section>
</main></div>
<div class="modal fade" id="createModal" tabindex="-1" aria-labelledby="createModalLabel" aria-hidden="true"><div class="modal-dialog"><div class="modal-content"><form method="post"><div class="modal-header"><h2 class="modal-title fs-5" id="createModalLabel">Create Reservation</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body"><input type="hidden" name="csrf_token" value="<?= rh_h($csrf) ?>"><input type="hidden" name="action" value="create">
<div class="mb-3"><label for="userId" class="form-label">Active User</label><select id="userId" name="user_id" class="form-select" required><option value="">Select a user</option><?php foreach ($users as $u): ?><option value="<?= $u->getId() ?>"><?= rh_h($u->getFullName().' ('.$u->getEmail().')') ?></option><?php endforeach; ?></select></div>
<div class="mb-3"><label for="resourceId" class="form-label">Available Resource</label><select id="resourceId" name="resource_id" class="form-select" required><option value="">Select a resource</option><?php foreach ($resources as $resource): ?><option value="<?= $resource->getId() ?>"><?= rh_h($resource->getName().' — '.$resource->getLocation()) ?></option><?php endforeach; ?></select></div>
<div class="mb-3"><label for="startDatetime" class="form-label">Start</label><input id="startDatetime" name="start_datetime" type="datetime-local" class="form-control" required></div><div class="mb-3"><label for="endDatetime" class="form-label">End</label><input id="endDatetime" name="end_datetime" type="datetime-local" class="form-control" required></div><p class="small text-secondary mb-0">Bookings must be in the future and cannot overlap an active reservation for the same resource.</p></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button><button type="submit" class="btn btn-primary">Create Reservation</button></div></form></div></div></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>
