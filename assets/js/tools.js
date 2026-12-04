/* Tools page (admin now, client later): filter the "Add a tool" list as you
   type, and open Google's Doc picker for a connected Google Docs. Without
   this script the Search button reloads the page with the same result, and
   choosing a Doc says it needs JavaScript. */
(function () {
  'use strict';

  /* Search and categories. */
  var input = document.getElementById('tools-q');
  var list = document.getElementById('tools-catalog');
  var count = document.getElementById('tools-count');
  var none = document.getElementById('tools-none');
  var cats = document.querySelector('.tools-cats');

  if (input && list) {
    var category = '';
    var current = cats ? cats.querySelector('[aria-current="true"]') : null;
    if (current) {
      category = current.getAttribute('data-cat') || '';
    }

    var apply = function () {
      var raw = (input.value || '').trim();
      var words = raw ? raw.toLowerCase().split(/\s+/).filter(Boolean) : [];
      var rows = Array.prototype.slice.call(list.querySelectorAll('.tools-tool'));
      var shown = 0;
      rows.forEach(function (row) {
        var hay = row.getAttribute('data-search') || '';
        var ok = (category === '' || row.getAttribute('data-category') === category) && words.every(function (w) {
          return hay.indexOf(w) !== -1;
        });
        row.hidden = !ok;
        if (ok) {
          shown += 1;
        }
      });
      list.hidden = shown === 0;
      if (none) {
        none.hidden = shown !== 0;
      }
      if (count) {
        var text = shown === 1 ? '1 tool' : shown + ' tools';
        count.textContent = raw !== '' || category !== '' ? text + ' match' : text + ' available';
      }
    };

    input.addEventListener('input', apply);
    if (input.form) {
      input.form.addEventListener('submit', function (event) {
        event.preventDefault();
        apply();
      });
    }
    if (cats) {
      cats.addEventListener('click', function (event) {
        var link = event.target && event.target.closest ? event.target.closest('a[data-cat]') : null;
        if (!link) {
          return;
        }
        event.preventDefault();
        category = link.getAttribute('data-cat') || '';
        Array.prototype.forEach.call(cats.querySelectorAll('a[data-cat]'), function (a) {
          if (a === link) {
            a.setAttribute('aria-current', 'true');
          } else {
            a.removeAttribute('aria-current');
          }
        });
        apply();
      });
    }
  }

  /* Google Doc picker. The server hands out a short-lived token for this
     person's own connection; the picked Doc's id goes back to the server,
     which checks it with Google before attaching anything. */
  var pick = document.getElementById('tools-pick');
  var form = document.getElementById('tools-attach-form');
  var status = document.getElementById('tools-pick-status');
  if (!pick || !form) {
    return;
  }
  pick.hidden = false;

  var other = document.getElementById('tools-other');
  var HINT = ' If Google’s window says it can’t access your account, your browser is blocking the cookies it needs. Close it and use “Other ways to attach a Doc” below; they work without cookies.';

  function showOther() {
    if (other) {
      other.open = true;
    }
  }

  function say(text) {
    if (status) {
      status.textContent = text;
    }
  }

  function loadPicker(done) {
    function ready() {
      window.gapi.load('picker', { callback: done });
    }
    if (window.gapi && window.gapi.load) {
      ready();
      return;
    }
    var script = document.createElement('script');
    script.src = 'https://apis.google.com/js/api.js';
    script.async = true;
    script.onload = ready;
    script.onerror = function () {
      say('Google’s Doc picker could not load. Check your connection, or use “Other ways to attach a Doc” below.');
      showOther();
      pick.disabled = false;
    };
    document.head.appendChild(script);
  }

  pick.addEventListener('click', function () {
    pick.disabled = true;
    say('Opening Google’s Doc picker…');
    var body = new URLSearchParams();
    body.set('csrf', pick.getAttribute('data-csrf') || '');
    body.set('action', 'picker_token');
    window.fetch(pick.getAttribute('data-endpoint') || window.location.pathname, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json' },
      body: body.toString()
    }).then(function (response) {
      return response.json().then(function (data) {
        return { ok: response.ok, data: data };
      });
    }).then(function (result) {
      if (!result.ok || !result.data || !result.data.ok) {
        say((result.data && result.data.error) || 'The Doc picker is not available right now.');
        showOther();
        pick.disabled = false;
        return;
      }
      var info = result.data;
      loadPicker(function () {
        var g = window.google.picker;
        var view = new g.DocsView(g.ViewId.DOCUMENTS).setSelectFolderEnabled(false);
        var picker = new g.PickerBuilder()
          .addView(view)
          .setOAuthToken(info.token)
          .setDeveloperKey(info.api_key)
          .setAppId(info.app_id)
          .setOrigin(window.location.protocol + '//' + window.location.host)
          .setTitle('Choose a Google Doc to attach')
          .setCallback(function (data) {
            if (data.action === g.Action.PICKED && data.docs && data.docs[0] && data.docs[0].id) {
              say('Attaching the Doc…');
              form.elements.doc_id.value = data.docs[0].id;
              form.submit();
            } else if (data.action === g.Action.CANCEL) {
              say(HINT.trim());
              pick.disabled = false;
              pick.focus();
            }
          })
          .build();
        picker.setVisible(true);
        say(HINT.trim());
        showOther();
      });
    }).catch(function () {
      say('The Doc picker is not available right now. Try again in a moment, or use “Other ways to attach a Doc” below.');
      showOther();
      pick.disabled = false;
    });
  });
})();
