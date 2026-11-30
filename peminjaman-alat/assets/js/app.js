(function () {
  'use strict';

  // Theme toggle
  var themeBtn = document.getElementById('themeToggleBtn');
  var themeIcon = document.getElementById('themeIcon');

  function syncThemeIcon() {
    if (!themeIcon) return;
    var isDark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
    themeIcon.className = isDark ? 'bi bi-sun' : 'bi bi-moon-stars';
  }
  syncThemeIcon();

  if (themeBtn) {
    themeBtn.addEventListener('click', function () {
      var current = document.documentElement.getAttribute('data-bs-theme');
      var next = current === 'dark' ? 'light' : 'dark';
      document.documentElement.setAttribute('data-bs-theme', next);
      localStorage.setItem('peminjaman_theme', next);
      syncThemeIcon();
    });
  }

  // Cegah double-submit pada form biasa
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form || form.dataset.ajaxForm === 'true') return;
    var btn = form.querySelector('button[type="submit"]');
    if (btn && !btn.disabled) {
      btn.disabled = true;
      var orig = btn.innerHTML;
      btn.dataset.origHtml = orig;
      btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Memproses...';
    }
  });
})();

window.AppHelper = {
  getCsrfToken: function () {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
  },

  escapeHtml: function (str) {
    if (str === null || str === undefined) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  },

  debounce: function (fn, delay) {
    var timer;
    return function () {
      var ctx = this;
      var args = arguments;
      clearTimeout(timer);
      timer = setTimeout(function () {
        fn.apply(ctx, args);
      }, delay || 300);
    };
  },

  showToast: function (message, type) {
    var container = document.getElementById('toastContainer');
    if (!container) return;
    var color = type === 'danger' ? 'text-bg-danger'
      : type === 'warning' ? 'text-bg-warning'
      : type === 'info' ? 'text-bg-info'
      : 'text-bg-success';

    var el = document.createElement('div');
    el.className = 'toast align-items-center border-0 ' + color;
    el.setAttribute('role', 'alert');
    el.setAttribute('aria-live', 'assertive');
    el.setAttribute('aria-atomic', 'true');
    el.innerHTML =
      '<div class="d-flex">' +
      '  <div class="toast-body">' + this.escapeHtml(message) + '</div>' +
      '  <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Tutup"></button>' +
      '</div>';
    container.appendChild(el);
    var toast = new bootstrap.Toast(el, { delay: 4500 });
    el.addEventListener('hidden.bs.toast', function () {
      el.remove();
    });
    toast.show();
  },

  formatRupiah: function (val) {
    var num = Number(val || 0);
    return 'Rp' + num.toLocaleString('id-ID');
  },

  postJson: async function (url, body) {
    var res = await fetch(url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': this.getCsrfToken(),
      },
      body: JSON.stringify(body || {}),
    });
    var data = await res.json().catch(function () { return {}; });
    if (!res.ok || !data.success) {
      throw new Error(data.message || 'Permintaan gagal (HTTP ' + res.status + ')');
    }
    return data;
  }
};
