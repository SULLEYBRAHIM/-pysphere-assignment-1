<?php
// Product pictures: uploaded photos, or a drawn pack when there is no photo.

/** URL of a medicine's picture. Needs id, image and the fields the drawing uses. */
function med_image(array $m): string
{
    if (($m['image'] ?? '') !== '') return 'uploads/' . $m['image'];
    $v = substr(md5(implode('|', [2, $m['name'], $m['strength'], $m['form'], $m['unit'], $m['category_id'] ?? ''])), 0, 8);
    return 'image.php?id=' . (int)$m['id'] . '&v=' . $v; // changes when the drawing would
}

function med_thumb(array $m): string
{
    return '<img class="thumb" src="' . e(med_image($m)) . '" alt="" width="44" height="44" loading="lazy">';
}

/**
 * Saves an uploaded picture and returns its new file name, or null if no file
 * was sent. The type comes from the file's contents; the sent name is ignored.
 */
function save_upload(string $field, string $prefix): ?string
{
    $f = $_FILES[$field] ?? null;
    if (!$f || !is_int($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'] > 8 * 1048576) {
        throw new UserError('That picture is too large. The limit is ' . min(8, (int)ini_get('upload_max_filesize')) . ' MB.');
    }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new UserError('The picture did not upload. Try again.');
    $info = @getimagesize($f['tmp_name']);
    $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
    if (!$ext) throw new UserError('Use a JPG, PNG or WebP picture.');
    if ($info[0] * $info[1] > 40000000) throw new UserError('That picture has too many pixels. Use one under 40 megapixels.');

    $name = $prefix . '-' . bin2hex(random_bytes(8)) . '.' . $ext;
    $to = __DIR__ . '/../uploads/' . $name;
    if (!is_writable(dirname($to))) throw new UserError('The uploads folder is not writable by the web server.');
    if (!shrink_image($f['tmp_name'], $to, $ext, $info) && !move_uploaded_file($f['tmp_name'], $to)) {
        throw new UserError('The picture could not be saved.');
    }
    return $name;
}

/** Scales to at most 600px and drops metadata. False when PHP's GD extension is off. */
function shrink_image(string $from, string $to, string $ext, array $info): bool
{
    $make = ['jpg' => 'imagecreatefromjpeg', 'png' => 'imagecreatefrompng', 'webp' => 'imagecreatefromwebp'][$ext];
    if (!function_exists($make)) return false;
    [$w, $h] = $info;
    $need = $w * $h * 5 + 32 * 1048576; // GD holds about 5 bytes per pixel
    $limit = ini_parse_quantity_compat((string)ini_get('memory_limit'));
    if ($limit > 0 && $need > $limit) ini_set('memory_limit', (string)$need);
    $src = @$make($from);
    if (!$src) throw new UserError('That picture is damaged. Try another.');
    $k = min(1, 600 / max($w, $h));
    [$nw, $nh] = [max(1, (int)round($w * $k)), max(1, (int)round($h * $k))];
    $dst = imagecreatetruecolor($nw, $nh);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    if ($ext === 'jpg' && function_exists('exif_read_data')) { // phone photos store rotation as metadata
        $turn = [3 => 180, 6 => 270, 8 => 90][@exif_read_data($from)['Orientation'] ?? 0] ?? 0;
        if ($turn) $dst = imagerotate($dst, $turn, 0);
    }
    return $ext === 'jpg' ? imagejpeg($dst, $to, 85) : ($ext === 'png' ? imagepng($dst, $to) : imagewebp($dst, $to, 85));
}

function ini_parse_quantity_compat(string $v): int
{
    $n = (int)$v;
    return $n * (['K' => 1024, 'M' => 1048576, 'G' => 1073741824][strtoupper(substr($v, -1))] ?? 1);
}

function delete_upload(string $name): void
{
    if (preg_match('/^[a-z]+-[0-9a-f]{16}\.(jpg|png|webp)$/', $name)) @unlink(__DIR__ . '/../uploads/' . $name);
}

/** Draws a labelled pack for a medicine: box, bottle, tube or sachet, by form and unit. */
function med_svg(array $m): string
{
    $palette = ['#17714f', '#1f5fa8', '#b4471f', '#51409c', '#a32a55', '#7a5a00', '#0f6f7c'];
    $c = $palette[(int)($m['category_id'] ?? 0) % count($palette)];
    $k = mb_strtolower($m['form'] . ' ' . $m['unit']);
    $has = fn(string ...$w) => (bool)array_filter($w, fn($x) => strpos($k, $x) !== false);
    $label = function (float $x, float $y, float $w, string $fill, int $max) use ($m) {
        // Longest word decides the size, so names never run off the pack.
        $words = preg_split('/\s+/u', $m['name'], -1, PREG_SPLIT_NO_EMPTY);
        $lines = [];
        foreach ($words as $word) {
            $last = count($lines) - 1;
            if ($last >= 0 && mb_strlen($lines[$last] . ' ' . $word) <= 11) $lines[$last] .= ' ' . $word;
            else $lines[] = $word;
        }
        $lines = array_slice($lines, 0, 3);
        $size = min($max, $w / (0.62 * max(1, ...array_map('mb_strlen', $lines))));
        $out = '';
        foreach ($lines as $i => $l) $out .= '<text x="' . $x . '" y="' . round($y + $i * $size * 1.12, 1) . '" font-size="' . round($size, 1) . '" font-weight="700" fill="' . $fill . '" text-anchor="middle">' . e($l) . '</text>';
        $sub = $m['strength'];
        if ($sub !== '') {
            $small = min(13, $w / (0.6 * mb_strlen($sub)));
            $out .= '<text x="' . $x . '" y="' . round($y + (count($lines) - 1) * $size * 1.12 + $small * 1.25 + 1, 1) . '" font-size="' . round($small, 1) . '" fill="' . $fill . '" text-anchor="middle">' . e($sub) . '</text>';
        }
        return $out;
    };
    $cross = fn($x, $y, $f) => "<path d=\"M$x {$y}h6v6h6v6h-6v6h-6v-6h-6v-6h6z\" fill=\"$f\"/>";
    if ($has('syrup', 'bottle', 'suspension', 'solution', 'liquid', 'drops')) {
        $art = "<rect x=\"82\" y=\"22\" width=\"36\" height=\"22\" rx=\"3\" fill=\"#fff\" stroke=\"$c\" stroke-width=\"2\"/><path d=\"M86 44h28v12q22 8 22 28v88a8 8 0 0 1-8 8H72a8 8 0 0 1-8-8V84q0-20 22-28z\" fill=\"$c\"/><rect x=\"64\" y=\"92\" width=\"72\" height=\"66\" fill=\"#fff\"/>" . $label(100, 114, 66, $c, 15) . $cross(97, 66, '#fff');
    } elseif ($has('tube of')) {
        $art = "<rect x=\"66\" y=\"20\" width=\"68\" height=\"24\" rx=\"5\" fill=\"#fff\" stroke=\"$c\" stroke-width=\"2\"/><rect x=\"70\" y=\"44\" width=\"60\" height=\"138\" rx=\"5\" fill=\"$c\"/><rect x=\"70\" y=\"76\" width=\"60\" height=\"72\" fill=\"#fff\"/>" . $label(100, 100, 54, $c, 15) . $cross(97, 52, '#fff');
    } elseif ($has('cream', 'ointment', 'gel', 'tube', 'lotion')) {
        $art = "<path d=\"M58 22h84l-12 124H70z\" fill=\"$c\"/><rect x=\"58\" y=\"16\" width=\"84\" height=\"10\" rx=\"2\" fill=\"$c\"/><rect x=\"78\" y=\"146\" width=\"44\" height=\"34\" rx=\"4\" fill=\"#fff\" stroke=\"$c\" stroke-width=\"2\"/>" . $label(100, 74, 58, '#fff', 15) . $cross(97, 36, '#fff');
    } elseif ($has('sachet', 'powder')) {
        $art = "<path d=\"M52 24h96v152H52z\" fill=\"#fff\" stroke=\"$c\" stroke-width=\"2\"/><path d=\"M52 24h96v16H52zM52 160h96v16H52z\" fill=\"$c\"/><path d=\"M52 124q48-24 96 0v36H52z\" fill=\"$c\" opacity=\".22\"/>" . $label(100, 74, 84, $c, 17) . $cross(97, 46, $c);
    } else {
        $art = "<path d=\"M24 58l14-14h138l-14 14z\" fill=\"$c\" opacity=\".55\"/><path d=\"M162 58l14-14v84l-14 14z\" fill=\"$c\" opacity=\".8\"/><rect x=\"24\" y=\"58\" width=\"138\" height=\"84\" fill=\"#fff\"/><rect x=\"24\" y=\"58\" width=\"138\" height=\"12\" fill=\"$c\"/>" . $label(93, 95, 122, $c, 20) . $cross(146, 118, $c);
        if ($has('capsule')) foreach ([40, 82, 124] as $x) $art .= "<g transform=\"rotate(-14 $x 164)\"><rect x=\"$x\" y=\"156\" width=\"34\" height=\"15\" rx=\"7.5\" fill=\"#fff\" stroke=\"$c\" stroke-width=\"1.5\"/><path d=\"M" . ($x + 17) . " 156h9.5a7.5 7.5 0 0 1 0 15H" . ($x + 17) . "z\" fill=\"$c\"/></g>";
        elseif ($has('tablet', 'pill', 'caplet')) foreach ([56, 100, 144] as $x) $art .= "<circle cx=\"$x\" cy=\"164\" r=\"11\" fill=\"#fff\" stroke=\"$c\" stroke-width=\"1.5\"/><path d=\"M" . ($x - 7) . " 164h14\" stroke=\"$c\" stroke-width=\"1.5\"/>";
        elseif ($has('dressing', 'bandage', 'plaster')) $art .= "<g transform=\"rotate(-8 100 166)\"><rect x=\"56\" y=\"156\" width=\"88\" height=\"20\" rx=\"10\" fill=\"#e9b48c\"/><rect x=\"86\" y=\"156\" width=\"28\" height=\"20\" fill=\"#f7dcc7\"/></g>";
    }
    return "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 200 200\" font-family=\"system-ui,Segoe UI,Arial,sans-serif\">$art</svg>";
}

/** Code 128 (set B) barcode as SVG. Throws on characters outside printable ASCII. */
function barcode_svg(string $text): string
{
    static $w = ['212222','222122','222221','121223','121322','131222','122213','122312','132212','221213','221312','231212','112232','122132','122231','113222','123122','123221','223211','221132','221231','213212','223112','312131','311222','321122','321221','312212','322112','322211','212123','212321','232121','111323','131123','131321','112313','132113','132311','211313','231113','231311','112133','112331','132131','113123','113321','133121','313121','211331','231131','213113','213311','213131','311123','311321','331121','312113','312311','332111','314111','221411','431111','111224','111422','121124','121421','141122','141221','112214','112412','122114','122411','142112','142211','241211','221114','413111','241112','134111','111242','121142','121241','114212','124112','124211','411212','421112','421211','212141','214121','412121','111143','111341','131141','114113','114311','411113','411311','113141','114131','311141','411131','211412','211214','211232'];
    if (!preg_match('/^[\x20-\x7e]+$/', $text)) throw new InvalidArgumentException('Not encodable');
    $sum = 104;
    $seq = $w[104];
    foreach (str_split($text) as $i => $ch) {
        $v = ord($ch) - 32;
        $sum += $v * ($i + 1);
        $seq .= $w[$v];
    }
    $seq .= $w[$sum % 103] . '2331112';
    $x = 10;
    $d = '';
    foreach (str_split($seq) as $i => $n) {
        if ($i % 2 === 0) $d .= "M$x 0h{$n}v40h-{$n}z";
        $x += (int)$n;
    }
    $x += 10;
    return "<svg class=\"barcode\" xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 $x 40\" preserveAspectRatio=\"none\" shape-rendering=\"crispEdges\" role=\"img\" aria-label=\"Barcode " . e($text) . "\"><path d=\"$d\"/></svg>";
}
