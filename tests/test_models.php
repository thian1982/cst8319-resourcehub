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

echo "\n$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
