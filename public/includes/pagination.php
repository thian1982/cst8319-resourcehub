<?php
declare(strict_types=1);
// Page links for a paged list. Set $pager (Pager), $pageParams (current filters) and $pagerLabel first.
if ($pager->pageCount() > 1):
    $pageLink = static function (int $number) use ($pageParams): string {
        $params = array_filter($pageParams, static fn($v) => $v !== '' && $v !== null);
        $params['page'] = $number;
        return '?' . http_build_query($params);
    };
    $firstShown = max(1, $pager->getPage() - 2);
    $lastShown = min($pager->pageCount(), $pager->getPage() + 2);
?>
<nav aria-label="<?= rh_h($pagerLabel ?? 'Pages') ?>" class="mt-3">
 <ul class="pagination flex-wrap mb-0">
  <li class="page-item<?= $pager->hasPrevious() ? '' : ' disabled' ?>">
   <?php if ($pager->hasPrevious()): ?><a class="page-link" href="<?= rh_h($pageLink($pager->getPage() - 1)) ?>">Previous</a>
   <?php else: ?><span class="page-link">Previous</span><?php endif; ?>
  </li>
  <?php for ($n = $firstShown; $n <= $lastShown; $n++): ?>
   <li class="page-item<?= $n === $pager->getPage() ? ' active' : '' ?>">
    <a class="page-link" href="<?= rh_h($pageLink($n)) ?>"<?= $n === $pager->getPage() ? ' aria-current="page"' : '' ?>><span class="visually-hidden">Page </span><?= $n ?></a>
   </li>
  <?php endfor; ?>
  <li class="page-item<?= $pager->hasNext() ? '' : ' disabled' ?>">
   <?php if ($pager->hasNext()): ?><a class="page-link" href="<?= rh_h($pageLink($pager->getPage() + 1)) ?>">Next</a>
   <?php else: ?><span class="page-link">Next</span><?php endif; ?>
  </li>
 </ul>
</nav>
<?php endif; ?>
