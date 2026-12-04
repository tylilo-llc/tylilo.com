(function () {
  "use strict";

  var roots = document.querySelectorAll("[data-app-nav]");
  if (!roots.length) {
    return;
  }

  var desktop = window.matchMedia("(min-width: 1024px)");

  function isDesktop() {
    return desktop.matches;
  }

  function readState(key) {
    try {
      var v = localStorage.getItem(key);
      if (v === "collapsed" || v === "expanded") {
        return v;
      }
    } catch (e) {}
    return "expanded";
  }

  function writeState(key, value) {
    try {
      localStorage.setItem(key, value);
    } catch (e) {}
    document.documentElement.setAttribute("data-nav-state", value);
  }

  function bind(root) {
    var storageKey = root.getAttribute("data-app-nav-storage") || "tylilo-sidebar";
    var button = root.querySelector("[data-app-nav-open]");
    var panel = root.querySelector("[data-app-nav-panel]");
    var collapse = root.querySelector("[data-app-nav-collapse]");
    if (!panel) {
      return;
    }

    function setMobileOpen(open) {
      if (isDesktop()) {
        open = false;
      }
      if (button) {
        button.setAttribute("aria-expanded", open ? "true" : "false");
      }
      panel.classList.toggle("is-open", open);
    }

    function setCollapsed(collapsed) {
      var value = collapsed ? "collapsed" : "expanded";
      writeState(storageKey, value);
      if (collapse) {
        collapse.setAttribute("aria-pressed", collapsed ? "true" : "false");
        collapse.setAttribute("aria-expanded", collapsed ? "false" : "true");
        var label = collapse.querySelector(".nav-label");
        var tip = collapse.querySelector(".nav-tip");
        var text = collapsed ? "Expand sidebar" : "Collapse sidebar";
        if (label) {
          label.textContent = text;
        }
        if (tip) {
          tip.textContent = text;
        }
        collapse.setAttribute("aria-label", text);
      }
    }

    if (button) {
      button.addEventListener("click", function () {
        if (isDesktop()) {
          return;
        }
        setMobileOpen(button.getAttribute("aria-expanded") !== "true");
      });
    }

    document.addEventListener("keydown", function (event) {
      if (isDesktop()) {
        return;
      }
      if (event.key !== "Escape") {
        return;
      }
      if (!button || button.getAttribute("aria-expanded") !== "true") {
        return;
      }
      if (document.querySelector("dialog[open]")) {
        return;
      }
      setMobileOpen(false);
      button.focus();
    });

    document.addEventListener("pointerdown", function (event) {
      if (isDesktop()) {
        return;
      }
      if (!button || button.getAttribute("aria-expanded") !== "true") {
        return;
      }
      var target = event.target;
      if (target && target.nodeType !== 1) {
        target = target.parentElement;
      }
      if (!target || !target.closest) {
        return;
      }
      if (target.closest("[data-app-nav-open]") || target.closest("[data-app-nav-panel]")) {
        return;
      }
      setMobileOpen(false);
    });

    if (collapse) {
      collapse.addEventListener("click", function () {
        if (!isDesktop()) {
          return;
        }
        setCollapsed(readState(storageKey) !== "collapsed");
      });
      setCollapsed(readState(storageKey) === "collapsed");
    }

    if (desktop.addEventListener) {
      desktop.addEventListener("change", function () {
        setMobileOpen(false);
      });
    } else if (desktop.addListener) {
      desktop.addListener(function () {
        setMobileOpen(false);
      });
    }
  }

  for (var i = 0; i < roots.length; i++) {
    bind(roots[i]);
  }

  window.requestAnimationFrame(function () {
    document.documentElement.classList.add("nav-anim");
  });
})();
