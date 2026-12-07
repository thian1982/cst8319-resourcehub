<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

$activePublicPage = 'resources';
$pageTitle = 'ResourceHub | Browse Resources';
$categories = [];
$resources = [];
$databaseError = false;

$search = mb_substr(rh_query('q'), 0, 100);
$selectedCategory = rh_query('category');
$selectedStatus = rh_query('status');
if (!in_array($selectedStatus, ['available', 'maintenance'], true)) { $selectedStatus = ''; }
$pager = new Pager(1, 9, 0);

try {
    $pdo = rh_pdo();
    $categories = (new CategoryRepository($pdo))->findAllNames();
    if (!in_array($selectedCategory, $categories, true)) { $selectedCategory = ''; }
    $resourceRepo = new ResourceRepository($pdo);
    $pager = Pager::fromQuery($_GET['page'] ?? null, 9, $resourceRepo->countCatalogue($search, $selectedCategory, $selectedStatus));
    $resources = $resourceRepo->findCataloguePage($search, $selectedCategory, $selectedStatus, $pager->limit(), $pager->offset());
} catch (Throwable $exception) {
    error_log('ResourceHub catalogue error: ' . $exception->getMessage());
    $databaseError = true;
    http_response_code(503);
}
$pageParams = ['q' => $search, 'category' => $selectedCategory, 'status' => $selectedStatus];
$pagerLabel = 'Catalogue pages';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Browse ResourceHub equipment and resources.">
    <title><?= rh_h($pageTitle) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/public.css">
</head>
<body class="public-page">
<?php require __DIR__ . '/includes/public-navbar.php'; ?>
<main class="container" id="main">
    <section class="page-heading">
        <h1 class="fw-bold">Browse Resources</h1>
        <p class="text-secondary">Explore equipment and resources available through ResourceHub.</p>
    </section>
    <div class="row g-4 mb-5">
        <aside class="col-lg-3">
            <form class="filter-panel" method="get" action="/resources.php" role="search" aria-labelledby="filterHeading">
                <h2 class="mb-4" id="filterHeading">Filter Resources</h2>
                <div class="mb-4">
                    <label for="searchInput" class="form-label fw-semibold">Search</label>
                    <input type="search" id="searchInput" name="q" value="<?= rh_h($search) ?>" class="form-control" placeholder="Search resources..." maxlength="100">
                </div>
                <div class="mb-4">
                    <label for="categorySelect" class="form-label fw-semibold">Category</label>
                    <select id="categorySelect" name="category" class="form-select">
                        <option value="">All Categories</option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= rh_h($category) ?>" <?= $selectedCategory === $category ? 'selected' : '' ?>><?= rh_h($category) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-4"><label for="statusSelect" class="form-label fw-semibold">Resource status</label>
                    <select id="statusSelect" name="status" class="form-select"><option value="">All statuses</option><option value="available"<?= $selectedStatus === 'available' ? ' selected' : '' ?>>Available</option><option value="maintenance"<?= $selectedStatus === 'maintenance' ? ' selected' : '' ?>>Maintenance</option></select></div>
                <button type="submit" class="btn btn-primary w-100 mb-2">Apply Filters</button>
                <a href="/resources.php" class="btn btn-outline-secondary w-100">Reset Filters</a>
                <div class="alert alert-info small mt-4 mb-0">Catalogue information comes from the ResourceHub database. Reservation availability is checked separately.</div>
            </form>
        </aside>
        <section class="col-lg-9" aria-labelledby="catalogueHeading">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <h2 id="catalogueHeading" class="h4 fw-bold mb-0">Resource Catalogue</h2>
                <?php if (!$databaseError): ?><span id="resultCount" class="text-secondary small" role="status">Showing <?= $pager->firstItem() ?>–<?= $pager->lastItem() ?> of <?= $pager->getTotal() ?> resources</span><?php endif; ?>
            </div>
            <?php if ($databaseError): ?>
                <div class="alert alert-danger" role="alert">The resource catalogue is temporarily unavailable. Please try again later.</div>
            <?php else: ?>
                <div class="row g-4" id="resourceGrid">
                    <?php foreach ($resources as $resource): ?>
                        <div class="col-md-6 col-xl-4">
                            <article class="resource-card">
                                <?php if ($resource->getImagePath()): ?>
                                    <img class="resource-card-img border-bottom" src="/<?= rh_h($resource->getImagePath()) ?>" alt="Photo of <?= rh_h($resource->getName()) ?>" loading="lazy">
                                <?php else: ?>
                                <div class="d-flex align-items-center justify-content-center bg-light border-bottom" style="height:180px" aria-hidden="true">
                                    <i class="bi bi-box-seam text-secondary" style="font-size:4rem" aria-hidden="true"></i>
                                </div>
                                <?php endif; ?>
                                <div class="card-content">
                                    <span class="category-label"><?= rh_h($resource->getCategoryName()) ?></span>
                                    <h3 class="mt-2"><?= rh_h($resource->getName()) ?></h3>
                                    <p><?= rh_h($resource->getDescription()) ?></p>
                                    <div class="d-flex justify-content-between align-items-center gap-2">
                                        <span class="badge <?= $resource->isAvailable() ? 'text-bg-success' : 'text-bg-warning' ?>"><?= rh_h($resource->getStatusLabel()) ?></span>
                                        <a class="btn btn-primary btn-sm" href="/resource-details.php?id=<?= $resource->getId() ?>">View Details<span class="visually-hidden"> for <?= rh_h($resource->getName()) ?></span></a>
                                    </div>
                                </div>
                            </article>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php if (!$resources): ?><div class="alert alert-info mt-4" role="status">No resources match the selected filters.</div><?php endif; ?>
                <?php require __DIR__ . '/includes/pagination.php'; ?>
            <?php endif; ?>
        </section>
    </div>
</main>
<?php require __DIR__ . '/includes/public-footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
