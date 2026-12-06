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
      var busy = form.getAttribute('data-busy');
      form.querySelectorAll('button[type="submit"]').forEach(function (b) {
        b.disabled = true;
        if (busy) { b.textContent = busy; }
      });
    }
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

  // Mobile navigation toggle
  var toggle = document.querySelector('.nav-toggle');
  if (toggle) {
    toggle.addEventListener('click', function () {
      var side = toggle.closest('.side');
      var open = side.classList.toggle('open');
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }
})();
