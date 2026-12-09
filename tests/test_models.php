<?php
declare(strict_types=1);

// Unit tests for the model classes. No database needed.
// Run from the project root:  php tests/test_models.php
// (on Windows with XAMPP:  C:\xampp\php\php.exe tests\test_models.php)

require __DIR__ . '/../src/bootstrap.php';

$passed = 0;
$failed = 0;

function check(string $label, bool $condition): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "PASS: $label\n";
    } else {
        $failed++;
        echo "FAIL: $label\n";
    }
}

function at(string $time): DateTimeImmutable
{
    return new DateTimeImmutable('2026-12-01 ' . $time);
}

// --- Reservation::overlaps (the conflict rule) ---
$booking = new Reservation(1, 1, 1, at('10:00'), at('11:00'));
check('same time overlaps', $booking->overlaps(at('10:00'), at('11:00')));
check('starting inside overlaps', $booking->overlaps(at('10:30'), at('11:30')));
check('ending inside overlaps', $booking->overlaps(at('09:30'), at('10:30')));
check('covering the whole booking overlaps', $booking->overlaps(at('09:00'), at('12:00')));
check('starting when it ends does not overlap', !$booking->overlaps(at('11:00'), at('12:00')));
check('ending when it starts does not overlap', !$booking->overlaps(at('09:00'), at('10:00')));
$cancelled = new Reservation(2, 1, 1, at('10:00'), at('11:00'), 'cancelled');
check('cancelled booking never overlaps', !$cancelled->overlaps(at('10:00'), at('11:00')));

// --- Reservation::canBeCancelled and displayStatus ---
check('future active booking can be cancelled', $booking->canBeCancelled(at('09:00')));
check('started booking cannot be cancelled', !$booking->canBeCancelled(at('10:15')));
check('cancelled booking cannot be cancelled again', !$cancelled->canBeCancelled(at('09:00')));
check('status before start is Upcoming', $booking->displayStatus(at('09:00')) === 'Upcoming');
check('status during booking is In Progress', $booking->displayStatus(at('10:30')) === 'In Progress');
check('ended active booking shows Completed', $booking->displayStatus(at('11:00')) === 'Completed');
check('cancelled booking shows Cancelled', $cancelled->displayStatus(at('09:00')) === 'Cancelled');

// --- Resource ---
$projector = Resource::fromRow(['resource_id' => 1, 'name' => 'Projector', 'status' => 'available', 'category' => 'Projectors']);
$broken = Resource::fromRow(['resource_id' => 2, 'name' => 'Old projector', 'status' => 'maintenance']);
check('available resource is available', $projector->isAvailable());
check('resource under maintenance is not available', !$broken->isAvailable());
check('status label', $broken->getStatusLabel() === 'Maintenance');
check('category name from the JOIN', $projector->getCategoryName() === 'Projectors');

// --- User ---
$hash = password_hash('secret-pass', PASSWORD_DEFAULT);
$admin = User::fromRow(['user_id' => 5, 'full_name' => 'A', 'email' => 'a@example.test', 'role' => 'admin',
                        'account_status' => 'active', 'password_hash' => $hash]);
$inactive = User::fromRow(['user_id' => 6, 'role' => 'user', 'account_status' => 'inactive']);
check('admin role detected', $admin->isAdmin());
check('correct password accepted', $admin->checkPassword('secret-pass'));
check('wrong password rejected', !$admin->checkPassword('wrong'));
check('inactive account is not active', !$inactive->isActive());
check('user without a hash never passes', !$inactive->checkPassword(''));
check('toArray leaves out the password hash', !array_key_exists('password_hash', $admin->toArray()));

// --- MaintenanceNote ---
$open = new MaintenanceNote(1, 2, 'Bulb', at('08:00'));
$closed = new MaintenanceNote(2, 2, 'Fan', at('08:00'), at('09:00'));
check('note without end date is open', $open->isOpen());
check('note with end date is closed', !$closed->isOpen());

// --- Fields added for the admin pages in Part 4 ---
$withPhoto = Resource::fromRow(['resource_id' => 3, 'name' => 'Camera', 'category_id' => 4, 'image_path' => 'uploads/resources/a.png']);
check('resource keeps its photo path', $withPhoto->getImagePath() === 'uploads/resources/a.png');
check('empty photo path becomes null', $projector->getImagePath() === null);
check('resource keeps its category id', $withPhoto->getCategoryId() === 4);
$joined = User::fromRow(['user_id' => 7, 'role' => 'user', 'account_status' => 'inactive', 'created_at' => '2026-11-02 09:15:00']);
check('user join date is read', $joined->getCreatedAt()?->format('Y-m-d') === '2026-11-02');
check('user account status getter', $joined->getAccountStatus() === 'inactive');
check('category resource count', Category::fromRow(['category_id' => 1, 'name' => 'Audio', 'resource_count' => '3'])->getResourceCount() === 3);
$adminBooking = Reservation::fromRow(['reservation_id' => 9, 'resource_id' => 1, 'start_datetime' => '2026-12-01 10:00',
                                      'end_datetime' => '2026-12-01 11:00', 'status' => 'active', 'user_name' => 'Sam']);
check('reservation keeps the user name for the admin list', $adminBooking->getUserName() === 'Sam');
$reported = MaintenanceNote::fromRow(['maintenance_note_id' => 4, 'resource_id' => 2, 'note' => 'Fan', 'started_at' => '2026-12-01 08:00',
                                      'ended_at' => null, 'resource_name' => 'Mini projector', 'reported_by' => 'Demo Admin']);
check('maintenance note has resource name and reporter', $reported->getResourceName() === 'Mini projector' && $reported->getReportedBy() === 'Demo Admin');

// --- Pager ---
$pager = new Pager(2, 20, 45);
check('page 2 skips the first 20 rows', $pager->offset() === 20 && $pager->limit() === 20);
check('45 rows make 3 pages', $pager->pageCount() === 3);
check('page 2 shows rows 21 to 40', $pager->firstItem() === 21 && $pager->lastItem() === 40);
check('last page shows the leftover rows', (new Pager(3, 20, 45))->lastItem() === 45);
check('page past the end goes to the last page', (new Pager(9, 20, 45))->getPage() === 3);
check('page 1 has no previous link', !(new Pager(1, 20, 45))->hasPrevious() && (new Pager(1, 20, 45))->hasNext());
check('empty list still has one page', (new Pager(1, 20, 0))->pageCount() === 1 && (new Pager(1, 20, 0))->firstItem() === 0);
check('bad page numbers fall back to page 1', Pager::fromQuery('abc', 20, 45)->getPage() === 1
      && Pager::fromQuery('-3', 20, 45)->getPage() === 1 && Pager::fromQuery(['2'], 20, 45)->getPage() === 1);
check('page number from the URL is used', Pager::fromQuery('2', 9, 12)->offset() === 9);

echo "\n$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
