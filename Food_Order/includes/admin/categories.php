<?php
declare(strict_types=1);

/**
 * Tab "Danh mục": thêm, đổi tên, đổi thứ tự, xóa danh mục món ăn.
 *
 * Ràng buộc quan trọng: foods.category_id là khóa ngoại tới categories.id (không có ON DELETE CASCADE),
 * nên MySQL không cho xóa danh mục còn món. Ta kiểm tra trước để báo lỗi dễ hiểu, và vẫn bắt lỗi 1451
 * phòng khi có người thêm món vào đúng lúc đó (hai người dùng cùng thao tác).
 */

const CATEGORY_MAX_SORT = 255;      // categories.sort_order là TINYINT UNSIGNED

function admin_categories_post(string $do): ?array
{
    $id   = (int) ($_POST['id'] ?? 0);
    $name = clean_text($_POST['name'] ?? '');

    if ($do === 'delete') {
        $row = db_one('SELECT name FROM categories WHERE id = ?', [$id]);
        $n   = (int) db_value('SELECT COUNT(*) FROM foods WHERE category_id = ?', [$id], 0);
        if (!$row) {
            flash('Không tìm thấy danh mục này.', 'error');
        } elseif ($n > 0) {
            flash('Danh mục “' . $row['name'] . '” còn ' . $n . ' món. Hãy chuyển các món sang danh mục khác (hoặc xóa chúng) trước.', 'error');
        } else {
            try {
                db_exec('DELETE FROM categories WHERE id = ?', [$id]);
                flash('Đã xóa danh mục “' . $row['name'] . '”.');
            } catch (mysqli_sql_exception $e) {
                if ($e->getCode() !== 1451) {       // 1451 = còn bản ghi con tham chiếu tới
                    throw $e;
                }
                flash('Danh mục vừa có món mới nên chưa thể xóa.', 'error');
            }
        }
        redirect(admin_href('categories'));
    }

    if ($do !== 'save') {
        return null;
    }

    // Kiểm tra dữ liệu (dùng chung cho thêm và sửa)
    $len = mb_strlen($name, 'UTF-8');
    $rawSort = trim(str_param($_POST['sort_order'] ?? ''));
    $sort = $rawSort === '' ? null : filter_var($rawSort, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => CATEGORY_MAX_SORT]]);

    $error = null;
    if ($len < 2 || $len > 60) {
        $error = 'Tên danh mục từ 2 đến 60 ký tự.';
    } elseif ($sort === false) {
        $error = 'Thứ tự là số nguyên từ 0 đến ' . CATEGORY_MAX_SORT . '.';
    } elseif (db_value('SELECT 1 FROM categories WHERE name = ? AND id <> ?', [$name, $id])) {
        $error = 'Đã có danh mục tên “' . $name . '”.';
    }
    if ($error !== null) {
        flash($error, 'error');
        redirect(admin_href('categories'));
    }

    if ($id > 0) {
        if (!db_one('SELECT id FROM categories WHERE id = ?', [$id])) {
            flash('Không tìm thấy danh mục này.', 'error');
            redirect(admin_href('categories'));
        }
        db_exec('UPDATE categories SET name = ?, sort_order = COALESCE(?, sort_order) WHERE id = ?', [$name, $sort, $id]);
        flash('Đã lưu danh mục “' . $name . '”.');
    } else {
        $sort ??= min(CATEGORY_MAX_SORT, (int) db_value('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM categories', [], 1));
        db_exec('INSERT INTO categories (name, sort_order) VALUES (?, ?)', [$name, $sort]);
        flash('Đã thêm danh mục “' . $name . '”. Giờ bạn có thể thêm món vào đó.');
    }
    redirect(admin_href('categories'));
}

function admin_categories_view(?array $state): void
{
    $cats = db_all(
        'SELECT c.id, c.name, c.sort_order, COUNT(f.id) AS n
           FROM categories c LEFT JOIN foods f ON f.category_id = c.id
          GROUP BY c.id, c.name, c.sort_order
          ORDER BY c.sort_order, c.id'
    );

    admin_page_start('categories', 'Danh mục');
    ?>
  <div class="page-head">
    <h1 class="page__title">Danh mục</h1>
  </div>
  <p class="page__lead">Danh mục là các nhóm bạn thấy trên thanh lọc của thực đơn (Món chính, Đồ uống...). Số nhỏ hiện trước.</p>

  <form class="card inline-form" method="post" action="<?= e(admin_href('categories')) ?>">
    <?= csrf_field() ?><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="0">
    <div class="field">
      <label for="new-name">Thêm danh mục mới</label>
      <input id="new-name" name="name" maxlength="60" required placeholder="Ví dụ: Tráng miệng">
    </div>
    <div class="field field--narrow">
      <label for="new-sort">Thứ tự</label>
      <input id="new-sort" name="sort_order" inputmode="numeric" placeholder="Cuối">
    </div>
    <button class="btn" type="submit"><svg class="i" aria-hidden="true"><use href="#i-plus"/></svg> Thêm</button>
  </form>

  <?php if (!$cats): ?>
    <div class="empty"><p class="empty__title">Chưa có danh mục nào</p><p class="empty__text">Hãy thêm ít nhất một danh mục trước khi thêm món ăn.</p></div>
  <?php else: ?>
  <ul class="rows rows--plain">
    <?php foreach ($cats as $c): ?>
    <li class="row row--cat">
      <form class="row__edit" method="post" action="<?= e(admin_href('categories')) ?>">
        <?= csrf_field() ?><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
        <div class="field">
          <label class="sr-only" for="cat-name-<?= (int) $c['id'] ?>">Tên danh mục</label>
          <input id="cat-name-<?= (int) $c['id'] ?>" name="name" maxlength="60" required value="<?= e($c['name']) ?>">
        </div>
        <div class="field field--narrow">
          <label class="sr-only" for="cat-sort-<?= (int) $c['id'] ?>">Thứ tự</label>
          <input id="cat-sort-<?= (int) $c['id'] ?>" name="sort_order" inputmode="numeric" value="<?= (int) $c['sort_order'] ?>">
        </div>
        <button class="btn btn--small btn--ghost" type="submit">Lưu</button>
      </form>
      <p class="row__meta row__meta--count"><?= (int) $c['n'] ?> món</p>
      <form method="post" action="<?= e(admin_href('categories')) ?>" data-confirm="Xóa danh mục “<?= e($c['name']) ?>”?">
        <?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
        <button class="btn btn--small btn--ghost btn--icon-danger" type="submit" <?= $c['n'] > 0 ? 'disabled title="Danh mục còn món, chưa thể xóa"' : '' ?> aria-label="Xóa danh mục <?= e($c['name']) ?>"><svg class="i" aria-hidden="true"><use href="#i-trash"/></svg></button>
      </form>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
<?php
    admin_page_end();
}
