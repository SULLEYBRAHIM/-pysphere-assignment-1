<?php
require __DIR__ . '/includes/bootstrap.php';
require_login('admin');
$per = 60; $page = page_no();
$total = (int)val('SELECT COUNT(*) FROM audit_log');
$list = rows("SELECT a.*, u.full_name FROM audit_log a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT $per OFFSET " . ($page - 1) * $per);
page_header('Audit log'); ?>
<section class="panel"><table><tr><th>Time</th><th>Who</th><th>Action</th><th>Details</th><th>Address</th></tr>
<?php foreach ($list as $a): ?><tr><td><?= e(substr($a['created_at'], 0, 16)) ?></td><td><?= e($a['full_name']) ?></td><td><?= e(ucfirst(str_replace('_', ' ', $a['action']))) ?></td><td><?= e($a['details']) ?></td><td><?= e($a['ip']) ?></td></tr><?php endforeach ?></table><?php pager($page, $total, $per) ?></section>
<?php page_footer();
