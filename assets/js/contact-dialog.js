(function () {
  var dialog = document.getElementById("contact-dialog");
  var link = document.querySelector("[data-contact-open]");
  if (!dialog || !link || typeof dialog.showModal !== "function" || !window.fetch || !window.FormData) return;

  var form = dialog.querySelector("[data-contact-dialog-form]");
  var status = dialog.querySelector("[data-contact-status]");
  var done = dialog.querySelector("[data-contact-done]");
  var send = dialog.querySelector("[data-contact-send]");
  var slot = dialog.querySelector("[data-dialog-turnstile]");
  var csrf = form.querySelector('input[name="csrf"]');
  var fields = ["name", "email", "message"];
  var widgetId = null;
  var scriptAdded = false;
  var busy = false;

  // Swap the no-JavaScript link for a real button that opens the window.
  var trigger = document.createElement("button");
  trigger.type = "button";
  trigger.className = link.className;
  trigger.textContent = link.textContent;
  trigger.setAttribute("aria-haspopup", "dialog");
  trigger.setAttribute("aria-controls", "contact-dialog");
  link.parentNode.replaceChild(trigger, link);

  function theme() {
    var mode = document.documentElement.getAttribute("data-theme") || "auto";
    if (mode === "dark" || mode === "light") return mode;
    try {
      return window.matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light";
    } catch (e) {
      return "auto";
    }
  }

  function mountTurnstile() {
    if (!slot || !window.turnstile || typeof turnstile.render !== "function") return;
    var sitekey = slot.getAttribute("data-sitekey") || "";
    if (!sitekey || widgetId !== null) return;
    widgetId = turnstile.render(slot, {
      sitekey: sitekey,
      action: slot.getAttribute("data-action") || "contact",
      appearance: "interaction-only",
      size: "flexible",
      theme: theme()
    });
  }

  function loadTurnstile() {
    if (window.turnstile) { mountTurnstile(); return; }
    if (scriptAdded || !slot || !slot.getAttribute("data-sitekey")) return;
    scriptAdded = true;
    window.tyliloDialogTurnstile = mountTurnstile;
    var s = document.createElement("script");
    s.src = "https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=tyliloDialogTurnstile";
    s.async = true;
    s.defer = true;
    document.head.appendChild(s);
  }

  function getToken() {
    return fetch(form.getAttribute("action") + "?form=token", {
      credentials: "same-origin",
      headers: { Accept: "application/json" }
    }).then(function (r) { return r.json(); }).then(function (data) {
      if (data && data.csrf) csrf.value = data.csrf;
    }).catch(function () {});
  }

  // Give the invisible security check a few seconds to finish before sending.
  function waitForCheck() {
    return new Promise(function (resolve) {
      var tries = 0;
      (function poll() {
        var has = true;
        if (widgetId !== null && window.turnstile && typeof turnstile.getResponse === "function") {
          has = !!turnstile.getResponse(widgetId);
        }
        if (has || tries++ >= 40) { resolve(); return; }
        setTimeout(poll, 250);
      })();
    });
  }

  function showStatus(kind, text) {
    status.className = "form-status " + kind;
    status.setAttribute("role", kind === "error" ? "alert" : "status");
    status.textContent = "";
    var p = document.createElement("p");
    p.textContent = text;
    status.appendChild(p);
    status.hidden = false;
  }

  function clearErrors() {
    status.hidden = true;
    status.textContent = "";
    fields.forEach(function (name) {
      var input = form.elements[name];
      var err = document.getElementById("cd-" + name + "-error");
      input.removeAttribute("aria-invalid");
      input.removeAttribute("aria-describedby");
      err.hidden = true;
      err.textContent = "";
    });
  }

  function fieldError(name, text) {
    var input = form.elements[name];
    var err = document.getElementById("cd-" + name + "-error");
    input.setAttribute("aria-invalid", "true");
    input.setAttribute("aria-describedby", err.id);
    err.textContent = text;
    err.hidden = false;
  }

  function localErrors() {
    var errors = {};
    var name = form.elements.name.value.trim();
    var email = form.elements.email.value.trim();
    var message = form.elements.message.value.trim();
    if (!name) errors.name = "Please enter your name.";
    if (!email) errors.email = "Please enter your email address.";
    else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) errors.email = "That email address does not look valid.";
    if (!message) errors.message = "Please enter a message.";
    return errors;
  }

  function showErrors(errors) {
    var first = null;
    fields.forEach(function (name) {
      if (errors[name]) {
        fieldError(name, errors[name]);
        if (!first) first = form.elements[name];
      }
    });
    if (errors.form) {
      showStatus("error", errors.form);
      status.focus();
    } else {
      showStatus("error", "Please fix the highlighted fields and try again.");
      if (first) first.focus();
    }
  }

  function setBusy(on) {
    busy = on;
    send.disabled = on;
    if (on) send.setAttribute("aria-disabled", "true");
    else send.removeAttribute("aria-disabled");
    send.textContent = on ? "Sending…" : "Send message";
  }

  function reset() {
    clearErrors();
    form.hidden = false;
    done.hidden = true;
    form.elements.message.value = "";
    setBusy(false);
  }

  function open() {
    if (dialog.open) return;
    if (!done.hidden) reset();
    getToken();
    loadTurnstile();
    dialog.showModal();
    var target = form.elements.name.value ? (form.elements.email.value ? form.elements.message : form.elements.email) : form.elements.name;
    target.focus();
  }

  trigger.addEventListener("click", open);

  dialog.addEventListener("close", function () {
    trigger.focus();
  });

  Array.prototype.forEach.call(dialog.querySelectorAll("[data-contact-close]"), function (b) {
    b.addEventListener("click", function () { dialog.close(); });
  });

  // A click on the dimmed backdrop closes it, like Esc.
  dialog.addEventListener("click", function (e) {
    if (e.target !== dialog) return;
    var r = dialog.getBoundingClientRect();
    if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) dialog.close();
  });

  form.addEventListener("submit", function (e) {
    e.preventDefault();
    if (busy) return;
    clearErrors();
    var errors = localErrors();
    if (Object.keys(errors).length) { showErrors(errors); return; }
    setBusy(true);
    var ready = csrf.value ? Promise.resolve() : getToken();
    ready.then(waitForCheck).then(function () {
      return fetch(form.getAttribute("action"), {
        method: "POST",
        body: new FormData(form),
        credentials: "same-origin",
        headers: { Accept: "application/json" }
      });
    }).then(function (r) { return r.json(); }).then(function (data) {
      if (data && data.csrf) csrf.value = data.csrf;
      if (data && data.ok) {
        form.hidden = true;
        done.hidden = false;
        showStatus("success", "Thanks. Your message is on its way. We will reply by email.");
        status.focus();
        return;
      }
      setBusy(false);
      if (widgetId !== null && window.turnstile) { try { turnstile.reset(widgetId); } catch (err) {} }
      showErrors((data && data.errors) || { form: "The message could not be sent. Please try again." });
    }).catch(function () {
      setBusy(false);
      showErrors({ form: "The message could not be sent. Check your connection and try again." });
    });
  });
})();
