<?php
declare(strict_types=1);

/**
 * Tab "Thống kê": doanh thu theo ngày (biểu đồ cột SVG), món bán chạy, hình thức thanh toán.
 *
 * Nguyên tắc số liệu: doanh thu và số đơn KHÔNG tính đơn đã hủy; tỉ lệ hủy tính trên mọi đơn trong kỳ.
 * Biểu đồ được vẽ bằng PHP ra thẻ <svg> thuần (không thư viện) và có bảng số liệu đi kèm cho người dùng bàn phím/đọc màn hình.
 */

const STATS_RANGES = [7 => '7 ngày', 30 => '30 ngày', 90 => '90 ngày'];
const STATS_WEEKDAYS = ['Chủ nhật', 'Thứ hai', 'Thứ ba', 'Thứ tư', 'Thứ năm', 'Thứ sáu', 'Thứ bảy'];

function admin_stats_post(string $do): ?array
{
    return null;    // tab chỉ đọc, không có thao tác ghi
}

/** 1.250.000 -> "1,25tr"; 500.000 -> "500k" – nhãn trục ngắn gọn cho biểu đồ. */
function stats_short(int $n): string
{
    $trim = static fn (float $v): string => rtrim(rtrim(number_format($v, 2, ',', ''), '0'), ',');
    if ($n >= 1_000_000) {
        return $trim($n / 1_000_000) . 'tr';
    }
    if ($n >= 1_000) {
        return $trim($n / 1_000) . 'k';
    }
    return (string) $n;
}

/** Chọn mức trần "tròn" và bước chia cho trục tung (khoảng 4 vạch): 1, 2, 2.5, 5 × 10^k. */
function stats_scale(int $max): array
{
    $raw  = max($max, 1000) / 4;
    $pow  = 10 ** floor(log10($raw));
    $step = 10 * $pow;
    foreach ([1, 2, 2.5, 5, 10] as $m) {
        if ($raw <= $m * $pow) {
            $step = $m * $pow;
            break;
        }
    }
    $step = (int) $step;
    return [(int) (ceil(max($max, 1) / $step) * $step), $step];
}

/** Thu thập số liệu cho một khoảng thời gian. */
function admin_stats_collect(int $days): array
{
    $today     = (string) db_value('SELECT CURDATE()');
    $since     = (new DateTimeImmutable($today))->modify('-' . ($days - 1) . ' days')->format('Y-m-d');
    $prevSince = (new DateTimeImmutable($since))->modify('-' . $days . ' days')->format('Y-m-d');

    $summary = static fn (string $from, ?string $to): array => db_one(
        "SELECT COUNT(*) AS all_n,
                COALESCE(SUM(status = 'cancelled'), 0) AS cancelled,
                COALESCE(SUM(status <> 'cancelled'), 0) AS n,
                COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN total END), 0) AS revenue
           FROM orders WHERE created_at >= ?" . ($to ? ' AND created_at < ?' : ''),
        $to ? [$from, $to] : [$from]
    );

    $cur  = $summary($since, null);
    $prev = $summary($prevSince, $since);

    $perDay = array_column(db_all(
        "SELECT DATE(created_at) AS d, COUNT(*) AS n, SUM(total) AS revenue
           FROM orders WHERE status <> 'cancelled' AND created_at >= ? GROUP BY DATE(created_at)",
        [$since]
    ), null, 'd');

    $series = [];
    for ($i = 0; $i < $days; $i++) {
        $d = (new DateTimeImmutable($since))->modify("+{$i} days");
        $key = $d->format('Y-m-d');
        $series[] = [
            'date'    => $key,
            'label'   => $d->format('d/m'),
            'weekday' => STATS_WEEKDAYS[(int) $d->format('w')],
            'n'       => (int) ($perDay[$key]['n'] ?? 0),
            'revenue' => (int) ($perDay[$key]['revenue'] ?? 0),
        ];
    }

    $top = db_all(
        "SELECT oi.food_name AS name, SUM(oi.quantity) AS qty, SUM(oi.quantity * oi.price) AS revenue
           FROM order_items oi JOIN orders o ON o.id = oi.order_id
          WHERE o.status <> 'cancelled' AND o.created_at >= ?
          GROUP BY oi.food_name ORDER BY qty DESC, revenue DESC LIMIT 5",
        [$since]
    );

    $payments = db_all(
        "SELECT payment_method AS method, COUNT(*) AS n, SUM(total) AS revenue
           FROM orders WHERE status <> 'cancelled' AND created_at >= ?
          GROUP BY payment_method ORDER BY n DESC",
        [$since]
    );

    return compact('cur', 'prev', 'series', 'top', 'payments', 'since', 'today');
}

/** Mũi tên + % thay đổi so với kỳ trước. Cố ý KHÔNG tô xanh/đỏ: tăng không phải lúc nào cũng tốt (ví dụ tỉ lệ hủy). */
function stats_delta(float|int $now, float|int $before, int $days): string
{
    if ($before <= 0) {
        return '<dd class="kpi__delta">Chưa có số liệu ' . $days . ' ngày trước để so sánh</dd>';
    }
    $pct = (int) round(($now - $before) / $before * 100);
    if ($pct === 0) {
        return '<dd class="kpi__delta">Không đổi so với ' . $days . ' ngày trước</dd>';
    }
    $icon = $pct > 0 ? 'i-up' : 'i-down';
    return '<dd class="kpi__delta"><svg class="i" aria-hidden="true"><use href="#' . $icon . '"/></svg> '
        . ($pct > 0 ? 'Tăng ' : 'Giảm ') . abs($pct) . '% so với ' . $days . ' ngày trước</dd>';
}

/** Vẽ biểu đồ cột doanh thu theo ngày thành chuỗi <svg>. */
function stats_chart_svg(array $series): string
{
    $n = count($series);
    $W = 720; $H = 270;
    $mL = 46; $mR = 8; $mT = 22; $mB = 34;
    $pw = $W - $mL - $mR;
    $ph = $H - $mT - $mB;
    $y0 = $mT + $ph;

    $max = max(array_column($series, 'revenue'));
    [$top, $step] = stats_scale($max);
    $band = $pw / $n;
    $bw   = max(3.0, min(28.0, $band * 0.62));     // cột mảnh, luôn chừa khoảng hở giữa các cột
    $f    = static fn (float $v): string => rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.');

    // Nhãn trục ngang: 7 ngày thì ghi hết; 30/90 ngày thì thưa ra để không đè nhau.
    $every = $n <= 7 ? 1 : ($n <= 31 ? 5 : 15);
    $peakIdx = array_search($max, array_column($series, 'revenue'), true);

    $o  = '<svg class="viz" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="Biểu đồ cột doanh thu theo ngày, '
        . e($series[0]['label']) . ' đến ' . e($series[$n - 1]['label']) . '. Xem số liệu chi tiết ở bảng bên dưới.">';

    // Đường kẻ ngang mờ + nhãn trục tung
    for ($v = 0; $v <= $top; $v += $step) {
        $y = $y0 - $v / $top * $ph;
        $o .= '<line class="viz__grid' . ($v === 0 ? ' viz__grid--base' : '') . '" x1="' . $mL . '" x2="' . ($W - $mR) . '" y1="' . $f($y) . '" y2="' . $f($y) . '"/>';
        $o .= '<text class="viz__tick" x="' . ($mL - 8) . '" y="' . $f($y + 4) . '" text-anchor="end">' . e(stats_short($v)) . '</text>';
    }

    foreach ($series as $i => $d) {
        $x  = $mL + $i * $band + ($band - $bw) / 2;
        $h  = $d['revenue'] / $top * $ph;
        $tip = $d['weekday'] . ' ' . $d['label'];
        $o .= '<g class="viz__col" data-tip-title="' . e($tip) . '" data-tip-revenue="' . e(money($d['revenue'])) . '" data-tip-orders="' . $d['n'] . '">';
        $o .= '<rect class="viz__hit" x="' . $f($mL + $i * $band) . '" y="' . $mT . '" width="' . $f($band) . '" height="' . $ph . '"/>';
        if ($h >= 1) {
            $r = min(4.0, $bw / 2, $h);
            $o .= '<path class="viz__bar" d="M' . $f($x) . ' ' . $f($y0)
                . 'V' . $f($y0 - $h + $r) . 'Q' . $f($x) . ' ' . $f($y0 - $h) . ' ' . $f($x + $r) . ' ' . $f($y0 - $h)
                . 'H' . $f($x + $bw - $r) . 'Q' . $f($x + $bw) . ' ' . $f($y0 - $h) . ' ' . $f($x + $bw) . ' ' . $f($y0 - $h + $r)
                . 'V' . $f($y0) . 'Z"/>';
        }
        $o .= '</g>';

        if ($i % $every === 0 || $i === $n - 1 && $n - 1 - (int) (floor(($n - 1) / $every) * $every) >= $every / 2) {
            $o .= '<text class="viz__tick" x="' . $f($mL + $i * $band + $band / 2) . '" y="' . ($H - 10) . '" text-anchor="middle">' . e($d['label']) . '</text>';
        }
    }

    // Ghi nhãn trực tiếp đúng một điểm: ngày cao nhất (không ghi số lên mọi cột).
    if ($max > 0 && $peakIdx !== false) {
        $px = $mL + $peakIdx * $band + $band / 2;
        $py = $y0 - $max / $top * $ph - 7;
        $anchor = $px < $mL + 40 ? 'start' : ($px > $W - $mR - 40 ? 'end' : 'middle');
        $o .= '<text class="viz__peak" x="' . $f($px) . '" y="' . $f(max(12.0, $py)) . '" text-anchor="' . $anchor . '">' . e(money($max)) . '</text>';
    }
    return $o . '</svg>';
}

function admin_stats_view(?array $state): void
{
    $days = (int) ($_GET['days'] ?? 30);
    if (!isset(STATS_RANGES[$days])) {
        $days = 30;
    }
    $s = admin_stats_collect($days);
    $cur = $s['cur'];
    $prev = $s['prev'];

    $orders  = (int) $cur['n'];
    $revenue = (int) $cur['revenue'];
    $aov     = $orders > 0 ? intdiv($revenue, $orders) : 0;
    $prevAov = (int) $prev['n'] > 0 ? intdiv((int) $prev['revenue'], (int) $prev['n']) : 0;
    $cancelRate = (int) $cur['all_n'] > 0 ? round((int) $cur['cancelled'] / (int) $cur['all_n'] * 100) : 0;

    $maxQty = $s['top'] ? max(array_column($s['top'], 'qty')) : 1;
    $payTotal = array_sum(array_column($s['payments'], 'n')) ?: 1;

    admin_page_start('stats', 'Thống kê');
    ?>
  <div class="page-head">
    <h1 class="page__title">Thống kê</h1>
    <nav class="chips" aria-label="Khoảng thời gian">
      <?php foreach (STATS_RANGES as $d => $label): ?>
        <a class="chip" href="<?= e(admin_href('stats', ['days' => $d === 30 ? null : $d])) ?>" <?= $d === $days ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
  </div>
  <p class="page__lead">Từ <?= e(date('d/m/Y', strtotime($s['since']))) ?> đến hôm nay. Đơn đã hủy không tính vào doanh thu và số đơn.</p>

  <dl class="kpis">
    <div class="kpi"><dt>Doanh thu</dt><dd class="kpi__value"><?= e(money($revenue)) ?></dd><?= stats_delta($revenue, (int) $prev['revenue'], $days) ?></div>
    <div class="kpi"><dt>Số đơn</dt><dd class="kpi__value"><?= $orders ?></dd><?= stats_delta($orders, (int) $prev['n'], $days) ?></div>
    <div class="kpi"><dt>Giá trị mỗi đơn</dt><dd class="kpi__value"><?= e(money($aov)) ?></dd><?= stats_delta($aov, $prevAov, $days) ?></div>
    <div class="kpi"><dt>Tỉ lệ hủy</dt><dd class="kpi__value"><?= (int) $cancelRate ?>%</dd><dd class="kpi__delta"><?= (int) $cur['cancelled'] ?> / <?= (int) $cur['all_n'] ?> đơn</dd></div>
  </dl>

  <section class="card panel" aria-labelledby="chart-title">
    <h2 class="panel__title" id="chart-title">Doanh thu theo ngày</h2>
    <?php if ($revenue === 0): ?>
      <div class="empty empty--inline"><p class="empty__title">Chưa có doanh thu trong khoảng này</p><p class="empty__text">Khi có đơn mới, biểu đồ sẽ hiện ở đây.</p></div>
    <?php else: ?>
      <div class="viz-wrap" data-chart>
        <div class="viz-scroll" tabindex="0" role="group" aria-label="Biểu đồ, cuộn ngang để xem thêm"><?= stats_chart_svg($s['series']) ?></div>
        <p class="hint viz-hint">Vuốt ngang để xem các ngày trước.</p>
        <div class="tip" data-tip hidden></div>
      </div>
      <details class="table-toggle">
        <summary>Xem dạng bảng</summary>
        <div class="table-scroll">
          <table class="data">
            <thead><tr><th scope="col">Ngày</th><th scope="col" class="num">Số đơn</th><th scope="col" class="num">Doanh thu</th></tr></thead>
            <tbody>
              <?php foreach (array_reverse($s['series']) as $d): ?>
                <tr><th scope="row"><?= e($d['weekday']) ?>, <?= e($d['label']) ?></th><td class="num"><?= $d['n'] ?></td><td class="num"><?= e(money($d['revenue'])) ?></td></tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </details>
    <?php endif; ?>
  </section>

  <div class="panels">
    <section class="card panel" aria-labelledby="top-title">
      <h2 class="panel__title" id="top-title">Món bán chạy</h2>
      <?php if (!$s['top']): ?>
        <p class="panel__empty">Chưa có món nào được bán trong khoảng này.</p>
      <?php else: ?>
      <ol class="meters">
        <?php foreach ($s['top'] as $t): ?>
        <li class="meter">
          <span class="meter__name"><?= e($t['name']) ?></span>
          <span class="meter__track" aria-hidden="true"><span class="meter__fill" style="--w: <?= round((int) $t['qty'] / $maxQty * 100, 1) ?>%"></span></span>
          <span class="meter__value"><b><?= (int) $t['qty'] ?></b> phần<small><?= e(money((int) $t['revenue'])) ?></small></span>
        </li>
        <?php endforeach; ?>
      </ol>
      <?php endif; ?>
    </section>

    <section class="card panel" aria-labelledby="pay-title">
      <h2 class="panel__title" id="pay-title">Hình thức thanh toán</h2>
      <?php if (!$s['payments']): ?>
        <p class="panel__empty">Chưa có đơn nào trong khoảng này.</p>
      <?php else: ?>
      <ol class="meters">
        <?php foreach ($s['payments'] as $p): $share = (int) round((int) $p['n'] / $payTotal * 100); ?>
        <li class="meter">
          <span class="meter__name"><?= e(PAYMENT_METHODS[$p['method']] ?? $p['method']) ?></span>
          <span class="meter__track" aria-hidden="true"><span class="meter__fill" style="--w: <?= $share ?>%"></span></span>
          <span class="meter__value"><b><?= $share ?>%</b> · <?= (int) $p['n'] ?> đơn<small><?= e(money((int) $p['revenue'])) ?></small></span>
        </li>
        <?php endforeach; ?>
      </ol>
      <?php endif; ?>
    </section>
  </div>
<?php
    admin_page_end();
}
