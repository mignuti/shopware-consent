# Mignuti Consent für Shopware 6

Cookie-Banner mit echter Einwilligung (Opt-in) für Shopware **6.5, 6.6 und 6.7**. Ersetzt die Cookie-Leiste von
Shopware, ohne deren Cookie-Consent abzuschalten – Shopware-Funktionen und andere Erweiterungen, die ihre Cookies
abfragen, funktionieren weiter.

## Funktion
- **Banner und Dialog:** „Akzeptieren“, „Ablehnen“ und „Einstellungen“ gleichwertig auf der ersten Ebene; Kategorien
  Notwendig, Komfort, Statistik, Marketing (einzeln abschaltbar). Vorbelegung: abgelehnt. Dialog mit den Reitern
  „Zustimmung“, „Details“ (alle Cookies aus dem Cookie-Consent von Shopware mit Name, Zweck und Laufzeit) und
  „Über Cookies“.
- **Widerruf** jederzeit über den schwebenden Knopf „Datenschutz“ oder jeden Link auf `#consent-settings`.
- **Cookie-Consent von Shopware bleibt die Quelle für andere Erweiterungen:** Jedes Cookie seiner Gruppen
  (z. B. `google-analytics-enabled`, `google-ads-enabled`, `youtube-video`, `wishlist-enabled`, Einträge anderer
  Erweiterungen) gehört zu einer Kategorie. Nach jeder Entscheidung setzt bzw. entfernt das Plugin diese Cookies mit
  Wert und Laufzeit aus Shopware, setzt `cookie-preference` und sendet `CookieConfiguration_Update` – wie Shopwares
  eigene Leiste. Zuordnung: bekannte Cookies (YouTube/Vimeo → Marketing, Google Analytics → Statistik), sonst die
  Shopware-Gruppe, unbekannte → Marketing; abweichend per Zeile `cookie:kategorie` in den Einstellungen.
- **Shopwares CMS-Video** („Video laden“ am YouTube-/Vimeo-Element) bleibt nutzbar: die Freigabe gilt nur für diesen
  Dienst, bis der Besucher im Banner neu entscheidet (die Seite lädt dann neu, damit das Video verschwindet).
- **Google Consent Mode v2:** „denied“ als Standard vor allen anderen Skripten, danach `update` mit der Auswahl.
- **2-Klick-Platzhalter:** iframes von YouTube, Vimeo und Google Maps in Artikelbeschreibungen und anderem HTML laden
  erst nach Klick („Video laden“ = nur dieses Mal) oder Zustimmung zur Kategorie („Immer laden“). Der Platzhalter
  nennt den Anbieter und verlinkt den Inhalt beim Anbieter. Später per Skript eingefügte iframes werden ebenfalls
  ersetzt. Dazu kommen iframes der 39 Dienste mit Einbettungen aus dem Katalog (z. B. Loom, Google Docs/Forms,
  Calendly, Spotify, Typeform, OpenStreetMap): Server ohne führendes „www.“ verglichen, Beschriftung vom längsten
  passenden Katalogeintrag, Kategorie aus „Dienste aus dem Katalog“ bzw. dem Katalog. Unbekannte Server bleiben
  unverändert.
- **Einwilligungsnachweis** (Einstellungen → Erweiterungen → Mignuti Consent): zufällige Einwilligungs-ID, Auswahl,
  Zeit, Sprache, Seite, Verkaufskanal – **keine IP-Adresse, keine Browserkennung**. Hash-Kette mit Prüfung im
  Modul (hilft, versehentliche und einfache nachträgliche Änderungen zu erkennen; wer Schreibzugriff auf die Datenbank
  hat, kann sie neu berechnen), Filter, CSV-Export (Pro; bis 1.000.000 Einträge, sonst die neuesten – der Dateiname
  nennt es), automatische Löschung nach der Aufbewahrungsfrist (Standard 3 Jahre).
- **Barrierefrei:** Fokusfalle im Dialog, Tastatur (Tab, Esc, Pfeiltasten in den Reitern), ARIA, Ziele ≥ 44 px,
  Akzentfarbe mit automatischer Kontrastkorrektur (WCAG AA), Hell/Dunkel/Automatisch.
- **Schnell und ohne Fremd-Requests:** ein `defer`-Skript am Seitenende und ein vorab geladenes, nicht blockierendes
  Stylesheet, alle Dateien vom eigenen Shop. Banner, Dialog und Platzhalter tragen `data-nosnippet`. Die Seite ist für
  alle Besucher gleich (Entscheidung wird im Browser angewendet) – der HTTP-Cache von Shopware bleibt nutzbar.
- **Kein Banner auf Datenschutzerklärung und Impressum** (Seiten aus Einstellungen → Stammdaten bzw. die eigenen URLs
  aus den Einstellungen; abschaltbar): Besucher können sie zuerst lesen. Der Dialog bleibt dort über Links auf
  `#consent-settings` erreichbar.
- **Nicht zugeordnete Cookies:** Nach einer Entscheidung meldet der Browser höchstens einmal täglich die *Namen* von
  Cookies und Speichereinträgen, die kein Dienst im Dialog nennt (nie Werte, keine IP-Adresse; höchstens 40 Namen je
  Meldung, 10 Meldungen je Stunde und Client, 50 neue Namen je Stunde, höchstens 500 Namen insgesamt). Im Modul lassen sie sich einer Kategorie
  zuordnen (erscheinen dann im Reiter „Details“), ignorieren oder löschen.
- **Cookie-Tabelle für die Datenschutzerklärung:** Der Platzhalter `[mignuti_consent_table]` in einem CMS-Text (oder
  einer Artikelbeschreibung) wird durch eine Tabelle je Kategorie ersetzt – Dienst, Anbieter, Zweck, Cookies,
  Drittland, Rechtsgrundlage, Datenschutz-Link – mit Knopf „Datenschutz-Einstellungen ändern“.
  `[mignuti_consent_table text="yes"]` ergänzt einen Textbaustein je Dienst, `button="no"` lässt den Knopf weg.
  Das Tabellen-Stylesheet lädt nur auf Seiten mit Tabelle.
- **Website-Prüfung (Pro)** (Einstellungen → Erweiterungen → Mignuti Consent → „Website-Prüfung & Import“ bzw.
  `bin/console mignuti-consent:scan [Verkaufskanal-ID] [--apply]`, per Cron planbar): ruft den ganzen Verkaufskanal ab
  (Startseite je Domain, Landingpages, Footer- und Service-Seiten, alle aktiven Kategorien, dann alle aktiven Artikel;
  höchstens 1000 Seiten, Einstellung „Website-Prüfung: höchstens so viele Seiten“, 1–5000), erkennt Dienste aus
  dem gemeinsamen Katalog (199 Dienste für Shopware, dieselben Daten wie in WordPress und TYPO3) an ihren Servern und typischen
  Code-Stellen und listet weitere fremde Server. Gefundene Dienste übernimmt man mit Kategorie in die Einstellung
  „Dienste aus dem Katalog“; sie erscheinen dann im Reiter „Details“ mit Anbieter, Zweck und Cookies.
  Abgerufen werden nur URLs der eigenen Domains (Weiterleitungen nur dorthin), mit einem signierten Header (HMAC mit
  dem Kernel-Secret, 10–20 Minuten gültig) – nur dann liefert der Shop die Seite ohne Banner und Platzhalter, mit
  `Cache-Control: no-store` (landet nie im HTTP-Cache). Erreicht der Shop seine öffentliche Adresse nicht selbst
  (Docker, Proxy): `MIGNUTI_CONSENT_SCAN_CONNECT_TO=127.0.0.1:80` in `.env` – die Prüfung verbindet sich dorthin und
  behält die Domain im Host-Header.
- **Import aus Cookiebot (Pro)** (im selben Admin-Bereich bzw. `bin/console mignuti-consent:import <Verkaufskanal-ID>
  --cookiebot=<ID> [--apply]`): liest die öffentliche Konfiguration der Domaingruppe (`cc.js`, dieselbe Datei, die
  jeder Besucher lädt) und ordnet ihre Dienste dem Katalog zu (Name, Cookie-Namen, Anbieter-Server); Unbekanntes wird
  „Eigener Dienst“ (Einstellung „Eigene Dienste“, JSON). Vorschau mit Auswahl, Cookiebot selbst bleibt unverändert.
  Der Cookie-Consent von Shopware braucht keinen Import (das Plugin übernimmt ihn ohnehin). Andere Consent-Erweiterungen
  speichern ihre Daten in nicht dokumentierten Tabellen – das Modul nennt sie nur; ihre Dienste findet die
  Website-Prüfung.
- **Datenschutzerklärung als Popup** (Shopware 6.5, Registrierung/Checkout): Solange ein Bootstrap-Modal offen ist,
  tritt der Banner zurück (unsichtbar, nicht fokussierbar) und kommt nach dem Schließen wieder, wenn noch keine
  Entscheidung gefallen ist. Links auf `#consent-settings` im Popup schließen es und öffnen den Dialog (Bootstraps
  Fokusfalle würde sonst den Fokus aus dem Dialog ziehen). Im Popup selbst erscheint nie ein zweiter Banner.
- **Mehrere Verkaufskanäle und Domains:** alle Einstellungen je Verkaufskanal; Sprache je Domain (z. B. `/` englisch,
  `/de` deutsch); der Nachweis speichert den Verkaufskanal.

## Free und Pro
Kostenlos (GPL-2.0-or-later): alles oben außer den drei mit **(Pro)** markierten Funktionen – Banner und Dialog,
Widerruf, Google Consent Mode v2, 2-Klick-Platzhalter, Cookie-Tabelle, nicht zugeordnete Cookies und der
Einwilligungsnachweis mit Hash-Kette und Prüfung.

**Pro** (Lizenzschlüssel von Mignuti Media) ergänzt:
- Website-Prüfung (Administration und `mignuti-consent:scan`),
- Import aus Cookiebot (Administration und `mignuti-consent:import`),
- CSV-Export des Einwilligungsnachweises.

Den Schlüssel trägt man unter Erweiterungen → Mignuti Consent → Konfigurieren → „Lizenz (Pro)“ bei „Alle
Verkaufskanäle“ ein, oder als Variable `MIGNUTI_CONSENT_LICENSE_KEY`. Vorrang: Umgebungsvariable des Servers, dann
`.env`/`.env.local` des Shops, dann die Einstellung. Er wird offline geprüft (Ed25519-
Signatur, Domain, Ablaufdatum) – das Plugin sendet nichts an Mignuti Media. Ein Schlüssel gilt für die eingetragene
Domain und ihre Subdomains. Shops mit `APP_ENV=dev`/`test` oder nur unter lokalen bzw. Staging-Domains (`localhost`,
`*.test`, `*.local`, `staging.*` …) erhalten Pro ohne Schlüssel. Nach Ablauf läuft das Plugin als Free-Version weiter.

## Einrichtung
1. Per Composer: `composer require mignuti/shopware-consent`, dann `bin/console plugin:refresh` und
   `bin/console plugin:install --activate MignutiConsent` – oder das ZIP unter Erweiterungen → Meine Erweiterungen →
   „Erweiterung hochladen“ hochladen, installieren und aktivieren.
2. Konfigurieren (je Verkaufskanal): Kategorien, Farbe, Darstellung, ggf. Zuordnung einzelner Cookies.
3. Texte: Einstellungen → Textbausteine, Präfix `mignutiConsent.` (Deutsch und Englisch mitgeliefert).
4. Datenschutzerklärung und Impressum verlinkt der Banner automatisch (Einstellungen → Stammdaten), abweichend per URL.
5. Nach neuen Diensten die **Version der Einstellungen** erhöhen – alle Besucher werden dann erneut gefragt.

## Content Security Policy
Shopware setzt im Storefront keine CSP. Wer eine setzt, braucht für Mignuti Consent:
- `script-src 'self' 'sha256-g0pZE7b2tt8qiaiuAPhOCmcXwWVlgPKHhsZfo3iPkyk='` – Hash des Snippets im
  `<head>` (Consent Mode und Anzeige der Platzhalter; gleich in allen Shops, seit 1.2.1 neu). Shopwares eigene
  Inline-Skripte brauchen zusätzlich eigene Freigaben.
- `style-src 'self' 'unsafe-inline'` – das kritische CSS im `<head>` enthält die eingestellte Akzentfarbe (sein Hash
  ändert sich mit der Farbe); Shopware selbst braucht `unsafe-inline` ebenfalls.
- `connect-src 'self'`, `img-src 'self' data:`; für freigegebene Einbettungen `frame-src https://www.youtube-nocookie.com
  https://player.vimeo.com https://www.google.com`.
Geprüft mit strenger CSP (ohne `unsafe-inline` für Skripte): keine Verstöße durch das Plugin.

## Technik
- Templates: `layout/meta.html.twig` (Block `layout_head_javascript_tracking`: Head-Snippet, kritisches CSS),
  `base.html.twig` (Block `base_body_script`: Markup und Skript), `layout/cookie/cookie-permission.html.twig`
  (Shopwares Leiste leer, solange der Banner aktiv ist).
- iframe-Filter auf der fertigen HTML-Antwort (`kernel.response`), für jeden Besucher gleich.
- Cookies von Shopware und anderen Erweiterungen: ab 6.7.3 aus dem Cookie-Dienst des Kerns
  (`Shopware\Core\Content\Cookie\Service\CookieProvider`, sammelt auch `CookieGroupCollectEvent`, Apps und
  App-Skripte), davor und außerhalb des Storefronts aus `CookieProviderInterface`. Geprüft mit PayPal und Matomo.
- Routen: `POST /mignuti-consent/log` (Nachweis, nur gleiche Herkunft, max. 2 KB, 120 je Stunde und Client (IPv4-Adresse
  bzw. IPv6-/64-Netz), abgelehnte zeigt das Modul; setzt das Cookie `mignuti_consent` zusätzlich per HTTP, weil Safari
  per JavaScript gesetzte Cookies nur 7 Tage behält – Zähler als HMAC aus IP + Stunde in der Tabelle `mignuti_consent_state`, die IP wird nie gespeichert), `POST /mignuti-consent/unclassified` (Namen nicht zugeordneter Cookies,
  max. 8 KB / 40 Namen, 10 je Stunde und Client), `GET /mignuti-consent/services` (Inhalt des Reiters „Details“),
  Admin-API `GET /api/_action/mignuti-consent/log[/csv]`, `GET|POST /api/_action/mignuti-consent/unclassified`,
  `GET|POST /api/_action/mignuti-consent/scan` und `…/import` (POST nur mit Pro, sonst 403),
  `GET /api/_action/mignuti-consent/license` (Lizenzstatus ohne Schlüssel) (alle mit Recht „Systemeinstellungen“).
- Befehle `mignuti-consent:scan` und `mignuti-consent:import`. Zustand von Prüfung und Import-Vorschau in der
  Tabelle `mignuti_consent_state` (30 Tage bzw. 1 Tag; nicht im Objekt-Cache, der unter 6.7 dev nur je Request lebt). Katalog: `src/Resources/data/services.catalog` (JSON) (aus
  `tools/consent-services/services.json`, Stand des letzten Commits, per `shopware/tools/sync-consent.py`).
- Tabellen `mignuti_consent_log`, `mignuti_consent_unclassified` und `mignuti_consent_state`. Speicher im Browser: `mignuti_consent_scan`
  (localStorage, Datum der letzten Meldung). Cookies: `mignuti_consent` (Auswahl, Version, ID), `mignuti_consent_items`
  (einzeln erlaubte Dienste) – beide notwendig.
- Banner-Skript und -Stylesheet sind dieselben Dateien wie in Mignuti Consent für TYPO3 und JTL
  (`shopware/tools/sync-consent.py` kopiert sie und bündelt das Skript mit `shopware-bridge.js` zu
  `mignuti-consent-shopware.min.js`; `--check` prüft, ob die Kopien aktuell sind). Das Admin-Modul ist ein Skript ohne
  Build-Schritt.

## Deinstallation
Deinstallieren ohne „Daten behalten“ löscht die Tabellen `mignuti_consent_log`, `mignuti_consent_unclassified` und `mignuti_consent_state`;
die Einstellungen entfernt Shopware.
Danach zeigt Shopware wieder seine eigene Cookie-Leiste.

## Lizenz
GPL-2.0-or-later (siehe `LICENSE.md`). Ein gekaufter Pro-Lizenzschlüssel unterliegt den Lizenzbedingungen auf
license.mignuti.com; er schränkt die Rechte aus der GPL am Code nicht ein. Banner-Skript und -Stylesheet stammen aus
Mignuti Consent für TYPO3 desselben Anbieters.

## Hinweise
Das Plugin hilft, Einwilligungen nach DSGVO/TDDDG einzuholen und nachzuweisen; ob ein Shop insgesamt rechtskonform
ist, hängt von seinen Diensten, Texten und der Datenschutzerklärung ab.
