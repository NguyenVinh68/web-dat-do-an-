<?php
declare(strict_types=1);

/**
 * Tab "Món ăn": danh sách, thêm, sửa, ẩn/hiện, xóa món + tải ảnh.
 *
 * Luồng chung của mọi thao tác ghi (mẫu "Post → Redirect → Get"):
 *   Form POST  ->  kiểm tra CSRF (admin.php)  ->  kiểm tra dữ liệu  ->  ghi DB  ->  flash() + redirect  ->  GET danh sách
 * Chuyển hướng sau khi POST giúp bấm F5 không bị gửi lại form (tạo trùng món).
 * Riêng khi dữ liệu SAI, ta KHÔNG chuyển hướng mà in lại form kèm lỗi và giá trị người dùng đã gõ.
 */

const FOOD_PRICE_MIN = 1000;
const FOOD_PRICE_MAX = 10_000_000;

/** Bộ lọc danh sách món: cat = all | hidden | <id danh mục>, q = từ khóa. */
function admin_foods_filters(array $src): array
{
    $cat = str_param($src['cat'] ?? 'all');
    if ($cat !== 'all' && $cat !== 'hidden' && !ctype_digit($cat)) {
        $cat = 'all';
    }
    return ['cat' => $cat, 'q' => clean_text($src['q'] ?? '')];
}

function admin_foods_href(array $f, array $override = []): string
{
    $args = array_merge($f, $override);
    if ($args['cat'] === 'all') {
        $args['cat'] = null;
    }
    return admin_href('foods', $args);
}

/** Kiểm tra dữ liệu form món ăn. @return array{0:array,1:array<string,string>} [dữ liệu sạch, lỗi theo ô] */
function admin_foods_validate(array $in): array
{
    $errors = [];
    $len = static fn (string $s): int => mb_strlen($s, 'UTF-8');

    $name  = clean_text($in['name'] ?? '');
    $desc  = clean_text($in['description'] ?? '');
    $badge = clean_text($in['badge'] ?? '');
    $price = parse_amount($in['price'] ?? '');
    $catId = (int) ($in['category_id'] ?? 0);

    if ($len($name) < 2 || $len($name) > 120) {
        $errors['name'] = 'Tên món từ 2 đến 120 ký tự.';
    }
    if (!db_value('SELECT 1 FROM categories WHERE id = ?', [$catId])) {
        $errors['category_id'] = 'Chọn một danh mục.';
    }
    if ($price === null || $price < FOOD_PRICE_MIN || $price > FOOD_PRICE_MAX) {
        $errors['price'] = 'Giá từ ' . money(FOOD_PRICE_MIN) . ' đến ' . money(FOOD_PRICE_MAX) . ' (chỉ nhập số).';
    }
    if ($len($desc) > 255) {
        $errors['description'] = 'Mô tả tối đa 255 ký tự.';
    }
    if ($len($badge) > 30) {
        $errors['badge'] = 'Nhãn tối đa 30 ký tự.';
    }

    $sort = null;                                   // để trống = xếp cuối danh sách
    $rawSort = trim(str_param($in['sort_order'] ?? ''));
    if ($rawSort !== '') {
        $sort = filter_var($rawSort, FILTER_VALIDATE_INT, ['options' => ['min_range' => -32768, 'max_range' => 32767]]);
        if ($sort === false) {
            $errors['sort_order'] = 'Thứ tự là một số nguyên từ -32768 đến 32767.';
            $sort = null;
        }
    }

    return [[
        'name' => $name, 'category_id' => $catId, 'price' => (int) $price, 'description' => $desc,
        'badge' => $badge === '' ? null : $badge, 'sort_order' => $sort, 'is_available' => isset($in['is_available']) ? 1 : 0,
    ], $errors];
}

function admin_foods_post(string $do): ?array
{
    $f  = admin_foods_filters($_GET);       // form gửi tới URL có sẵn bộ lọc, nên sau khi xử lý quay về đúng chỗ cũ
    $id = (int) ($_POST['id'] ?? 0);

    if ($do === 'toggle') {
        $row = db_one('SELECT name, is_available FROM foods WHERE id = ?', [$id]);
        if ($row) {
            $now = $row['is_available'] ? 0 : 1;
            db_exec('UPDATE foods SET is_available = ? WHERE id = ?', [$now, $id]);
            flash('Đã ' . ($now ? 'hiện lại' : 'ẩn') . ' món “' . $row['name'] . '” ' . ($now ? 'trên' : 'khỏi') . ' thực đơn.');
        } else {
            flash('Không tìm thấy món này.', 'error');
        }
        redirect(admin_foods_href($f));
    }

    if ($do === 'delete') {
        $row = db_one('SELECT name, image FROM foods WHERE id = ?', [$id]);
        if ($row) {
            // order_items.food_id có ON DELETE SET NULL và đã lưu sẵn tên + giá lúc mua nên đơn cũ vẫn nguyên vẹn.
            db_exec('DELETE FROM foods WHERE id = ?', [$id]);
            image_delete($row['image']);
            flash('Đã xóa món “' . $row['name'] . '”.');
        } else {
            flash('Không tìm thấy món này.', 'error');
        }
        redirect(admin_foods_href($f));
    }

    if ($do !== 'save') {
        return null;
    }

    // ---- Thêm / sửa -----------------------------------------------------------
    $current = $id > 0 ? db_one('SELECT * FROM foods WHERE id = ?', [$id]) : null;
    if ($id > 0 && !$current) {
        flash('Món này không còn tồn tại.', 'error');
        redirect(admin_foods_href($f));
    }

    [$data, $errors] = admin_foods_validate($_POST);

    $upload    = $_FILES['image'] ?? null;
    $hasUpload = $upload && (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $newImage  = null;

    if (!$errors && $hasUpload) {                   // chỉ xử lý ảnh khi các ô khác đã hợp lệ (đỡ tạo file rác)
        $saved = image_save_upload($upload);
        if (isset($saved['error'])) {
            $errors['image'] = $saved['error'];
        } else {
            $newImage = $saved['name'];
        }
    }

    if ($errors) {
        return ['errors' => $errors, 'old' => strings_only($_POST), 'food' => $current, 'lost_upload' => $hasUpload && !isset($errors['image'])];
    }

    if ($data['sort_order'] === null) {
        $data['sort_order'] = $current ? (int) $current['sort_order'] : (int) db_value('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM foods', [], 1);
    }
    $image = $newImage ?? ($current['image'] ?? IMAGE_PLACEHOLDER);

    try {
        if ($current) {
            db_exec(
                'UPDATE foods SET category_id = ?, name = ?, description = ?, price = ?, image = ?, badge = ?, is_available = ?, sort_order = ? WHERE id = ?',
                [$data['category_id'], $data['name'], $data['description'], $data['price'], $image, $data['badge'], $data['is_available'], $data['sort_order'], $id]
            );
        } else {
            db_exec(
                'INSERT INTO foods (category_id, name, description, price, image, badge, is_available, sort_order) VALUES (?,?,?,?,?,?,?,?)',
                [$data['category_id'], $data['name'], $data['description'], $data['price'], $image, $data['badge'], $data['is_available'], $data['sort_order']]
            );
        }
    } catch (Throwable $e) {
        if ($newImage) {
            image_delete($newImage);                // ghi DB lỗi thì dọn ảnh vừa lưu, không để file mồ côi
        }
        throw $e;
    }

    if ($newImage && $current) {
        image_delete($current['image']);            // ảnh cũ không còn ai dùng -> xóa (ảnh mẫu đi kèm bộ code thì được giữ)
    }

    flash($current ? 'Đã lưu thay đổi cho món “' . $data['name'] . '”.' : 'Đã thêm món “' . $data['name'] . '” vào thực đơn.');
    redirect(admin_foods_href($f));
}

function admin_foods_view(?array $state): void
{
    $editId = (int) ($_GET['edit'] ?? 0);
    if (isset($_GET['new']) || $editId > 0 || $state !== null) {
        admin_foods_form_view($state);
        return;
    }
    admin_foods_list_view();
}

// ---------------------------------------------------------------------------
//  Danh sách món
// ---------------------------------------------------------------------------
function admin_foods_list_view(): void
{
    $f = admin_foods_filters($_GET);

    $where  = [];
    $params = [];
    if ($f['cat'] === 'hidden') {
        $where[] = 'f.is_available = 0';
    } elseif ($f['cat'] !== 'all') {
        $where[]  = 'f.category_id = ?';
        $params[] = (int) $f['cat'];
    }
    if ($f['q'] !== '') {
        $where[]  = 'f.name LIKE ?';
        $params[] = '%' . addcslashes($f['q'], '%_\\') . '%';
    }
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $foods = db_all(
        "SELECT f.id, f.name, f.price, f.image, f.badge, f.is_available, f.sort_order, c.name AS cat_name,
                COALESCE(s.qty, 0) AS sold
           FROM foods f
           JOIN categories c ON c.id = f.category_id
           LEFT JOIN (SELECT oi.food_id, SUM(oi.quantity) AS qty
                        FROM order_items oi JOIN orders o ON o.id = oi.order_id
                       WHERE o.status <> 'cancelled' AND oi.food_id IS NOT NULL
                       GROUP BY oi.food_id) s ON s.food_id = f.id
           {$whereSql}
          ORDER BY f.sort_order, f.id",
        $params
    );

    $cats   = db_all('SELECT c.id, c.name, COUNT(f.id) AS n FROM categories c LEFT JOIN foods f ON f.category_id = c.id GROUP BY c.id, c.name, c.sort_order ORDER BY c.sort_order, c.id');
    $total  = (int) db_value('SELECT COUNT(*) FROM foods', [], 0);
    $hidden = (int) db_value('SELECT COUNT(*) FROM foods WHERE is_available = 0', [], 0);

    admin_page_start('foods', 'Món ăn');
    ?>
  <div class="page-head">
    <h1 class="page__title">Món ăn</h1>
    <a class="btn" href="<?= e(admin_href('foods', ['new' => 1])) ?>"><svg class="i" aria-hidden="true"><use href="#i-plus"/></svg> Thêm món</a>
  </div>

  <div class="admin__tools">
    <nav class="chips" aria-label="Lọc theo danh mục">
      <a class="chip" href="<?= e(admin_foods_href($f, ['cat' => 'all'])) ?>" <?= $f['cat'] === 'all' ? 'aria-current="page"' : '' ?>>Tất cả <span class="chip__n"><?= $total ?></span></a>
      <?php foreach ($cats as $c): ?>
        <a class="chip" href="<?= e(admin_foods_href($f, ['cat' => $c['id']])) ?>" <?= $f['cat'] === (string) $c['id'] ? 'aria-current="page"' : '' ?>><?= e($c['name']) ?> <span class="chip__n"><?= (int) $c['n'] ?></span></a>
      <?php endforeach; ?>
      <a class="chip" href="<?= e(admin_foods_href($f, ['cat' => 'hidden'])) ?>" <?= $f['cat'] === 'hidden' ? 'aria-current="page"' : '' ?>>Đang ẩn <span class="chip__n"><?= $hidden ?></span></a>
    </nav>
    <form class="admin__search" method="get" action="admin.php" role="search">
      <input type="hidden" name="tab" value="foods">
      <?php if ($f['cat'] !== 'all'): ?><input type="hidden" name="cat" value="<?= e($f['cat']) ?>"><?php endif; ?>
      <label class="sr-only" for="food-q">Tìm món</label>
      <input id="food-q" name="q" type="search" value="<?= e($f['q']) ?>" placeholder="Tìm tên món">
      <button class="btn btn--small" type="submit">Tìm</button>
    </form>
  </div>

  <?php if (!$foods): ?>
    <div class="empty">
      <p class="empty__title"><?= $total === 0 ? 'Thực đơn đang trống' : 'Không có món nào' ?></p>
      <p class="empty__text"><?= $total === 0 ? 'Thêm món đầu tiên để khách bắt đầu đặt hàng.' : 'Thử đổi bộ lọc hoặc từ khóa tìm kiếm.' ?></p>
      <a class="btn btn--ghost" href="<?= e($total === 0 ? admin_href('foods', ['new' => 1]) : admin_href('foods')) ?>"><?= $total === 0 ? 'Thêm món' : 'Xem tất cả món' ?></a>
    </div>
  <?php else: ?>
  <ul class="rows">
    <?php foreach ($foods as $d): $on = (bool) $d['is_available']; ?>
    <li class="row <?= $on ? '' : 'is-off' ?>">
      <img class="row__thumb" src="image/thumb/<?= e($d['image']) ?>" alt="" width="64" height="64" loading="lazy">
      <div class="row__main">
        <p class="row__title"><?= e($d['name']) ?><?php if ($d['badge']): ?> <span class="tag"><?= e($d['badge']) ?></span><?php endif; ?></p>
        <p class="row__meta"><?= e($d['cat_name']) ?> · Đã bán <?= (int) $d['sold'] ?> phần · Thứ tự <?= (int) $d['sort_order'] ?></p>
      </div>
      <p class="row__price"><?= e(money((int) $d['price'])) ?></p>
      <span class="status <?= $on ? 'status--on' : 'status--off' ?>"><?= $on ? 'Đang bán' : 'Đang ẩn' ?></span>
      <div class="row__actions">
        <a class="btn btn--small btn--ghost" href="<?= e(admin_href('foods', ['edit' => $d['id']] + array_filter($f, static fn ($v) => $v !== 'all' && $v !== ''))) ?>" aria-label="Sửa món <?= e($d['name']) ?>">
          <svg class="i" aria-hidden="true"><use href="#i-edit"/></svg> Sửa
        </a>
        <form method="post" action="<?= e(admin_foods_href($f)) ?>">
          <?= csrf_field() ?><input type="hidden" name="do" value="toggle"><input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
          <button class="btn btn--small btn--ghost" type="submit" aria-label="<?= $on ? 'Ẩn' : 'Hiện' ?> món <?= e($d['name']) ?>">
            <svg class="i" aria-hidden="true"><use href="#<?= $on ? 'i-eye-off' : 'i-eye' ?>"/></svg> <?= $on ? 'Ẩn' : 'Hiện' ?>
          </button>
        </form>
        <form method="post" action="<?= e(admin_foods_href($f)) ?>" data-confirm="Xóa món “<?= e($d['name']) ?>” khỏi thực đơn? Các đơn đã bán vẫn giữ nguyên tên và giá cũ. Nếu chỉ muốn tạm ngưng bán, hãy dùng nút Ẩn.">
          <?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
          <button class="btn btn--small btn--ghost btn--icon-danger" type="submit" aria-label="Xóa món <?= e($d['name']) ?>"><svg class="i" aria-hidden="true"><use href="#i-trash"/></svg></button>
        </form>
      </div>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
<?php
    admin_page_end();
}

// ---------------------------------------------------------------------------
//  Form thêm / sửa món
// ---------------------------------------------------------------------------
function admin_foods_form_view(?array $state): void
{
    $f      = admin_foods_filters($_GET);
    $errors = $state['errors'] ?? [];
    $editId = (int) ($state['food']['id'] ?? ($_GET['edit'] ?? 0));
    $food   = $state['food'] ?? ($editId > 0 ? db_one('SELECT * FROM foods WHERE id = ?', [$editId]) : null);

    if ($editId > 0 && !$food) {
        flash('Món này không còn tồn tại.', 'error');
        redirect(admin_foods_href($f));
    }

    // Giá trị hiển thị trong ô: ưu tiên cái người dùng vừa gõ (khi có lỗi), rồi tới dữ liệu trong DB, cuối cùng là mặc định.
    $old = $state['old'] ?? null;
    $val = static fn (string $key, mixed $default = '') => $old !== null ? ($old[$key] ?? $default) : ($food[$key] ?? $default);
    $isOn = $old !== null ? isset($old['is_available']) : (bool) ($food['is_available'] ?? true);
    $cats = db_all('SELECT id, name FROM categories ORDER BY sort_order, id');
    $image = $food['image'] ?? IMAGE_PLACEHOLDER;
    $title = $food ? 'Sửa món' : 'Thêm món mới';

    $err = static fn (string $key): string => isset($errors[$key])
        ? '<p class="field-error" id="err-' . e($key) . '" role="alert">' . e($errors[$key]) . '</p>' : '';
    $inv = static fn (string $key): string => isset($errors[$key]) ? 'aria-invalid="true" aria-describedby="err-' . e($key) . '"' : '';

    admin_page_start('foods', $title);
    ?>
  <a class="back-link" href="<?= e(admin_foods_href($f)) ?>"><svg class="i" aria-hidden="true"><use href="#i-back"/></svg> Danh sách món</a>
  <h1 class="page__title"><?= e($title) ?></h1>

  <?php if ($errors): ?>
    <p class="notice" role="alert">Chưa lưu được. Hãy sửa các ô được đánh dấu rồi bấm Lưu lại.<?= !empty($state['lost_upload']) ? ' Bạn cũng cần chọn lại ảnh (trình duyệt không giữ file đã chọn).' : '' ?></p>
  <?php endif; ?>

  <form class="card form" method="post" enctype="multipart/form-data" action="<?= e($food ? admin_href('foods', ['edit' => $food['id']]) : admin_href('foods', ['new' => 1])) ?>" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="do" value="save">
    <input type="hidden" name="id" value="<?= (int) ($food['id'] ?? 0) ?>">

    <div class="form__media">
      <div class="upload">
        <img class="upload__img" id="img-preview" src="image/<?= e($image) ?>" alt="Ảnh món hiện tại" width="240" height="240" data-original="image/<?= e($image) ?>">
      </div>
      <div class="field">
        <label for="image">Ảnh món <span class="optional">(không bắt buộc)</span></label>
        <input id="image" name="image" type="file" accept="image/jpeg,image/png,image/webp" <?= $inv('image') ?> data-image-input>
        <p class="hint">JPG, PNG hoặc WebP, từ 300px trở lên. Hệ thống tự cắt vuông ở giữa và nén lại. Ảnh nên chụp từ trên xuống, đủ sáng.</p>
        <?= $err('image') ?>
      </div>
    </div>

    <div class="form__fields">
      <div class="field">
        <label for="name">Tên món</label>
        <input id="name" name="name" maxlength="120" required value="<?= e((string) $val('name')) ?>" <?= $inv('name') ?> placeholder="Ví dụ: Bánh mì chả cá">
        <?= $err('name') ?>
      </div>

      <div class="form__two">
        <div class="field">
          <label for="category_id">Danh mục</label>
          <select id="category_id" name="category_id" required <?= $inv('category_id') ?>>
            <option value="">– Chọn danh mục –</option>
            <?php foreach ($cats as $c): ?>
              <option value="<?= (int) $c['id'] ?>" <?= (int) $val('category_id', 0) === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <?= $err('category_id') ?>
        </div>
        <div class="field">
          <label for="price">Giá bán (₫)</label>
          <input id="price" name="price" inputmode="numeric" autocomplete="off" required value="<?= e($old !== null ? str_param($old['price'] ?? '') : ($food ? number_format((int) $food['price'], 0, ',', '.') : '')) ?>" <?= $inv('price') ?> placeholder="45.000" data-money>
          <p class="hint" data-money-hint>Chỉ nhập số, ví dụ 45000 hoặc 45.000.</p>
          <?= $err('price') ?>
        </div>
      </div>

      <div class="field">
        <label for="description">Mô tả ngắn <span class="optional">(hiện dưới tên món)</span></label>
        <textarea id="description" name="description" rows="3" maxlength="255" <?= $inv('description') ?> placeholder="Nguyên liệu, hương vị, khẩu phần..."><?= e((string) $val('description')) ?></textarea>
        <?= $err('description') ?>
      </div>

      <div class="form__two">
        <div class="field">
          <label for="badge">Nhãn nhỏ <span class="optional">(không bắt buộc)</span></label>
          <input id="badge" name="badge" list="badge-list" maxlength="30" value="<?= e((string) ($val('badge') ?? '')) ?>" <?= $inv('badge') ?> placeholder="Bán chạy">
          <datalist id="badge-list"><option value="Bán chạy"><option value="Món mới"><option value="Cay"><option value="Chay"><option value="Combo"></datalist>
          <?= $err('badge') ?>
        </div>
        <div class="field">
          <label for="sort_order">Thứ tự hiển thị <span class="optional">(nhỏ hiện trước)</span></label>
          <input id="sort_order" name="sort_order" inputmode="numeric" value="<?= e((string) $val('sort_order')) ?>" <?= $inv('sort_order') ?> placeholder="Để trống = cuối danh sách">
          <?= $err('sort_order') ?>
        </div>
      </div>

      <label class="check">
        <input type="checkbox" name="is_available" value="1" <?= $isOn ? 'checked' : '' ?>>
        <span class="check__box" aria-hidden="true"><svg class="i"><use href="#i-check"/></svg></span>
        <span><b>Đang bán</b><small>Bỏ chọn nếu món tạm hết – món sẽ ẩn khỏi thực đơn nhưng vẫn giữ trong danh sách này.</small></span>
      </label>
    </div>

    <div class="form__actions">
      <button class="btn" type="submit">Lưu món</button>
      <a class="btn btn--ghost" href="<?= e(admin_foods_href($f)) ?>">Hủy</a>
    </div>
  </form>
<?php
    admin_page_end();
}
