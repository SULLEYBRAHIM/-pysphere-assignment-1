<?php /** @var Ayu\Core\Paginator $pager */ if ($pager->pages > 1):
    $params = $_GET; ?>
<nav class="pagination" aria-label="Pages">
    <span><?= e(number_format($pager->total)) ?> records · page <?= $pager->page ?> of <?= $pager->pages ?></span>
    <?php if ($pager->page > 1): $params['page'] = $pager->page - 1; ?>
        <a class="btn btn-ghost btn-sm" href="index.php?<?= e(http_build_query($params)) ?>">Previous</a>
    <?php endif; if ($pager->page < $pager->pages): $params['page'] = $pager->page + 1; ?>
        <a class="btn btn-ghost btn-sm" href="index.php?<?= e(http_build_query($params)) ?>">Next</a>
    <?php endif; ?>
</nav>
<?php endif; ?>
