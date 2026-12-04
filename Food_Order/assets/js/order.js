/*
 * Trang tra cứu đơn có hai việc:
 *   1. "Đặt lại đơn này": gửi mã đơn + SĐT tới ajax_cart.php (action=reorder), server bỏ các món vào giỏ,
 *      rồi chuyển sang menu.php#cart để khách kiểm tra giỏ hàng (app.js sẽ tự mở ngăn kéo giỏ khi thấy #cart).
 *   2. Cứ 15 giây hỏi server trạng thái đơn một lần; đổi trạng thái thì tải lại trang.
 *      Dừng hỏi khi đơn đã xong/hủy, và khi tab đang bị ẩn (đỡ tốn pin + băng thông).
 */
(() => {
  'use strict';

  /* ---- 1. Đặt lại đơn ---- */
  const reorderBtn = document.querySelector('[data-reorder]');
  if (reorderBtn) {
    const errorBox = document.querySelector('[data-reorder-error]');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    reorderBtn.addEventListener('click', async () => {
      reorderBtn.disabled = true;
      errorBox.textContent = '';
      try {
        const res = await fetch('ajax_cart.php', {
          method: 'POST',
          headers: { 'X-CSRF-Token': csrf, 'Accept': 'application/json' },
          body: new URLSearchParams({ action: 'reorder', code: reorderBtn.dataset.code, phone: reorderBtn.dataset.phone }),
          credentials: 'same-origin',
        });
        const data = await res.json().catch(() => null);
        if (!data || !res.ok || data.ok === false) {
          throw new Error(data?.message || 'Không đặt lại được đơn này. Bạn thử lại nhé.');
        }
        try { if (data.note) sessionStorage.setItem('eatcrew:note', data.note); } catch { /* bỏ qua nếu trình duyệt chặn storage */ }
        location.href = 'menu.php#cart';
      } catch (err) {
        errorBox.textContent = err instanceof TypeError ? 'Không kết nối được máy chủ. Kiểm tra mạng rồi thử lại.' : err.message;
        reorderBtn.disabled = false;
      }
    });
  }

  /* ---- 2. Tự cập nhật trạng thái ---- */
  const box = document.querySelector('.order[data-poll-url]');
  if (!box) return;

  const FINAL = ['completed', 'cancelled'];
  const start = box.dataset.status;
  if (FINAL.includes(start)) return;

  const timer = setInterval(async () => {
    if (document.hidden) return;
    try {
      const res = await fetch(box.dataset.pollUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' });
      if (!res.ok) return;
      const data = await res.json();
      if (data.status && data.status !== start) {
        clearInterval(timer);
        location.reload();
      }
    } catch {
      /* mất mạng tạm thời: lần sau thử lại */
    }
  }, 15000);
})();
