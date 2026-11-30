<?php

declare(strict_types=1);

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

/*
 * Footer contact window for client pages. "Contact Tylilo, LLC" in the
 * footer opens it; without JavaScript that link goes to the homepage contact
 * form instead. Messages use the same handling as that form (contact.php).
 */
require_once __DIR__ . '/turnstile.php';
$tyliloContactDialog = true;
$tyliloContactName = '';
$tyliloContactEmail = '';
if (function_exists('tylilo_client_current')) {
    $tyliloContactCurrent = tylilo_client_current();
    if (is_array($tyliloContactCurrent)) {
        $tyliloContactAccount = is_array($tyliloContactCurrent['account'] ?? null) ? $tyliloContactCurrent['account'] : [];
        $tyliloContactClient = is_array($tyliloContactCurrent['client'] ?? null) ? $tyliloContactCurrent['client'] : [];
        $tyliloContactName = (string) ($tyliloContactAccount['contact_name'] ?? $tyliloContactClient['contact_name'] ?? '');
        $tyliloContactEmail = (string) ($tyliloContactAccount['email'] ?? $tyliloContactClient['email'] ?? '');
    }
}
?>
  <dialog class="contact-dialog" id="contact-dialog" aria-labelledby="contact-dialog-title" aria-describedby="contact-dialog-intro">
    <div class="contact-dialog-bar">
      <h2 id="contact-dialog-title">Contact <?= tylilo_e(TYLILO_LEGAL_NAME) ?></h2>
      <button type="button" class="contact-dialog-close" data-contact-close aria-label="Close">
        <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" width="20" height="20"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" fill="none"/></svg>
      </button>
    </div>
    <p class="contact-dialog-intro" id="contact-dialog-intro">Send a short message and we will reply by email.</p>
    <div class="form-status" data-contact-status tabindex="-1" hidden></div>
    <form action="/client/contact.php" method="post" data-contact-dialog-form accept-charset="UTF-8" autocomplete="on" novalidate>
      <div class="hp" aria-hidden="true">
        <label for="cd-extra">Leave this field empty</label>
        <input id="cd-extra" type="text" name="ty_extra" tabindex="-1" autocomplete="off" aria-hidden="true" value="">
      </div>
      <input type="hidden" name="csrf" value="">
      <input type="hidden" name="format" value="json">
      <div class="contact-dialog-field">
        <label for="cd-name">Name <span class="visually-hidden">(required)</span></label>
        <input id="cd-name" name="name" type="text" autocomplete="name" required maxlength="100" value="<?= tylilo_e($tyliloContactName) ?>">
        <p class="field-error" id="cd-name-error" hidden></p>
      </div>
      <div class="contact-dialog-field">
        <label for="cd-email">Email <span class="visually-hidden">(required)</span></label>
        <input id="cd-email" name="email" type="email" autocomplete="email" inputmode="email" required maxlength="254" value="<?= tylilo_e($tyliloContactEmail) ?>">
        <p class="field-error" id="cd-email-error" hidden></p>
      </div>
      <div class="contact-dialog-field">
        <label for="cd-message">Message <span class="visually-hidden">(required)</span></label>
        <textarea id="cd-message" name="message" rows="5" required maxlength="5000"></textarea>
        <p class="field-error" id="cd-message-error" hidden></p>
      </div>
      <div class="turnstile-slot">
        <div data-dialog-turnstile data-sitekey="<?= tylilo_e(tylilo_turnstile_sitekey()) ?>" data-action="contact"></div>
      </div>
      <div class="contact-dialog-actions">
        <button class="btn" type="submit" data-contact-send>Send message</button>
        <button class="contact-dialog-cancel" type="button" data-contact-close>Cancel</button>
      </div>
    </form>
    <div class="contact-dialog-done" data-contact-done hidden>
      <button class="btn" type="button" data-contact-close>Close</button>
    </div>
  </dialog>
