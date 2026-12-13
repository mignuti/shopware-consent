# 1.2.4

- Einwilligungsnachweis: Der CSV-Export brach bei 200.000 Einträgen ohne Hinweis ab und ließ die neuesten weg. Er
  enthält jetzt bis zu 1.000.000 Einträge; sind es mehr, bleiben die neuesten, und der Dateiname nennt es.
- Einwilligungsnachweis: Abgelaufene Einträge werden bei großen Nachweisen schneller gelöscht (Datenbank-Index je
  Verkaufskanal).
- Der Lizenzschlüssel aus der Variable `MIGNUTI_CONSENT_LICENSE_KEY` in der `.env`-Datei des Shops wirkt jetzt; bisher
  galt nur eine Umgebungsvariable des Servers.
- Schnellere Seiten, die nicht aus dem Cache kommen: Der Dienste-Katalog wird nicht mehr für jede Seite und jede
  AJAX-Antwort eingelesen.
- Nicht zugeordnete Cookies: Ein Cookie-Name mit Zeichen, die der Shop nicht annimmt, verhindert nicht mehr die ganze
  Meldung.
- Klarere Texte zur Hash-Kette: Sie hilft, versehentliche und einfache nachträgliche Änderungen zu erkennen; wer
  Schreibzugriff auf die Datenbank hat, kann sie neu berechnen.

# 1.2.3

- Dienste-Katalog: umbenannte Anbieter (Leadfeeder/Dealfront, Lime Connect/Userlike, DYMATRIX/econda, VWO/Wingify, rapidmail u. a.) und ihre Datenschutz-Links aktualisiert; neu gemessene Einträge bei YouTube und Vimeo, Cookie-Liste für ADCELL.

# 1.2.2

- Einwilligungsnachweis: Die Aufbewahrungsfrist gilt jetzt für jeden Verkaufskanal einzeln. Bisher löschte ein Kanal mit
  kurzer Frist auch die Einträge von Kanälen mit längerer. Weil alle Kanäle eine gemeinsame Hash-Kette haben, wird ein
  abgelaufener Eintrag zwischen noch aufzubewahrenden geleert (Entscheidung, Einwilligungs-ID, Sprache und Seite entfernt)
  und später gelöscht; die Kette bleibt prüfbar.

# 1.2.1

- Safari: Die Einwilligung gilt jetzt über die ganze eingestellte Dauer. Safari löscht per JavaScript gesetzte Cookies
  nach 7 Tagen, Besucher wurden deshalb jede Woche neu gefragt; der Einwilligungsnachweis bestätigt die Entscheidung
  nun mit demselben Cookie vom Server (Shops über https; nur wenn es zur protokollierten Entscheidung und zur aktuellen
  Banner-Version passt).
- Ein beschädigtes Consent-Cookie hält die Skripte nicht mehr an: Es gilt als „nicht entschieden“, Google Consent Mode
  und Banner arbeiten normal.
- Zurück/Vor-Taste: Aus dem Browser-Zwischenspeicher wiederhergestellte Seiten zeigen die aktuelle Entscheidung (kein
  zweiter Eintrag im Nachweis).
- Widerruf: Die Seite lädt nur neu, wenn Inhalte der widerrufenen Kategorie dort tatsächlich liefen – jetzt auch bei
  Videos aus Shopwares CMS-Element, die über den Banner erlaubt wurden.
- Kein Verspringen des Layouts, wenn Platzhalter bei Besuchern mit Einwilligung ersetzt werden.
- Videos aus Shopwares CMS-Element laden wieder, wenn der Besucher nur dieses Video erlaubt („Video laden“); bisher legte
  sich ein zweiter Platzhalter darüber.
- Einwilligungsnachweis: Gleichzeitige Entscheidungen gehen nicht mehr verloren und können die Hash-Kette nicht brechen;
  die Prüfung nennt alle Bruchstellen statt nur der ersten. Bestehende Nachweise bleiben gültig.
- Grenze des Nachweises 120 Entscheidungen je Stunde und Adresse (bisher 60), IPv6 je /64-Netz; deshalb abgelehnte
  Entscheidungen werden gezählt und im Modul angezeigt.
- Nicht zugeordnete Cookies: höchstens 50 neue Namen je Stunde.
- Website-Prüfung: Der genaueste Katalogeintrag gewinnt, preconnect-/dns-prefetch-Hinweise und einfache Links zählen nicht
  mehr als Einbettung, Server werden ohne „www.“ verglichen. Dienste-Katalog aktualisiert.
- Wer eine eigene Content Security Policy nutzt: Der Hash des Inline-Snippets hat sich geändert (siehe README).

# 1.2.0

- Website-Prüfung (Pro) über den ganzen Shop statt 40 Seiten: Startseite jeder Domain, Landingpages, die Seiten der
  Footer- und Service-Navigation, alle aktiven sichtbaren Kategorien und danach alle aktiven Artikel des
  Verkaufskanals (kanonische SEO-URL je Sprache, sonst die technische URL; Varianten einmal über ihren Hauptartikel).
  Neue Einstellung „Website-Prüfung: höchstens so viele Seiten“ (Standard 1000, erlaubt 1–5000). Der Fortschritt zeigt
  „x von y Seiten geprüft · bisher n Dienste gefunden“. Die Seiten werden blockweise direkt aus der Datenbank gelesen
  (keine vollständigen Entitäten), der Prüfstand bleibt kompakt.
- 2-Klick-Platzhalter für weitere Einbettungen: iframes von Servern aus dem Dienste-Katalog (z. B. Loom, Google Docs,
  Google Forms, Calendly, Spotify, SoundCloud, Typeform, OpenStreetMap – 39 Dienste) bekommen jetzt ebenfalls einen
  Platzhalter, auch wenn ein Skript sie später einfügt. Server werden ohne führendes „www.“ verglichen; die Beschriftung
  kommt vom längsten passenden Katalogeintrag (docs.google.com/document → Google Docs, nicht Google Forms). Die
  Kategorie ist die in „Dienste aus dem Katalog“ für den Dienst eingestellte, sonst die aus dem Katalog. iframes
  unbekannter Server bleiben unverändert.
- Dienste-Katalog mit 203 Diensten (199 davon für Shopware), dieselben Daten wie in WordPress, TYPO3 und JTL.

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
