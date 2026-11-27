(function () {
  'use strict';
  document.addEventListener('click', function (ev) {
    var el = ev.target.closest('[data-confirm]');
    if (el && !window.confirm(el.getAttribute('data-confirm'))) { ev.preventDefault(); }
  });
  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    if (ev.defaultPrevented || !form.matches('form')) { return; }
    var btns = form.querySelectorAll('button[type="submit"]');
    window.setTimeout(function () { for (var i = 0; i < btns.length; i++) { btns[i].disabled = true; } }, 0);
  });
  window.addEventListener('pageshow', function (ev) {
    if (ev.persisted) { var b = document.querySelectorAll('button[type="submit"]'); for (var i = 0; i < b.length; i++) { b[i].disabled = false; } }
  });
})();
