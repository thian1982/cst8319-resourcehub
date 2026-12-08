<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

$activePublicPage = 'profile';
$pageTitle = 'ResourceHub | My Profile';
header('Cache-Control: private, no-store, max-age=0');

$user = rh_current_user();
if ($user === null) {
    header('Location: /login.php', true, 303);
    exit;
}

$formError = '';
$openForm = '';
$form = ['full_name' => $user['full_name'], 'email' => $user['email']];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $openForm = (string) ($_POST['action'] ?? '');
    $field = static fn(string $key): string => is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
    try {
        if (!rh_csrf_valid($_POST['csrf_token'] ?? null)) {
            throw new DomainException('Your session expired. Refresh the page and try again.');
        }
        $userService = new UserService(rh_pdo());
        if ($openForm === 'profile') {
            $form = ['full_name' => trim($field('full_name')), 'email' => trim($field('email'))];
            $userService->updateProfile((int) $user['user_id'], $form['full_name'], $form['email']);
        } elseif ($openForm === 'password') {
            $userService->changePassword((int) $user['user_id'], $field('current_password'),
                $field('new_password'), $field('confirm_password'));
            session_regenerate_id(true);
        } else {
            throw new DomainException('Invalid request.');
        }
        header('Location: /profile.php?updated=' . $openForm, true, 303);
        exit;
    } catch (DomainException $e) {
        $formError = $e->getMessage();
    } catch (Throwable $e) {
        error_log('ResourceHub profile update failed: ' . $e->getMessage());
        $formError = 'Your changes could not be saved. Please try again.';
    }
}
$updated = match ($_GET['updated'] ?? '') {
    'profile' => 'Your profile was updated.',
    'password' => 'Your password was changed.',
    default => '',
};

$roleLabel = $user['role'] === 'admin' ? 'Administrator' : 'Regular User';
$stats = ['total' => 0, 'upcoming' => 0, 'completed' => 0];
$statsError = false;
try {
    $stats = (new ReservationRepository(rh_pdo()))->countsForUser((int) $user['user_id']);
} catch (Throwable $e) {
    error_log('ResourceHub profile reservation summary failed: ' . $e->getMessage());
    $statsError = true;
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= rh_h($pageTitle) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/public.css">
</head>
<body class="public-page">
<?php require __DIR__ . '/includes/public-navbar.php'; ?>
<main class="container py-4 py-lg-5" id="main">
<nav aria-label="Breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="/">Home</a></li><li class="breadcrumb-item active" aria-current="page">My Profile</li></ol></nav>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4"><div><h1 class="fw-bold mb-1">My Profile</h1><p class="text-secondary mb-0">Account information and reservation overview.</p></div><span class="badge text-bg-success">Signed in</span></div>
<?php if ($updated !== ''): ?><div class="alert alert-success" role="status"><?= rh_h($updated) ?></div><?php endif; ?>
<?php if ($formError !== ''): ?><div class="alert alert-danger" role="alert"><?= rh_h($formError) ?></div><?php endif; ?>
<div class="row g-4">
<div class="col-lg-4"><section class="panel h-100">
<div class="d-flex flex-column align-items-center text-center"><div class="avatar mb-3"><i class="bi bi-person" aria-hidden="true"></i></div><h2 class="h4 fw-bold mb-1"><?= rh_h((string) $user['full_name']) ?></h2><p class="text-secondary mb-2"><?= rh_h($roleLabel) ?></p><span class="badge text-bg-light border">Active account</span></div>
<hr><p class="small text-secondary mb-2">Account management</p>
<button class="btn btn-outline-primary w-100 mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#editProfile" aria-expanded="<?= $openForm === 'profile' ? 'true' : 'false' ?>" aria-controls="editProfile">Edit Profile</button>
<button class="btn btn-outline-secondary w-100" type="button" data-bs-toggle="collapse" data-bs-target="#changePassword" aria-expanded="<?= $openForm === 'password' ? 'true' : 'false' ?>" aria-controls="changePassword">Change Password</button>
<div class="collapse<?= $openForm === 'profile' ? ' show' : '' ?>" id="editProfile"><form method="post" action="/profile.php" class="mt-3 text-start">
<input type="hidden" name="csrf_token" value="<?= rh_h(rh_csrf()) ?>"><input type="hidden" name="action" value="profile">
<div class="mb-3"><label for="fullName" class="form-label fw-semibold">Full name</label><input class="form-control" id="fullName" name="full_name" value="<?= rh_h((string) $form['full_name']) ?>" minlength="2" maxlength="120" autocomplete="name" required></div>
<div class="mb-3"><label for="email" class="form-label fw-semibold">Email address</label><input class="form-control" type="email" id="email" name="email" value="<?= rh_h((string) $form['email']) ?>" maxlength="254" autocomplete="email" required></div>
<button class="btn btn-primary w-100" type="submit">Save Profile</button>
</form></div>
<div class="collapse<?= $openForm === 'password' ? ' show' : '' ?>" id="changePassword"><form method="post" action="/profile.php" class="mt-3 text-start">
<input type="hidden" name="csrf_token" value="<?= rh_h(rh_csrf()) ?>"><input type="hidden" name="action" value="password">
<div class="mb-3"><label for="currentPassword" class="form-label fw-semibold">Current password</label><input class="form-control" type="password" id="currentPassword" name="current_password" autocomplete="current-password" required></div>
<div class="mb-3"><label for="newPassword" class="form-label fw-semibold">New password</label><input class="form-control" type="password" id="newPassword" name="new_password" minlength="<?= UserService::MIN_PASSWORD ?>" maxlength="<?= UserService::MAX_PASSWORD ?>" autocomplete="new-password" aria-describedby="newPasswordHelp" required><div class="form-text" id="newPasswordHelp"><?= UserService::MIN_PASSWORD ?> to <?= UserService::MAX_PASSWORD ?> characters.</div></div>
<div class="mb-3"><label for="confirmPassword" class="form-label fw-semibold">Confirm new password</label><input class="form-control" type="password" id="confirmPassword" name="confirm_password" minlength="<?= UserService::MIN_PASSWORD ?>" maxlength="<?= UserService::MAX_PASSWORD ?>" autocomplete="new-password" required></div>
<button class="btn btn-primary w-100" type="submit">Change Password</button>
</form></div>
</section></div>
<div class="col-lg-8">
<section class="panel mb-4"><h2 class="h5 fw-bold mb-4">Account Information</h2><div class="row g-4">
<div class="col-md-6"><div class="info-label">Full name</div><div class="info-value"><?= rh_h((string) $user['full_name']) ?></div></div>
<div class="col-md-6"><div class="info-label">Email address</div><div class="info-value"><?= rh_h((string) $user['email']) ?></div></div>
<div class="col-md-6"><div class="info-label">Account role</div><div class="info-value"><?= rh_h($roleLabel) ?></div></div>
<div class="col-md-6"><div class="info-label">Account status</div><div class="info-value">Active</div></div>
</div></section>
<h2 class="h5 fw-bold mb-3">Reservation Overview</h2>
<?php if ($statsError): ?>
<div class="alert alert-warning" role="alert">Reservation statistics are temporarily unavailable. Please try again later.</div>
<?php else: ?>
<div class="row g-3">
<div class="col-sm-4"><div class="stat"><div class="text-secondary small">Total</div><strong><?= $stats['total'] ?></strong></div></div>
<div class="col-sm-4"><div class="stat"><div class="text-secondary small">Upcoming</div><strong><?= $stats['upcoming'] ?></strong></div></div>
<div class="col-sm-4"><div class="stat"><div class="text-secondary small">Completed</div><strong><?= $stats['completed'] ?></strong></div></div>
</div>
<p class="small text-secondary mt-2 mb-0">Upcoming counts active reservations with a future start time. Completed includes non-cancelled reservations that have ended.</p>
<?php endif; ?>
<a class="btn btn-primary mt-4" href="/my-reservations.php"><i class="bi bi-calendar-check me-2" aria-hidden="true"></i>View My Reservations</a>
</div></div>
</main>
<?php require __DIR__ . '/includes/public-footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>
