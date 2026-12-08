<?php
declare(strict_types=1);
require __DIR__ . '/_auth.php';
$pageTitle = 'ResourceHub | Manage Resources';
$errors = [];
$notice = isset($_GET['saved']) ? 'Resource saved successfully.' : '';
$form = ['resource_id'=>'', 'name'=>'', 'description'=>'', 'category_id'=>'', 'location'=>'', 'status'=>'available'];
$resources = [];
$categories = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($form as $key => $_) {
        $form[$key] = is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
    }
    try {
        if (!rh_csrf_valid($_POST['csrf_token'] ?? null)) {
            throw new DomainException('Your session token expired. Refresh the page and try again.');
        }
        $resourceService = new ResourceService(rh_pdo());
        $image = is_array($_FILES['image'] ?? null) ? $_FILES['image'] : [];
        if ($form['resource_id'] === '') {
            $resourceService->create($form, $image);
        } elseif (ctype_digit($form['resource_id']) && (int)$form['resource_id'] > 0) {
            $resourceService->update((int)$form['resource_id'], $form, $image, isset($_POST['remove_image']));
        } else {
            throw new DomainException('Invalid resource identifier.');
        }
        header('Location: /admin/admin-resources.php?saved=1', true, 303);
        exit;
    } catch (DomainException $ex) {
        $errors[] = $ex->getMessage();
    } catch (Throwable $ex) {
        error_log('ResourceHub resource save error: ' . $ex->getMessage());
        $errors[] = 'The resource could not be saved. Please check the server error log.';
    }
}
try {
    $pdo = rh_pdo();
    $categories = (new CategoryRepository($pdo))->findAll();
    $resources = (new ResourceRepository($pdo))->findAllForAdmin();
} catch (Throwable $ex) {
    error_log('ResourceHub resource list error: ' . $ex->getMessage());
    $errors[] = 'Resource data could not be loaded. Please check the server error log.';
}
$counts = array_count_values(array_map(static fn($r) => $r->getStatus(), $resources));
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title><?= rh_h($pageTitle) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><link href="/assets/css/admin.css" rel="stylesheet"></head>
<body class="admin-page"><div class="admin-layout">
<?php $activeAdminPage = 'resources'; require dirname(__DIR__) . '/includes/admin-sidebar.php'; ?>
<main class="admin-main" id="main">
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3"><div><h1 class="h2 fw-bold mb-1">Manage Resources</h1><p class="text-secondary mb-0">Manage equipment and shared resources.</p></div><button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#resourceModal" id="addResource" <?= !$categories ? 'disabled' : '' ?>><i class="bi bi-plus-circle me-2" aria-hidden="true"></i>Add Resource</button></div>
<?php if ($notice): ?><div class="alert alert-success" role="status"><?= rh_h($notice) ?></div><?php endif; ?>
<?php if ($errors): ?><div class="alert alert-danger" role="alert"><strong>Unable to complete request:</strong><ul class="mb-0"><?php foreach ($errors as $error): ?><li><?= rh_h($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<div class="row g-3 mb-4"><?php foreach (['Total Resources'=>count($resources),'Available'=>($counts['available']??0),'Maintenance'=>($counts['maintenance']??0),'Inactive'=>($counts['inactive']??0)] as $label=>$count): ?><div class="col-6 col-xl-3"><div class="stat h-100"><div class="text-secondary small"><?= rh_h($label) ?></div><strong><?= (int)$count ?></strong></div></div><?php endforeach; ?></div>
<section class="panel" aria-labelledby="listHeading"><div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"><h2 id="listHeading" class="h5 fw-bold mb-0">Resource Directory</h2><span id="resultCount" class="small text-secondary" role="status" aria-live="polite"></span></div>
<div class="row g-3 mb-3"><div class="col-md-5"><label class="form-label" for="searchInput">Search resources</label><input id="searchInput" class="form-control" type="search" placeholder="Name, ID or location"></div><div class="col-md-3"><label class="form-label" for="categorySelect">Category</label><select id="categorySelect" class="form-select"><option value="">All Categories</option><?php foreach ($categories as $category): ?><option value="<?= $category->getId() ?>"><?= rh_h($category->getName()) ?></option><?php endforeach; ?></select></div><div class="col-md-2"><label class="form-label" for="statusSelect">Status</label><select id="statusSelect" class="form-select"><option value="">All Statuses</option><?php foreach (['available','maintenance','inactive'] as $status): ?><option value="<?= $status ?>"><?= ucfirst($status) ?></option><?php endforeach; ?></select></div><div class="col-md-2 d-flex align-items-end"><button id="resetFilters" type="button" class="btn btn-outline-secondary w-100">Reset Filters</button></div></div>
<div class="table-responsive"><table class="table table-hover align-middle"><thead class="table-light"><tr><th scope="col">Resource ID</th><th scope="col">Photo</th><th scope="col">Resource Name</th><th scope="col">Category</th><th scope="col">Location</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead><tbody>
<?php foreach ($resources as $resource):
    $json = ['resource_id'=>$resource->getId(), 'name'=>$resource->getName(), 'description'=>$resource->getDescription(), 'category_id'=>$resource->getCategoryId(), 'location'=>$resource->getLocation(), 'status'=>$resource->getStatus(), 'image'=>$resource->getImagePath()]; ?>
<tr class="resource-row" data-search="<?= rh_h(strtolower($resource->getId().' '.$resource->getName().' '.$resource->getLocation())) ?>" data-category="<?= $resource->getCategoryId() ?>" data-status="<?= rh_h($resource->getStatus()) ?>"><td class="fw-semibold">#<?= $resource->getId() ?></td><td><?php if ($resource->getImagePath()): ?><img class="resource-thumb" src="/<?= rh_h($resource->getImagePath()) ?>" alt="" loading="lazy"><?php else: ?><span class="text-secondary small">None</span><?php endif; ?></td><td><?= rh_h($resource->getName()) ?></td><td><?= rh_h($resource->getCategoryName()) ?></td><td><?= rh_h($resource->getLocation()) ?></td><td><span class="badge text-bg-<?= ['available'=>'success','maintenance'=>'warning','inactive'=>'secondary'][$resource->getStatus()] ?? 'secondary' ?>"><?= rh_h($resource->getStatusLabel()) ?></span></td><td><button type="button" class="btn btn-sm btn-outline-primary edit-resource" data-resource="<?= rh_h(json_encode($json, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>">Edit<span class="visually-hidden"> <?= rh_h($resource->getName()) ?></span></button></td></tr>
<?php endforeach; ?></tbody></table></div><div id="noResults" class="alert alert-light border d-none" role="status">No resources match the selected filters.</div><p class="small text-secondary mb-0">Deleting resources is disabled to preserve existing reservation and maintenance history. Availability for a specific time is determined by reservation records.</p></section>
</main></div>
<div class="modal fade" id="resourceModal" tabindex="-1" aria-labelledby="resourceModalTitle" aria-hidden="true"><div class="modal-dialog modal-lg"><div class="modal-content"><form method="post" action="/admin/admin-resources.php" enctype="multipart/form-data"><div class="modal-header"><h2 class="modal-title fs-5" id="resourceModalTitle">Add Resource</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body"><input type="hidden" name="csrf_token" value="<?= rh_h(rh_csrf()) ?>"><input type="hidden" name="resource_id" id="formResourceId" value="<?= rh_h($form['resource_id']) ?>"><div class="row g-3"><div class="col-md-6"><label class="form-label" for="formName">Resource name</label><input class="form-control" id="formName" name="name" maxlength="150" required value="<?= rh_h($form['name']) ?>"></div><div class="col-md-6"><label class="form-label" for="formCategory">Category</label><select class="form-select" id="formCategory" name="category_id" required><option value="">Select category</option><?php foreach ($categories as $category): ?><option value="<?= $category->getId() ?>" <?= (string)$category->getId() === $form['category_id'] ? 'selected' : '' ?>><?= rh_h($category->getName()) ?></option><?php endforeach; ?></select></div><div class="col-md-6"><label class="form-label" for="formLocation">Location</label><input class="form-control" id="formLocation" name="location" maxlength="150" required value="<?= rh_h($form['location']) ?>"></div><div class="col-md-6"><label class="form-label" for="formStatus">Status</label><select class="form-select" id="formStatus" name="status"><?php foreach (['available','maintenance','inactive'] as $status): ?><option value="<?= $status ?>" <?= $form['status'] === $status ? 'selected' : '' ?>><?= ucfirst($status) ?></option><?php endforeach; ?></select></div><div class="col-12"><label class="form-label" for="formDescription">Description</label><textarea class="form-control" id="formDescription" name="description" rows="3" maxlength="5000"><?= rh_h($form['description']) ?></textarea></div>
<div class="col-md-8"><label class="form-label" for="formImage">Photo (JPG, PNG or WebP, up to 2 MB)</label><input class="form-control" type="file" id="formImage" name="image" accept="image/jpeg,image/png,image/webp"><div class="form-check mt-2 d-none" id="removeImageGroup"><input class="form-check-input" type="checkbox" id="formRemoveImage" name="remove_image" value="1"><label class="form-check-label" for="formRemoveImage">Remove the current photo</label></div></div><div class="col-md-4 d-flex align-items-end"><img id="currentImage" class="resource-preview d-none" src="" alt="Current photo"></div></div></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save Resource</button></div></form></div></div></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const searchInput=document.getElementById('searchInput'),categorySelect=document.getElementById('categorySelect'),statusSelect=document.getElementById('statusSelect'),rows=document.querySelectorAll('.resource-row');
function applyFilters(){const q=searchInput.value.trim().toLowerCase(),category=categorySelect.value,status=statusSelect.value;let count=0;rows.forEach(row=>{const show=row.dataset.search.includes(q)&&(!category||row.dataset.category===category)&&(!status||row.dataset.status===status);row.classList.toggle('d-none',!show);if(show)count++;});document.getElementById('resultCount').textContent=count+' of '+rows.length+' resources';document.getElementById('noResults').classList.toggle('d-none',count!==0);}
[searchInput,categorySelect,statusSelect].forEach(el=>el.addEventListener(el===searchInput?'input':'change',applyFilters));document.getElementById('resetFilters').addEventListener('click',()=>{searchInput.value='';categorySelect.value='';statusSelect.value='';applyFilters();});applyFilters();
const modal=new bootstrap.Modal(document.getElementById('resourceModal'));
function showImage(path){const img=document.getElementById('currentImage');img.classList.toggle('d-none',!path);img.src=path?'/'+path:'';document.getElementById('removeImageGroup').classList.toggle('d-none',!path);document.getElementById('formRemoveImage').checked=false;document.getElementById('formImage').value='';}
document.getElementById('addResource').addEventListener('click',()=>{document.getElementById('resourceModalTitle').textContent='Add Resource';document.getElementById('formResourceId').value='';document.getElementById('formName').value='';document.getElementById('formCategory').value='';document.getElementById('formLocation').value='';document.getElementById('formStatus').value='available';document.getElementById('formDescription').value='';showImage(null);});
document.querySelectorAll('.edit-resource').forEach(button=>button.addEventListener('click',()=>{const r=JSON.parse(button.dataset.resource);document.getElementById('resourceModalTitle').textContent='Edit Resource #'+r.resource_id;document.getElementById('formResourceId').value=r.resource_id;document.getElementById('formName').value=r.name;document.getElementById('formCategory').value=r.category_id;document.getElementById('formLocation').value=r.location;document.getElementById('formStatus').value=r.status;document.getElementById('formDescription').value=r.description??'';showImage(r.image);modal.show();}));
<?php if ($_SERVER['REQUEST_METHOD'] === 'POST' && $errors): ?>modal.show();<?php endif; ?>
</script></body></html>
