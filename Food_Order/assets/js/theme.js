/*
 * Giao diện sáng/tối.
 * File này được nạp ĐỒNG BỘ trong <head> nên đặt data-theme trước khi trình duyệt vẽ trang
 * (nếu nạp muộn, người dùng chế độ tối sẽ thấy trang nháy trắng một lần).
 * Ưu tiên: lựa chọn đã lưu > cài đặt hệ điều hành > sáng.
 */
(function () {
  'use strict';

  var KEY = 'eatcrew-theme';
  var root = document.documentElement;

  function read() {
    try { return localStorage.getItem(KEY); } catch (e) { return null; }   // có thể bị chặn (chế độ riêng tư)
  }
  function save(value) {
    try { localStorage.setItem(KEY, value); } catch (e) { /* bỏ qua */ }
  }

  var systemDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
  root.setAttribute('data-theme', read() || (systemDark ? 'dark' : 'light'));

  document.addEventListener('click', function (event) {
    var btn = event.target.closest('[data-theme-toggle]');
    if (!btn) { return; }
    var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    root.setAttribute('data-theme', next);
    save(next);
  });
})();
