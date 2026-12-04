(function () {
  'use strict';

  // All-day events have no start time or length; timed ones have no "last day".
  var toggle = document.querySelector('[data-cal-allday-toggle]');
  if (toggle) {
    var sync = function () {
      var allDay = toggle.checked;
      document.querySelectorAll('[data-cal-timed]').forEach(function (el) {
        el.hidden = allDay;
      });
      document.querySelectorAll('[data-cal-allday]').forEach(function (el) {
        el.hidden = !allDay;
      });
    };
    toggle.addEventListener('change', sync);
    sync();
  }

  // Copy buttons for the private link.
  document.querySelectorAll('[data-cal-copy]').forEach(function (btn) {
    var box = btn.closest('.cal-subscribe');
    var status = box ? box.querySelector('[data-cal-copy-status]') : null;
    var say = function (text) {
      if (status) {
        status.textContent = '';
        window.setTimeout(function () { status.textContent = text; }, 30);
      }
    };
    btn.addEventListener('click', function () {
      var input = document.getElementById(btn.getAttribute('data-cal-copy'));
      if (!input) { return; }
      input.focus();
      input.select();
      var done = function () { say('Link copied.'); };
      var fail = function () { say('Press Control or Command plus C to copy the selected link.'); };
      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(input.value).then(done, function () {
          try { document.execCommand('copy') ? done() : fail(); } catch (e) { fail(); }
        });
      } else {
        try { document.execCommand('copy') ? done() : fail(); } catch (e) { fail(); }
      }
    });
  });

  // Bring the fresh link into view for people using a screen reader.
  var fresh = document.querySelector('.cal-fresh');
  if (fresh) {
    fresh.focus({ preventScroll: false });
  }
})();
