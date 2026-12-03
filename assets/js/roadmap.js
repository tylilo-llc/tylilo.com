/* Admin roadmap: Up Next drag-and-drop, Move up/down, Ready checkbox,
   live search, and file drop. Every action also works without this script
   through plain form posts. */
(function () {
  'use strict';

  document.documentElement.classList.add('roadmap-js');

  /* Search: filter visible rows by words in the title or notes. */
  var search = document.getElementById('rf-q');
  var list = document.querySelector('.roadmap-rows');
  var live = document.getElementById('rm-row-live');
  var searchLive = document.getElementById('rf-q-count');
  var countLabel = document.getElementById('rf-q-visible');
  var empty = document.getElementById('rm-empty');

  function announceSearch(text) {
    if (!searchLive) {
      return;
    }
    searchLive.textContent = '';
    window.setTimeout(function () {
      searchLive.textContent = text;
    }, 60);
  }

  function allRows() {
    return list ? Array.prototype.slice.call(list.querySelectorAll('.roadmap-row')) : [];
  }

  function visibleRows() {
    return allRows().filter(function (row) {
      return !row.hidden;
    });
  }

  function applySearch() {
    if (!list || !search) {
      return;
    }
    var raw = (search.value || '').trim();
    var words = raw ? raw.toLowerCase().split(/\s+/).filter(Boolean) : [];
    var rows = allRows();
    var shown = 0;
    rows.forEach(function (row) {
      var hay = (row.getAttribute('data-search') || row.getAttribute('data-title') || '').toLowerCase();
      var ok = words.every(function (word) {
        return hay.indexOf(word) !== -1;
      });
      row.hidden = !ok;
      if (ok) {
        shown += 1;
      }
    });
    if (empty) {
      empty.hidden = shown !== 0 || rows.length === 0;
    }
    list.hidden = shown === 0 && rows.length > 0;
    var total = rows.length;
    var countText;
    var announce;
    if (raw === '') {
      countText = String(shown);
      announce = shown + (shown === 1 ? ' item.' : ' items.');
    } else {
      countText = shown + ' of ' + total + ' match';
      announce = shown === 0
        ? 'No items match “' + raw + '”.'
        : shown + (shown === 1 ? ' item matches “' : ' items match “') + raw + '”.';
    }
    if (countLabel) {
      countLabel.textContent = '(' + countText + ')';
    }
    announceSearch(announce);
  }

  if (search && list) {
    search.addEventListener('input', applySearch);
  }

  /* File drop on the edit page. */
  var drop = document.getElementById('rm-drop');
  var fileInput = document.getElementById('rm-files');
  var fileForm = document.querySelector('.roadmap-file-form');
  if (drop && fileInput && fileForm) {
    function highlight(on) {
      drop.classList.toggle('is-over', !!on);
    }
    ['dragenter', 'dragover'].forEach(function (name) {
      drop.addEventListener(name, function (event) {
        event.preventDefault();
        highlight(true);
      });
    });
    ['dragleave', 'dragend'].forEach(function (name) {
      drop.addEventListener(name, function () {
        highlight(false);
      });
    });
    drop.addEventListener('drop', function (event) {
      event.preventDefault();
      highlight(false);
      var files = event.dataTransfer && event.dataTransfer.files;
      if (!files || !files.length) {
        return;
      }
      try {
        var transfer = new DataTransfer();
        Array.prototype.forEach.call(fileInput.files, function (f) { transfer.items.add(f); });
        Array.prototype.forEach.call(files, function (f) { transfer.items.add(f); });
        fileInput.files = transfer.files;
      } catch (err) {
        fileInput.files = files;
      }
      fileInput.dispatchEvent(new Event('change', { bubbles: true }));
    });
  }

  if (!list) {
    return;
  }

  var reorderable = list.getAttribute('data-reorder') === '1';
  var csrfInput = list.querySelector('input[name="csrf"]') || document.querySelector('input[name="csrf"]');
  var csrf = csrfInput ? csrfInput.value : '';

  function showError(text) {
    var box = document.querySelector('.roadmap-live');
    if (!box) {
      return;
    }
    box.innerHTML = '';
    var wrap = document.createElement('div');
    wrap.className = 'form-status error';
    var p = document.createElement('p');
    p.textContent = text;
    wrap.appendChild(p);
    box.appendChild(wrap);
  }

  function announce(text) {
    if (!live) {
      return;
    }
    live.textContent = '';
    window.setTimeout(function () {
      live.textContent = text;
    }, 60);
  }

  function titleOf(row) {
    return row.getAttribute('data-title') || 'Item';
  }

  function post(fields) {
    var body = new URLSearchParams();
    body.append('csrf', csrf);
    Object.keys(fields).forEach(function (key) {
      var value = fields[key];
      if (Array.isArray(value)) {
        value.forEach(function (v) { body.append(key + '[]', String(v)); });
      } else {
        body.append(key, String(value));
      }
    });
    return fetch('/admin/roadmap.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    }).then(function (res) {
      return res.json().catch(function () { return { ok: false }; }).then(function (data) {
        if (!res.ok || !data.ok) {
          throw new Error(data && data.error ? data.error : 'Not saved.');
        }
        return data;
      });
    });
  }

  function saveOrder(row, done) {
    var ids = visibleRows().map(function (r) { return r.getAttribute('data-id'); });
    var position = visibleRows().indexOf(row) + 1;
    list.setAttribute('aria-busy', 'true');
    post({ action: 'reorder', ids: ids }).then(function (data) {
      allRows().forEach(function (r) {
        var rank = data.ranks ? data.ranks[r.getAttribute('data-id')] : null;
        var label = r.querySelector('.roadmap-rank');
        if (rank && label) {
          label.innerHTML = '<span class="visually-hidden">Up Next position </span>#' + rank;
        }
      });
      announce('Moved ' + titleOf(row) + ' to position ' + position + ' of ' + ids.length + '. Order saved.');
      if (done) { done(true); }
    }).catch(function (err) {
      showError('The new order was not saved. ' + err.message + ' Reload the page to see the saved order.');
      if (done) { done(false); }
    }).then(function () {
      list.removeAttribute('aria-busy');
    });
  }

  /* Ready checkbox: save as soon as it changes. */
  list.addEventListener('change', function (event) {
    var box = event.target;
    if (!box.matches('.roadmap-ready input[type="checkbox"]')) {
      return;
    }
    var row = box.closest('.roadmap-row');
    var wanted = box.checked;
    post({ action: 'ready', id: row.getAttribute('data-id'), ready: wanted ? '1' : '0' }).then(function (data) {
      row.classList.toggle('is-ready', !!data.ready);
      var badge = row.querySelector('.roadmap-ready-badge');
      if (badge) { badge.hidden = !data.ready; }
      announce(data.ready ? titleOf(row) + ' is marked ready to do next.' : 'Ready cleared for ' + titleOf(row) + '.');
    }).catch(function (err) {
      box.checked = !wanted;
      showError('Not saved. ' + err.message);
    });
  });

  if (!reorderable) {
    return;
  }

  /* Move up / Move down buttons (keyboard and single-pointer alternative to dragging). */
  list.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form.classList.contains('roadmap-move')) {
      return;
    }
    event.preventDefault();
    var row = form.closest('.roadmap-row');
    var dir = form.getAttribute('data-dir');
    var button = form.querySelector('button');
    var shown = visibleRows();
    var at = shown.indexOf(row);
    var sibling = dir === 'up' ? shown[at - 1] : shown[at + 1];
    if (!sibling) {
      announce(titleOf(row) + (dir === 'up' ? ' is already first.' : ' is already last.'));
      return;
    }
    if (dir === 'up') {
      list.insertBefore(row, sibling);
    } else {
      list.insertBefore(sibling, row);
    }
    if (button) { button.focus(); }
    saveOrder(row);
  });

  /* Pointer dragging by the handle (mouse, pen, and touch). */
  var drag = null;

  function finish(cancel) {
    if (!drag) {
      return;
    }
    var state = drag;
    drag = null;
    state.row.classList.remove('is-dragging');
    list.classList.remove('is-sorting');
    document.removeEventListener('keydown', onKey, true);
    if (cancel) {
      if (state.next) {
        list.insertBefore(state.row, state.next);
      } else {
        list.appendChild(state.row);
      }
      announce('Move canceled.');
      return;
    }
    if (visibleRows().indexOf(state.row) !== state.start) {
      saveOrder(state.row);
    }
  }

  function onKey(event) {
    if (event.key === 'Escape') {
      event.preventDefault();
      finish(true);
    }
  }

  list.addEventListener('pointerdown', function (event) {
    var handle = event.target.closest('.roadmap-handle');
    if (!handle || event.button > 0) {
      return;
    }
    var row = handle.closest('.roadmap-row');
    event.preventDefault();
    drag = { row: row, start: visibleRows().indexOf(row), next: row.nextElementSibling, pointer: event.pointerId };
    try { handle.setPointerCapture(event.pointerId); } catch (e) { /* older browsers */ }
    row.classList.add('is-dragging');
    list.classList.add('is-sorting');
    document.addEventListener('keydown', onKey, true);
  });

  list.addEventListener('pointermove', function (event) {
    if (!drag || event.pointerId !== drag.pointer) {
      return;
    }
    event.preventDefault();
    var y = event.clientY;
    var others = visibleRows().filter(function (r) { return r !== drag.row; });
    var before = null;
    for (var i = 0; i < others.length; i++) {
      var box = others[i].getBoundingClientRect();
      if (y < box.top + box.height / 2) {
        before = others[i];
        break;
      }
    }
    if (before) {
      if (drag.row.nextElementSibling !== before) {
        list.insertBefore(drag.row, before);
      }
    } else if (visibleRows()[visibleRows().length - 1] !== drag.row) {
      var last = others[others.length - 1];
      if (last && last.nextElementSibling) {
        list.insertBefore(drag.row, last.nextElementSibling);
      } else {
        list.appendChild(drag.row);
      }
    }
  });

  list.addEventListener('pointerup', function (event) {
    if (drag && event.pointerId === drag.pointer) {
      finish(false);
    }
  });
  list.addEventListener('pointercancel', function () { finish(true); });
}());
