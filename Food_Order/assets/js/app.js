/*
 * EatCrew – giao diện cửa hàng (JavaScript thuần, không dùng thư viện).
 *
 *   1. Tiện ích + gọi API  (api())          – nói chuyện với ajax_cart.php
 *   2. Lớp phủ             (openLayer())    – ngăn kéo giỏ hàng, hộp thoại "đã nhận đơn"
 *   3. Giỏ hàng            (applyCart())    – cập nhật giao diện theo dữ liệu server trả về
 *   4. Thanh toán          (form #checkout-form)
 *   5. Tìm / lọc / sắp xếp món (không cần tải lại trang)
 *
 * Nguyên tắc: JS chỉ HIỂN THỊ. Mọi con số tiền và mọi quy tắc nghiệp vụ do PHP (server) quyết định.
 */
(() => {
  'use strict';

  /* ------------------------------------------------------------------ 1. Tiện ích */
  const $  = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

  const csrf  = $('meta[name="csrf-token"]')?.content ?? '';
  const money = (n) => new Intl.NumberFormat('vi-VN').format(n) + '₫';
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /** "Phở Bò" -> "pho bo": bỏ dấu để gõ "pho" vẫn tìm ra "Phở". */
  const fold = (s) => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/g, 'd').trim();

  class ApiError extends Error {
    constructor(message, data = null) {
      super(message);
      this.data = data;
    }
  }

  /** Gọi ajax_cart.php. Trả về JSON; ném ApiError (kèm thông báo tiếng Việt) khi thất bại. */
  async function api(action, data = {}) {
    let res;
    try {
      res = await fetch('ajax_cart.php', {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrf, 'Accept': 'application/json' },
        body: new URLSearchParams({ action, ...data }),
        credentials: 'same-origin',
      });
    } catch {
      throw new ApiError('Không kết nối được máy chủ. Kiểm tra mạng rồi thử lại.');
    }

    let json = null;
    try { json = await res.json(); } catch { /* phản hồi không phải JSON */ }
    if (!json) throw new ApiError('Máy chủ trả về dữ liệu không đọc được. Bạn thử tải lại trang nhé.');
    if (!res.ok || json.ok === false) throw new ApiError(json.message || 'Có lỗi xảy ra.', json);
    return json;
  }

  /* ------------------------------------------------------------------ Thông báo */
  const toasts = $('#toasts');
  const drawerAlert = $('[data-drawer-alert]');
  let alertTimer = 0;

  /** Toast khi ngăn kéo đóng; khi ngăn kéo đang mở thì báo ngay trong ngăn kéo (toast sẽ bị che). */
  function notify(message, kind = 'ok') {
    if (!message) return;
    if (current === drawer && kind === 'error') {
      drawerAlert.textContent = message;
      drawerAlert.hidden = false;
      clearTimeout(alertTimer);
      alertTimer = setTimeout(() => { drawerAlert.hidden = true; }, 5000);
      return;
    }
    if (current === drawer) return;   // thao tác thành công trong ngăn kéo: giao diện đã thể hiện rồi

    const el = document.createElement('div');
    el.className = `toast toast--${kind}`;
    el.textContent = message;
    toasts.append(el);
    const remove = () => el.remove();
    el.addEventListener('animationend', remove);
    setTimeout(remove, 3600);   // phòng khi người dùng tắt hoạt ảnh
  }

  /* ------------------------------------------------------------------ 2. Lớp phủ */
  const page   = $('#page');
  const scrim  = $('[data-scrim]');
  const drawer = $('#drawer');
  const success = $('#success');
  let current = null;   // lớp đang mở (chỉ mở một lớp một lúc)
  let opener = null;    // phần tử đã mở lớp, để trả focus khi đóng

  function openLayer(el) {
    if (current === el) return;
    if (current) closeLayer(true);
    opener = document.activeElement;
    current = el;
    toasts.replaceChildren();   // xóa thông báo cũ để không đè lên nội dung lớp phủ vừa mở
    el.classList.add('is-open');
    scrim.classList.add('is-open');
    document.body.classList.add('has-layer');
    page.inert = true;   // phần còn lại của trang không bấm/Tab/đọc được nữa
    requestAnimationFrame(() => el.focus({ preventScroll: true }));
  }

  function closeLayer(silent = false) {
    if (!current) return;
    current.classList.remove('is-open');
    scrim.classList.remove('is-open');
    document.body.classList.remove('has-layer');
    page.inert = false;
    const back = opener;
    current = null;
    opener = null;
    if (!silent && back && back.isConnected) back.focus({ preventScroll: true });
  }

  function setView(view) {
    drawer.dataset.view = view;
    drawerAlert.hidden = true;
    $('.checkout__scroll')?.scrollTo(0, 0);
    drawer.focus({ preventScroll: true });
  }

  scrim.addEventListener('click', () => closeLayer());
  success.addEventListener('click', (e) => { if (e.target === success) closeLayer(); });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && current) closeLayer();
  });

  /* ------------------------------------------------------------------ 3. Giỏ hàng */
  const cartBody = $('#cart-body');
  const fab = $('.fab');
  let lastCount = Number($('[data-cart-count]')?.textContent || 0);

  /** Nhận dữ liệu giỏ từ server và cập nhật MỌI nơi hiển thị: ngăn kéo, huy hiệu, thanh nổi, thẻ món. */
  function applyCart(c) {
    cartBody.innerHTML = c.html;

    const count = Number(c.count);
    $$('[data-cart-count]').forEach((el) => {
      el.textContent = count;
      el.hidden = count === 0;
      if (count !== lastCount) {   // nảy nhẹ để người dùng thấy giỏ vừa đổi
        el.classList.remove('bump');
        void el.offsetWidth;       // buộc trình duyệt tính lại để chạy lại hoạt ảnh
        el.classList.add('bump');
      }
    });
    lastCount = count;

    fab.hidden = count === 0;
    $('[data-fab-count]').textContent = `${count} món`;
    $('[data-fab-total]').textContent = money(c.total);
    $('[data-checkout-total]').textContent = money(c.total);

    $$('.dish').forEach((dish) => {
      const qty = Number(c.qty?.[dish.dataset.id] ?? 0);
      $('[data-act="add"]', dish).hidden = qty > 0;
      $('.stepper', dish).hidden = qty === 0;
      $('[data-qty]', dish).textContent = qty;
    });

    if (count === 0 && drawer.dataset.view === 'checkout') setView('cart');
  }

  /** Gửi một hành động giỏ hàng; khóa nút trong lúc chờ để không bị bấm đúp. */
  async function cartAction(btn, action, data = {}) {
    if (btn.disabled) return null;
    btn.disabled = true;
    try {
      const res = await api(action, data);
      applyCart(res);
      return res;
    } catch (err) {
      if (err.data?.html) applyCart(err.data);   // lỗi nhưng server vẫn gửi giỏ mới nhất
      notify(err.message, 'error');
      return null;
    } finally {
      if (btn.isConnected) btn.disabled = false;
    }
  }

  document.addEventListener('click', async (event) => {
    const btn = event.target.closest('[data-act]');
    if (!btn) return;
    const id = btn.dataset.id;

    switch (btn.dataset.act) {
      case 'open-cart':
        setView('cart');
        openLayer(drawer);
        break;
      case 'close':
        closeLayer();
        break;
      case 'checkout':
        setView('checkout');
        prefillCustomer();
        break;
      case 'back':
        setView('cart');
        break;

      case 'add': {
        const res = await cartAction(btn, 'add', { id });
        if (res) notify(res.message);
        break;
      }
      case 'plus':   cartAction(btn, 'plus',   { id }); break;
      case 'minus':  cartAction(btn, 'minus',  { id }); break;
      case 'remove': cartAction(btn, 'remove', { id }); break;
      case 'clear':  cartAction(btn, 'clear'); break;
      case 'voucher-remove': cartAction(btn, 'voucher_remove'); break;
      case 'voucher-pick': {
        const res = await cartAction(btn, 'voucher_apply', { code: btn.dataset.code });
        if (res) notify(res.message);
        break;
      }

      case 'copy-code': {
        const code = $('[data-order-code]').textContent;
        try {
          await navigator.clipboard.writeText(code);
          notify('Đã sao chép mã đơn hàng.');
          btn.setAttribute('aria-label', 'Đã sao chép mã đơn');
          btn.classList.add('is-done');
          setTimeout(() => { btn.classList.remove('is-done'); btn.setAttribute('aria-label', 'Sao chép mã đơn'); }, 1800);
        } catch {
          notify('Không sao chép được. Bạn hãy chọn mã và sao chép thủ công nhé.', 'error');
        }
        break;
      }
      case 'reset-filter':
        resetFilters();
        break;
    }
  });

  // Ô nhập mã giảm giá nằm trong phần HTML do server dựng nên lắng nghe ở phần tử cha (cartBody).
  cartBody.addEventListener('submit', async (event) => {
    const voucherForm = event.target.closest('[data-voucher-form]');
    if (!voucherForm) return;
    event.preventDefault();

    const input = voucherForm.elements.code;
    const error = $('[data-voucher-error]', voucherForm);
    error.textContent = '';
    try {
      applyCart(await api('voucher_apply', { code: input.value }));
    } catch (err) {
      error.textContent = err.message;
      input.focus();
    }
  });

  /* ------------------------------------------------------------------ 4. Thanh toán */
  const form = $('#checkout-form');
  const submitBtn = $('[data-submit]', form);
  const formError = $('[data-form-error]', form);
  const payExtra = $('[data-pay-extra]', form);
  const CUSTOMER_KEY = 'eatcrew-customer';

  const normalizePhone = (raw) => {
    let d = raw.replace(/[\s.\-()]/g, '');
    if (d.startsWith('+84')) d = '0' + d.slice(3);
    else if (/^84\d{9}$/.test(d)) d = '0' + d.slice(2);
    return /^0[35789]\d{8}$/.test(d) ? d : null;
  };

  /** Cùng quy tắc với order_validate() bên PHP – để báo lỗi ngay, đỡ một chuyến gọi server. Server vẫn kiểm tra lại. */
  function validate(data) {
    const errors = {};
    const len = (s) => [...s.trim()].length;
    if (len(data.name || '') < 2) errors.name = 'Nhập họ tên từ 2 đến 80 ký tự.';
    if (!normalizePhone(data.phone || '')) errors.phone = 'Số điện thoại chưa đúng. Ví dụ: 0912 345 678.';
    if (len(data.address || '') < 8) errors.address = 'Nhập địa chỉ đầy đủ: số nhà, đường, quận/huyện.';
    if (data.method === 'Bank' && !/^[A-Za-z0-9]{6,30}$/.test((data.payment_info || '').replace(/\s/g, ''))) {
      errors.payment_info = 'Nhập mã giao dịch gồm 6–30 chữ hoặc số.';
    }
    if (data.method === 'Momo' && !normalizePhone(data.payment_info || '')) {
      errors.payment_info = 'Nhập số điện thoại Momo hợp lệ.';
    }
    return errors;
  }

  function showErrors(errors) {
    let first = null;
    $$('[data-error-for]', form).forEach((p) => {
      const key = p.dataset.errorFor;
      p.textContent = errors[key] ?? '';
      const field = form.elements[key];
      if (field instanceof HTMLElement) field.setAttribute('aria-invalid', errors[key] ? 'true' : 'false');
      if (errors[key] && !first) first = field instanceof HTMLElement ? field : $('input[name="method"]', form);
    });
    first?.focus();
  }

  /** Hiện/ẩn ô thông tin thanh toán theo phương thức đang chọn. */
  function syncPayment() {
    const method = form.elements.method.value;
    const d = form.dataset;
    const info = $('[data-pay-info]', form);
    const label = $('[data-pay-label]', form);
    const input = form.elements.payment_info;

    payExtra.hidden = method === 'COD';
    if (method === 'Bank') {
      info.textContent = `Chuyển khoản tới ${d.bankName}, số tài khoản ${d.bankAccount} (${d.bankHolder}). Chuyển xong, nhập mã giao dịch bên dưới.`;
      label.textContent = 'Mã giao dịch';
      input.placeholder = 'Ví dụ: FT26337123456';
      input.inputMode = 'text';
    } else if (method === 'Momo') {
      info.textContent = `Gửi tiền tới Momo ${d.momoPhone} (${d.momoHolder}). Chuyển xong, nhập số điện thoại Momo bạn đã dùng.`;
      label.textContent = 'Số điện thoại Momo';
      input.placeholder = '0912 345 678';
      input.inputMode = 'tel';
    }
  }

  const readSaved = () => {
    try { return JSON.parse(localStorage.getItem(CUSTOMER_KEY) || 'null'); } catch { return null; }
  };

  /** Điền sẵn tên/SĐT/địa chỉ nếu khách từng chọn "Nhớ thông tin". Chỉ điền vào ô còn trống. */
  function prefillCustomer() {
    const saved = readSaved();
    if (!saved) return;
    ['name', 'phone', 'address'].forEach((key) => {
      if (saved[key] && !form.elements[key].value) form.elements[key].value = saved[key];
    });
    form.elements.remember.checked = true;
  }

  function rememberCustomer(data) {
    try {
      if (data.remember) {
        localStorage.setItem(CUSTOMER_KEY, JSON.stringify({ name: data.name, phone: data.phone, address: data.address }));
      } else {
        localStorage.removeItem(CUSTOMER_KEY);
      }
    } catch { /* localStorage bị chặn: bỏ qua */ }
  }

  form.addEventListener('change', (e) => { if (e.target.name === 'method') syncPayment(); });
  form.addEventListener('input', (e) => {   // gõ lại là xóa báo lỗi của ô đó
    const p = $(`[data-error-for="${e.target.name}"]`, form);
    if (p) p.textContent = '';
    e.target.removeAttribute?.('aria-invalid');
  });

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    formError.textContent = '';

    const data = Object.fromEntries(new FormData(form));
    const errors = validate(data);
    showErrors(errors);
    if (Object.keys(errors).length) return;

    submitBtn.disabled = true;
    submitBtn.classList.add('is-busy');
    try {
      const res = await api('checkout', data);
      rememberCustomer(data);
      form.reset();
      syncPayment();
      applyCart(res);
      $('[data-order-code]').textContent = res.order_code;
      $('[data-track-link]').href = res.track_url;
      setView('cart');
      openLayer(success);
    } catch (err) {
      if (err.data?.errors) showErrors(err.data.errors);
      formError.textContent = err.message;
    } finally {
      submitBtn.disabled = false;
      submitBtn.classList.remove('is-busy');
    }
  });

  syncPayment();

  /* ------------------------------------------------------------------ 5. Tìm / lọc / sắp xếp */
  const grid = $('#grid');
  const dishes = $$('.dish', grid);
  const search = $('#search');
  const sortSel = $('#sort');
  const empty = $('#empty');
  const countEl = $('#result-count');
  const chips = $$('.chip');
  const filters = { q: '', cat: 'all', sort: 'default' };

  const nameOf = (d) => $('.dish__name', d).textContent;
  dishes.forEach((d) => { d.dataset.search = fold(`${nameOf(d)} ${$('.dish__desc', d).textContent}`); });

  const comparators = {
    'default':    (a, b) => a.dataset.order - b.dataset.order,
    'price-asc':  (a, b) => a.dataset.price - b.dataset.price,
    'price-desc': (a, b) => b.dataset.price - a.dataset.price,
    'name':       (a, b) => nameOf(a).localeCompare(nameOf(b), 'vi'),
  };

  function applyFilters() {
    const terms = fold(filters.q).split(/\s+/).filter(Boolean);
    const shown = dishes.filter((d) =>
      (filters.cat === 'all' || d.dataset.cat === filters.cat) &&
      terms.every((t) => d.dataset.search.includes(t))
    );

    dishes.forEach((d) => { d.hidden = !shown.includes(d); });
    shown.sort(comparators[filters.sort]).forEach((d) => grid.append(d));   // sắp xếp thật trong DOM để thứ tự Tab khớp thứ tự nhìn

    const term = filters.q.trim();
    countEl.textContent = `${shown.length} món` + (term ? ` cho “${term}”` : '');
    grid.hidden = shown.length === 0;
    empty.hidden = shown.length > 0;
    $('[data-empty-term]').textContent = term ? `“${term}”` : 'bộ lọc này';
  }

  function resetFilters() {
    Object.assign(filters, { q: '', cat: 'all', sort: 'default' });
    search.value = '';
    sortSel.value = 'default';
    chips.forEach((c) => c.setAttribute('aria-pressed', String(c.dataset.cat === 'all')));
    applyFilters();
  }

  search.addEventListener('input', () => {
    filters.q = search.value;
    applyFilters();
    const menuTop = $('#menu').getBoundingClientRect().top;
    if (filters.q && (menuTop > window.innerHeight * 0.6 || menuTop < 0)) {   // đang gõ mà menu nằm ngoài tầm nhìn -> cuộn tới
      $('#menu').scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
    }
  });

  chips.forEach((chip) => chip.addEventListener('click', () => {
    filters.cat = chip.dataset.cat;
    chips.forEach((c) => c.setAttribute('aria-pressed', String(c === chip)));
    applyFilters();
  }));

  sortSel.addEventListener('change', () => { filters.sort = sortSel.value; applyFilters(); });

  // Phím tắt "/" để nhảy vào ô tìm kiếm (giống GitHub, YouTube...).
  document.addEventListener('keydown', (e) => {
    const typing = /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement?.tagName ?? '');
    if (e.key === '/' && !typing && !current && !e.metaKey && !e.ctrlKey) {
      e.preventDefault();
      search.focus();
    }
  });

  // "Đặt lại đơn" ở trang tra cứu chuyển tới menu.php#cart: mở sẵn giỏ hàng để khách kiểm tra lại các món vừa thêm.
  if (location.hash === '#cart') {
    history.replaceState(null, '', location.pathname + location.search);   // bỏ #cart để F5 không mở lại giỏ
    setView('cart');
    openLayer(drawer);
    let note = '';
    try {
      note = sessionStorage.getItem('eatcrew:note') || '';
      sessionStorage.removeItem('eatcrew:note');
    } catch { /* trình duyệt chặn storage: bỏ qua */ }
    if (note) {
      drawerAlert.textContent = note;
      drawerAlert.hidden = false;
      alertTimer = setTimeout(() => { drawerAlert.hidden = true; }, 9000);
    }
  }

  // Quay lại trang bằng nút Back (bfcache) có thể hiện giỏ cũ -> tải lại cho đúng.
  window.addEventListener('pageshow', (e) => { if (e.persisted) location.reload(); });
})();
