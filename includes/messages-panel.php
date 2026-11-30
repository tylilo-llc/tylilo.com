<?php

declare(strict_types=1);

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

/*
 * The Contact Tylilo, LLC messages panel on client pages: a launcher in the
 * corner and the footer button open it. Without JavaScript both are links to
 * the homepage contact form. Behaviour: assets/js/messages.js. Storage,
 * responders and transport: includes/messages.php.
 */
require_once __DIR__ . '/turnstile.php';
require_once __DIR__ . '/messages.php';
$tyliloMessagesPanel = true;
$tyliloMessagesGuest = true;
$tyliloMessagesName = '';
if (function_exists('tylilo_client_current')) {
    $tyliloMessagesCurrent = tylilo_client_current();
    if (is_array($tyliloMessagesCurrent) && is_array($tyliloMessagesCurrent['account'] ?? null)) {
        $tyliloMessagesGuest = false;
        $tyliloMessagesName = (string) ($tyliloMessagesCurrent['account']['contact_name'] ?? '');
    }
}
$tyliloMessagesMode = tylilo_messages_mode();
?>
  <a class="chat-launcher" href="/#contact" data-messages-open aria-label="Contact <?= tylilo_e(TYLILO_LEGAL_NAME) ?>">
    <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" width="26" height="26"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3h11A2.5 2.5 0 0 1 20 5.5v8a2.5 2.5 0 0 1-2.5 2.5H10l-4.2 3.6c-.5.4-1.3.1-1.3-.6V16A2.5 2.5 0 0 1 4 13.5z" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round"/><path d="M8 8.5h8M8 11.5h5" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/></svg>
  </a>
  <dialog class="chat-panel" id="messages-panel" aria-labelledby="messages-title" aria-describedby="messages-sub" data-guest="<?= $tyliloMessagesGuest ? '1' : '0' ?>" data-endpoint="/client/messages.php">
    <div class="chat-head">
      <img class="chat-avatar" src="/assets/img/logo-round.webp" alt="" width="40" height="40" loading="lazy" decoding="async">
      <div class="chat-head-text">
        <h2 id="messages-title"><?= tylilo_e(TYLILO_LEGAL_NAME) ?></h2>
        <p id="messages-sub"><?= tylilo_e($tyliloMessagesMode['subtitle']) ?></p>
      </div>
      <button type="button" class="chat-close" data-messages-close aria-label="Close messages">
        <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" width="20" height="20"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" fill="none"/></svg>
      </button>
    </div>
    <div class="chat-log" data-messages-log role="log" aria-live="polite" aria-label="Conversation" tabindex="0">
      <div class="chat-msg from-us">
        <p class="chat-bubble">Hello, and welcome<?= $tyliloMessagesName !== '' ? ', ' . tylilo_e(explode(' ', $tyliloMessagesName)[0]) : '' ?>. How can we help today?</p>
        <p class="chat-meta"><?= tylilo_e(TYLILO_LEGAL_NAME) ?></p>
      </div>
    </div>
    <div class="chat-chips" data-messages-chips role="group" aria-label="Quick replies">
<?php foreach (tylilo_messages_topics() as $tyliloTopic => $tyliloTopicLabel): ?>
      <button type="button" class="chat-chip" data-topic="<?= tylilo_e($tyliloTopic) ?>"><?= tylilo_e($tyliloTopicLabel) ?></button>
<?php endforeach; ?>
    </div>
    <form class="chat-composer" data-messages-form method="post" action="/client/messages.php" accept-charset="UTF-8" autocomplete="on" novalidate>
      <div class="hp" aria-hidden="true">
        <label for="chat-extra">Leave this field empty</label>
        <input id="chat-extra" type="text" name="ty_extra" tabindex="-1" autocomplete="off" aria-hidden="true" value="">
      </div>
      <input type="hidden" name="csrf" value="">
      <input type="hidden" name="format" value="json">
      <input type="hidden" name="topic" value="">
<?php if ($tyliloMessagesGuest): ?>
      <fieldset class="chat-guest" data-messages-guest>
        <legend>So we can reply</legend>
        <div class="chat-guest-row">
          <div>
            <label for="chat-name">Name</label>
            <input id="chat-name" name="name" type="text" autocomplete="name" required maxlength="100">
            <p class="field-error" id="chat-name-error" hidden></p>
          </div>
          <div>
            <label for="chat-email">Email</label>
            <input id="chat-email" name="email" type="email" autocomplete="email" inputmode="email" required maxlength="254">
            <p class="field-error" id="chat-email-error" hidden></p>
          </div>
        </div>
        <div class="chat-turnstile" data-messages-turnstile data-sitekey="<?= tylilo_e(tylilo_turnstile_sitekey()) ?>" data-action="contact"></div>
      </fieldset>
<?php else: ?>
      <p class="chat-as">Sending as <?= tylilo_e($tyliloMessagesName !== '' ? $tyliloMessagesName : 'your account') ?></p>
<?php endif; ?>
      <p class="chat-error" data-messages-error id="chat-error" tabindex="-1" hidden></p>
      <div class="chat-input">
        <label class="visually-hidden" for="chat-text">Message</label>
        <textarea id="chat-text" name="text" rows="1" maxlength="4000" placeholder="Write a message…" required aria-describedby="chat-text-hint"></textarea>
        <button type="submit" class="chat-send" data-messages-send aria-label="Send message">
          <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" width="20" height="20"><path d="M12 19V5M6 11l6-6 6 6" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" fill="none"/></svg>
        </button>
      </div>
      <p class="chat-hint" id="chat-text-hint">Enter sends. Shift and Enter adds a new line.</p>
    </form>
  </dialog>
