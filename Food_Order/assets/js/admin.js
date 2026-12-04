/* ==========================================================================
   Khu quản trị – JavaScript thuần, không thư viện. Mỗi khối bên dưới độc lập, chỉ chạy khi trang có phần tử tương ứng:
     1. Hộp xác nhận cho form có data-confirm
     2. Xem trước ảnh khi chọn file
     3. Gợi ý số tiền đã định dạng khi gõ giá
     4. Form mã giảm giá: ẩn/hiện ô theo loại mã
     5. Biểu đồ doanh thu: tooltip khi rê chuột / chạm
   Lưu ý: website dùng Content-Security-Policy "script-src 'self'" nên KHÔNG viết được onclick="..." trong HTML;
   mọi hành vi đều gắn từ file này bằng addEventListener.
   ========================================================================== */
(() => {
  'use strict';

  /* 1. Hộp xác nhận -------------------------------------------------------- */
  const dialog = document.getElementById('confirm');
  if (dialog && typeof dialog.showModal === 'function') {
    const text = dialog.querySelector('[data-confirm-text]');
    let pending = null;     // form đang chờ người dùng đồng ý

    document.addEventListener('submit', (event) => {
      const form = event.target;
      if (!(form instanceof HTMLFormElement) || !form.dataset.confirm) return;
      if (form.dataset.confirmed === '1') return;           // đã đồng ý ở lần trước -> cho gửi đi
      event.preventDefault();
      pending = form;
      text.textContent = form.dataset.confirm;
      dialog.showModal();
      dialog.querySelector('button[value="cancel"]').focus();   // mặc định focus vào "Hủy" cho an toàn
    });

    dialog.addEventListener('close', () => {
      if (dialog.returnValue === 'ok' && pending) {
        pending.dataset.confirmed = '1';
        pending.requestSubmit();
      }
      pending = null;
      dialog.returnValue = '';
    });
  }

  /* 2. Xem trước ảnh --------------------------------------------------------- */
  const fileInput = document.querySelector('[data-image-input]');
  const preview = document.getElementById('img-preview');
  if (fileInput && preview) {
    fileInput.addEventListener('change', () => {
      const file = fileInput.files && fileInput.files[0];
      if (!file) {
        preview.src = preview.dataset.original;
        return;
      }
      if (!file.type.startsWith('image/')) return;
      // Dùng data: URL (FileReader) vì chính sách CSP của site cho phép img-src 'self' data: nhưng không cho blob:
      const reader = new FileReader();
      reader.onload = () => { preview.src = String(reader.result); };
      reader.readAsDataURL(file);
    });
  }

  /* 3. Gợi ý số tiền ------------------------------------------------------------- */
  const money = (n) => new Intl.NumberFormat('vi-VN').format(n) + '₫';
  document.querySelectorAll('[data-money]').forEach((input) => {
    const hint = input.closest('.field').querySelector('[data-money-hint]');
    if (!hint) return;
    const base = hint.textContent;
    const update = () => {
      const digits = input.value.replace(/[\s.,]|đ|₫/gi, '');
      hint.textContent = /^\d{1,12}$/.test(digits) ? `= ${money(Number(digits))}` : base;
    };
    input.addEventListener('input', update);
    update();
  });

  /* 4. Form mã giảm giá --------------------------------------------------------------- */
  const voucherForm = document.querySelector('[data-voucher-admin]');
  if (voucherForm) {
    const apply = () => {
      const type = voucherForm.querySelector('[data-voucher-type]:checked')?.value || 'percent';
      voucherForm.querySelectorAll('[data-for-type]').forEach((box) => {
        box.hidden = !box.dataset.forType.split(' ').includes(type);
      });
      const label = voucherForm.querySelector('[data-label-percent]');
      if (label) label.textContent = type === 'fixed' ? label.dataset.labelFixed : label.dataset.labelPercent;
    };
    voucherForm.addEventListener('change', apply);
    apply();
  }

  /* 5. Tooltip biểu đồ ---------------------------------------------------------------------- */
  document.querySelectorAll('[data-chart]').forEach((wrap) => {
    const tip = wrap.querySelector('[data-tip]');
    if (!tip) return;
    const scroller = wrap.querySelector('.viz-scroll');
    if (scroller) scroller.scrollLeft = scroller.scrollWidth;     // màn hình hẹp: cuộn sẵn tới ngày gần nhất
    let active = null;

    const hide = () => {
      tip.hidden = true;
      active?.classList.remove('is-active');
      active = null;
    };

    const show = (col, clientX, clientY) => {
      if (active !== col) {
        active?.classList.remove('is-active');
        active = col;
        col.classList.add('is-active');
        const orders = Number(col.dataset.tipOrders);
        tip.replaceChildren();
        const title = document.createElement('b');
        title.textContent = col.dataset.tipTitle;
        const revenue = document.createElement('span');
        revenue.textContent = col.dataset.tipRevenue;
        const count = document.createElement('span');
        count.className = 'tip__muted';
        count.textContent = orders === 0 ? 'Không có đơn' : `${orders} đơn`;
        tip.append(title, revenue, document.createElement('br'), count);
      }
      tip.hidden = false;
      // Đặt tooltip cạnh con trỏ nhưng luôn nằm gọn trong khung biểu đồ
      const box = wrap.getBoundingClientRect();
      const x = Math.min(Math.max(clientX - box.left + 14, 0), box.width - tip.offsetWidth);
      const y = Math.max(clientY - box.top - tip.offsetHeight - 12, 0);
      tip.style.left = `${x}px`;
      tip.style.top = `${y}px`;
    };

    wrap.addEventListener('pointermove', (event) => {
      const col = event.target.closest('.viz__col');
      if (col) show(col, event.clientX, event.clientY); else hide();
    });
    wrap.addEventListener('pointerleave', hide);
    wrap.addEventListener('pointerdown', (event) => {      // điện thoại: chạm vào cột để xem
      const col = event.target.closest('.viz__col');
      if (col) show(col, event.clientX, event.clientY); else hide();
    });
  });

  /* In phiếu: nút có data-print gọi hộp thoại in của trình duyệt */
  document.querySelectorAll('[data-print]').forEach((btn) => btn.addEventListener('click', () => window.print()));
})();
