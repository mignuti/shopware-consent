# 1.2.4

- Consent log: the CSV export stopped at 200,000 entries and left out the newest ones without saying so. It now holds up
  to 1,000,000 entries; with more, the newest are kept and the file name says so.
- Consent log: faster deletion of expired entries with large logs (database index per sales channel).
- The licence key from the variable `MIGNUTI_CONSENT_LICENSE_KEY` in the shop's `.env` file now works; before, only a
  variable of the server did.
- Faster pages that do not come from the cache: the service catalog is no longer read for every page and AJAX response.
- Unclassified cookies: a cookie name with characters the shop does not accept no longer prevents the whole report.
- Clearer texts about the hash chain: it helps to notice accidental and simple later changes; anyone with write access to
  the database can recompute it.

# 1.2.3

- Service catalog: renamed providers (Leadfeeder/Dealfront, Lime Connect/Userlike, DYMATRIX/econda, VWO/Wingify, rapidmail and others) and their privacy links updated; newly measured YouTube and Vimeo entries, cookie list for ADCELL.

# 1.2.2

- Consent log: the retention period now applies to each sales channel separately. Before, a channel with a short period
  also deleted the entries of channels with a longer one. Because all channels share one hash chain, an expired entry
  between entries that are still kept is emptied (decision, consent ID, language and page removed) and deleted later; the
  chain stays verifiable.

# 1.2.1

- Safari: the consent now lasts for the full configured lifetime. Safari deletes cookies written by JavaScript after
  7 days, so visitors were asked again every week; the consent log now confirms the decision with the same cookie from
  the server (shops on https; only if it matches the logged decision and the current banner version).
- A damaged consent cookie no longer stops the scripts: it counts as "not decided", Google Consent Mode and the banner
  work as usual.
- Back/forward button: pages restored from the browser's cache show the current decision (no second log entry).
- Withdrawal: the page reloads only if content of the withdrawn category actually ran on it – now also for videos of
  Shopware's CMS element allowed through the banner.
- No layout shift when placeholders are replaced for visitors who have already agreed.
- Videos of Shopware's CMS element load again when the visitor allows only this video ("Load video"); before, a second
  placeholder covered them.
- Consent log: simultaneous decisions are no longer lost and cannot break the hash chain; the check lists all breaks
  instead of only the first. Existing logs stay valid.
- Rate limit of the consent log 120 decisions per hour and address (before: 60), IPv6 per /64 network; decisions rejected
  because of it are counted and shown in the module.
- Unclassified cookies: at most 50 new names per hour.
- Site scan: the most specific catalog entry wins, preconnect/dns-prefetch hints and plain links no longer count as an
  embed, hosts compare without "www.". Service catalog updated.
- If you use your own Content Security Policy: the hash of the inline snippet has changed (see README).

# 1.2.0

- Site scan (Pro) over the whole shop instead of 40 pages: the start page of every domain, landing pages, the pages of
  the footer and service navigation, all active visible categories and then all active products of the sales channel
  (canonical SEO URL per language, otherwise the technical URL; variants once via their main product). New setting
  "Site scan: maximum number of pages" (default 1000, allowed 1–5000). The progress shows "x of y pages scanned ·
  n services found so far". Pages are read in batches straight from the database (no full entities), the scan state
  stays compact.
- 2-click placeholders for further embeds: iframes of hosts from the service catalog (e.g. Loom, Google Docs, Google
  Forms, Calendly, Spotify, SoundCloud, Typeform, OpenStreetMap – 39 services) now get a placeholder as well, also when
  a script inserts them later. Hosts are compared without a leading "www."; the label comes from the longest matching
  catalog entry (docs.google.com/document → Google Docs, not Google Forms). The category is the one set for the service
  in "Services from the catalog", otherwise the catalog's. Iframes of unknown hosts stay untouched.
- Service catalog with 203 services (199 of them for Shopware), same data as WordPress, TYPO3 and JTL.

# 1.1.0

- Free and Pro: the plugin is now free software (GPL-2.0-or-later) and installable with Composer
  (`composer require mignuti/shopware-consent`). Banner, Google Consent Mode v2, 2-click placeholders, cookie table,
  unclassified cookies and the consent log with hash chain stay free. Pro (licence key of Mignuti Media, checked
  offline – nothing is sent) adds the site scan, the import from Cookiebot (administration and CLI) and the CSV export
  of the consent log. Without Pro these buttons are disabled with a hint; results of earlier scans stay visible.
- New setting "Licence (Pro)" (licence key, global) or the environment variable `MIGNUTI_CONSENT_LICENSE_KEY`. The
  module shows the licence state (Free, Pro active until …, expired, wrong domain). Shops in APP_ENV dev/test or only
  under local/staging domains get Pro without a key.
- After a licence expires the plugin keeps running as the free version; no data or settings are removed.

# 1.0.2

- Administration: section “Quick start & help” with three steps and help and support links, and a footer line with the version, a small Mignuti Media logo and “Help & contact” at the end of the module (WORD-162). The logo is embedded, links are plain links – nothing is loaded from or sent to third parties.

# 1.0.1

- Fix: the cookie table no longer splits words in the middle ("Privacy pol-icy") when it is shown as a table (from 1100 px of its own width) – long words now set the minimum column width, and a theme-wide hyphens:auto no longer applies to the table cells. Long cookie names still wrap at hyphens and underscores.

# 1.0.0

- Shopware 6.7.3 and newer: cookies now come from Shopware's new cookie service. Before, the plugin only saw what
  arrived through the old interface (CookieProviderInterface) – cookies that Shopware itself (Google Analytics,
  wishlist, captcha), apps and extensions register through the new CookieGroupCollectEvent (e.g. PayPal 10.x) were
  missing in the dialog and were not set after a decision.
- Shopware 6.7.3 and newer: the "Details" tab showed cookie names instead of the service names ("Session",
  "PayPal payments") because the new cookie service delivers the names already translated.
- Shopware 6.7 (current versions): installation failed with a TypeError because a comment stood before the root
  element of config.xml. Fixed.
- Cookie table: rows stack as soon as the table itself is narrower than 1100 px (narrow content column on a wide
  screen), not only on small screens.
- Ready for Shopware 6.8: the old cookie interface is optional now.
- Tested with the extensions PayPal (9.x/10.x) and Matomo (tinect/matomo) on 6.6.10 and 6.7.16, all test suites on
  6.5.8, 6.6.10 and 6.7.16.
- Store listing (description, features, FAQ, installation manual DE/EN) in .shopware-extension.yml.

# 0.3.1

- Rate limits of the log and unclassified endpoints are counted in the plugin's state table instead of the object
  cache, which is not shared across requests in every setup (e.g. Shopware 6.7 dev) – the limits now hold everywhere.
- CSV export of the consent log: cells starting with =, +, -, @ are prefixed with ' (no formula injection in
  spreadsheet programs).

# 0.3.0

- Site scan (admin module "Site scan & import", command mignuti-consent:scan): fetches up to 40 pages of a sales
  channel (own domains only, signed header, never stored in the HTTP cache), detects services of the shared catalog
  (120 services) and other third-party servers; found services are added with their category to the new setting
  "Services from the catalog" and listed in the dialog tab "Details" with provider, purpose and cookies.
- Import from Cookiebot (admin module, command mignuti-consent:import): reads the public configuration of a domain
  group, maps its services to the catalog, unknown ones become own services (new setting "Own services", JSON).
  Other consent extensions in the shop are named (their data is not imported).
- Bootstrap modals (privacy policy as popup in Shopware 6.5): the banner steps back while a modal is open; settings
  links inside close the modal before the dialog opens.

# 0.2.0

- Cookie table: the caption keeps the shop text colour (Bootstrap colours captions grey); description and mobile column
  labels less faded (WCAG 1.4.3).
- No banner on the privacy policy and imprint pages (pages from Settings → Basic information or the own URLs; can be
  switched off). The dialog stays available through links to #consent-settings.
- Unclassified cookies: after a decision the browser reports names (never values, no IP address) of cookies and
  storage items no service declares, at most once a day. Assign them to a category, ignore or delete them in the
  admin module; assigned names appear in the dialog tab "Details".
- Cookie table for the privacy policy: the marker [mignuti_consent_table] in a CMS text is replaced by one table per
  category (text="yes" adds a text block per service, button="no" drops the settings button).
- Checked with a strict Content Security Policy; the README lists the hash of the Consent Mode snippet.
- Several sales channels and language domains checked: settings per channel, language per domain, channel in the log.
- Licence for the Shopware Store set (proprietary).

# 0.1.0

- First version for Shopware 6.5, 6.6 and 6.7: opt-in cookie banner and settings dialog (accept, reject and settings
  equal on the first layer), categories necessary, preferences, statistics, marketing.
- Replaces Shopware's cookie bar and keeps its cookies in sync (google-analytics-enabled, google-ads-enabled,
  youtube-video, wishlist-enabled and cookies of other extensions), including the event CookieConfiguration_Update.
- Google Consent Mode v2 (default denied, update after the decision).
- 2-click placeholders for YouTube, Vimeo and Google Maps iframes, with a link to the original.
- Tamper-evident consent log (hash chain, no IP address, no user agent) with admin module, chain check and CSV export.
- Texts as snippets (DE/EN), accent colour with automatic contrast correction, light/dark/auto, bar or box.
