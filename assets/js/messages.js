/*
 * Contact Tylilo, LLC messages panel. Server side: client/messages.php and
 * includes/messages.php (responders, storage). New messages are fetched by
 * light polling only while the panel is open and the tab is visible.
 */
(function () {
  var panel = document.getElementById("messages-panel");
  if (!panel || typeof panel.showModal !== "function" || !window.fetch || !window.FormData || !window.Promise) return;

  var endpoint = panel.getAttribute("data-endpoint");
  var guest = panel.getAttribute("data-guest") === "1";
  var log = panel.querySelector("[data-messages-log]");
  var chips = panel.querySelector("[data-messages-chips]");
  var form = panel.querySelector("[data-messages-form]");
  var text = form.elements.text;
  var send = panel.querySelector("[data-messages-send]");
  var errorBox = panel.querySelector("[data-messages-error]");
  var guestBox = panel.querySelector("[data-messages-guest]");
  var slot = panel.querySelector("[data-messages-turnstile]");
  var reduce = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  var loaded = null;
  var lastId = 0;
  var pollSeconds = 0;
  var timer = null;
  var busy = false;
  var opener = null;
  var widgetId = null;
  var scriptAdded = false;

  // Swap the no-JavaScript links (to the contact form) for buttons.
  var openers = [];
  Array.prototype.forEach.call(document.querySelectorAll("[data-messages-open]"), function (link) {
    var b = document.createElement("button");
    b.type = "button";
    b.className = link.className;
    b.innerHTML = link.innerHTML;
    if (link.getAttribute("aria-label")) b.setAttribute("aria-label", link.getAttribute("aria-label"));
    b.setAttribute("aria-haspopup", "dialog");
    b.setAttribute("aria-controls", "messages-panel");
    b.addEventListener("click", function () { open(b); });
    link.parentNode.replaceChild(b, link);
    openers.push(b);
  });
  document.documentElement.classList.add("has-chat-launcher");

  function el(tag, cls, txt) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (txt != null) n.textContent = txt;
    return n;
  }

  function bubble(m) {
    var mine = m.sender === "client";
    var row = el("div", "chat-msg " + (mine ? "from-you" : "from-us") + (m.sender === "system" ? " is-system" : ""));
    var b = el("p", "chat-bubble", m.text);
    var who = mine ? "You" : (m.sender === "bot" ? "Tylilo, LLC assistant" : "Tylilo, LLC");
    var meta = el("p", "chat-meta", who + (m.when ? " · " + m.when : ""));
    row.appendChild(b);
    row.appendChild(meta);
    return row;
  }

  function add(list) {
    (list || []).forEach(function (m) {
      if (m.id && m.id <= lastId) return;
      log.appendChild(bubble(m));
      if (m.id) lastId = Math.max(lastId, m.id);
    });
    if (lastId > 0 && chips) chips.hidden = true;
    log.scrollTop = log.scrollHeight;
  }

  function theme() {
    var mode = document.documentElement.getAttribute("data-theme") || "auto";
    if (mode === "dark" || mode === "light") return mode;
    try { return window.matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light"; } catch (e) { return "auto"; }
  }

  function mountTurnstile() {
    if (!slot || !window.turnstile || widgetId !== null) return;
    var key = slot.getAttribute("data-sitekey") || "";
    if (!key) return;
    widgetId = turnstile.render(slot, { sitekey: key, action: "contact", appearance: "interaction-only", size: "flexible", theme: theme() });
  }

  function loadTurnstile() {
    if (!guest || !slot) return;
    if (window.turnstile) { mountTurnstile(); return; }
    if (scriptAdded || !slot.getAttribute("data-sitekey")) return;
    scriptAdded = true;
    window.tyliloMessagesTurnstile = mountTurnstile;
    var s = document.createElement("script");
    s.src = "https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=tyliloMessagesTurnstile";
    s.async = true;
    document.head.appendChild(s);
  }

  function waitForCheck() {
    return new Promise(function (resolve) {
      var tries = 0;
      (function poll() {
        var ok = true;
        if (guest && widgetId !== null && window.turnstile && turnstile.getResponse) ok = !!turnstile.getResponse(widgetId);
        if (ok || tries++ >= 40) { resolve(); return; }
        setTimeout(poll, 250);
      })();
    });
  }

  function getJSON(q) {
    return fetch(endpoint + q, { credentials: "same-origin", headers: { Accept: "application/json" } }).then(function (r) { return r.json(); });
  }

  function load() {
    if (!loaded) {
      loaded = getJSON("?state=1").then(function (d) {
        if (d && d.csrf) form.elements.csrf.value = d.csrf;
        pollSeconds = (d && d.poll) || 0;
        add(d && d.messages);
      }).catch(function () { loaded = null; });
    }
    return loaded;
  }

  function startPoll() {
    stopPoll();
    if (!pollSeconds || !panel.open || document.visibilityState !== "visible") return;
    timer = setInterval(function () {
      getJSON("?since=" + lastId).then(function (d) { add(d && d.messages); }).catch(function () {});
    }, pollSeconds * 1000);
  }

  function stopPoll() {
    if (timer) clearInterval(timer);
    timer = null;
  }

  document.addEventListener("visibilitychange", function () {
    if (document.visibilityState === "visible") startPoll(); else stopPoll();
  });

  function focusStart() {
    if (guest && guestBox && !guestBox.hidden && !form.elements.name.value) form.elements.name.focus();
    else text.focus();
  }

  function open(from) {
    opener = from || openers[0];
    if (panel.open) return;
    panel.showModal();
    focusStart();
    loadTurnstile();
    load().then(startPoll);
  }

  panel.addEventListener("close", function () {
    stopPoll();
    if (opener) opener.focus();
  });

  Array.prototype.forEach.call(panel.querySelectorAll("[data-messages-close]"), function (b) {
    b.addEventListener("click", function () { panel.close(); });
  });

  panel.addEventListener("click", function (e) {
    if (e.target !== panel) return;
    var r = panel.getBoundingClientRect();
    if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) panel.close();
  });

  if (chips) {
    Array.prototype.forEach.call(chips.querySelectorAll("[data-topic]"), function (chip) {
      chip.addEventListener("click", function () {
        form.elements.topic.value = chip.getAttribute("data-topic");
        add([{ sender: "client", text: chip.textContent }]);
        add([{ sender: "us", text: "Thanks. Write your message below and send it when you are ready." }]);
        chips.hidden = true;
        text.focus();
      });
    });
  }

  function autosize() {
    text.style.height = "auto";
    text.style.height = Math.min(text.scrollHeight, 160) + "px";
  }
  text.addEventListener("input", autosize);
  text.addEventListener("keydown", function (e) {
    if (e.key === "Enter" && !e.shiftKey && !e.isComposing) {
      e.preventDefault();
      if (form.requestSubmit) form.requestSubmit(); else send.click();
    }
  });

  function fieldError(name, msg) {
    var input = form.elements[name];
    var box = document.getElementById("chat-" + name + "-error");
    if (!input) return;
    if (msg) {
      input.setAttribute("aria-invalid", "true");
      if (box) { box.textContent = msg; box.hidden = false; input.setAttribute("aria-describedby", box.id); }
    } else {
      input.removeAttribute("aria-invalid");
      if (box) { box.textContent = ""; box.hidden = true; }
      if (name !== "text") input.removeAttribute("aria-describedby");
    }
  }

  function showError(msg, focusEl) {
    errorBox.textContent = msg;
    errorBox.hidden = false;
    errorBox.setAttribute("role", "alert");
    if (focusEl) focusEl.focus();
  }

  function clearErrors() {
    errorBox.hidden = true;
    errorBox.textContent = "";
    ["name", "email"].forEach(function (n) { fieldError(n, ""); });
    text.removeAttribute("aria-invalid");
  }

  function setBusy(on) {
    busy = on;
    send.disabled = on;
    send.setAttribute("aria-label", on ? "Sending" : "Send message");
  }

  form.addEventListener("submit", function (e) {
    e.preventDefault();
    if (busy) return;
    clearErrors();
    var first = null;
    if (guest && guestBox && !guestBox.hidden) {
      var nm = form.elements.name.value.trim();
      var em = form.elements.email.value.trim();
      if (!nm) { fieldError("name", "Please enter your name."); first = first || form.elements.name; }
      if (!em) { fieldError("email", "Please enter your email address."); first = first || form.elements.email; }
      else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(em)) { fieldError("email", "That email address does not look valid."); first = first || form.elements.email; }
    }
    if (!text.value.trim()) {
      text.setAttribute("aria-invalid", "true");
      showError("Please write a message.", first ? null : text);
      first = first || text;
    }
    if (first) { first.focus(); return; }
    setBusy(true);
    load().then(waitForCheck).then(function () {
      return fetch(endpoint, { method: "POST", body: new FormData(form), credentials: "same-origin", headers: { Accept: "application/json" } });
    }).then(function (r) { return r.json(); }).then(function (d) {
      if (d && d.csrf) form.elements.csrf.value = d.csrf;
      setBusy(false);
      if (guest && widgetId !== null && window.turnstile) { try { turnstile.reset(widgetId); } catch (err) {} }
      if (d && d.ok) {
        text.value = "";
        autosize();
        form.elements.topic.value = "";
        if (guestBox) guestBox.hidden = true;
        add(d.messages);
        text.focus();
        return;
      }
      var errs = (d && d.errors) || {};
      if (errs.name) fieldError("name", errs.name);
      if (errs.email) fieldError("email", errs.email);
      if (errs.name || errs.email) {
        if (guestBox) guestBox.hidden = false;
        showError("Please check your name and email.", form.elements[errs.name ? "name" : "email"]);
        return;
      }
      showError(errs.text || errs.form || "The message could not be sent. Please try again.", errorBox);
    }).catch(function () {
      setBusy(false);
      showError("The message could not be sent. Check your connection and try again.", errorBox);
    });
  });

  if (reduce) panel.classList.add("no-motion");
})();
