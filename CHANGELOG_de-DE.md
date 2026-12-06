# 1.1.0

- Free und Pro: Das Plugin ist jetzt freie Software (GPL-2.0-or-later) und per Composer installierbar
  (`composer require mignuti/shopware-consent`). Banner, Google Consent Mode v2, 2-Klick-Platzhalter, Cookie-Tabelle,
  nicht zugeordnete Cookies und der Einwilligungsnachweis mit Hash-Kette bleiben kostenlos. Pro (Lizenzschlüssel von
  Mignuti Media, offline geprüft – nichts wird übertragen) ergänzt die Website-Prüfung, den Import aus Cookiebot
  (Administration und CLI) und den CSV-Export des Nachweises. Ohne Pro sind diese Knöpfe mit Hinweis gesperrt;
  Ergebnisse früherer Prüfungen bleiben sichtbar.
- Neue Einstellung „Lizenz (Pro)“ (Lizenzschlüssel, global) oder die Umgebungsvariable `MIGNUTI_CONSENT_LICENSE_KEY`.
  Das Modul zeigt den Lizenzstatus (Free, Pro aktiv bis …, abgelaufen, falsche Domain). Shops mit APP_ENV dev/test oder
  nur unter lokalen bzw. Staging-Domains erhalten Pro ohne Schlüssel.
- Nach Ablauf einer Lizenz läuft das Plugin als Free-Version weiter; Daten und Einstellungen bleiben erhalten.

# 1.0.2

- Administration: Bereich „Schnellstart & Hilfe“ mit drei Schritten und Links zu Hilfe und Support sowie eine Fußzeile mit Version, kleinem Mignuti-Media-Logo und „Hilfe & Kontakt“ am Ende des Moduls (WORD-162). Das Logo ist eingebettet, die Links sind einfache Links – nichts wird von Dritten geladen oder an Dritte gesendet.

# 1.0.1

- Fix: Die Cookie-Tabelle trennt in der Tabellenansicht (ab 1100 px eigener Breite) keine Wörter mehr mitten im Wort („Datenschutz-erklä-rung“) – lange Wörter bestimmen jetzt die Mindestbreite der Spalte, und eine im Theme eingestellte automatische Silbentrennung gilt nicht mehr für die Tabellenzellen. Lange Cookie-Namen brechen weiter an Binde- und Unterstrichen um.

# 1.0.0

- Shopware 6.7.3 und neuer: Die Cookies kommen jetzt aus dem neuen Cookie-Dienst von Shopware. Bisher sah das Plugin
  dort nur, was über die alte Schnittstelle (CookieProviderInterface) kam – Cookies, die Shopware selbst
  (Google Analytics, Merkzettel, Captcha), Apps und Erweiterungen über das neue CookieGroupCollectEvent anmelden
  (z. B. PayPal ab 10.x), fehlten im Dialog und wurden nach der Entscheidung nicht gesetzt.
- Shopware 6.7.3 und neuer: Der Reiter „Details“ zeigte statt der Namen („Sitzung“, „PayPal-Zahlungen“) die
  Cookie-Namen, weil der neue Cookie-Dienst die Namen schon übersetzt liefert.
- Shopware 6.7 (aktuelle Versionen): Die Installation brach mit einem TypeError ab, weil ein Kommentar vor dem
  Wurzelelement der config.xml stand. Behoben.
- Cookie-Tabelle: stapelt die Zeilen, sobald die Tabelle selbst schmaler als 1100 px ist (schmale Inhaltsspalte
  auf breitem Bildschirm), nicht erst auf kleinen Bildschirmen.
- Vorbereitet auf Shopware 6.8: Die alte Cookie-Schnittstelle ist nur noch optional.
- Getestet mit den Erweiterungen PayPal (9.x/10.x) und Matomo (tinect/matomo) unter 6.6.10 und 6.7.16, alle
  Prüfreihen unter 6.5.8, 6.6.10 und 6.7.16.
- Store-Eintrag (Beschreibung, Funktionen, FAQ, Installationsanleitung DE/EN) in .shopware-extension.yml.

# 0.3.1

- Die Ratenbegrenzung der Log- und Meldeendpunkte zählt in der Zustandstabelle des Plugins statt im Objekt-Cache, der
  nicht in jeder Umgebung über Requests hinweg erhalten bleibt (z. B. Shopware 6.7 dev) – die Grenzen greifen jetzt
  überall.
- CSV-Export des Nachweises: Zellen, die mit =, +, -, @ beginnen, bekommen ein vorangestelltes ' (keine
  Formel-Ausführung in Tabellenprogrammen).

# 0.3.0

- Website-Prüfung (Admin-Modul „Website-Prüfung & Import“, Befehl mignuti-consent:scan): ruft bis zu 40 Seiten eines
  Verkaufskanals ab (nur eigene Domains, signierter Header, nie im HTTP-Cache), erkennt Dienste aus dem gemeinsamen
  Katalog (120 Dienste) und weitere fremde Server; gefundene Dienste übernimmt man mit Kategorie in die neue
  Einstellung „Dienste aus dem Katalog“, im Dialog erscheinen sie unter „Details“ mit Anbieter, Zweck und Cookies.
- Import aus Cookiebot (Admin-Modul, Befehl mignuti-consent:import): liest die öffentliche Konfiguration einer
  Domaingruppe, ordnet die Dienste dem Katalog zu, unbekannte werden eigene Dienste (neue Einstellung „Eigene Dienste“,
  JSON). Andere Consent-Erweiterungen im Shop werden genannt (ihre Daten werden nicht übernommen).
- Bootstrap-Modals (Datenschutzerklärung als Popup in Shopware 6.5): Der Banner tritt zurück, solange ein Modal offen
  ist; Links auf die Einstellungen darin schließen das Modal, bevor der Dialog aufgeht.

# 0.2.0

- Cookie-Tabelle: Die Überschrift behält die Textfarbe des Shops (Bootstrap färbt Tabellenüberschriften grau);
  Beschreibung und mobile Spaltenbeschriftungen weniger blass (WCAG 1.4.3).
- Kein Banner auf Datenschutzerklärung und Impressum (Seiten aus Einstellungen → Stammdaten oder die eigenen URLs;
  abschaltbar). Der Dialog bleibt dort über Links auf #consent-settings erreichbar.
- Nicht zugeordnete Cookies: Nach einer Entscheidung meldet der Browser höchstens einmal täglich die Namen (nie Werte,
  keine IP-Adresse) von Cookies und Speichereinträgen, die kein Dienst nennt. Im Admin-Modul einer Kategorie zuordnen,
  ignorieren oder löschen; zugeordnete Namen erscheinen im Dialog unter „Details“.
- Cookie-Tabelle für die Datenschutzerklärung: Der Platzhalter [mignuti_consent_table] in einem CMS-Text wird durch
  eine Tabelle je Kategorie ersetzt (text="yes" ergänzt einen Textbaustein je Dienst, button="no" lässt den Knopf weg).
- Mit strenger Content Security Policy geprüft; die README nennt den Hash des Consent-Mode-Snippets.
- Mehrere Verkaufskanäle und Sprachdomains geprüft: Einstellungen je Kanal, Sprache je Domain, Kanal im Nachweis.
- Lizenz für den Shopware Store festgelegt (proprietär).

# 0.1.0

- Erste Version für Shopware 6.5, 6.6 und 6.7: Opt-in-Cookie-Banner und Einstellungsdialog („Akzeptieren“,
  „Ablehnen“ und „Einstellungen“ gleichwertig auf der ersten Ebene), Kategorien Notwendig, Komfort, Statistik, Marketing.
- Ersetzt die Cookie-Leiste von Shopware und hält deren Cookies synchron (google-analytics-enabled, google-ads-enabled,
  youtube-video, wishlist-enabled und Cookies anderer Erweiterungen), einschließlich des Ereignisses
  CookieConfiguration_Update.
- Google Consent Mode v2 (Standard „denied“, Update nach der Entscheidung).
- 2-Klick-Platzhalter für iframes von YouTube, Vimeo und Google Maps, mit Link zum Original.
- Einwilligungsnachweis mit Hash-Kette (keine IP-Adresse, keine Browserkennung), Admin-Modul, Kettenprüfung und
  CSV-Export.
- Texte als Textbausteine (DE/EN), Akzentfarbe mit automatischer Kontrastkorrektur, Hell/Dunkel/Automatisch,
  Leiste oder Box.
