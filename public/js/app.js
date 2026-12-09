/* Progressive enhancement only: every page works without JavaScript.
   No inline handlers are used anywhere, so the Content-Security-Policy can forbid inline script. */
(function () {
  'use strict';
  document.documentElement.classList.add('js');

  // Confirmation for destructive forms: <form data-confirm="Delete?">
  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    var msg = form.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) {
      ev.preventDefault();
      return;
    }
    // Prevent double submission and show progress for long-running actions.
    if (form.dataset.submitted === '1') {
      ev.preventDefault();
      return;
    }
    if (form.method.toLowerCase() === 'post') {
      form.dataset.submitted = '1';
      // Sign-in page: fold the brand panel and show the button spinner while the request runs.
      var auth = form.closest('.auth');
      if (auth) { auth.classList.add('is-submitting'); }
      var busy = form.getAttribute('data-busy');
      form.querySelectorAll('button[type="submit"]').forEach(function (b) {
        b.disabled = true;
        if (busy) { b.textContent = busy; }
      });
    }
  });

  // Coming back to the sign-in page with the Back button: undo the submitting state.
  window.addEventListener('pageshow', function (ev) {
    if (!ev.persisted) { return; }
    document.querySelectorAll('.auth.is-submitting').forEach(function (auth) {
      auth.classList.remove('is-submitting');
      auth.querySelectorAll('form').forEach(function (f) { delete f.dataset.submitted; });
      auth.querySelectorAll('button[type="submit"]').forEach(function (b) { b.disabled = false; });
    });
  });

  // Auto-submit selects: <select data-autosubmit>
  document.querySelectorAll('select[data-autosubmit]').forEach(function (sel) {
    sel.addEventListener('change', function () { sel.form.submit(); });
  });

  // Show only the field matching a switch select: <select data-switch="resource"> + <div data-resource="lecturer">
  document.querySelectorAll('select[data-switch]').forEach(function (sel) {
    var group = sel.getAttribute('data-switch');
    var sync = function () {
      document.querySelectorAll('[data-' + group + ']').forEach(function (el) {
        var on = el.getAttribute('data-' + group) === sel.value;
        el.hidden = !on;
        el.querySelectorAll('select,input').forEach(function (i) { i.disabled = !on; });
      });
    };
    sel.addEventListener('change', sync);
    sync();
  });

  // Print button
  document.querySelectorAll('[data-print]').forEach(function (b) {
    b.addEventListener('click', function () { window.print(); });
  });

  // Mobile navigation drawer. Without JS the links fall back to the #sidebar :target rule.
  var toggle = document.querySelector('.nav-toggle');
  var side = document.getElementById('sidebar');
  var scrim = document.querySelector('.scrim');
  if (toggle && side) {
    var setOpen = function (open) {
      side.classList.toggle('open', open);
      if (scrim) { scrim.hidden = !open; }
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      document.body.classList.toggle('drawer-open', open);
      if (open) {
        var first = side.querySelector('.nav-link');
        if (first) { first.focus(); }
      }
    };
    toggle.addEventListener('click', function (ev) {
      ev.preventDefault();
      setOpen(!side.classList.contains('open'));
    });
    document.querySelectorAll('[data-nav-close]').forEach(function (el) {
      el.addEventListener('click', function (ev) {
        ev.preventDefault();
        setOpen(false);
        toggle.focus();
      });
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && side.classList.contains('open')) {
        setOpen(false);
        toggle.focus();
      }
    });
    if (window.location.hash === '#sidebar') {
      history.replaceState(null, '', window.location.pathname + window.location.search);
    }
  }

  // Desktop sidebar collapse to the icon rail. Remembered in a cookie so the server renders it without a flash.
  var setMin = function (min) {
    document.body.classList.toggle('nav-min', min);
    document.cookie = 'nav=' + (min ? 'min' : 'full') + '; path=/; max-age=31536000; samesite=lax';
    var expand = document.querySelector('[data-nav-expand]');
    if (expand) { expand.setAttribute('aria-expanded', min ? 'false' : 'true'); }
  };
  document.querySelectorAll('[data-nav-collapse]').forEach(function (b) {
    b.addEventListener('click', function () { setMin(true); });
  });
  document.querySelectorAll('[data-nav-expand]').forEach(function (b) {
    b.addEventListener('click', function () { setMin(false); });
  });

  // Show / hide password: <button data-reveal="input-id" hidden> (stays hidden without JS)
  document.querySelectorAll('[data-reveal]').forEach(function (b) {
    var input = document.getElementById(b.getAttribute('data-reveal'));
    if (!input) { return; }
    b.hidden = false;
    b.addEventListener('click', function () {
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      b.setAttribute('aria-pressed', show ? 'true' : 'false');
      b.title = show ? 'Hide password' : 'Show password';
      b.querySelector('.sr-only').textContent = b.title;
      input.focus();
    });
  });

  // Label table cells from their column headers so narrow screens can show rows as cards.
  document.querySelectorAll('.table-wrap > table:not(.cal)').forEach(function (table) {
    var heads = [];
    table.querySelectorAll('thead th').forEach(function (th) {
      var span = parseInt(th.getAttribute('colspan') || '1', 10);
      for (var i = 0; i < span; i++) { heads.push(th.textContent.trim()); }
    });
    if (!heads.length) { return; }
    table.querySelectorAll('tbody tr').forEach(function (tr) {
      var col = 0;
      Array.prototype.forEach.call(tr.children, function (cell) {
        if (cell.tagName === 'TD' && !cell.hasAttribute('data-label')) {
          cell.setAttribute('data-label', heads[col] || '');
        }
        col += parseInt(cell.getAttribute('colspan') || '1', 10);
      });
    });
  });
})();
