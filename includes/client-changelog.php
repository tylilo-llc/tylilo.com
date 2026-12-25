<?php

declare(strict_types=1);

/*
 * Client-facing changelog: one short, plain-language line per change that a
 * client can see or use (client area, or public pages clients test during
 * the preview). Client updates > New update fills its change list from the
 * lines dated after the last update email (includes/client-updates.php).
 *
 * Rules (see AGENTS.md, Clients): every PR that changes something a client
 * can see adds a line here, dated with the merge time in ET
 * ('Y-m-d H:i'). Write for the client: no PR numbers, file names, or jargon.
 * Admin-only and internal changes never go here.
 */

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

return [
    ['at' => '2026-11-29 12:19', 'text' => 'You can now sign in to your own client account.'],
    ['at' => '2026-11-29 12:51', 'text' => 'You can leave comments and feedback on any page while you are signed in.'],
    ['at' => '2026-11-29 12:51', 'text' => 'The agreement checkbox on account setup is easier to read.'],
    ['at' => '2026-11-29 16:43', 'text' => 'A new What’s new page in your account lists recent changes.'],
    ['at' => '2026-11-29 16:43', 'text' => 'You can turn update emails on or off from the What’s new page.'],
    ['at' => '2026-11-29 17:06', 'text' => 'The Sign in link at the bottom of every page now opens the client sign-in.'],
    ['at' => '2026-11-29 17:45', 'text' => 'Every page in your account now has the same menu: Account home, What’s new, Feedback, Your details, and Sign out.'],
    ['at' => '2026-11-29 17:45', 'text' => 'Your account home is now a set of cards that link to each part of your account.'],
    ['at' => '2026-11-29 17:45', 'text' => 'What’s new in the menu shows how many updates you have not seen yet.'],
    ['at' => '2026-11-29 17:45', 'text' => 'A new Your details page shows what we hold for your account and lets you change your password.'],
    ['at' => '2026-11-29 17:45', 'text' => 'While you browse the site, a Back to your account link is always at the top.'],
    ['at' => '2026-11-29 21:29', 'text' => 'The round button in the corner opens a messages panel where you can send us a message and see our replies.'],
    ['at' => '2026-11-30 09:28', 'text' => 'Text across the site is a little smaller and easier to scan, and the footer is lighter, with a plain Contact email link.'],
    ['at' => '2026-12-03 15:48', 'text' => 'A new Help center explains how everything on the client side works, with topics you can browse and a search box that answers as you type.'],
    ['at' => '2026-12-05 12:30', 'text' => 'You can now change your name, phone, email, company, and password on Account settings, and send us a request from Ask us without seeing an email address.'],
    ['at' => '2026-12-04 14:30', 'text' => 'The menu in your account is now in a sidebar on a computer, and under a Menu button on a phone. You can collapse the sidebar to icons.'],
    ['at' => '2026-12-04 14:25', 'text' => 'A new Calendar page shows your meetings and key dates, and gives you a private link to add them to Google, Apple, or Outlook Calendar.'],
    ['at' => '2026-12-04 08:46', 'text' => 'The Contact link in the footer now opens the contact form. If you are signed in, it opens Messages.'],
    ['at' => '2026-12-25 09:30', 'text' => 'The privacy page now says this site no longer keeps the old arcade scores service or the saved-data handoff page.'],
];
