<?php

declare(strict_types=1);

/*
 * Help center content (/help). Written for clients and visitors, from what
 * the client side of the site actually does today. Admin-only tools are not
 * covered, and neither are the Arcade or UDLR (clients have no Arcade access
 * and UDLR has its own site, udlr.games).
 *
 * Rules (see AGENTS.md, Help center):
 *   - Refresh this file every 10 merged updates during preview, and with
 *     every update once the site is live. `scripts/help-refresh-check.sh`
 *     counts the updates since the last refresh.
 *   - Plain language, no prices, no PR numbers or file names.
 *   - Write the name as "Tylilo, LLC". Never use the word "faceless".
 *   - Article bodies are trusted, hand-written HTML: p, ul, ol, li, strong,
 *     a, kbd. Every article has a unique `id` (its anchor on the category
 *     page) and a category `slug` (its URL under /help/).
 *   - After a refresh, update the "Help docs last refreshed" line in
 *     AGENTS.md and TYLILO_HELP_REVIEWED below.
 */

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

/** Date the docs were last checked against the site (Y-m-d, ET). */
const TYLILO_HELP_REVIEWED = '2026-12-03';

/**
 * @return list<array{slug: string, title: string, summary: string, description: string, articles: list<array{id: string, title: string, summary: string, keywords: string, body: string}>}>
 */
function tylilo_help_categories(): array
{
    return [
        [
            'slug' => 'getting-started',
            'title' => 'Getting started',
            'summary' => 'What your client account is, how to set it up from your invite, and a quick tour.',
            'description' => 'What a Tylilo, LLC client account is, how to set it up from your invite email, and a short tour of the client area.',
            'articles' => [
                [
                    'id' => 'what-is-a-client-account',
                    'title' => 'What your client account is',
                    'summary' => 'A private area for the clients of Tylilo, LLC.',
                    'keywords' => 'client area account private portal overview about',
                    'body' => '<p>Your client account is a private area for the clients of Tylilo, LLC. In it you can read what has changed, send us messages and feedback, and see the details we hold for your account.</p>'
                        . '<p>There is no public sign-up. We create your account when we begin working together and email you an invite. While the new site is in preview, your account also lets you browse the preview site and tell us what you think of it.</p>',
                ],
                [
                    'id' => 'set-up-your-account',
                    'title' => 'Set up your account from the invite',
                    'summary' => 'Choose a username and password from the invite link we email you.',
                    'keywords' => 'invite setup create account username password first time register welcome link expires',
                    'body' => '<ol>'
                        . '<li>Open the invite link in the email from Tylilo, LLC. The link works once and expires after 7 days.</li>'
                        . '<li>Check your name, and add a phone number if you like (it is optional). Your email address is fixed to the one the invite went to. To use a different one, ask us.</li>'
                        . '<li>Choose a username: 3 to 32 letters, numbers, dots, hyphens, or underscores. You can sign in with it or with your email address.</li>'
                        . '<li>Choose a password of at least 12 characters, and type it again. A short phrase works well.</li>'
                        . '<li>Tick the box to confirm you have read the <a href="/privacy#client-accounts">client accounts section of the privacy policy</a>.</li>'
                        . '<li>Choose <strong>Create my account</strong>. You are signed in and see a message that your account is ready.</li>'
                        . '</ol>'
                        . '<p>If the link no longer works, see <a href="/help/troubleshooting#invite-link-problem">My invite link doesn’t work</a>.</p>',
                ],
                [
                    'id' => 'quick-tour',
                    'title' => 'A quick tour of the client area',
                    'summary' => 'The menu, the messages button, and the footer links.',
                    'keywords' => 'tour menu navigation account home whats new feedback your details sign out footer',
                    'body' => '<p>Every page in your account has the same menu. On a computer it sits in a sidebar you can collapse to icons. On a phone it is under the Menu button:</p>'
                        . '<ul>'
                        . '<li><strong>Account home</strong>: cards that link to each part of your account.</li>'
                        . '<li><strong>What’s new</strong>: recent changes. A small badge shows how many you have not seen yet.</li>'
                        . '<li><strong>Feedback</strong>: comments about the site. It appears when feedback is turned on for your account.</li>'
                        . '<li><strong>Account settings</strong>: change your name, phone, email, company, or password.</li>'
                        . '<li><strong>Ask us</strong>: send a question or an account request. Our team sees it as an open item, and no email address is shown.</li>'
                        . '<li><strong>Browse the preview site</strong>: shown only while the new site is in preview.</li>'
                        . '<li><strong>Sign out</strong>.</li>'
                        . '</ul>'
                        . '<p>The round button in the bottom corner opens <a href="/help/messages">Messages</a>. The footer links to Privacy, Accessibility, Contact, and this help center.</p>',
                ],
            ],
        ],
        [
            'slug' => 'signing-in',
            'title' => 'Signing in and passwords',
            'summary' => 'Sign in, reset a forgotten password, change it, and how long you stay signed in.',
            'description' => 'How to sign in to your Tylilo, LLC client account, reset a forgotten password, change your password, and how long a session lasts.',
            'articles' => [
                [
                    'id' => 'sign-in',
                    'title' => 'Sign in',
                    'summary' => 'Use your username or email and your password.',
                    'keywords' => 'login log in sign in username email password client page',
                    'body' => '<ol>'
                        . '<li>Go to <a href="/client/">the client sign-in page</a>. The small <strong>Sign in</strong> link at the bottom of every page of the site opens it too.</li>'
                        . '<li>Enter your username or the email address on your account, and your password.</li>'
                        . '<li>Choose <strong>Sign in</strong>.</li>'
                        . '</ol>'
                        . '<p>If you were sent to the sign-in page from another page, you return to that page after you sign in. Once you are signed in, that link at the bottom of the page reads <strong>Your account</strong>.</p>',
                ],
                [
                    'id' => 'forgot-password',
                    'title' => 'Reset a forgotten password',
                    'summary' => 'We email you a link that works once, for 1 hour.',
                    'keywords' => 'forgot reset lost password email link recover',
                    'body' => '<ol>'
                        . '<li>On the sign-in page, choose <strong>Forgot your password?</strong></li>'
                        . '<li>Enter your username or the email address on your account, then choose <strong>Email me a reset link</strong>.</li>'
                        . '<li>Open the email and follow the link. It works once and expires after 1 hour.</li>'
                        . '<li>Choose a new password of at least 12 characters, type it twice, and save it. This signs you out everywhere, so sign in again with the new password.</li>'
                        . '</ol>'
                        . '<p>The page gives the same answer whether or not an account matches, so it never reveals who has an account. If nothing arrives, see <a href="/help/troubleshooting#reset-email-missing">The reset email didn’t arrive</a>.</p>',
                ],
                [
                    'id' => 'change-your-password',
                    'title' => 'Change your password',
                    'summary' => 'Do it any time from Account settings.',
                    'keywords' => 'change update new password security current',
                    'body' => '<ol>'
                        . '<li>Open <strong>Account settings</strong> from the menu.</li>'
                        . '<li>Under <strong>Change your password</strong>, enter your current password, then the new one twice. The new password needs at least 12 characters.</li>'
                        . '<li>Choose <strong>Save new password</strong>.</li>'
                        . '</ol>'
                        . '<p>Saving signs out your other devices and renews this sign-in. You stay signed in on this one.</p>',
                ],
                [
                    'id' => 'how-long-you-stay-signed-in',
                    'title' => 'How long you stay signed in',
                    'summary' => 'Two hours without use, or twelve hours at most.',
                    'keywords' => 'session timeout expire signed out idle sign out logout',
                    'body' => '<p>For your security, you are signed out after 2 hours without opening a page, and 12 hours after you signed in, whichever comes first. Closing the browser also ends your sign-in.</p>'
                        . '<p>When time runs out you see “Your session ended. Please sign in again.” and, after you sign in, you go back to the page you were on. To leave sooner, choose <strong>Sign out</strong> in the menu.</p>',
                ],
                [
                    'id' => 'too-many-attempts',
                    'title' => 'Too many sign-in attempts',
                    'summary' => 'After several wrong tries, sign-in pauses for 15 minutes.',
                    'keywords' => 'locked lockout blocked wait attempts wrong password',
                    'body' => '<p>To stop password guessing, sign-in pauses for 15 minutes after several failed tries. You can wait and try again, or use <strong>Forgot your password?</strong> to choose a new one.</p>',
                ],
            ],
        ],
        [
            'slug' => 'your-account',
            'title' => 'Your account',
            'summary' => 'Account home, your details, What’s new, and update emails.',
            'description' => 'What is in your Tylilo, LLC client account: account home, your details, What’s new, update emails, and browsing the site while signed in.',
            'articles' => [
                [
                    'id' => 'account-home',
                    'title' => 'Account home',
                    'summary' => 'Cards that link to each part of your account.',
                    'keywords' => 'home dashboard welcome cards start page',
                    'body' => '<p>Account home greets you by name and shows a card for each part of your account: <strong>What’s new</strong> with the latest change, <strong>Feedback</strong> when it is turned on for you, <strong>Account settings</strong>, <strong>Ask us</strong>, <strong>Help center</strong>, and, during the preview, <strong>Browse the preview site</strong>.</p>',
                ],
                [
                    'id' => 'your-details',
                    'title' => 'Account settings',
                    'summary' => 'Change the details we hold for your account, and your password.',
                    'keywords' => 'profile settings name email phone username company details change close account account settings',
                    'body' => '<p>The <strong>Account settings</strong> page lists the official client name and your username, which only Tylilo, LLC can change. You can update your name, phone, email, and company, and you can change your password. A detail we do not have shows as “Not given”.</p>'
                        . '<p>To change your username or official client name, or to close your account, use <a href="/client/request.php">Ask us</a>. Tylilo, LLC sees your request as an open item. That form does not show an email address. <a href="/help/privacy-and-accessibility#see-correct-delete">Seeing, correcting, or deleting your information</a> is also explained in the privacy section of this help center.</p>',
                ],
                [
                    'id' => 'ask-us',
                    'title' => 'Ask us',
                    'summary' => 'Send a question or an account request without seeing an email address.',
                    'keywords' => 'ask us request contact form question account change help no email',
                    'body' => '<p><strong>Ask us</strong> is a request form in your account. Choose whether it is an account change, a question, or something else, then write your request. Tylilo, LLC sees it as an open action item and can mark it resolved. You can follow the status of your own requests on that page.</p>'
                        . '<p>The form does not show an email address. Use it for username or official client name changes, closing the account, and other questions you do not want to put in <a href="/help/messages">Messages</a>.</p>',
                ],
                [
                    'id' => 'whats-new',
                    'title' => 'What’s new',
                    'summary' => 'A changelog of changes to your client area.',
                    'keywords' => 'whats new changelog updates changes badge unseen',
                    'body' => '<p><strong>What’s new</strong> lists the changes we have made to the client area, newest first. Bigger changes are marked <strong>Significant</strong>.</p>'
                        . '<p>The menu shows a badge such as “2 new” for updates you have not opened yet. The badge clears when you open the page.</p>',
                ],
                [
                    'id' => 'update-emails',
                    'title' => 'Update emails',
                    'summary' => 'Turn emails about significant changes on or off.',
                    'keywords' => 'email notifications unsubscribe opt out updates changelog turn off turn on',
                    'body' => '<p>When we make a significant change to the client area, we may email you the changelog so you can try it. We only send one when a person on our team chooses to.</p>'
                        . '<p>You can turn these emails off, or back on, with the button at the bottom of <strong>What’s new</strong>. Every change still shows on that page either way. If update emails are not turned on for your account, the page says so.</p>',
                ],
                [
                    'id' => 'browsing-the-site-signed-in',
                    'title' => 'Browsing the site while signed in',
                    'summary' => 'A bar at the top takes you back to your account.',
                    'keywords' => 'browse preview site back to account comment on this page bar top',
                    'body' => '<p>While the new site is in preview, <strong>Browse the preview site</strong> lets you look around the pages made for clients and visitors. A bar at the top shows that you are signed in, with a <strong>Back to your account</strong> link and, when feedback is on, a <strong>Comment on this page</strong> link.</p>'
                        . '<p>Nothing you do while browsing the preview affects the live site.</p>',
                ],
            ],
        ],
        [
            'slug' => 'messages',
            'title' => 'Messages',
            'summary' => 'Send us a message from the chat panel and read our replies.',
            'description' => 'How to use the Tylilo, LLC messages panel: open it, send a message, read replies, message without signing in, and the limits.',
            'articles' => [
                [
                    'id' => 'open-the-messages-panel',
                    'title' => 'Open the messages panel',
                    'summary' => 'The round button in the corner of every client page.',
                    'keywords' => 'chat panel button corner launcher contact open close dialog',
                    'body' => '<p>The round button with a speech bubble in the bottom corner of every client account page opens the messages panel, titled <strong>Tylilo, LLC</strong>. It also appears on the sign-in page. The panel says we usually reply within a business day.</p>'
                        . '<p>Close it with the close button at the top or the <kbd>Esc</kbd> key. Focus returns to the button you used. If your browser cannot show the panel, the button is a link to the contact form on the home page instead.</p>',
                ],
                [
                    'id' => 'send-a-message',
                    'title' => 'Send a message',
                    'summary' => 'Type, press Enter, and we get it by email.',
                    'keywords' => 'send write message quick reply topic chips enter shift question project update',
                    'body' => '<ol>'
                        . '<li>Open the panel. If you like, choose a quick reply to tag your message: <strong>I have a question</strong>, <strong>Project update</strong>, or <strong>Something else</strong>.</li>'
                        . '<li>Write in the <strong>Message</strong> box. Press <kbd>Enter</kbd> to send, or <kbd>Shift</kbd> and <kbd>Enter</kbd> for a new line. The send button (an up arrow) works too.</li>'
                        . '</ol>'
                        . '<p>When you are signed in, the panel shows “Sending as” and your name, so you do not retype your details. We get each message by email, and the panel adds an automatic receipt so you know it arrived.</p>',
                ],
                [
                    'id' => 'read-our-replies',
                    'title' => 'Read our replies',
                    'summary' => 'Replies show in the panel and arrive by email.',
                    'keywords' => 'reply answer response conversation thread email notification poll',
                    'body' => '<p>When you are signed in, our reply shows in the same conversation and is also emailed to you. While the panel is open and the page is visible, it checks about every 30 seconds for new replies, and screen readers announce them. Your conversation is still there the next time you open the panel.</p>'
                        . '<p>You can also reply to the email we send.</p>',
                ],
                [
                    'id' => 'messages-without-signing-in',
                    'title' => 'Message us without signing in',
                    'summary' => 'On the sign-in page, add your name and email.',
                    'keywords' => 'guest signed out not signed in sign-in page name email spam check turnstile',
                    'body' => '<p>If you cannot sign in, the messages panel on the sign-in page still works. It asks for your name and email address so we can reply, and runs a quick spam check (Cloudflare Turnstile) when you open it. We reply by email. You can see your own messages in that browser until you close it.</p>',
                ],
                [
                    'id' => 'message-limits',
                    'title' => 'Limits, and what to keep out of messages',
                    'summary' => 'Up to 4,000 characters, and no passwords.',
                    'keywords' => 'limit length characters rate retention delete privacy sensitive password account number',
                    'body' => '<ul>'
                        . '<li>A message can be up to 4,000 characters.</li>'
                        . '<li>You can send about 20 messages an hour. If you reach the limit, wait a little while.</li>'
                        . '<li>Please do not send passwords, bank or card numbers, or government ID numbers.</li>'
                        . '<li>A conversation is deleted 2 years after its last message, when we delete your client record, or sooner if you ask. Only Tylilo, LLC and team members with access to clients can read it. See <a href="/privacy#messages">Messages in the privacy policy</a>.</li>'
                        . '</ul>',
                ],
            ],
        ],
        [
            'slug' => 'calendar',
            'title' => 'Calendar',
            'summary' => 'Your meetings and key dates, and how to add them to Google, Apple, or Outlook Calendar.',
            'description' => 'How to use the Tylilo, LLC calendar: see your meetings and key dates, add them to Google, Apple, or Outlook Calendar, and keep the link private.',
            'articles' => [
                [
                    'id' => 'see-your-calendar',
                    'title' => 'See your meetings and key dates',
                    'summary' => 'The Calendar page shows what is coming up, in Eastern Time.',
                    'keywords' => 'calendar meeting session schedule appointment date deadline milestone month agenda',
                    'body' => '<p>Choose <strong>Calendar</strong> in the menu of your account, or the Calendar card on your account home. You see a month at a time: a grid on larger screens, and always a list of each day’s events underneath, which is easier to read on a phone. Use the month links at the top to move between months.</p>'
                        . '<p>Times are in Eastern Time. Each event shows its type, such as session or deadline, and any notes or meeting link we added. Tylilo, LLC adds the events; you cannot change them from this page. If something looks wrong, send us a <a href="/help/messages">message</a>.</p>',
                ],
                [
                    'id' => 'add-the-calendar-to-your-app',
                    'title' => 'Add it to Google, Apple, or Outlook Calendar',
                    'summary' => 'Make a private link once, and your app keeps itself up to date.',
                    'keywords' => 'subscribe ical ics webcal google apple outlook calendar link feed sync add phone',
                    'body' => '<ol>'
                        . '<li>Open <a href="/client/calendar.php#subscribe">Calendar</a> and scroll to <strong>Add this calendar to your own calendar app</strong>.</li>'
                        . '<li>Choose <strong>Make a private link</strong>. The link shows once, so copy it right away.</li>'
                        . '<li>Choose <strong>Add to Google Calendar</strong>, <strong>Add to Apple Calendar</strong>, or <strong>Add to Outlook</strong>. Or open <strong>Add it by hand instead</strong> for step-by-step instructions and paste the link yourself.</li>'
                        . '</ol>'
                        . '<p>Your calendar app then checks for changes by itself, usually every few hours to a day, so a new event may take a while to appear. The link is one way: it sends events from us to your app. Nothing you change in your app comes back to us.</p>',
                ],
                [
                    'id' => 'keep-the-calendar-link-private',
                    'title' => 'Keep your calendar link private',
                    'summary' => 'Make a new link, or turn it off, whenever you like.',
                    'keywords' => 'private link reset new revoke turn off share secret stop sync lost',
                    'body' => '<p>Anyone who has your calendar link can see the events on it, so do not share it. We keep only a fingerprint of the link, so we cannot show it again. If you lose it, or think someone else has it, choose <strong>Make a new link</strong>; the old link stops working at once and you add the new one to your app. <strong>Turn the link off</strong> stops it without making a new one.</p>'
                        . '<p>Your link shows only your events, never another client’s, and it never includes anything we mark as for our team only. See <a href="/privacy#calendar-feeds">Consulting calendar in the privacy policy</a>.</p>',
                ],
            ],
        ],
        [
            'slug' => 'contact',
            'title' => 'Contact us',
            'summary' => 'Every way to reach Tylilo, LLC, and which one to use.',
            'description' => 'Ways to contact Tylilo, LLC: the contact form, messages for clients, and the inquiry form.',
            'articles' => [
                [
                    'id' => 'ways-to-get-in-touch',
                    'title' => 'Ways to get in touch',
                    'summary' => 'Which option fits what you need.',
                    'keywords' => 'contact reach email form message chat inquiry feedback which',
                    'body' => '<ul>'
                        . '<li><strong>New to Tylilo, LLC and want consulting help?</strong> <a href="/inquiry">Start an inquiry</a>. It is the quickest way to begin.</li>'
                        . '<li><strong>A general question?</strong> Use the <a href="/#contact">contact form</a>. The Contact link in the footer opens it.</li>'
                        . '<li><strong>Already a client?</strong> Use <a href="/help/messages">Messages</a>. Replies show in the panel and come by email.</li>'
                        . '<li><strong>Something about this site?</strong> Use <a href="/help/feedback">Feedback</a> while signed in.</li>'
                        . '</ul>',
                ],
                [
                    'id' => 'footer-contact-link',
                    'title' => 'The Contact link in the footer',
                    'summary' => 'Opens the contact form. Signed-in clients get Messages.',
                    'keywords' => 'footer contact form link email message',
                    'body' => '<p>The <strong>Contact</strong> link in the footer opens the <a href="/#contact">contact form</a> on the home page. Enter your name, email address, and a short message, and we reply by email. If you are signed in to a client account, the same link opens <a href="/help/messages">Messages</a> instead.</p>',
                ],
                [
                    'id' => 'contact-form',
                    'title' => 'The contact form on the home page',
                    'summary' => 'Name, email, and a short message.',
                    'keywords' => 'contact form home page general question name email message spam check',
                    'body' => '<p>Under <strong>A general question?</strong> on the <a href="/#contact">home page</a>, enter your name, your email address, and a message of up to 5,000 characters. A quick spam check (Cloudflare Turnstile) runs when you send. You see “Thanks. Your message is on its way.” and we reply by email.</p>'
                        . '<p>To limit spam, the form accepts a few messages from one browser in a short time. If you reach the limit, wait a little while.</p>',
                ],
            ],
        ],
        [
            'slug' => 'inquiries',
            'title' => 'Start an inquiry',
            'summary' => 'How the consulting inquiry works, step by step.',
            'description' => 'How the Tylilo, LLC consulting inquiry works: the short steps, saving your place, what happens after you send, and when to expect a reply.',
            'articles' => [
                [
                    'id' => 'what-an-inquiry-is',
                    'title' => 'What an inquiry is',
                    'summary' => 'A few short questions about your business.',
                    'keywords' => 'inquiry consulting consultation start enquiry business questions remote east tennessee',
                    'body' => '<p>The <a href="/inquiry">inquiry form</a> is how you start a conversation about consulting with Tylilo, LLC. It asks a few short questions, one at a time, about your business or organization. It takes about five minutes, and nothing sensitive is asked.</p>'
                        . '<p>Everything we offer works remotely, wherever you are. At this time, in-person visits are available in East Tennessee. Sending an inquiry does not create a client relationship. Any engagement is agreed separately, in writing, before work begins.</p>',
                ],
                [
                    'id' => 'the-steps',
                    'title' => 'The steps',
                    'summary' => 'Eight short steps, with Back and Continue.',
                    'keywords' => 'steps questions continue back progress required optional name email consent stage goals size timing location',
                    'body' => '<p>A progress line shows where you are, such as “Step 1 of 8”. Use <strong>Continue</strong> and <strong>Back</strong> to move. The steps are:</p>'
                        . '<ol>'
                        . '<li>Where things stand</li>'
                        . '<li>What success looks like</li>'
                        . '<li>A little more detail</li>'
                        . '<li>Size</li>'
                        . '<li>Timing</li>'
                        . '<li>Kind of help</li>'
                        . '<li>Location</li>'
                        . '<li>How to reach you</li>'
                        . '</ol>'
                        . '<p>Some questions appear only when an earlier answer calls for them. Required questions are marked “(required)”, and the rest say they are optional. The last step asks for your name and email address, and optionally your business name, a website or social link, how you heard about us, and anything else. You also tick “I have read and understand this”, which confirms you have read how we keep your answers and our notice that we give general business advice, not legal, financial, or tax advice.</p>',
                ],
                [
                    'id' => 'saving-your-place',
                    'title' => 'Saving your place, and using it without JavaScript',
                    'summary' => 'Your answers stay in this tab until you send.',
                    'keywords' => 'draft save progress session storage tab javascript one page',
                    'body' => '<p>While you answer, your browser keeps a draft of your answers in this tab so you do not lose them if you reload. The draft does not include your name or email address. It stays on your device and is deleted when you send the inquiry or close the tab.</p>'
                        . '<p>If JavaScript is off, every question shows on one page with a single <strong>Send inquiry</strong> button.</p>',
                ],
                [
                    'id' => 'after-you-send',
                    'title' => 'After you send',
                    'summary' => 'You get a copy by email, and a personal reply.',
                    'keywords' => 'sent thank you reply copy email one business day spam folder retention',
                    'body' => '<p>You see a thank-you message, and a copy of your answers is emailed to you. If it does not arrive in a few minutes, check your spam folder. Ryan replies personally by email within one business day.</p>'
                        . '<p>We keep your answers while we are in contact and for up to 3 years after our last contact. You can ask to see, correct, or delete them at any time. See <a href="/privacy#inquiries">Consulting inquiries in the privacy policy</a>.</p>',
                ],
                [
                    'id' => 'wait-message',
                    'title' => 'If you are asked to wait',
                    'summary' => 'Inquiries are limited to stop spam.',
                    'keywords' => 'limit wait rate too many spam check turnstile error',
                    'body' => '<p>To limit spam, the form accepts only a few inquiries from one person in a short time and runs a quick spam check (Cloudflare Turnstile). If you see “Please wait a little while before sending another inquiry,” wait a while and try again. Your answers are kept in the form.</p>',
                ],
            ],
        ],
        [
            'slug' => 'feedback',
            'title' => 'Feedback on the site',
            'summary' => 'Send comments and files about any page, and manage what you sent.',
            'description' => 'How signed-in Tylilo, LLC clients leave feedback on the site: send comments with files, choose the page, and edit or delete what you sent.',
            'articles' => [
                [
                    'id' => 'what-feedback-is',
                    'title' => 'What feedback is for',
                    'summary' => 'Tell us what you notice while you use the site.',
                    'keywords' => 'feedback comments problems ideas questions private who sees turned on off',
                    'body' => '<p>While you are signed in, you can leave comments, report problems, share ideas, or ask questions about the pages you can see. Only you and the Tylilo, LLC team can read what you send.</p>'
                        . '<p>Feedback is a setting on each client account. If it is not turned on for yours, the Feedback page says so and suggests emailing us instead, and you can still read anything you sent earlier.</p>',
                ],
                [
                    'id' => 'send-feedback',
                    'title' => 'Send feedback',
                    'summary' => 'Pick the page and the kind, and write what you saw.',
                    'keywords' => 'send feedback comment on this page attachments files screenshot upload kind page',
                    'body' => '<ol>'
                        . '<li>Open <strong>Feedback</strong> from the menu, or choose <strong>Comment on this page</strong> in the bar at the top of any page. The second way picks the page for you.</li>'
                        . '<li>Under <strong>Which page is it about?</strong>, choose the home page, Start an inquiry, Contact, Privacy, Terms, Accessibility, your client account pages, the help center, or the whole site.</li>'
                        . '<li>Choose the <strong>Kind of feedback</strong>: Comment, Something is wrong, Idea, or Question.</li>'
                        . '<li>Write what you noticed, what you expected, or what you would change, in up to 5,000 characters.</li>'
                        . '<li>If it helps, add up to 5 files: pictures (PNG, JPEG, GIF, WebP, or HEIC), short videos (MP4 or MOV), PDFs, text or log files, or JSON. The page shows the size limit for each file, which is never more than 10 MB.</li>'
                        . '<li>Choose <strong>Send feedback</strong>.</li>'
                        . '</ol>',
                ],
                [
                    'id' => 'see-edit-delete-feedback',
                    'title' => 'See, edit, and delete your feedback',
                    'summary' => 'Everything you sent is listed on the Feedback page.',
                    'keywords' => 'edit delete remove change feedback status received done list',
                    'body' => '<p>Under <strong>Your feedback</strong> you see each item with its kind, the page, when you sent it, and whether it is <strong>Received</strong> or <strong>Marked done by Tylilo</strong>. Choose <strong>Edit or delete</strong> to change the page, kind, or text, or to delete the item for good.</p>'
                        . '<p>Attachments stay as they are. To change them, delete the item and send it again. Other clients cannot see your feedback. About 20 items an hour can be sent.</p>',
                ],
            ],
        ],
        [
            'slug' => 'privacy-and-accessibility',
            'title' => 'Privacy and accessibility',
            'summary' => 'What we keep, cookies, your choices, and how to use the site your way.',
            'description' => 'Tylilo, LLC client privacy and accessibility: what we keep, cookies and storage, how to see or delete your information, themes, and keyboard use.',
            'articles' => [
                [
                    'id' => 'what-we-keep',
                    'title' => 'What we keep about your account',
                    'summary' => 'A short summary. The privacy policy has the details.',
                    'keywords' => 'privacy data stored keep personal information password hash who can see',
                    'body' => '<p>For a client account we keep your client and company name, your name, email address, and phone number, the username you chose, a one-way hash of your password (we cannot see the password itself), and sign-in records. We also keep what you send us through <a href="/help/messages">Messages</a> and <a href="/help/feedback">Feedback</a>.</p>'
                        . '<p>Only Tylilo, LLC and team members the owner gives access to clients can see it. A client account cannot open the team’s private tools. We do not sell personal information. The full details are in <a href="/privacy#client-accounts">the client accounts section of the privacy policy</a>.</p>',
                ],
                [
                    'id' => 'cookies-and-storage',
                    'title' => 'Cookies and storage',
                    'summary' => 'No advertising or tracking cookies.',
                    'keywords' => 'cookies local storage session storage tracking do not track theme sign in csrf',
                    'body' => '<ul>'
                        . '<li>Two first-party cookies run the client area: one keeps you signed in and one protects the sign-in forms. Both end when you close the browser or sign out.</li>'
                        . '<li>Your light or dark choice is saved in this browser’s local storage, on your device.</li>'
                        . '<li>An unfinished inquiry is kept in this tab’s session storage until you send it or close the tab.</li>'
                        . '<li>The forms use Cloudflare Turnstile to tell people from bots. We do not use it for advertising.</li>'
                        . '</ul>'
                        . '<p>The site has no analytics or advertising scripts. See <a href="/privacy#storage">Cookies and local storage</a> for every key.</p>',
                ],
                [
                    'id' => 'see-correct-delete',
                    'title' => 'See, correct, or delete your information',
                    'summary' => 'Ask by email, any time.',
                    'keywords' => 'access correct delete remove data request export close account gdpr ccpa',
                    'body' => '<p>You can ask what we hold about you, ask us to correct it, or ask us to delete it, whether it comes from your client account, a message, or an inquiry. Email <a href="mailto:ryan@tylilo.com">ryan@tylilo.com</a> or use the <a href="/#contact">contact form</a>. We may ask you to confirm the email address you used so that we give the information only to you. See <a href="/privacy#review">Reviewing or changing your information</a>.</p>',
                ],
                [
                    'id' => 'light-and-dark-themes',
                    'title' => 'Light and dark themes',
                    'summary' => 'Use the theme button at the top right.',
                    'keywords' => 'theme dark mode light mode auto appearance contrast display colors',
                    'body' => '<p>The theme button at the top right cycles through <strong>Auto</strong> (follows your device), <strong>Light</strong>, and <strong>Dark</strong>. Its label and tooltip name the current theme and the next one. Your choice is remembered in this browser.</p>',
                ],
                [
                    'id' => 'keyboard-zoom-screen-readers',
                    'title' => 'Keyboard, zoom, and screen readers',
                    'summary' => 'Built to meet WCAG 2.2 Level AA.',
                    'keywords' => 'accessibility keyboard tab skip link focus zoom screen reader reduced motion wcag',
                    'body' => '<ul>'
                        . '<li>The first <kbd>Tab</kbd> press shows a <strong>Skip to content</strong> link.</li>'
                        . '<li>Every link, button, and field shows a clear outline when it has focus, in light and dark.</li>'
                        . '<li>Pages reflow at 200% zoom and on narrow screens without sideways scrolling.</li>'
                        . '<li>The messages panel is a dialog. <kbd>Esc</kbd> closes it, and new replies are announced to screen readers.</li>'
                        . '<li>If your device asks for reduced motion, the site avoids animation.</li>'
                        . '</ul>',
                ],
                [
                    'id' => 'report-a-barrier',
                    'title' => 'Report an accessibility barrier',
                    'summary' => 'Tell us if anything gets in your way.',
                    'keywords' => 'report accessibility problem barrier complaint feedback wcag help',
                    'body' => '<p>Tylilo, LLC aims to meet the Web Content Accessibility Guidelines (WCAG) 2.2, Level AA. If a page, form, or control gets in your way, tell us through the <a href="/#contact">contact form</a> or <a href="/help/messages">Messages</a>. Our <a href="/accessibility">Accessibility page</a> has more.</p>',
                ],
            ],
        ],
        [
            'slug' => 'troubleshooting',
            'title' => 'Troubleshooting',
            'summary' => 'Fixes for sign-in, email, and sending problems.',
            'description' => 'Fixes for common Tylilo, LLC client account problems: sign-in trouble, invite and reset links, expired forms, and messages or files that will not send.',
            'articles' => [
                [
                    'id' => 'cant-sign-in',
                    'title' => 'I can’t sign in',
                    'summary' => 'Check the details, wait, or reset your password.',
                    'keywords' => 'cannot cant sign in login failed did not match wrong password username locked',
                    'body' => '<ul>'
                        . '<li>Use your username or the email address on your account. Check for spaces. The password is case-sensitive.</li>'
                        . '<li>If you see “Too many sign-in attempts”, wait 15 minutes or <a href="/help/signing-in#forgot-password">reset your password</a>.</li>'
                        . '<li>If your account was turned off on our side, sign-in stops working. <a href="/help/contact">Contact us</a> and we will help.</li>'
                        . '</ul>',
                ],
                [
                    'id' => 'invite-link-problem',
                    'title' => 'My invite link doesn’t work',
                    'summary' => 'Invite links work once and expire after 7 days.',
                    'keywords' => 'invite link expired used invalid cannot be used new invite setup',
                    'body' => '<p>If the page says “This invite link can’t be used,” the link was already used or is more than 7 days old. If you already set up your account, <a href="/client/">sign in</a>. If not, use the <a href="/#contact">contact form</a> and we will send a new invite.</p>',
                ],
                [
                    'id' => 'reset-email-missing',
                    'title' => 'The reset email didn’t arrive',
                    'summary' => 'Check spam and the address, then ask again.',
                    'keywords' => 'reset email missing not arrived spam junk password link expired',
                    'body' => '<ul>'
                        . '<li>Look in your spam or junk folder, and check that you typed the username or email on your account.</li>'
                        . '<li>The link expires after 1 hour and works once. <a href="/client/forgot.php">Ask for a new one</a> if it is too late.</li>'
                        . '<li>Still nothing? <a href="/help/contact">Contact us</a>.</li>'
                        . '</ul>',
                ],
                [
                    'id' => 'form-expired',
                    'title' => '“That form expired”',
                    'summary' => 'Reload the page and try again.',
                    'keywords' => 'form expired csrf security token cookies blocked error',
                    'body' => '<p>This means the page stayed open for a long time or your browser blocked the cookie that protects the form. Reload the page and try again. Keep cookies on for this site, since the client area needs its two first-party cookies to work.</p>',
                ],
                [
                    'id' => 'message-or-file-wont-send',
                    'title' => 'My message or feedback won’t send',
                    'summary' => 'Check the length, the limits, and your files.',
                    'keywords' => 'not sending error failed too long limit spam check files too large upload unsupported',
                    'body' => '<ul>'
                        . '<li><strong>Messages:</strong> keep each one to 4,000 characters. If you are not signed in, finish the quick spam check and fill in your name and email address. If you are asked to wait, try again in a little while.</li>'
                        . '<li><strong>Feedback:</strong> attach no more than 5 files, of the kinds listed on the page and within the size limit shown there. Try fewer or smaller files.</li>'
                        . '<li><strong>Anything:</strong> if it keeps failing, use the <a href="/#contact">contact form</a>, or <a href="/help/messages">Messages</a> if you are signed in.</li>'
                        . '</ul>',
                ],
                [
                    'id' => 'page-not-available',
                    'title' => '“Client accounts can’t open this page”',
                    'summary' => 'Some preview pages are for the team only.',
                    'keywords' => 'not available forbidden 403 denied team only page error',
                    'body' => '<p>Some parts of the preview are for the Tylilo, LLC team only. Use <strong>Go to the preview home page</strong> or <strong>your account</strong> on that page to get back. If you think a page should be open to you, tell us.</p>',
                ],
                [
                    'id' => 'still-stuck',
                    'title' => 'Still stuck?',
                    'summary' => 'Write to us and we will help.',
                    'keywords' => 'help support contact stuck question problem',
                    'body' => '<p>Send us a note and we will help. Clients can use <a href="/help/messages">Messages</a>. Everyone else can use the <a href="/#contact">contact form</a>.</p>',
                ],
            ],
        ],
    ];
}
