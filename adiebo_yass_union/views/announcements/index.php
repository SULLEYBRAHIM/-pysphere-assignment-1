<div class="page-head"><div><h1>Announcements</h1><p>Notices for members and officers. Members see these in their self-service account.</p></div></div>
<?php if ($manage): ?>
<details class="panel" id="new"<?= old('title') !== '' ? ' open' : '' ?>><summary>Publish an announcement</summary><div>
    <form method="post" action="<?= e(url('announcements/store')) ?>"><?= csrf_field() ?>
        <div class="form-grid">
            <label>Title<input name="title" required maxlength="180" value="<?= e(old('title')) ?>"></label>
            <label>Audience<select name="audience"><option value="everyone">Everyone, including members</option><option value="executives"<?= selected(old('audience'), 'executives') ?>>Officers only</option></select></label>
            <label>Show until<input type="date" name="expires_on" value="<?= e(old('expires_on')) ?>"><span class="hint">Leave blank to keep it showing.</span></label>
            <label class="check"><input type="checkbox" name="pinned" value="1"> Pin to the top</label>
            <label class="full">Message<textarea name="body" required rows="5"><?= e(old('body')) ?></textarea></label>
        </div>
        <div class="form-actions"><button type="submit">Publish</button></div>
    </form>
</div></details>
<?php endif; ?>
<?php foreach ($items as $a): ?>
    <article class="card">
        <h2><?= e($a['title']) ?> <?= $a['pinned'] ? '<span class="badge badge-info">Pinned</span>' : '' ?> <?= $a['audience'] === 'executives' ? '<span class="badge badge-muted">Officers</span>' : '' ?>
            <?= $a['expires_on'] && $a['expires_on'] < date('Y-m-d') ? '<span class="badge badge-muted">Expired</span>' : '' ?></h2>
        <p class="pre"><?= e($a['body']) ?></p>
        <p class="muted"><small><?= e($a['author']) ?>, <?= fmt_datetime($a['created_at']) ?><?= $a['expires_on'] ? ' · until ' . fmt_date($a['expires_on']) : '' ?></small></p>
        <?php if ($manage): ?><form method="post" action="<?= e(url('announcements/delete')) ?>" data-confirm="Remove this announcement?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="btn btn-danger btn-sm">Remove</button></form><?php endif; ?>
    </article>
<?php endforeach; ?>
<?php if (!$items): ?><div class="card"><?= $view->partial('partials/empty', ['message' => 'No announcements.']) ?></div><?php endif; ?>
