/*
 * Help center live search (/help). Without JavaScript the form submits to
 * /help?q=... and the server renders the same results. The ranking mirrors
 * tylilo_help_search() in includes/help.php: keep the two in step.
 */
(function () {
  var form = document.querySelector("[data-help-search]");
  var dataEl = document.getElementById("help-index");
  var wrap = document.getElementById("help-results-wrap");
  var out = document.getElementById("help-results");
  var status = document.getElementById("help-status");
  if (!form || !dataEl || !wrap || !out || !status) return;

  var index;
  try { index = JSON.parse(dataEl.textContent || "[]"); } catch (e) { return; }
  var input = form.elements.q;
  var STOP = ["a", "an", "the", "i", "my", "me", "do", "does", "how", "can", "to", "is", "in", "of", "for", "and", "or", "on", "it", "we", "you", "your", "what", "where", "why", "with", "about", "when", "from", "this", "that"];
  var WEIGHTS = [["title", 8], ["keywords", 5], ["summary", 3], ["category", 2], ["text", 1]];

  function words(text) {
    return String(text).toLowerCase().replace(/[\u2019']/g, "").split(/[^a-z0-9]+/).filter(Boolean);
  }

  index.forEach(function (row) {
    row._w = {};
    WEIGHTS.forEach(function (f) { row._w[f[0]] = words(row[f[0]]); });
  });

  function search(query) {
    var w = words(query);
    var kept = w.filter(function (x) { return STOP.indexOf(x) === -1; });
    w = kept.length ? kept : w;
    w = w.filter(function (x, i) { return w.indexOf(x) === i; }).slice(0, 8);
    if (!w.length) return { mode: "empty", results: [] };
    var scored = [];
    index.forEach(function (row) {
      var total = 0, matched = 0;
      w.forEach(function (word) {
        var best = 0;
        WEIGHTS.forEach(function (f) {
          if (f[1] <= best) return;
          var list = row._w[f[0]];
          for (var i = 0; i < list.length; i++) {
            if (list[i].indexOf(word) === 0) { best = f[1]; break; }
          }
        });
        if (best > 0) { matched++; total += best; }
      });
      if (matched > 0) scored.push({ row: row, score: total, matched: matched, all: matched === w.length });
    });
    var strict = scored.filter(function (s) { return s.all; });
    var half = Math.ceil(w.length / 2);
    var pool = strict.length ? strict : scored.filter(function (s) { return s.matched >= half; });
    pool.sort(function (a, b) { return b.score - a.score || (a.row.title < b.row.title ? -1 : a.row.title > b.row.title ? 1 : 0); });
    if (!strict.length) pool = pool.slice(0, 10);
    return { mode: strict.length ? "strict" : (pool.length ? "partial" : "none"), results: pool.map(function (s) { return s.row; }) };
  }

  function el(tag, cls, txt) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (txt != null) n.textContent = txt;
    return n;
  }

  function render(query) {
    var q = query.replace(/\s+/g, " ").trim();
    var found = search(q);
    while (out.firstChild) out.removeChild(out.firstChild);
    var none = wrap.querySelector(".help-none");
    if (none) none.parentNode.removeChild(none);
    if (found.mode === "empty") {
      wrap.hidden = true;
      status.textContent = "";
      return;
    }
    wrap.hidden = false;
    var n = found.results.length;
    var line = n === 0 ? "No results for \u201C" + q + "\u201D." : n + (n === 1 ? " result" : " results") + " for \u201C" + q + "\u201D.";
    if (found.mode === "partial") line += " No article has every word, so these match some of them.";
    status.textContent = line;
    if (n === 0) {
      var p = el("p", "help-none");
      p.appendChild(document.createTextNode("Try a different word, "));
      var a1 = el("a", null, "browse the topics"); a1.href = "#topics";
      p.appendChild(a1);
      p.appendChild(document.createTextNode(" below, or "));
      var a2 = el("a", null, "contact us"); a2.href = "/help/contact";
      p.appendChild(a2);
      p.appendChild(document.createTextNode("."));
      wrap.appendChild(p);
      return;
    }
    var ol = el("ol", "help-results");
    found.results.forEach(function (row) {
      var li = el("li");
      var t = el("p", "help-result-title");
      var a = el("a", null, row.title); a.href = row.url;
      t.appendChild(a);
      li.appendChild(t);
      li.appendChild(el("p", "help-result-meta", row.category));
      li.appendChild(el("p", null, row.summary));
      ol.appendChild(li);
    });
    out.appendChild(ol);
  }

  function remember(q) {
    if (!window.history || !history.replaceState) return;
    var url = location.pathname + (q ? "?q=" + encodeURIComponent(q) : "");
    try { history.replaceState(null, "", url); } catch (e) {}
  }

  var hint = document.getElementById("help-search-hint");
  if (hint) hint.textContent += " Results appear as you type.";

  var timer = null;
  input.addEventListener("input", function () {
    clearTimeout(timer);
    timer = setTimeout(function () {
      render(input.value);
      remember(input.value.trim());
    }, 120);
  });
  input.addEventListener("keydown", function (e) {
    if (e.key === "Escape" && input.value) {
      input.value = "";
      render("");
      remember("");
    }
  });
  form.addEventListener("submit", function (e) {
    e.preventDefault();
    clearTimeout(timer);
    render(input.value);
    remember(input.value.trim());
  });
})();
