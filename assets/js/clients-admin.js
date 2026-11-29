// Admin Clients: copy an invite or reset link to the clipboard.
(function () {
  "use strict";
  document.querySelectorAll("[data-copy]").forEach(function (button) {
    button.addEventListener("click", function () {
      var input = document.getElementById(button.getAttribute("data-copy"));
      var status = document.getElementById("client-copy-status");
      if (!input) return;
      var done = function (ok) {
        button.textContent = ok ? "Copied" : "Copy link";
        if (status) status.textContent = ok ? "Link copied to the clipboard." : "Select the link and copy it.";
        if (!ok) { input.focus(); input.select(); }
        if (ok) setTimeout(function () { button.textContent = "Copy link"; }, 2500);
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(input.value).then(function () { done(true); }, function () { done(false); });
      } else {
        input.focus();
        input.select();
        var ok = false;
        try { ok = document.execCommand("copy"); } catch (e) { ok = false; }
        done(ok);
      }
    });
  });
  var link = document.getElementById("client-link");
  if (link) link.addEventListener("focus", function () { link.select(); });
})();
