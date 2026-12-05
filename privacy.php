<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

$pageTitle = 'Privacy — Tylilo';
$pageDescription = 'What tylilo.com collects: the contact and inquiry forms, client accounts, essential session cookies, settings the browser keeps on your device, and names saved to the arcade leaderboard.';
$pageCanonical = TYLILO_URL . '/privacy';
$pageRobots = 'index, follow';

require __DIR__ . '/includes/head.php';
?>
<body>
  <a class="skip-link" href="#main">Skip to content</a>
  <header class="hero">
    <div class="hero-shapes" aria-hidden="true">
      <span class="blob a"></span>
      <span class="blob b"></span>
      <span class="blob c"></span>
    </div>
<?php require __DIR__ . '/includes/topbar.php'; ?>
    <div class="hero-inner">
      <div class="logo-seal">
        <img src="/assets/img/logo-round.webp" alt="Tylilo logo" width="168" height="168">
      </div>
    </div>
  </header>

  <main id="main" tabindex="-1">
    <div class="wrap solo">
      <article class="card about-card prose">
        <p class="kicker">Privacy</p>
        <h1>Privacy</h1>
        <p><strong>Effective date:</strong> December 5, 2026<br><strong>Last updated:</strong> December 5, 2026</p>
        <p>Tylilo, LLC (“Tylilo”) runs <a href="/">tylilo.com</a>. This page says what the site actually does with information. It is short on purpose.</p>

        <h2 id="summary">What we collect and who receives it</h2>
        <p>These are the kinds of personal information the site collects, and who else receives them. Details for each are further down this page.</p>
        <ul>
          <li><strong>Contact form:</strong> your name, email address, and message. Sent by email to us through our email provider.</li>
          <li><strong>Consulting inquiry form:</strong> your name, email address, and the answers you choose to give about your business, such as its name, website, general location, stage, size, and goals. Kept in our private storage and sent by email to us and to you through our email provider.</li>
          <li><strong>Client accounts:</strong> for clients we invite, the client’s name and company, the main contact’s name, email address, and phone number, the username they choose, a password hash, and sign-in records. Kept in our private storage. Invite and reset emails go through our email provider.</li>
          <li><strong>Messages:</strong> what you write in the messages panel on client pages, with your name and email address (your client account’s details when you are signed in), the quick-reply topic you pick, and when each message was sent, plus our replies. Kept in our private storage and sent by email to us through our email provider; our replies are emailed to you.</li>
          <li><strong>Consulting calendar:</strong> meetings and key dates we add for a client (title, date and time, any notes, and a location or meeting link we enter), kept in our private storage. A client or team member can make a private calendar link; we keep only a fingerprint of it and the times it was made and last fetched. Anyone who has the link can read that calendar, and the calendar app you add it to fetches it from us.</li>
          <li><strong>Team accounts:</strong> a username, a password hash, and the notes and activity of people the owner invites. Kept in our private storage.</li>
          <li><strong>Connected tools (team accounts):</strong> when a team member connects an outside tool such as Google Docs, the Google account’s email address, the Docs they choose to attach (the Doc’s title and its ID), and the sign-in tokens Google gives us, which are stored encrypted. Kept in our private storage. Google receives the sign-in and the check that a chosen Doc exists.</li>
          <li><strong>Arcade leaderboard:</strong> the name you choose and your score, plus a hash of your network address used only to limit repeats.</li>
          <li><strong>Spam checks:</strong> Cloudflare Turnstile receives signals such as your IP address and browser type to tell people from bots.</li>
        </ul>
        <p>We share personal information only with the service providers that run the site for us: our web host (HostM), our email provider, Cloudflare for Turnstile, and, for team members who connect an outside tool, that tool’s provider (such as Google). We do not sell it, and we do not share it with advertisers or data brokers.</p>

        <h2 id="storage">Cookies and local storage</h2>
        <p>In short: the site sets no advertising or tracking cookies. It uses only first-party storage that the site needs or that remembers your own choices, and Cloudflare Turnstile on the forms.</p>
        <ul>
          <li><strong>Essential:</strong> one session cookie, <code>tylilo</code>, that protects the forms and keeps the admin sign-in. It ends when you close the browser.</li>
          <li><strong>Client sign-in (clients only):</strong> <code>tylilo_client</code> keeps a client signed in, and <code>tylilo_client_csrf</code> protects the client sign-in forms. Both are first-party, HttpOnly, and end when you close the browser or sign out. They are set only on the client account pages.</li>
          <li><strong>Preferences:</strong> your theme choice, and arcade settings and high scores, saved in this browser’s local storage. They stay on your device.</li>
          <li><strong>Spam check:</strong> Cloudflare Turnstile runs on the forms and may use its own storage to tell people from bots. We do not use it for advertising.</li>
        </ul>
        <p>The sections below list every key and what it holds.</p>

        <h2 id="dnt">Do Not Track</h2>
        <p>Some browsers send a “Do Not Track” signal. This site does not track you across other websites or over time, so that signal does not change what it does. We do not allow third parties to collect information about your browsing on this site for advertising or behavioral tracking, and the site has no analytics or ad scripts.</p>

        <h2>Contact form</h2>
        <p>If you write to us, the form asks for your name, email address, and message. We email those three things to ourselves so we can read them and reply. The site does not show our mailbox address. The site does not sell that information, and it does not send it to advertisers or other companies.</p>
        <p>We do not keep a database of messages. Your words sit in a temporary server session only long enough to show a thank-you or an error, and then that copy is removed. The same session holds a security token and the times of recent sends (five messages in 30 minutes) so the form is harder to spam. The site code does not write your message into its own log file. The email itself goes out through the web host’s mail system, which is how it reaches us.</p>
        <p>Before a message is accepted, the form asks Cloudflare Turnstile to tell a person from a bot. Cloudflare processes the visitor’s signals for that check, including the IP address, browser type, and the site the form was on. We do not use Turnstile for advertising. Cloudflare’s description of that processing is in the <a href="https://www.cloudflare.com/turnstile-privacy-policy/">Turnstile Privacy Addendum</a>.</p>

        <h2 id="inquiries">Consulting inquiries</h2>
        <p>The <a href="/inquiry">inquiry form</a> asks about your business or organization so we can tell whether and how we can help: its stage, your goals, a few follow-up questions, its size and type, your timing, the kind of help you want, and your general location. It also asks for your name and email address, and, if you choose, a business name, a website or social link, how you heard about us, and anything else you want to add. It does not ask for financial account numbers, government ID numbers, or other sensitive details. Please do not include them.</p>
        <p><strong>What we collect and why.</strong> We collect only what you type into the form: your name, email address, and the answers described above. We use it to respond to you, to prepare for and provide consulting if you decide to work with us, and to keep a record of our conversations. When you send the form, we email you a copy of your answers and email a notice to Ryan Thorpe at Tylilo, LLC. Those emails are sent from our own mailbox through our email provider.</p>
        <p><strong>A private record about you.</strong> We keep your answers in the site’s private storage, which is not public and is open only to the owner and to team members the owner has allowed. If you write to us more than once, the answers are grouped into one private profile for you, matched by email address. That profile is built only from what you send us and from our own notes about our conversations and where things stand. We do not look you up elsewhere, buy information about you, scrape websites or social profiles, or track you around the web.</p>
        <p><strong>Who sees it.</strong> We do not sell your information, and we do not share it with anyone except the service providers that help us run this form: our web host, our email provider, and Cloudflare, which runs the Turnstile spam check described above. They handle it only to provide those services.</p>
        <p><strong>How long we keep it.</strong> We keep your inquiry and profile while we are in contact and for up to 3 years after our last contact. After that we delete them. If you become a client, we keep the records for as long as we need them for the work and for our legal, tax, and accounting obligations.</p>
        <p><strong>Your choices.</strong> You can ask to see what we have about you, to correct it, or to delete it at any time by emailing <a href="mailto:ryan@tylilo.com">ryan@tylilo.com</a>. We will send you a copy or delete your profile, your inquiries, and our notes about you, except records we must keep by law. Deleting your profile does not delete copies in emails you or we already sent. If we take a single inquiry out of our records, we keep your profile and our notes unless you have asked us to delete everything, or the 3-year period above has ended.</p>
        <p><strong>Children.</strong> The inquiry form is for business owners and leaders. It is not for anyone under 16, and we do not knowingly collect information from children under 13 or 16. If you believe a child has sent us information, please email us and we will delete it.</p>
        <p><strong>Security.</strong> The form and the admin area use HTTPS. Inquiries and notes are stored in private files outside the public website, and only people the owner has allowed can open them. No system is perfectly secure, so please do not include sensitive details such as account numbers or government ID numbers.</p>
        <p>To limit spam, we keep a keyed hash of your network address for one hour, not the address itself, and the same session cookie described below holds a security token and the times of recent sends. Before an inquiry is accepted, Cloudflare Turnstile checks that a person sent it, as described for the contact form above.</p>
        <p>If you start an inquiry and leave before sending it, this browser may keep a draft of your answers in session storage under <code>tyliloInquiryDraft</code>. The draft does not include your name or email address. It stays on this device, is used only to put your answers back in the form if you return, and is deleted when you send the inquiry or close the tab. The site does not send that draft to us.</p>

        <h2>Cookies</h2>
        <p>The homepage sets one cookie named <code>tylilo</code>. It is a session cookie: it lasts until you close the browser. It is HttpOnly, so page scripts cannot read it, and SameSite is Lax. When you visit over HTTPS, it is also marked Secure.</p>
        <p>Signing in at the private admin area uses that same cookie so the browser stays signed in. The cookie is necessary for the login. There is no public sign-up. A team account is created only when someone opens an invite from the owner.</p>
        <p>The inquiry form uses that same cookie in the same way. That cookie exists so the contact form can tell a real visit from a forged or repeated one. It is not a tracking cookie. The site does not set advertising cookies.</p>

        <h2 id="client-accounts">Client accounts</h2>
        <p>Tylilo, LLC can give the clients we work with a client account. There is no public sign-up: we create the client record ourselves, and an account exists only after we invite you. We are testing client accounts on our preview site first.</p>
        <p><strong>What we store and why.</strong> To run your account and our work together, we keep the client name and company, the main contact’s name, email address, and phone number, the status of our work, where the client came from (for example the inquiry you sent), who on our side looks after you, a start date, tags, and our own private notes. You never see our private notes. When you set up your account you choose a username and a password, and you can check your name and phone. We store the username and a hash of the password made with a standard one-way method, never the password itself. We cannot see your password.</p>
        <p><strong>Invite and reset links.</strong> The invite link works once and expires after 7 days. A password reset link works once and expires after 1 hour. We store only a fingerprint (hash) of each link, not the link itself. These emails are sent through our email provider.</p>
        <p><strong>Sign-in data.</strong> We keep when the invite was sent, when the account was set up, and the time of your last sign-in. While you are signed in, we keep a hash of your session token with its start time and last use, so we can sign you out after 2 hours without use or 12 hours after sign-in. To stop password guessing, we keep failed sign-in and reset attempts for up to 1 hour as keyed hashes of the network address and the name typed, not the address or name itself. We also keep when you last opened the What’s new page, so the menu can show how many updates you have not seen. You can change your password on the Your details page; we store only the new hash, sign out your other devices, and note the change. We record changes to your client record, and account setup, password changes, and password resets, in our private activity log.</p>
        <p><strong>Feedback on the site.</strong> If we turn feedback on for your client account, you can leave comments and feedback about the pages you can see while signed in. It is on for client accounts made while our new site is in preview, and we can turn it on or off for each client. We keep what you write, the page and kind of feedback, any files you attach (the same kinds and sizes our team feedback allows), when you sent or changed it, and which client account sent it (client, contact name, and username). We use it only to improve the site. You can see, edit, and delete your own feedback; other clients cannot see it. When we delete a client, their feedback and files are deleted too. If we act on a piece of feedback, we may copy what you wrote, the page, and your client and contact name into our private work list (not public, and never your files) to plan the change. That planning copy is kept with our work records and is not deleted with your client record unless you ask.</p>
        <p><strong>Update emails.</strong> When we make a significant change to the client area, we may email active client accounts a short changelog so you can try it. We only send one when a team member chooses to. We use your account’s email address, send it through our email provider, and record which update was emailed to your account and when. The same changes are listed on the What’s new page in your account, where you can turn these emails off at any time.</p>
        <p id="messages"><strong>Messages.</strong> The round button in the corner of client pages opens a messages panel. When you send a message we keep a conversation: what you write, the quick-reply topic you pick, when each message was sent, our replies and an automatic receipt, and who it is from. Signed in, that is your client account (client, contact name, username, and the account email we reply to); on the sign-in page, the name and email address you type, and a random number in your browser session cookie that lets you see your own messages until you close the browser. Each message is also emailed to us. A reply from us shows in the panel when you are signed in and is emailed to you. While the panel is open and the page is visible, it checks about every 30 seconds for a reply. On the sign-in page, the panel uses Cloudflare Turnstile, like the contact form. A conversation is deleted 2 years after its last message, when we delete your client record, or sooner if you ask. Only Tylilo, LLC and team members with the Clients permission can read it.</p>
        <p><strong>Who can see it.</strong> Only Tylilo, LLC and team members the owner gives the Clients permission. A client account can never open our admin tools or APIs. We can turn sign-in off at any time, which signs you out at once.</p>
        <p><strong>How long we keep it.</strong> For as long as we work together, and after that until you or we ask for it to be deleted. To see what we hold, correct it, or have your client account and record deleted, email <a href="mailto:ryan@tylilo.com">ryan@tylilo.com</a>. Deleting removes the client record, the login, any open links, and its history.</p>

        <h2 id="calendar-feeds">Consulting calendar and calendar links</h2>
        <p>Tylilo, LLC keeps a consulting calendar for the clients we work with. It is shown on a Calendar page in the client account and in our private team area.</p>
        <p><strong>What we store.</strong> For each event we keep its title, date and time (Eastern Time) or that it lasts all day, the client it belongs to, a type such as session or deadline, and any notes and location or meeting link we choose to add, plus who made or last changed it and when. We may also place an item on the calendar automatically from information we already keep, such as a client’s start date, or a reminder that an inquiry or message is waiting for a reply; those reminders are for our team only. Events marked team only are never shown to a client. We never put prices on the calendar. The calendar stays in our private storage and is deleted with the client record.</p>
        <p><strong>Calendar links.</strong> A client or a team member can make a private link, and add it to Google Calendar, Apple Calendar, Outlook or another calendar app. The link is a long random address. We store only a fingerprint (hash) of it, so we cannot show it again, and the link works without signing in: anyone who has it can read that calendar, so keep it private. A client’s link shows only that client’s events that are not team only, and never another client’s. Making a new link, or turning it off, stops the old one at once. We record when a link was made and when it was last fetched, to show you whether it is in use. The link’s pages are marked so search engines do not index them.</p>
        <p><strong>One way only.</strong> The feed sends events from us to your calendar app. We do not connect to your Google, Apple or Microsoft account and we do not read or change anything in your calendar. Once your calendar app has fetched the events, that app’s own provider handles its copy under its own privacy policy.</p>

        <h2>Team accounts</h2>
        <p>People who help run the site can sign in. There is no public sign-up. The owner can invite someone with a one-time link that works once and expires after 7 days. The owner can also make a one-time password reset link. We store a hash of that link, not the link itself. It expires after 24 hours. When it is used we mark the hash used, and when a newer link is created the older unused one is deleted. We store the username, a password hash, optional authenticator-app setup, the permissions the owner chose, private notes and to-dos, an activity log of who did what and when. That stays in the site’s private storage. It is not shown on the public pages. The owner can see team members’ notes and to-dos. The owner’s own notes and to-dos stay private. The Arcade games, and the game ideas and game feedback that team members used to add here, now live on <a href="https://udlr.games/">udlr.games</a>, which has its own pages for them. Game ideas and game feedback already saved here, including any attached files and sketches, stay in this site’s private storage, are no longer shown or added to through this site’s admin, and are kept until they are exported to udlr.games or deleted.</p>

        <h2 id="admin-alerts">Admin alerts</h2>
        <p>To respond quickly, Tylilo, LLC team members can get phone alerts through <a href="https://ntfy.sh/">ntfy</a>, a notification service run by a third party, when something happens on the site. Each team member chooses which events alert them. An alert says only what happened, such as “new consulting inquiry” or “new client feedback”, with a number, the business or client name where it applies, and a link into our private admin area. Alerts never include an email address, phone number, a message you wrote, your feedback text, or your inquiry answers, and the link opens only for signed-in team members. ntfy keeps an alert for a short time (on ntfy.sh, about 12 hours) so it can reach the phone. Its own practices are in the <a href="https://docs.ntfy.sh/privacy/">ntfy privacy policy</a>.</p>

        <h2 id="connected-tools">Connected tools</h2>
        <p>Signed-in team members can connect outside tools to this site’s private admin area. The first is Google Docs. The same connection steps are planned for clients, and this page will be updated before that is offered. Connecting is the person’s own choice, and nothing is connected until they do it.</p>
        <p><strong>What Google Docs asks for.</strong> The connection uses Google sign-in (OAuth) and asks only for Google’s per-file permission (<code>drive.file</code>), plus your email address so the page can show which Google account is connected. That permission lets this site open only the Docs you pick in Google’s own Doc picker, and Docs this site creates for you when you choose Create a new Doc (it makes an empty Doc in your Drive, with the title you give). It does not give us your Google password or access to the rest of your Drive, and we cannot read your other files, folders, or email.</p>
        <p><strong>What we keep.</strong> The connected account’s email address, the title and ID of each Doc you attach, a link to it built from the ID, and the tokens Google issues for the connection. The tokens are encrypted before they are stored, and the key is kept separately from the stored data. They are used only to open the Docs you attached and to check that a Doc you pick is a real Google Doc. If you add a Doc by pasting its link instead, we keep the link and the title you type, and mark it as not checked by Google when Google will not show us the Doc. We do not read, copy, or store the contents of your Docs. They are not shown on public pages, and each person sees only their own connection.</p>
        <p><strong>Who receives it.</strong> Google, which runs the sign-in and the Doc picker under its own <a href="https://policies.google.com/privacy" rel="noopener noreferrer">privacy policy</a>. We do not share this information with anyone else, and we do not use it for advertising. Our use of information we receive from Google APIs follows the <a href="https://developers.google.com/terms/api-services-user-data-policy" rel="noopener noreferrer">Google API Services User Data Policy</a>, including its Limited Use requirements.</p>
        <p><strong>Disconnecting.</strong> On the Tools page, Disconnect asks Google to cancel the connection and deletes the stored tokens, the email address, and the list of attached Docs from our storage. Your Docs in Google are not changed or deleted. You can also remove this site’s access at any time from your <a href="https://myaccount.google.com/permissions" rel="noopener noreferrer">Google Account permissions</a>.</p>

        <h2>Saved on your device</h2>
        <p>The theme button stores Auto, Light, or Dark in local storage under <code>tylilo-theme</code>. Auto follows the color scheme on your device. It stays on your device. The site does not send it to us.</p>
        <p>The UDLR Arcade games moved to <a href="https://udlr.games/">udlr.games</a> and are no longer on this site. If you played them here before, your browser may still hold their saved settings, on-device scores, intro-splash markers, and the last names you entered for leaderboards, under this site’s name. These use keys such as <code>redRainLbName</code>, <code>klondike.lbName</code>, <code>popSpiral.playerName</code>, <code>jungleRescueLbQueue</code>, <code>jjHi</code>, and <code>crashcars.settings.v1</code>. This site no longer reads, changes, or sends any of them. The old Add to Home Screen note is gone too, and its <code>tyliloA2hsDismissed</code> key, if you have one, is not used.</p>
        <p>The one exception is the page at <code>/arcade/migrate/</code>. It is for players moving their saved game data, and it works only when you open it. It reads those game keys in this browser, plus the first-party splash cookies, and hands them to udlr.games, which receives them in your browser. It does not copy this site’s own settings, such as your theme choice or an inquiry draft. It is not linked from the site’s pages.</p>

        <h2>Saved arcade scores</h2>
        <p>Before the Arcade moved, its games could send a score to <code>/api/scores.php</code> on tylilo.com. The browser sent the name you chose, the score, the game, the board, and how long that game ran. We stored the name, score, game, board, and the time it was saved. We did not ask for an email address or create an account for this. That saved list stays on this site for now while the move finishes. No page on tylilo.com shows it or asks for new scores.</p>
        <p>To slow down repeated submissions, we store a hash of the network address with the time of the save, not the address itself. That hash cannot be turned back into the address, and we delete it after it is no longer needed for the limit. We also store a hash of a single-use start token so the same game cannot be saved twice. The scores service does not set a cookie. To have your name removed from the saved list, see Reviewing or changing your information below.</p>

        <h2>What we don’t add</h2>
        <p>The site code does not include analytics, ads, or third-party tracking scripts. The contact form, the inquiry form, and the messages panel on the client sign-in page load Cloudflare Turnstile, described above, only to tell people from bots. The messages panel loads it only when you open it. Fonts are files on this site, not a font service.</p>

        <h2>Hosting</h2>
        <p>The site is hosted on HostM. Like most web hosts, their servers may keep ordinary access logs, such as an IP address, browser type, and the time of a visit. This site’s pages do not turn on a separate analytics log.</p>

        <h2 id="review">Reviewing or changing your information</h2>
        <p>You can ask what we have from a message or inquiry you sent, from your client account, or from a name on the leaderboard, ask us to correct it, or ask us to delete it. Email <a href="mailto:ryan@tylilo.com">ryan@tylilo.com</a> or use the <a href="/#contact">contact form</a>. We may ask you to confirm the email address you used so we give the information only to you.</p>
        <p>Anyone can make these requests, wherever they live. We do not sell personal information.</p>
        <p>This site is not directed at children under 13, and we do not knowingly collect information from them.</p>

        <h2>Changes</h2>
        <p>If this page changes, the new version will be posted here, the effective date and “last updated” date at the top will change, and we will add a note below saying what changed. If a change is significant, we will also put a notice on the site’s home page or the inquiry form for a while.</p>
        <p><strong>December 5, 2026:</strong> the UDLR Arcade moved to udlr.games. This site no longer has the games, the Arcade pages, or the admin pages for game ideas and game feedback. We removed the text about the games’ on-device saves and the Add to Home Screen note, and added what is left here: the saved-data handoff page, the scores already saved, and the game ideas and feedback kept in private storage until they are exported or deleted.</p>
        <p><strong>December 4, 2026:</strong> added Connected tools: signed-in team members can connect Google Docs. It asks only for Google’s per-file permission and the account’s email address, stores the connection’s tokens encrypted, and keeps the title and ID of the Docs a person attaches. Nothing is connected unless a team member chooses it, and Disconnect deletes it. Later the same day: added creating a new Doc and adding a Doc by link, for browsers that block the cookies Google’s Doc picker needs. Later the same day: added the consulting calendar and private calendar links: what an event holds, which items we add automatically, how the links work and what we keep about them, and that the feed is one way.</p>
        <p><strong>November 29, 2026:</strong> added client accounts: what we store for clients we invite, the client sign-in cookies, invite and reset links, sign-in records, and how to ask for a client account to be deleted. Later the same day: added feedback from client accounts on the preview, and what we keep for it. Later the same day: feedback we act on may be copied into our private work list. Later the same day: site feedback became a setting on each client account, on for clients added during the preview. Later the same day: added update emails and the What’s new page for client accounts. Later the same day: added messages from the Contact Tylilo, LLC panel on client pages, what we keep for them, and how long.</p>
        <p><strong>November 28, 2026:</strong> added how we keep and delete consulting inquiry answers, the private record we keep about people who send inquiries, how we respond to Do Not Track, and a summary of cookies and local storage. Later the same day: clarified that removing one inquiry from our records does not, by itself, delete your profile or our notes. A request from you still deletes both. Later the same day: Crash Cars 2.4 beta no longer contacts radio or stream services and no longer writes radio-station data. It still stores settings under <code>crashcars.settings.v1</code>, and still loads 3D code from jsDelivr and fonts from Google Fonts. Later the same day: Pop Spiral stores <code>udlr_splash_seen_pop-spiral</code> = <code>1</code> once its intro splash has been shown, or a first-party cookie with the same name if local storage is unavailable (one year, path /, SameSite=Lax). Later the same day: Crash Cars is listed on the public Arcade under Alpha/Beta Games, and can be shown or hidden from the admin Alpha/Beta tab. Later the same day: Crash Cars, Jumpy Jumperton, and Starbase Defender are labeled Alpha, and their stage can be changed from the admin Alpha/Beta tab. Crash Cars 2.4.1 and Jumpy Jumperton 1.6 are the current admin builds.</p>
      </article>
    </div>
  </main>
  <script type="application/ld+json" nonce="<?= tylilo_e($cspNonce) ?>">
    <?= json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'WebPage',
        'name' => 'Privacy',
        'url' => TYLILO_URL . '/privacy',
        'description' => $pageDescription,
        'dateModified' => '2026-12-05',
        'isPartOf' => [
            '@type' => 'WebSite',
            'name' => TYLILO_SITE_NAME,
            'url' => TYLILO_URL . '/',
        ],
        'publisher' => [
            '@type' => 'Organization',
            'name' => TYLILO_LEGAL_NAME,
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) ?>
  </script>
<?php require __DIR__ . '/includes/footer.php'; ?>
