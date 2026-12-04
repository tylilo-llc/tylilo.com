<?php

declare(strict_types=1);

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}
?>
  <footer class="site-footer<?= tylilo_request_is_admin() && !(function_exists('tylilo_request_is_client_page') && tylilo_request_is_client_page()) ? ' admin-footer' : '' ?>">
<?php if (function_exists('tylilo_request_is_client_page') && tylilo_request_is_client_page()): ?>
    <div class="footer-pro footer-admin">
      <div class="footer-brand">
        <p class="footer-name"><?= tylilo_e(TYLILO_LEGAL_NAME) ?></p>
        <p>Client account</p>
      </div>
      <nav aria-label="Footer">
        <p class="footer-label">Help</p>
        <a href="/help">Help center</a>
        <a href="/privacy#client-accounts">Privacy</a>
        <a href="/accessibility">Accessibility</a>
        <a href="/#contact" data-messages-open>Contact</a>
      </nav>
    </div>
    <p class="legal">© <?= tylilo_e(TYLILO_YEAR) ?> <?= tylilo_e(TYLILO_LEGAL_NAME) ?></p>
<?php require __DIR__ . '/messages-panel.php'; ?>
<?php elseif (!tylilo_request_is_admin()): ?>
    <div class="footer-pro">
      <div class="footer-brand">
        <p class="footer-name"><?= tylilo_e(TYLILO_LEGAL_NAME) ?></p>
        <p>Business consultation and software development.</p>
      </div>
      <nav aria-label="Explore">
        <p class="footer-label">Explore</p>
        <a href="/#consulting">Consulting</a>
        <a href="/inquiry"<?php if (($pageCanonical ?? '') === TYLILO_URL . '/inquiry'): ?> aria-current="page"<?php endif; ?>>Start an inquiry</a>
        <a href="/#software">Software</a>
        <a href="/#about">About</a>
        <a href="/#contact">Contact</a>
<?php if (!defined('TYLILO_CLIENT_VIEW')): ?>
        <a href="/arcade/"<?php if (($pageCanonical ?? '') === TYLILO_URL . '/arcade/'): ?> aria-current="page"<?php endif; ?>>UDLR Arcade</a>
<?php endif; ?>
      </nav>
      <nav aria-label="Company">
        <p class="footer-label">Company</p>
<?php if (TYLILO_OTRADIO_ENABLED): ?>
        <a href="/otradio/"<?php if (($pageCanonical ?? '') === TYLILO_URL . '/otradio/'): ?> aria-current="page"<?php endif; ?>>OTRadio</a>
<?php endif; ?>
        <a href="/help"<?php if (str_starts_with((string) ($pageCanonical ?? ''), TYLILO_URL . '/help')): ?> aria-current="page"<?php endif; ?>>Help center</a>
        <a href="/accessibility"<?php if (($pageCanonical ?? '') === TYLILO_URL . '/accessibility'): ?> aria-current="page"<?php endif; ?>>Accessibility</a>
        <a href="/privacy"<?php if (($pageCanonical ?? '') === TYLILO_URL . '/privacy'): ?> aria-current="page"<?php endif; ?>>Privacy</a>
        <a href="/terms"<?php if (($pageCanonical ?? '') === TYLILO_URL . '/terms'): ?> aria-current="page"<?php endif; ?>>Terms</a>
      </nav>
    </div>
    <p class="legal">© <?= tylilo_e(TYLILO_YEAR) ?> <?= tylilo_e(TYLILO_LEGAL_NAME) ?><?php if (defined('TYLILO_CLIENT_VIEW')): ?><a class="legal-sign" href="/client/">Your account</a><?php else: ?><a class="legal-sign" href="/client/" rel="nofollow">Sign in</a><?php endif; ?></p>
<?php else: ?>
<?php $tyliloFooterUser = function_exists('tylilo_admin_current') ? tylilo_admin_current() : null; ?>
    <p class="admin-footer-line"><?php if ($tyliloFooterUser !== null): ?>Signed in as <strong><?= tylilo_e((string) ($tyliloFooterUser['username'] ?? '')) ?></strong><span aria-hidden="true"> · </span><?php endif; ?><?= tylilo_is_preview() ? 'Preview site' : 'Live site' ?><span aria-hidden="true"> · </span><a href="/privacy">Privacy</a><span aria-hidden="true"> · </span><a href="/accessibility">Accessibility</a></p>
<?php endif; ?>
  </footer>
<?php
require_once __DIR__ . '/roadmap-capture.php';
tylilo_roadmap_capture_render();
?>
<?php if (!empty($tyliloMessagesPanel)): ?>
  <script src="<?= tylilo_e(tylilo_asset('/assets/js/messages.js')) ?>" defer></script>
<?php endif; ?>
<?php if (!empty($pageA2hs)): ?>
  <script src="<?= tylilo_e(tylilo_asset('/assets/js/a2hs.js')) ?>" defer></script>
<?php endif; ?>
  <script src="<?= tylilo_e(tylilo_asset('/assets/js/theme.js')) ?>" defer></script>
  <script src="<?= tylilo_e(tylilo_asset('/assets/js/form.js')) ?>" defer></script>
<?php if (!empty($pageHelp)): ?>
  <script src="<?= tylilo_e(tylilo_asset('/assets/js/help.js')) ?>" defer></script>
<?php endif; ?>
<?php if (!empty($pageInquiry)): ?>
  <script src="<?= tylilo_e(tylilo_asset('/assets/js/inquiry.js')) ?>" defer></script>
<?php endif; ?>
<?php if (!empty($pageTurnstile)): ?>
  <script src="<?= tylilo_e(tylilo_asset('/assets/js/turnstile.js')) ?>" defer></script>
  <script src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&amp;onload=tyliloTurnstile" defer></script>
<?php endif; ?>
  <script nonce="<?= tylilo_e($cspNonce) ?>">
    (function () {
      if (window.HTMLScriptElement && HTMLScriptElement.supports && HTMLScriptElement.supports("speculationrules")) return;
      var seen = Object.create(null);
      function prefetch(a) {
        var url;
        try { url = new URL(a.href, location.href); } catch (e) { return; }
        if (url.origin !== location.origin) return;
        if (url.pathname === location.pathname && url.search === location.search) return;
        var href = url.pathname + url.search;
        if (seen[href]) return;
        seen[href] = 1;
        var link = document.createElement("link");
        link.rel = "prefetch";
        link.as = "document";
        link.href = href;
        document.head.appendChild(link);
      }
      function fromEvent(e) {
        var node = e.target;
        var a = node && node.closest ? node.closest("a[href]") : null;
        if (a) prefetch(a);
      }
      document.addEventListener("mouseover", fromEvent, true);
      document.addEventListener("touchstart", fromEvent, true);
    })();
  </script>
</body>
</html>
