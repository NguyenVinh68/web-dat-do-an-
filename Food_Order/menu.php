<?php
declare(strict_types=1);

/**
 * Trang chủ + thực đơn.
 *
 * File này chỉ làm 3 việc: lấy dữ liệu (SELECT), rồi in HTML. Mọi thay đổi dữ liệu
 * (thêm giỏ, thanh toán...) đã chuyển sang ajax_cart.php – bản cũ trộn cả hai trong một file.
 * Việc lọc/sắp xếp/tìm kiếm chạy ở trình duyệt (assets/js/app.js) nên không cần tải lại trang.
 */

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/cart.php';
require __DIR__ . '/includes/orders.php';

$categories = db_all('SELECT id, name FROM categories ORDER BY sort_order, id');
$foods      = db_all(
    'SELECT id, category_id, name, description, price, image, badge
       FROM foods WHERE is_available = 1 ORDER BY sort_order, id'
);
$vouchers   = voucher_active_list();
$summary    = cart_summary();
$perCat     = array_count_values(array_column($foods, 'category_id'));
$freeFrom   = (int) config('shop.free_ship_from');

echo render('head', [
    'title'       => config('app.name') . ' – Đặt món giao tận nơi',
    'description' => config('app.tagline') . '. Chọn món, đặt hàng trong vài chạm.',
    'bodyClass'   => 'is-store',
]);
echo render('header', ['mode' => 'store', 'cartCount' => $summary['count']]);
?>

<main id="main">

  <section class="hero">
    <!-- Họa tiết gạch bông lát nền quán xưa – màu lấy từ biến CSS nên tự đổi theo giao diện sáng/tối -->
    <svg class="hero__tiles" aria-hidden="true" focusable="false">
      <defs>
        <pattern id="gach" width="96" height="96" patternUnits="userSpaceOnUse">
          <g class="t1"><circle cx="0" cy="0" r="26"/><circle cx="96" cy="0" r="26"/><circle cx="0" cy="96" r="26"/><circle cx="96" cy="96" r="26"/></g>
          <path class="t2s" d="M48 10 86 48 48 86 10 48Z"/>
          <g class="t2">
            <path id="petal" d="M48 48C40 40 40 29 48 22 56 29 56 40 48 48Z"/>
            <use href="#petal" transform="rotate(90 48 48)"/>
            <use href="#petal" transform="rotate(180 48 48)"/>
            <use href="#petal" transform="rotate(270 48 48)"/>
          </g>
          <circle class="t3" cx="48" cy="48" r="4"/>
        </pattern>
      </defs>
      <rect width="100%" height="100%" fill="url(#gach)"/>
    </svg>

    <div class="wrap hero__inner">
      <div class="hero__copy">
        <h1 class="hero__title">
          <span class="hero__line">Ăn cùng crew,</span>
          <span class="hero__line hero__line--alt">chill cùng vibe.</span>
        </h1>
        <p class="hero__lead">Món nóng giao tận nơi. Đơn từ <?= e(money($freeFrom)) ?> được miễn phí giao hàng.</p>
        <div class="hero__cta">
          <a class="btn btn--primary" href="#menu">Xem thực đơn</a>
          <a class="btn btn--light" href="order.php">Tra cứu đơn hàng</a>
        </div>
      </div>

      <div class="hero__plates" aria-hidden="true">
        <figure class="plate plate--a"><img src="image/pho.jpg" alt="" width="800" height="800" fetchpriority="high"></figure>
        <figure class="plate plate--b"><img src="image/comtam.jpg" alt="" width="800" height="800"></figure>
        <figure class="plate plate--c"><img src="image/trasua.jpg" alt="" width="800" height="800"></figure>
      </div>
    </div>
  </section>

  <?php if ($vouchers): ?>
  <section class="wrap deals" aria-labelledby="deals-title">
    <h2 class="section-title" id="deals-title">Mã ưu đãi</h2>
    <ul class="deals__list">
      <?php foreach ($vouchers as $v): ?>
      <li class="coupon">
        <p class="coupon__code"><?= e($v['code']) ?></p>
        <p class="coupon__desc"><?= e(voucher_describe($v)) ?></p>
        <button type="button" class="btn btn--ghost btn--small" data-act="voucher-pick" data-code="<?= e($v['code']) ?>">Dùng mã</button>
      </li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>

  <section class="wrap menu" id="menu" aria-labelledby="menu-title">
    <div class="menu__head">
      <h2 class="section-title" id="menu-title">Thực đơn</h2>
      <div class="menu__tools">
        <div class="chips" role="group" aria-label="Lọc theo nhóm món">
          <button type="button" class="chip" data-cat="all" aria-pressed="true">Tất cả <span class="chip__n"><?= count($foods) ?></span></button>
          <?php foreach ($categories as $c): if (empty($perCat[$c['id']])) { continue; } ?>
          <button type="button" class="chip" data-cat="<?= (int) $c['id'] ?>" aria-pressed="false"><?= e($c['name']) ?> <span class="chip__n"><?= $perCat[$c['id']] ?></span></button>
          <?php endforeach; ?>
        </div>
        <label class="sort">
          <span class="sort__label">Sắp xếp</span>
          <select id="sort">
            <option value="default">Gợi ý của quán</option>
            <option value="price-asc">Giá thấp đến cao</option>
            <option value="price-desc">Giá cao đến thấp</option>
            <option value="name">Tên A–Z</option>
          </select>
        </label>
      </div>
    </div>

    <p class="menu__count" id="result-count" aria-live="polite"><?= count($foods) ?> món</p>

    <ol class="grid" id="grid">
      <?php foreach ($foods as $i => $f):
          $inCart = (int) ($summary['qty'][$f['id']] ?? 0); ?>
      <li class="dish" data-id="<?= (int) $f['id'] ?>" data-cat="<?= (int) $f['category_id'] ?>" data-price="<?= (int) $f['price'] ?>" data-order="<?= $i ?>">
        <figure class="dish__media">
          <img src="image/<?= e($f['image']) ?>" alt="" width="800" height="800" loading="lazy" decoding="async">
          <?php if ($f['badge']): ?><span class="dish__badge"><?= e($f['badge']) ?></span><?php endif; ?>
          <span class="dish__price"><?= e(money((int) $f['price'])) ?></span>
        </figure>
        <div class="dish__body">
          <h3 class="dish__name"><?= e($f['name']) ?></h3>
          <p class="dish__desc"><?= e($f['description']) ?></p>
          <div class="dish__buy">
            <button type="button" class="btn btn--add" data-act="add" data-id="<?= (int) $f['id'] ?>" <?= $inCart ? 'hidden' : '' ?>>
              <svg class="i" aria-hidden="true"><use href="#i-plus"/></svg> Thêm vào giỏ
            </button>
            <div class="stepper stepper--card" role="group" aria-label="Số lượng <?= e($f['name']) ?>" <?= $inCart ? '' : 'hidden' ?>>
              <button type="button" class="stepper__btn" data-act="minus" data-id="<?= (int) $f['id'] ?>" aria-label="Giảm một phần <?= e($f['name']) ?>"><svg class="i" aria-hidden="true"><use href="#i-minus"/></svg></button>
              <output class="stepper__qty" data-qty><?= $inCart ?></output>
              <button type="button" class="stepper__btn" data-act="plus" data-id="<?= (int) $f['id'] ?>" aria-label="Thêm một phần <?= e($f['name']) ?>"><svg class="i" aria-hidden="true"><use href="#i-plus"/></svg></button>
            </div>
          </div>
        </div>
      </li>
      <?php endforeach; ?>
    </ol>

    <div class="empty" id="empty" hidden>
      <p class="empty__title">Không có món nào khớp <q data-empty-term></q></p>
      <p class="empty__text">Thử gõ ít chữ hơn (không cần dấu cũng được) hoặc xem lại toàn bộ thực đơn.</p>
      <button type="button" class="btn btn--ghost" data-act="reset-filter">Xem tất cả món</button>
    </div>
  </section>
</main>

<?= render('footer', [
    'overlay'     => 'store_overlays',
    'overlayVars' => ['summary' => $summary],
    'scripts'     => ['assets/js/app.js'],
]) ?>
