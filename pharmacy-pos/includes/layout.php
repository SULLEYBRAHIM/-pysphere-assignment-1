<?php
const NAV = [
    ['dashboard.php', 'Dashboard', []],
    ['pos.php', 'Sell', []],
    ['sales.php', 'Sales', []],
    ['shifts.php', 'Cash drawer', []],
    ['customers.php', 'Customers', []],
    ['medicines.php', 'Medicines', []],
    ['stock.php', 'Stock and expiry', ['admin', 'pharmacist']],
    ['purchases.php', 'Purchases', ['admin', 'pharmacist']],
    ['suppliers.php', 'Suppliers', ['admin', 'pharmacist']],
    ['reports.php', 'Reports', ['admin', 'pharmacist']],
    ['users.php', 'Users', ['admin']],
    ['settings.php', 'Settings', ['admin']],
    ['audit.php', 'Audit log', ['admin']],
];
const NAV_PARENT = ['sale.php' => 'sales.php', 'medicine.php' => 'medicines.php', 'purchase.php' => 'purchases.php'];

function asset(string $path): string { return $path . '?v=' . filemtime(__DIR__ . '/../' . $path); }

function page_head(string $title, string $bodyClass = ''): void
{
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf" content="<?= csrf_token() ?>">
<title><?= e($title) ?> | <?= e(setting('store_name')) ?></title>
<link rel="icon" href="assets/icon.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= asset('assets/css/style.css') ?>">
<script src="<?= asset('assets/js/app.js') ?>" defer></script>
</head>
<body class="<?= e($bodyClass) ?>">
<?php
}

function page_header(string $title, string $actions = '', string $bodyClass = ''): void
{
    $u = user();
    $here = basename($_SERVER['SCRIPT_NAME']);
    $here = NAV_PARENT[$here] ?? $here;
    page_head($title, $bodyClass); ?>
<div class="shell">
<aside class="side" id="side">
  <a class="brand" href="dashboard.php"><img src="assets/icon.svg" alt="" width="26" height="26"><span><?= e(setting('store_name')) ?></span></a>
  <nav aria-label="Main">
  <?php foreach (NAV as [$href, $label, $roles]):
      if ($u['must_change_password'] || ($roles && !in_array($u['role'], $roles, true))) continue; ?>
    <a href="<?= $href ?>"<?= $href === $here ? ' class="on" aria-current="page"' : '' ?>><?= $label ?></a>
  <?php endforeach ?>
  </nav>
  <div class="who">
    <a href="profile.php"><strong><?= e($u['full_name']) ?></strong><br><small><?= e(ROLES[$u['role']]) ?></small></a>
    <p><a class="help" href="docs/Pharmacy-POS-Manual.pdf" target="_blank" rel="noopener">User manual</a></p>
    <form method="post" action="logout.php"><?= csrf_field() ?><button class="link">Sign out</button></form>
  </div>
</aside>
<main>
  <header class="top">
    <button type="button" class="menu" data-menu aria-label="Menu" aria-controls="side">Menu</button>
    <h1><?= e($title) ?></h1>
    <div class="actions"><?= $actions ?></div>
  </header>
<?php
    show_flash();
}

function show_flash(): void
{
    foreach ($_SESSION['flash'] ?? [] as [$type, $msg]) {
        echo '<div class="flash ' . e($type) . '" role="' . ($type === 'err' ? 'alert' : 'status') . '">' . e($msg) . '</div>';
    }
    unset($_SESSION['flash']);
}

function page_footer(string ...$scripts): void
{
    echo "</main></div>\n";
    foreach ($scripts as $s) echo '<script src="' . asset($s) . '" defer></script>';
    echo "</body></html>";
}

/** Data for page scripts. Hex-escaped so a medicine name can't close the tag. */
function json_block(string $id, $data): string
{
    return '<script type="application/json" id="' . $id . '">' . json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) . '</script>';
}

function field(string $label, string $name, $value = '', array $attrs = []): string
{
    $attrs += ['type' => 'text'];
    $hint = $attrs['hint'] ?? '';
    unset($attrs['hint']);
    $h = '';
    foreach ($attrs as $k => $v) $h .= $v === true ? " $k" : ($v === false ? '' : " $k=\"" . e($v) . '"');
    return '<label class="field"><span>' . e($label) . '</span><input name="' . e($name) . '" value="' . e($value) . "\"$h>" . ($hint ? '<small>' . e($hint) . '</small>' : '') . '</label>';
}

function select(string $label, string $name, array $options, $current = '', bool $required = false): string
{
    $h = '<label class="field"><span>' . e($label) . '</span><select name="' . e($name) . '"' . ($required ? ' required' : '') . '>';
    foreach ($options as $k => $v) $h .= '<option value="' . e($k) . '"' . ((string)$k === (string)$current ? ' selected' : '') . '>' . e($v) . '</option>';
    return $h . '</select></label>';
}

function check(string $label, string $name, bool $on): string
{
    return '<label class="check"><input type="checkbox" name="' . e($name) . '" value="1"' . ($on ? ' checked' : '') . '><span>' . e($label) . '</span></label>';
}

/** Tag for a batch's expiry date. The word carries the meaning; colour repeats it. */
function expiry_tag(string $date): string
{
    $days = (int)round((strtotime($date) - strtotime(date('Y-m-d'))) / 86400);
    if ($days <= 0) return '<span class="tag bad">Expired</span>';
    if ($days <= (int)setting('expiry_warning_days')) return '<span class="tag warn">' . $days . ' days left</span>';
    return '<span class="tag">In date</span>';
}

/** Single-series column chart in plain HTML, with hover text and a table view. */
function bar_chart(string $title, array $points): void
{
    $max = max(1, ...array_map('floatval', array_column($points, 'value')));
    $mag = 10 ** floor(log10($max));
    foreach ([1, 2, 2.5, 5, 10] as $m) if ($m * $mag >= $max) { $top = $m * $mag; break; }
    $every = (int)ceil(count($points) / 8); ?>
<figure class="chart">
  <figcaption><?= e($title) ?></figcaption>
  <div class="plot">
    <div class="axis"><span><?= money($top) ?></span><span><?= money($top / 2) ?></span><span><?= money(0) ?></span></div>
    <div class="cols">
    <?php foreach ($points as $i => $p): ?>
      <div class="col" tabindex="0" aria-label="<?= e($p['label'] . ', ' . money($p['value'])) ?>">
        <i style="height:<?= round(max(0, (float)$p['value']) / $top * 100, 2) ?>%"></i>
        <b><?= e($p['label']) ?><br><?= money($p['value']) ?></b>
        <em><?= $i % $every === 0 ? e($p['label']) : '' ?></em>
      </div>
    <?php endforeach ?>
    </div>
  </div>
  <details><summary>Show as table</summary>
    <table><tr><th>Day</th><th class="r">Sales</th></tr>
    <?php foreach ($points as $p): ?><tr><td><?= e($p['label']) ?></td><td class="r"><?= money($p['value']) ?></td></tr><?php endforeach ?>
    </table>
  </details>
</figure>
<?php
}

function pager(int $page, int $total, int $per): void
{
    $pages = max(1, (int)ceil($total / $per));
    if ($pages < 2) return;
    $q = $_GET;
    echo '<div class="pager">';
    if ($page > 1) echo '<a class="btn" href="?' . e(http_build_query(['page' => $page - 1] + $q)) . '">Previous</a>';
    echo "<span>Page $page of $pages</span>";
    if ($page < $pages) echo '<a class="btn" href="?' . e(http_build_query(['page' => $page + 1] + $q)) . '">Next</a>';
    echo '</div>';
}

function page_no(): int { return max(1, min(100000, (int)get('page', '1'))); }
