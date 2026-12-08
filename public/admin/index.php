<?php
declare(strict_types=1);
require __DIR__ . '/_auth.php';
header('Location: /admin/admin-dashboard.php', true, 302);
exit;
