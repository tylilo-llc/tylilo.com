(function () {
  "use strict";

  var root = document.querySelector("[data-roadmap-capture]");
  if (!root) {
    return;
  }

  document.documentElement.classList.add("has-roadmap-capture");

  var dialog = document.getElementById("roadmap-capture-dialog");
  var openBtn = root.querySelector("[data-roadmap-capture-open]");
  var closeBtn = root.querySelector("[data-roadmap-capture-close]");
  var form = root.querySelector("[data-roadmap-capture-form]");
  var success = root.querySelector("[data-roadmap-capture-success]");
  var errorEl = document.getElementById("roadmap-capture-error");
  var textEl = document.getElementById("roadmap-capture-text");
  var endpoint = root.getAttribute("data-endpoint") || "/admin/roadmap-capture.php";

  if (!dialog || !openBtn || !form || !textEl) {
    return;
  }

  function setExpanded(open) {
    openBtn.setAttribute("aria-expanded", open ? "true" : "false");
  }

  function openDialog() {
    if (typeof dialog.showModal === "function" && !dialog.open) {
      dialog.showModal();
    }
    setExpanded(true);
    window.setTimeout(function () {
      textEl.focus();
    }, 0);
  }

  function closeDialog() {
    if (dialog.open && typeof dialog.close === "function") {
      dialog.close();
    }
    setExpanded(false);
    openBtn.focus();
  }

  function resetSuccess() {
    if (success) {
      success.hidden = true;
      success.innerHTML = "";
    }
    form.hidden = false;
    var hint = document.getElementById("roadmap-capture-hint");
    if (hint) {
      hint.hidden = false;
    }
  }

  function showError(message) {
    if (!errorEl) {
      return;
    }
    errorEl.hidden = !message;
    errorEl.textContent = message || "";
    if (message) {
      errorEl.setAttribute("role", "alert");
    } else {
      errorEl.removeAttribute("role");
    }
  }

  function showSuccess(data) {
    if (!success) {
      return;
    }
    var title = data.title || "item";
    var id = data.id;
    var url = data.url || "/admin/roadmap.php?id=" + id;
    var message = data.message || ("Saved as #" + id + ": " + title);
    success.innerHTML = "";
    var p = document.createElement("p");
    p.textContent = message + " ";
    var link = document.createElement("a");
    link.href = url;
    link.textContent = "Open #" + id;
    p.appendChild(link);
    success.appendChild(p);
    var again = document.createElement("button");
    again.type = "button";
    again.className = "btn send";
    again.textContent = "Add another";
    again.addEventListener("click", function () {
      form.reset();
      showError("");
      resetSuccess();
      textEl.focus();
    });
    success.appendChild(again);
    form.hidden = true;
    var hint = document.getElementById("roadmap-capture-hint");
    if (hint) {
      hint.hidden = true;
    }
    success.hidden = false;
    link.focus();
  }

  openBtn.addEventListener("click", function (event) {
    event.preventDefault();
    resetSuccess();
    showError("");
    openDialog();
  });

  if (closeBtn) {
    closeBtn.addEventListener("click", function () {
      closeDialog();
    });
  }

  dialog.addEventListener("close", function () {
    setExpanded(false);
  });

  dialog.addEventListener("cancel", function () {
    setExpanded(false);
  });

  document.addEventListener("keydown", function (event) {
    if (event.key === "Escape" && dialog.open) {
      event.preventDefault();
      closeDialog();
    }
  });

  form.addEventListener("submit", function (event) {
    event.preventDefault();
    showError("");
    var body = new FormData(form);
    var submit = form.querySelector('button[type="submit"]');
    if (submit) {
      submit.disabled = true;
    }
    fetch(endpoint, {
      method: "POST",
      body: body,
      credentials: "same-origin",
      headers: { Accept: "application/json" },
    })
      .then(function (response) {
        return response.json().then(function (data) {
          return { ok: response.ok, status: response.status, data: data || {} };
        }).catch(function () {
          return { ok: false, status: response.status, data: { error: "The item could not be saved." } };
        });
      })
      .then(function (result) {
        if (submit) {
          submit.disabled = false;
        }
        if (result.ok && result.data.ok) {
          showSuccess(result.data);
          return;
        }
        showError(result.data.error || "The item could not be saved.");
        textEl.focus();
      })
      .catch(function () {
        if (submit) {
          submit.disabled = false;
        }
        showError("The item could not be saved. Check your connection and try again.");
        textEl.focus();
      });
  });
})();
