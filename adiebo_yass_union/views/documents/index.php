<div class="page-head"><div><h1>Documents</h1><p>Minutes, the constitution, letters and financial records. Files are stored outside the public web folder and every download is logged.</p></div></div>
<?php if ($auth->can('documents.manage')): ?>
<details class="panel" id="new"><summary>Upload a document</summary><div>
    <form method="post" action="<?= e(url('documents/store')) ?>" enctype="multipart/form-data"><?= csrf_field() ?>
        <div class="form-grid">
            <label>Title<input name="title" required maxlength="180" value="<?= e(old('title')) ?>"></label>
            <label>Category<select name="category"><?php foreach ($categories as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></label>
            <label>File<input type="file" name="file" required accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx"><span class="hint">PDF, JPG, PNG, Word or Excel, up to 10 MB.</span></label>
        </div>
        <div class="form-actions"><button type="submit">Upload</button></div>
    </form>
</div></details>
<?php endif; ?>
<nav class="tabs"><a class="<?= !$category ? 'active' : '' ?>" href="<?= e(url('documents')) ?>">All</a>
    <?php foreach ($categories as $k => $l): ?><a class="<?= $category === $k ? 'active' : '' ?>" href="<?= e(url('documents', ['category' => $k])) ?>"><?= $l ?></a><?php endforeach; ?></nav>
<div class="table-wrap"><table>
    <thead><tr><th>Title</th><th>Category</th><th>File</th><th class="num">Size</th><th>Uploaded</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($docs as $d): ?>
        <tr><td><a href="<?= e(url('documents/download', ['id' => $d['id']])) ?>"><?= e($d['title']) ?></a></td><td><?= e($categories[$d['category']]) ?></td>
            <td><small><?= e($d['original_name']) ?></small></td><td class="num"><?= number_format($d['size_bytes'] / 1024, 0) ?> KB</td>
            <td class="nowrap"><?= fmt_date($d['created_at']) ?><br><small class="muted"><?= e($d['uploader']) ?></small></td>
            <td class="actions"><a class="btn btn-ghost btn-sm" href="<?= e(url('documents/download', ['id' => $d['id'], 'download' => 1])) ?>">Download</a>
                <?php if ($auth->can('documents.manage')): ?><form method="post" action="<?= e(url('documents/delete')) ?>" data-confirm="Delete this document permanently?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $d['id'] ?>"><button class="btn btn-danger btn-sm">Delete</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$docs): ?><tr><td colspan="6"><?= $view->partial('partials/empty', ['message' => 'No documents.']) ?></td></tr><?php endif; ?>
    </tbody>
</table></div>
