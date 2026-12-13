/*!
 * Mignuti Consent for Shopware – admin module "Einwilligungsnachweis" (Settings → Extensions → Mignuti Consent).
 * (c) 2026 Mignuti Media. Plain script without a build step: registers one component and one module with the
 * Shopware global. Data: GET /api/_action/mignuti-consent/log (list, statistics, chain check), …/log/csv (Pro) and
 * …/license (Free/Pro state; the key itself is never returned).
 */
(function () {
    'use strict';
    if (typeof Shopware === 'undefined') {
        return;
    }
    var de =
        String(
            (Shopware.State &&
                Shopware.State.get &&
                Shopware.State.get('session') &&
                Shopware.State.get('session').currentLocale) ||
                document.documentElement.lang ||
                'de'
        )
            .toLowerCase()
            .indexOf('de') === 0;
    var T = de
        ? {
              title: 'Mignuti Consent – Einwilligungsnachweis',
              toTools: 'Website-Prüfung & Import',
              intro: 'Jede Entscheidung im Banner: zufällige Einwilligungs-ID, Auswahl, Zeit, Sprache, Seite. Keine IP-Adresse, keine Browserkennung. Die Hash-Kette hilft, versehentliche und einfache nachträgliche Änderungen zu erkennen; wer Schreibzugriff auf die Datenbank hat, kann sie neu berechnen.',
              d30: 'Letzte 30 Tage',
              all: 'Gesamt',
              accept: 'Akzeptiert',
              reject: 'Abgelehnt',
              save: 'Auswahl',
              api: 'Platzhalter/API',
              filter: 'Filter',
              since: 'Ab Datum',
              action: 'Aktion',
              any: 'alle',
              id: 'Einwilligungs-ID (Anfang)',
              apply: 'Anwenden',
              verify: 'Hash-Kette prüfen',
              csv: 'CSV exportieren',
              date: 'Zeit (UTC)',
              choice: 'Komfort / Statistik / Marketing',
              lang: 'Sprache',
              page: 'Seite',
              none: 'Keine Einträge.',
              prev: 'Zurück',
              next: 'Weiter',
              of: 'von',
              ok: 'Hash-Kette intakt: %n Einträge geprüft.',
              okShort:
                  ' Die ältesten Einträge wurden nach der Aufbewahrungsfrist gelöscht (Kette beginnt später).',
              okPurged: ' Davon %n nach Ablauf der Aufbewahrungsfrist geleert.',
              broken: 'Hash-Kette unterbrochen (Stellen: %c) bei Eintrag %id – dort oder davor wurde ein Eintrag geändert, eingefügt oder gelöscht.',
              dropped:
                  '%n Entscheidungen der letzten 7 Tage wurden nicht protokolliert (mehr als 120 je Stunde von derselben Adresse). Läuft der Shop hinter einem Proxy oder CDN, muss dessen Adresse in TRUSTED_PROXIES stehen.',
              error: 'Die Daten konnten nicht geladen werden.',
              settings: 'Einstellungen',
              ucTitle: 'Nicht zugeordnete Cookies',
              ucIntro:
                  'Namen von Cookies und Speichereinträgen, die Browser im Shop gefunden haben, die aber kein Dienst im Dialog nennt (nur Namen, keine Werte, keine IP-Adresse). Zugeordnete Namen erscheinen im Dialog unter „Details“, ignorierte werden nicht mehr gemeldet.',
              ucName: 'Name',
              ucType: 'Art',
              ucSeen: 'Zuletzt gesehen',
              ucHits: 'Meldungen',
              ucStatus: 'Status',
              ucDo: 'Aktion',
              ucNew: 'neu',
              ucAssigned: 'zugeordnet',
              ucIgnored: 'ignoriert',
              ucAssign: 'Zuordnen',
              ucIgnore: 'Ignorieren',
              ucReset: 'Zurücksetzen',
              ucDelete: 'Löschen',
              ucNone: 'Keine nicht zugeordneten Cookies gemeldet.',
              ucCat: 'Kategorie für',
              necessary: 'Notwendig',
              preferences: 'Komfort',
              statistics: 'Statistik',
              marketing: 'Marketing',
          }
        : {
              title: 'Mignuti Consent – Consent log',
              toTools: 'Site scan & import',
              intro: 'Every decision in the banner: random consent ID, choice, time, language, page. No IP address, no user agent. The hash chain helps to notice accidental and simple later changes; anyone with write access to the database can recompute it.',
              d30: 'Last 30 days',
              all: 'Total',
              accept: 'Accepted',
              reject: 'Rejected',
              save: 'Selection',
              api: 'Placeholder/API',
              filter: 'Filter',
              since: 'From date',
              action: 'Action',
              any: 'all',
              id: 'Consent ID (prefix)',
              apply: 'Apply',
              verify: 'Verify hash chain',
              csv: 'Export CSV',
              date: 'Time (UTC)',
              choice: 'Preferences / Statistics / Marketing',
              lang: 'Language',
              page: 'Page',
              none: 'No entries.',
              prev: 'Previous',
              next: 'Next',
              of: 'of',
              ok: 'Hash chain intact: %n entries checked.',
              okShort:
                  ' The oldest entries were deleted after the retention period (chain starts later).',
              okPurged: ' %n of them emptied after their retention period.',
              broken: 'Hash chain broken (places: %c) at entry %id – there or before it an entry was changed, inserted or deleted.',
              dropped:
                  '%n decisions of the last 7 days were not logged (more than 120 per hour from the same address). If the shop runs behind a proxy or CDN, its address must be in TRUSTED_PROXIES.',
              error: 'The data could not be loaded.',
              settings: 'Settings',
              ucTitle: 'Unclassified cookies',
              ucIntro:
                  'Names of cookies and storage items browsers found in the shop that no service in the dialog declares (names only, no values, no IP address). Assigned names appear in the dialog under "Details", ignored ones are no longer reported.',
              ucName: 'Name',
              ucType: 'Type',
              ucSeen: 'Last seen',
              ucHits: 'Reports',
              ucStatus: 'Status',
              ucDo: 'Action',
              ucNew: 'new',
              ucAssigned: 'assigned',
              ucIgnored: 'ignored',
              ucAssign: 'Assign',
              ucIgnore: 'Ignore',
              ucReset: 'Reset',
              ucDelete: 'Delete',
              ucNone: 'No unclassified cookies reported.',
              ucCat: 'Category for',
              necessary: 'Necessary',
              preferences: 'Preferences',
              statistics: 'Statistics',
              marketing: 'Marketing',
          };

    function http() {
        return Shopware.Application.getContainer('init').httpClient;
    }

    function headers() {
        return {
            Authorization:
                'Bearer ' + Shopware.Service('loginService').getToken(),
            Accept: 'application/json',
        };
    }

    // --- Licence (Free / Pro, 1.1.0) -------------------------------------------------------------------------
    function loadLicense(vm) {
        return http()
            .get('_action/mignuti-consent/license', { headers: headers() })
            .then((res) => {
                vm.lic = res.data || { pro: false, status: 'free' };
            })
            .catch(() => {
                vm.lic = { pro: false, status: 'free' };
            });
    }
    var L = de
        ? {
              free: 'Free-Version',
              freeText:
                  'Banner, Consent Mode, Platzhalter und Einwilligungsnachweis sind vollständig enthalten. Pro ergänzt die Website-Prüfung, den Import aus Cookiebot und den CSV-Export des Nachweises.',
              active: 'Pro aktiv',
              until: 'gültig bis %d',
              unlimited: 'ohne Ablaufdatum',
              dev: 'Pro in der Entwicklungsumgebung',
              devText:
                  'Ohne Lizenzschlüssel freigeschaltet, weil der Shop im Modus dev/test oder nur unter lokalen bzw. Staging-Domains läuft. Im Live-Shop braucht Pro einen Schlüssel.',
              expired: 'Lizenz abgelaufen – Pro ist aus',
              trial_ended: 'Testlizenz abgelaufen – Pro ist aus',
              domain: 'Der Schlüssel passt zu keiner Domain dieses Shops',
              invalid: 'Der Lizenzschlüssel ist ungültig',
              no_sodium:
                  'PHP-Erweiterung sodium fehlt – der Schlüssel kann nicht geprüft werden',
              where: 'Schlüssel eintragen: Erweiterungen → Meine Erweiterungen → Mignuti Consent → Konfigurieren → „Lizenz (Pro)“ (Alle Verkaufskanäle).',
              ask: 'Pro anfragen',
              newtab: '(öffnet in neuem Tab)',
              pro: 'Pro',
              needsPro:
                  'Diese Funktion gehört zu Mignuti Consent Pro. Die Ergebnisse früherer Prüfungen bleiben sichtbar.',
          }
        : {
              free: 'Free version',
              freeText:
                  'Banner, Consent Mode, placeholders and the consent log are fully included. Pro adds the site scan, the import from Cookiebot and the CSV export of the log.',
              active: 'Pro active',
              until: 'valid until %d',
              unlimited: 'no expiry date',
              dev: 'Pro in the development environment',
              devText:
                  'Unlocked without a licence key because the shop runs in dev/test mode or only under local or staging domains. A live shop needs a key for Pro.',
              expired: 'Licence expired – Pro is off',
              trial_ended: 'Trial licence expired – Pro is off',
              domain: 'The key matches no domain of this shop',
              invalid: 'The licence key is invalid',
              no_sodium:
                  'PHP extension sodium is missing – the key cannot be checked',
              where: 'Enter the key: Extensions → My extensions → Mignuti Consent → Configure → "Licence (Pro)" (All sales channels).',
              ask: 'Request Pro',
              newtab: '(opens in a new tab)',
              pro: 'Pro',
              needsPro:
                  'This function belongs to Mignuti Consent Pro. Results of earlier scans stay visible.',
          };
    var ASK =
        'https://mignuti.com' +
        (de ? '/de/kontakt/' : '/contact/') +
        '?plugin=consent&platform=shopware&edition=pro&utm_source=shopware-consent&utm_medium=backend&utm_campaign=license';

    Shopware.Component.register('mignuti-consent-license', {
        props: { lic: { type: Object, required: false, default: null } },
        template:
            '<div v-if="lic" class="mig-cs-license" :style="box">' +
            '<strong>{{ head }}</strong><span v-if="sub"> · {{ sub }}</span>' +
            '<p v-if="text" style="margin:6px 0 0;max-width:900px">{{ text }}</p>' +
            '<p v-if="!lic.pro || lic.status === \'dev\'" style="margin:6px 0 0;max-width:900px;color:#52667a">{{ L.where }} ' +
            '<a :href="ASK" target="_blank" rel="noopener" style="color:#0f6b5c;font-weight:600">{{ L.ask }}<span style="position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);border:0"> {{ L.newtab }}</span></a></p></div>',
        data: function () {
            return { L: L, ASK: ASK };
        },
        computed: {
            box: function () {
                var ok = this.lic && this.lic.pro;
                return (
                    'margin:0 0 20px;padding:12px 16px;border-radius:6px;border:1px solid ' +
                    (ok
                        ? '#9fd3bd;background:#e6f6ee'
                        : '#d1d9e0;background:#fff')
                );
            },
            head: function () {
                var s = this.lic.status;
                if (s === 'active') return L.active;
                if (s === 'dev') return L.dev;
                return L[s] || L.free;
            },
            sub: function () {
                if (this.lic.status !== 'active') return '';
                return [
                    this.lic.customer,
                    this.lic.expires
                        ? L.until.replace('%d', this.lic.expires)
                        : L.unlimited,
                ]
                    .filter(Boolean)
                    .join(' · ');
            },
            text: function () {
                if (this.lic.status === 'dev') return L.devText;
                return this.lic.pro ? '' : L.freeText;
            },
        },
    });

    Shopware.Component.register('mignuti-consent-log', {
        template:
            '<sw-page class="mignuti-consent-log">' +
            '<template #content><div style="padding:24px;max-width:1200px">' +
            '<p style="margin:0 0 12px;text-align:right"><router-link style="color:#0f6b5c;font-weight:600" :to="{ name: \'mignuti.consent.tools\' }">{{ T.toTools }} →</router-link></p>' +
            '<h2 style="margin:0 0 8px">{{ T.title }}</h2><p style="margin:0 0 20px;color:#52667a">{{ T.intro }}</p>' +
            '<mignuti-consent-license :lic="lic"></mignuti-consent-license>' +
            '<div style="display:flex;gap:16px;flex-wrap:wrap;margin-bottom:20px">' +
            '<div v-for="p in periods" :key="p.k" style="background:#fff;border:1px solid #d1d9e0;border-radius:6px;padding:12px 16px;min-width:240px">' +
            '<strong>{{ p.label }}</strong><div style="margin-top:6px">' +
            '<span v-for="a in actions" :key="a" style="margin-right:12px">{{ T[a] }}: <b>{{ stats[p.k] ? stats[p.k][a] : 0 }}</b></span></div></div></div>' +
            '<p v-if="dropped" class="mig-cs-dropped" style="margin:0 0 16px;padding:10px 14px;border-radius:6px;background:#fff4e0;max-width:900px">{{ T.dropped.replace(\'%n\', dropped) }}</p>' +
            '<form @submit.prevent="apply" style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap;margin-bottom:16px">' +
            '<label>{{ T.since }}<br><input type="date" v-model="f.since" style="height:36px"></label>' +
            '<label>{{ T.action }}<br><select v-model="f.action" style="height:36px"><option value="">{{ T.any }}</option>' +
            '<option v-for="a in actions" :key="a" :value="a">{{ T[a] }}</option></select></label>' +
            '<label>{{ T.id }}<br><input type="text" v-model="f.id" maxlength="32" pattern="[a-fA-F0-9]*" style="height:36px"></label>' +
            // Own colours: Shopware's blue primary button has only ~3:1 contrast with white text (WCAG 1.4.3).
            '<button type="submit" class="sw-button" style="background:#0f6b5c;border-color:#0f6b5c;color:#fff">{{ T.apply }}</button>' +
            '<button type="button" class="sw-button" @click="verify">{{ T.verify }}</button>' +
            '<button type="button" class="sw-button" :disabled="!lic || !lic.pro" @click="csv">{{ T.csv }}<span v-if="lic && !lic.pro"> ({{ L.pro }})</span></button></form>' +
            "<p v-if=\"chainText\" role=\"status\" :style=\"{padding:'10px 14px',borderRadius:'6px',background:chainOk?'#e6f6ee':'#fdecea'}\">{{ chainText }}</p>" +
            '<p v-if="error" role="alert" style="color:#b00020">{{ error }}</p>' +
            '<table style="width:100%;border-collapse:collapse;background:#fff;font-size:13px"><thead><tr>' +
            '<th v-for="h in head" :key="h" style="text-align:left;padding:8px;border-bottom:2px solid #d1d9e0">{{ h }}</th></tr></thead><tbody>' +
            '<tr v-for="r in rows" :key="r.id"><td style="padding:6px 8px;border-bottom:1px solid #eef1f4">{{ r.id }}</td>' +
            '<td style="padding:6px 8px;border-bottom:1px solid #eef1f4">{{ date(r.crdate) }}</td>' +
            '<td style="padding:6px 8px;border-bottom:1px solid #eef1f4;font-family:monospace">{{ r.consent_id }}</td>' +
            '<td style="padding:6px 8px;border-bottom:1px solid #eef1f4">{{ T[r.action] || r.action }}</td>' +
            '<td style="padding:6px 8px;border-bottom:1px solid #eef1f4">{{ yn(r.preferences) }} / {{ yn(r.statistics) }} / {{ yn(r.marketing) }}</td>' +
            '<td style="padding:6px 8px;border-bottom:1px solid #eef1f4">{{ r.config_version }}</td>' +
            '<td style="padding:6px 8px;border-bottom:1px solid #eef1f4">{{ r.language }}</td>' +
            '<td style="padding:6px 8px;border-bottom:1px solid #eef1f4">{{ r.page }}</td></tr>' +
            '<tr v-if="!rows.length && !loading"><td colspan="8" style="padding:12px">{{ T.none }}</td></tr></tbody></table>' +
            '<div style="display:flex;gap:12px;align-items:center;margin-top:12px">' +
            '<button type="button" class="sw-button" :disabled="page<=1" @click="go(page-1)">{{ T.prev }}</button>' +
            '<span>{{ page }} {{ T.of }} {{ pages }} ({{ total }})</span>' +
            '<button type="button" class="sw-button" :disabled="page>=pages" @click="go(page+1)">{{ T.next }}</button></div>' +
            '<h3 id="mig-cs-uc" style="margin:32px 0 8px">{{ T.ucTitle }} <span v-if="ucNew" style="font-weight:400">({{ ucNew }} {{ T.ucNew }})</span></h3>' +
            '<p style="margin:0 0 12px;color:#52667a;max-width:900px">{{ T.ucIntro }}</p>' +
            '<table aria-labelledby="mig-cs-uc" style="width:100%;border-collapse:collapse;background:#fff;font-size:13px"><thead><tr>' +
            '<th v-for="h in ucHead" :key="h" style="text-align:left;padding:8px;border-bottom:2px solid #d1d9e0">{{ h }}</th></tr></thead><tbody>' +
            '<tr v-for="r in uc" :key="r.id"><td style="padding:6px 8px;border-bottom:1px solid #eef1f4;font-family:monospace">{{ r.name }}</td>' +
            '<td style="padding:6px 8px;border-bottom:1px solid #eef1f4">{{ r.type }}</td>' +
            '<td style="padding:6px 8px;border-bottom:1px solid #eef1f4">{{ date(r.last_seen) }}</td>' +
            '<td style="padding:6px 8px;border-bottom:1px solid #eef1f4">{{ r.hits }}</td>' +
            '<td style="padding:6px 8px;border-bottom:1px solid #eef1f4">{{ r.status === 1 ? T.ucAssigned + \': \' + T[r.target] : (r.status === 2 ? T.ucIgnored : T.ucNew) }}</td>' +
            '<td style="padding:6px 8px;border-bottom:1px solid #eef1f4;white-space:nowrap">' +
            '<select v-model="ucTarget[r.id]" :aria-label="T.ucCat + \' \' + r.name" style="height:32px;margin-right:6px">' +
            '<option v-for="c in targets" :key="c" :value="c">{{ T[c] }}</option></select>' +
            '<button type="button" class="sw-button sw-button--small" @click="ucDo(r, \'assign\')">{{ T.ucAssign }}</button> ' +
            '<button type="button" class="sw-button sw-button--small" v-if="r.status !== 2" @click="ucDo(r, \'ignore\')">{{ T.ucIgnore }}</button> ' +
            '<button type="button" class="sw-button sw-button--small" v-if="r.status !== 0" @click="ucDo(r, \'reset\')">{{ T.ucReset }}</button> ' +
            '<button type="button" class="sw-button sw-button--small" @click="ucDo(r, \'delete\')">{{ T.ucDelete }}</button></td></tr>' +
            '<tr v-if="!uc.length"><td colspan="6" style="padding:12px">{{ T.ucNone }}</td></tr></tbody></table>' +
            '<mignuti-consent-brand></mignuti-consent-brand></div></template></sw-page>',
        data: function () {
            return {
                T: T,
                L: L,
                lic: null,
                rows: [],
                total: 0,
                page: 1,
                limit: 50,
                stats: {},
                dropped: 0,
                loading: false,
                error: '',
                chainText: '',
                chainOk: true,
                f: { since: '', action: '', id: '' },
                q: { since: '', action: '', id: '' },
                actions: ['accept', 'reject', 'save', 'api'],
                uc: [],
                ucNew: 0,
                ucTarget: {},
                targets: [
                    'necessary',
                    'preferences',
                    'statistics',
                    'marketing',
                ],
            };
        },
        computed: {
            pages: function () {
                return Math.max(1, Math.ceil(this.total / this.limit));
            },
            periods: function () {
                return [
                    { k: 'd30', label: T.d30 },
                    { k: 'all', label: T.all },
                ];
            },
            head: function () {
                return [
                    '#',
                    T.date,
                    'ID',
                    T.action,
                    T.choice,
                    'Version',
                    T.lang,
                    T.page,
                ];
            },
            ucHead: function () {
                return [
                    T.ucName,
                    T.ucType,
                    T.ucSeen,
                    T.ucHits,
                    T.ucStatus,
                    T.ucDo,
                ];
            },
        },
        created: function () {
            loadLicense(this);
            this.load();
            this.ucLoad();
        },
        methods: {
            params: function (extra) {
                var p = {
                    since: this.q.since,
                    action: this.q.action,
                    id: this.q.id.toLowerCase(),
                    page: this.page,
                };
                for (var k in extra) {
                    p[k] = extra[k];
                }
                return p;
            },
            load: function (extra) {
                this.loading = true;
                this.error = '';
                return http()
                    .get('_action/mignuti-consent/log', {
                        headers: headers(),
                        params: this.params(extra || {}),
                    })
                    .then((res) => {
                        var d = res.data || {};
                        this.rows = d.rows || [];
                        this.total = d.total || 0;
                        this.limit = d.limit || 50;
                        this.stats = d.stats || {};
                        this.dropped = d.dropped || 0;
                        if (d.chain) {
                            this.chainOk = !!d.chain.ok;
                            this.chainText = d.chain.ok
                                ? T.ok.replace('%n', d.chain.checked) +
                                  (d.chain.shortened ? T.okShort : '') +
                                  (d.chain.purged
                                      ? T.okPurged.replace('%n', d.chain.purged)
                                      : '')
                                : T.broken
                                      .replace('%c', d.chain.breakCount)
                                      .replace(
                                          '%id',
                                          d.chain.breaks
                                              .slice(0, 10)
                                              .join(', ') +
                                              (d.chain.breakCount > 10
                                                  ? ' …'
                                                  : '')
                                      );
                        }
                    })
                    .catch(() => {
                        this.error = T.error;
                    })
                    .then(() => {
                        this.loading = false;
                    });
            },
            apply: function () {
                this.q = {
                    since: this.f.since,
                    action: this.f.action,
                    id: this.f.id,
                };
                this.page = 1;
                this.load();
            },
            go: function (p) {
                this.page = p;
                this.load();
            },
            verify: function () {
                this.load({ verify: 1 });
            },
            csv: function () {
                var p = this.params({});
                delete p.page;
                http()
                    .get('_action/mignuti-consent/log/csv', {
                        headers: headers(),
                        params: p,
                        responseType: 'blob',
                    })
                    .then((res) => {
                        var url = URL.createObjectURL(res.data);
                        var a = document.createElement('a');
                        a.href = url;
                        // the server's name says when older entries are left out
                        var name = /filename="?([^";]+)/.exec(
                            (res.headers || {})['content-disposition'] || ''
                        );
                        a.download = name ? name[1] : 'mignuti-consent-log.csv';
                        document.body.appendChild(a);
                        a.click();
                        a.remove();
                        setTimeout(() => {
                            URL.revokeObjectURL(url);
                        }, 1000);
                    })
                    .catch(() => {
                        this.error = T.error;
                    });
            },
            date: function (ts) {
                var d = new Date(ts * 1000);
                return d.toISOString().replace('T', ' ').slice(0, 19);
            },
            yn: function (v) {
                return String(v) === '1' ? '✓' : '–';
            },
            ucLoad: function () {
                return http()
                    .get('_action/mignuti-consent/unclassified', {
                        headers: headers(),
                    })
                    .then((res) => {
                        var d = res.data || {};
                        var t = {};
                        (d.rows || []).forEach((r) => {
                            t[r.id] = r.target || 'marketing';
                        });
                        this.ucTarget = t;
                        this.uc = d.rows || [];
                        this.ucNew = d.new || 0;
                    })
                    .catch(() => {
                        this.error = T.error;
                    });
            },
            ucDo: function (r, what) {
                return http()
                    .post(
                        '_action/mignuti-consent/unclassified',
                        {
                            id: r.id,
                            do: what,
                            target: this.ucTarget[r.id] || 'marketing',
                        },
                        { headers: headers() }
                    )
                    .then(() => this.ucLoad())
                    .catch(() => {
                        this.error = T.error;
                    });
            },
        },
    });

    // --- Site scan and import (Mignuti Consent 0.3.0) -------------------------------------------------------
    var S = de
        ? {
              title: 'Mignuti Consent – Website-Prüfung & Import',
              back: 'Zum Einwilligungsnachweis',
              toTools: 'Website-Prüfung & Import',
              channel: 'Verkaufskanal',
              scanTitle: 'Website-Prüfung',
              scanIntro:
                  'Ruft den ganzen Verkaufskanal ab – Startseite je Domain, Landingpages, Footer- und Service-Seiten, alle aktiven Kategorien, dann alle aktiven Artikel (höchstens %m Seiten) – und sucht nach Diensten aus dem Katalog und anderen fremden Servern. Große Shops brauchen einige Minuten; lass diese Seite dabei geöffnet (oder nutze bin/console mignuti-consent:scan). Nur Seiten der eigenen Domains; der Shop liefert sie dafür ohne Banner und ohne Platzhalter aus.',
              start: 'Prüfung starten',
              again: 'Erneut prüfen',
              running:
                  'Prüfung läuft: %p von %t Seiten geprüft · bisher %n Dienste gefunden …',
              done: 'Geprüft: %s Seiten, %f nicht erreichbar · %n Dienste gefunden.',
              noDomain:
                  'Für diesen Verkaufskanal ist keine Domain eingerichtet.',
              found: 'Gefundene Dienste',
              service: 'Dienst',
              category: 'Kategorie',
              pages: 'Seiten',
              firstPage: 'z. B. auf',
              status: 'Status',
              active: 'im Dialog',
              suggested: 'Vorschlag',
              take: 'Ausgewählte übernehmen',
              none: 'Keine Dienste aus dem Katalog gefunden.',
              hosts: 'Weitere fremde Server',
              hostsIntro:
                  'Kein Katalogdienst erkannt. Prüfen, wofür sie geladen werden, und ggf. als eigenen Dienst eintragen (Einstellungen → „Eigene Dienste“).',
              host: 'Server',
              label: 'Hinweis',
              noHosts: 'Keine weiteren fremden Server.',
              configured:
                  'Aktuelle Liste (Einstellung „Dienste aus dem Katalog“)',
              importTitle: 'Import aus Cookiebot',
              importIntro:
                  'Liest die öffentliche Konfiguration einer Cookiebot-Domaingruppe (dieselbe Datei, die jeder Besucher lädt) und ordnet die Dienste dem Katalog zu. Unbekannte Dienste werden als eigene Dienste übernommen. Cookiebot selbst wird nicht verändert.',
              cbid: 'Cookiebot-ID (Domaingruppe)',
              referer:
                  'Domain in der Cookiebot-Gruppe (leer = erste Domain des Kanals)',
              read: 'Vorschau laden',
              target: 'Übernommen als',
              own: 'eigener Dienst',
              cookies: 'Cookies',
              imported: 'Übernommen: %c Katalogdienste, %o eigene Dienste.',
              others: 'Andere Consent-Erweiterungen im Shop',
              othersIntro:
                  'Ihre Daten werden nicht übernommen (kein dokumentiertes Format). Die Website-Prüfung findet die Dienste, die sie einbinden.',
              inactive: 'inaktiv',
              err: 'Das hat nicht geklappt.',
              errFetch:
                  'Cookiebot hat keine Konfiguration geliefert (ID oder Domain prüfen).',
              errEmpty: 'In der Konfiguration stehen keine Dienste.',
              errCbid: 'Die Cookiebot-ID hat nicht das erwartete Format.',
              necessary: 'Notwendig',
              preferences: 'Komfort',
              statistics: 'Statistik',
              marketing: 'Marketing',
              pick: 'Übernehmen',
          }
        : {
              title: 'Mignuti Consent – Site scan & import',
              back: 'To the consent log',
              toTools: 'Site scan & import',
              channel: 'Sales channel',
              scanTitle: 'Site scan',
              scanIntro:
                  'Fetches the whole sales channel – home page of every domain, landing pages, footer and service pages, all active categories, then all active products (at most %m pages) – and looks for catalog services and other third-party servers. Large shops take a few minutes; keep this page open meanwhile (or use bin/console mignuti-consent:scan). Only pages of the own domains; the shop delivers them without banner and placeholders for this.',
              start: 'Start scan',
              again: 'Scan again',
              running:
                  'Scanning: %p of %t pages scanned · %n services found so far …',
              done: 'Scanned: %s pages, %f not reachable · %n services found.',
              noDomain: 'This sales channel has no domain.',
              found: 'Services found',
              service: 'Service',
              category: 'Category',
              pages: 'Pages',
              firstPage: 'e.g. on',
              status: 'Status',
              active: 'in the dialog',
              suggested: 'suggestion',
              take: 'Add selected',
              none: 'No catalog services found.',
              hosts: 'Other third-party servers',
              hostsIntro:
                  'No catalog service recognised. Check what they are loaded for and add them as an own service if needed (settings → "Own services").',
              host: 'Server',
              label: 'Note',
              noHosts: 'No other third-party servers.',
              configured: 'Current list (setting "Services from the catalog")',
              importTitle: 'Import from Cookiebot',
              importIntro:
                  'Reads the public configuration of a Cookiebot domain group (the same file every visitor loads) and maps its services to the catalog. Unknown services become own services. Cookiebot itself is not changed.',
              cbid: 'Cookiebot ID (domain group)',
              referer:
                  'Domain in the Cookiebot group (empty = first domain of the channel)',
              read: 'Load preview',
              target: 'Added as',
              own: 'own service',
              cookies: 'Cookies',
              imported: 'Added: %c catalog services, %o own services.',
              others: 'Other consent extensions in the shop',
              othersIntro:
                  'Their data is not imported (no documented format). The site scan finds the services they embed.',
              inactive: 'inactive',
              err: 'That did not work.',
              errFetch:
                  'Cookiebot returned no configuration (check ID and domain).',
              errEmpty: 'The configuration lists no services.',
              errCbid: 'The Cookiebot ID does not have the expected format.',
              necessary: 'Necessary',
              preferences: 'Preferences',
              statistics: 'Statistics',
              marketing: 'Marketing',
              pick: 'Add',
          };
    var num = function (n) {
        return Number(n || 0).toLocaleString(de ? 'de-DE' : 'en-GB');
    };
    var TD = 'padding:6px 8px;border-bottom:1px solid #eef1f4';
    var TDW = TD + ';word-break:break-all';
    var TH = 'text-align:left;padding:8px;border-bottom:2px solid #d1d9e0';
    var BTN = 'background:#0f6b5c;border-color:#0f6b5c;color:#fff';

    Shopware.Component.register('mignuti-consent-tools', {
        template:
            '<sw-page class="mignuti-consent-tools">' +
            '<template #content><div class="mig-cs-tools-body" style="padding:24px;max-width:1200px">' +
            '<p style="margin:0 0 12px"><router-link style="color:#0f6b5c;font-weight:600" :to="{ name: \'mignuti.consent.index\' }">← {{ S.back }}</router-link></p>' +
            '<h2 style="margin:0 0 16px">{{ S.title }}</h2>' +
            '<mignuti-consent-license :lic="lic"></mignuti-consent-license>' +
            '<label style="display:block;margin-bottom:20px">{{ S.channel }}<br>' +
            '<select v-model="channel" @change="loadScan" style="height:36px;min-width:320px">' +
            '<option v-for="c in channels" :key="c.id" :value="c.id">{{ c.name }} – {{ c.domains[0] }}</option></select></label>' +
            '<p v-if="error" role="alert" style="color:#b00020">{{ error }}</p>' +
            '<h3 id="mig-cs-scan" style="margin:8px 0">{{ S.scanTitle }} <span v-if="locked" :style="BADGE">{{ L.pro }}</span></h3>' +
            '<p style="margin:0 0 12px;color:#52667a;max-width:900px">{{ intro }}</p>' +
            '<p v-if="locked" style="margin:0 0 12px;color:#52667a">{{ L.needsPro }}</p>' +
            '<button type="button" class="sw-button" :style="locked ? LOCKED : BTN" :disabled="busy || !channel || locked" @click="startScan">{{ scan.status === \'done\' ? S.again : S.start }}</button>' +
            '<p role="status" style="margin:12px 0">{{ progress }}</p>' +
            '<div v-if="scan.status === \'done\'">' +
            '<h4 id="mig-cs-found" style="margin:16px 0 8px">{{ S.found }}</h4>' +
            '<table aria-labelledby="mig-cs-found" style="width:100%;border-collapse:collapse;background:#fff;font-size:13px"><thead><tr>' +
            '<th :style="TH">{{ S.pick }}</th><th :style="TH">{{ S.service }}</th><th :style="TH">{{ S.category }}</th><th :style="TH">{{ S.pages }}</th><th :style="TH">{{ S.firstPage }}</th><th :style="TH">{{ S.status }}</th></tr></thead><tbody>' +
            '<tr v-for="s in scan.suggestions" :key="s.key">' +
            '<td :style="TD"><input type="checkbox" v-model="sel[s.key]" :aria-label="S.pick + \' \' + s.name"></td>' +
            '<td :style="TD"><strong>{{ s.name }}</strong> <code>{{ s.key }}</code></td>' +
            '<td :style="TD"><select v-model="cat[s.key]" :aria-label="S.category + \' \' + s.name" style="height:32px"><option v-for="c in cats" :key="c" :value="c">{{ S[c] }}</option></select></td>' +
            '<td :style="TD">{{ s.count }}</td><td :style="TDW">{{ s.firstPage }}</td>' +
            '<td :style="TD">{{ s.active ? S.active : S.suggested }}</td></tr>' +
            '<tr v-if="!scan.suggestions.length"><td colspan="6" :style="TD">{{ S.none }}</td></tr></tbody></table>' +
            '<button type="button" class="sw-button" :style="BTN" style="margin-top:12px" :disabled="busy || !picked.length || locked" @click="applyScan">{{ S.take }} ({{ picked.length }})</button>' +
            '<h4 id="mig-cs-hosts" style="margin:24px 0 8px">{{ S.hosts }}</h4><p style="margin:0 0 8px;color:#52667a;max-width:900px">{{ S.hostsIntro }}</p>' +
            '<table aria-labelledby="mig-cs-hosts" style="width:100%;border-collapse:collapse;background:#fff;font-size:13px"><thead><tr>' +
            '<th :style="TH">{{ S.host }}</th><th :style="TH">{{ S.label }}</th><th :style="TH">{{ S.pages }}</th><th :style="TH">{{ S.firstPage }}</th></tr></thead><tbody>' +
            '<tr v-for="h in scan.hosts" :key="h.host"><td :style="TD"><code>{{ h.host }}</code></td><td :style="TD">{{ h.label }}</td><td :style="TD">{{ h.count }}</td><td :style="TDW">{{ h.firstPage }}</td></tr>' +
            '<tr v-if="!scan.hosts.length"><td colspan="4" :style="TD">{{ S.noHosts }}</td></tr></tbody></table></div>' +
            '<p style="margin:16px 0 4px"><strong>{{ S.configured }}</strong></p><pre style="background:#fff;border:1px solid #d1d9e0;padding:8px;white-space:pre-wrap">{{ scan.services || \'–\' }}</pre>' +
            '<h3 id="mig-cs-import" style="margin:32px 0 8px">{{ S.importTitle }} <span v-if="locked" :style="BADGE">{{ L.pro }}</span></h3>' +
            '<p style="margin:0 0 12px;color:#52667a;max-width:900px">{{ S.importIntro }}</p>' +
            '<form @submit.prevent="readCookiebot" style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap">' +
            '<label>{{ S.cbid }}<br><input type="text" v-model="cbid" maxlength="36" style="height:36px;width:340px" autocomplete="off"></label>' +
            '<label>{{ S.referer }}<br><input type="text" v-model="referer" maxlength="253" style="height:36px;width:340px"></label>' +
            '<button type="submit" class="sw-button" :style="locked ? LOCKED : BTN" :disabled="busy || !cbid || locked">{{ S.read }}</button></form>' +
            '<p v-if="importMsg" role="status" style="margin:12px 0">{{ importMsg }}</p>' +
            '<div v-if="preview.rows && preview.rows.length">' +
            '<table aria-labelledby="mig-cs-import" style="width:100%;border-collapse:collapse;background:#fff;font-size:13px;margin-top:12px"><thead><tr>' +
            '<th :style="TH">{{ S.pick }}</th><th :style="TH">{{ S.service }}</th><th :style="TH">{{ S.target }}</th><th :style="TH">{{ S.category }}</th><th :style="TH">{{ S.cookies }}</th></tr></thead><tbody>' +
            '<tr v-for="r in preview.rows" :key="r.i"><td :style="TD"><input type="checkbox" v-model="pick[r.i]" :aria-label="S.pick + \' \' + r.name"></td>' +
            '<td :style="TD">{{ r.name }}</td><td :style="TD">{{ r.key ? r.target + \' (\' + r.key + \')\' : S.own }}</td><td :style="TD">{{ S[r.category] }}</td><td :style="TD">{{ r.cookies }}</td></tr></tbody></table>' +
            '<button type="button" class="sw-button" :style="BTN" style="margin-top:12px" :disabled="busy || locked" @click="applyImport">{{ S.take }}</button></div>' +
            '<div v-if="others.length"><h4 style="margin:24px 0 8px">{{ S.others }}</h4><p style="margin:0 0 8px;color:#52667a">{{ S.othersIntro }}</p>' +
            '<ul><li v-for="o in others" :key="o.name">{{ o.label || o.name }} <code>{{ o.name }}</code><span v-if="!o.active"> ({{ S.inactive }})</span></li></ul></div>' +
            '<mignuti-consent-brand></mignuti-consent-brand></div></template></sw-page>',
        data: function () {
            return {
                S: S,
                L: L,
                lic: null,
                LOCKED: 'background:#eef1f4;border:1px solid #c5d0da;color:#52667a;padding:6px 16px;border-radius:4px;cursor:not-allowed;opacity:1',
                BADGE: 'display:inline-block;font-size:12px;font-weight:600;padding:1px 8px;border-radius:10px;background:#e8eef3;color:#1a2b3c;vertical-align:middle',
                TD: TD,
                TDW: TDW,
                TH: TH,
                BTN: BTN,
                cats: ['necessary', 'preferences', 'statistics', 'marketing'],
                channels: [],
                channel: '',
                scan: {
                    status: 'none',
                    suggestions: [],
                    hosts: [],
                    services: '',
                },
                sel: {},
                cat: {},
                busy: false,
                error: '',
                cbid: '',
                referer: '',
                preview: {},
                pick: {},
                importMsg: '',
                others: [],
            };
        },
        computed: {
            // Locked while the state is unknown, too – a click would only end in "403 pro".
            locked: function () {
                return !this.lic || !this.lic.pro;
            },
            picked: function () {
                var out = [];
                for (var k in this.sel) {
                    if (this.sel[k]) {
                        out.push(k);
                    }
                }
                return out;
            },
            intro: function () {
                return S.scanIntro.replace(
                    '%m',
                    num(this.scan.maxPages || 1000)
                );
            },
            progress: function () {
                var s = this.scan;
                if (s.status === 'running') {
                    return S.running
                        .replace('%p', num(s.pos))
                        .replace('%t', num(s.total))
                        .replace('%n', num(s.found));
                }
                if (s.status === 'done' && s.error === 'domain') {
                    return S.noDomain;
                }
                if (s.status === 'done') {
                    return S.done
                        .replace('%s', num(s.scanned))
                        .replace('%f', num(s.failed))
                        .replace('%n', num(s.found));
                }
                return '';
            },
        },
        created: function () {
            loadLicense(this);
            this.loadScan();
            http()
                .get('_action/mignuti-consent/import', { headers: headers() })
                .then((res) => {
                    this.others = (res.data && res.data.others) || [];
                })
                .catch(() => {});
        },
        methods: {
            take: function (d) {
                this.scan = d;
                this.channels = d.channels || [];
                this.channel = d.channel || '';
                var sel = {};
                var cat = {};
                (d.suggestions || []).forEach(function (s) {
                    sel[s.key] = !s.active;
                    cat[s.key] = s.category;
                });
                this.sel = sel;
                this.cat = cat;
            },
            loadScan: function () {
                this.error = '';
                return http()
                    .get('_action/mignuti-consent/scan', {
                        headers: headers(),
                        params: { salesChannelId: this.channel },
                    })
                    .then((res) => this.take(res.data || {}))
                    .catch(() => {
                        this.error = S.err;
                    });
            },
            post: function (body) {
                body.salesChannelId = this.channel;
                return http()
                    .post('_action/mignuti-consent/scan', body, {
                        headers: headers(),
                    })
                    .then((res) => this.take(res.data || {}));
            },
            startScan: function () {
                this.busy = true;
                this.error = '';
                var loop = () =>
                    this.scan.status === 'running'
                        ? this.post({ do: 'step' }).then(loop)
                        : null;
                this.post({ do: 'start' })
                    .then(loop)
                    .catch(() => {
                        this.error = S.err;
                    })
                    .then(() => {
                        this.busy = false;
                    });
            },
            applyScan: function () {
                var cats = {};
                this.picked.forEach((k) => {
                    cats[k] = this.cat[k];
                });
                this.busy = true;
                this.post({ do: 'apply', keys: this.picked, cats: cats })
                    .catch(() => {
                        this.error = S.err;
                    })
                    .then(() => {
                        this.busy = false;
                    });
            },
            readCookiebot: function () {
                this.busy = true;
                this.importMsg = '';
                this.preview = {};
                http()
                    .post(
                        '_action/mignuti-consent/import',
                        {
                            do: 'cookiebot',
                            salesChannelId: this.channel,
                            cbid: this.cbid.trim(),
                            referer: this.referer.trim(),
                        },
                        { headers: headers() }
                    )
                    .then((res) => {
                        var p = res.data || {};
                        var pick = {};
                        (p.rows || []).forEach(function (r) {
                            pick[r.i] = true;
                        });
                        this.pick = pick;
                        this.preview = p;
                    })
                    .catch((e) => {
                        var code =
                            e && e.response && e.response.data
                                ? e.response.data.error
                                : '';
                        this.importMsg =
                            code === 'fetch'
                                ? S.errFetch
                                : code === 'empty'
                                  ? S.errEmpty
                                  : code === 'cbid'
                                    ? S.errCbid
                                    : S.err;
                    })
                    .then(() => {
                        this.busy = false;
                    });
            },
            applyImport: function () {
                var pick = [];
                for (var i in this.pick) {
                    if (this.pick[i]) {
                        pick.push(parseInt(i, 10));
                    }
                }
                this.busy = true;
                http()
                    .post(
                        '_action/mignuti-consent/import',
                        {
                            do: 'apply',
                            salesChannelId: this.channel,
                            pick: pick,
                        },
                        { headers: headers() }
                    )
                    .then((res) => {
                        var d = res.data || {};
                        this.importMsg = S.imported
                            .replace('%c', d.catalog || 0)
                            .replace('%o', d.custom || 0);
                        this.preview = {};
                        return this.loadScan();
                    })
                    .catch(() => {
                        this.importMsg = S.err;
                    })
                    .then(() => {
                        this.busy = false;
                    });
            },
        },
    });

    /* mig-brand:start (tools/brand/sync-shopware.mjs, WORD-162) */
    (function () {
        // Admin language: read when the component is created (the login sets it after this script ran).
        function locale() {
            try {
                var st =
                    Shopware.Store &&
                    Shopware.Store.get &&
                    Shopware.Store.get('session');
                if (st && st.currentLocale) return st.currentLocale;
            } catch {
                /* not available in this Shopware version */
            }
            try {
                return Shopware.State.get('session').currentLocale || 'de-DE';
            } catch {
                /* not available in this Shopware version */
            }
            return document.documentElement.lang || 'de-DE';
        }
        function build() {
            var en = String(locale()).toLowerCase().indexOf('de') !== 0;
            var i = en ? 1 : 0;
            var PAGES_LIVE = true;
            var utm =
                'utm_source=shopware-consent&utm_medium=backend&utm_campaign=plugin';
            var base = 'https://mignuti.com';
            var contact =
                base +
                (en ? '/contact/' : '/de/kontakt/') +
                '?plugin=consent&platform=shopware&' +
                utm;
            var texts = {
                title: ['Schnellstart & Hilfe', 'Quick start & help'],
                docs: ['Hilfe & Dokumentation', 'Help & documentation'],
                support: ['Support kontaktieren', 'Contact support'],
                newtab: ['(öffnet in neuem Tab)', '(opens in a new tab)'],
                by: ['ein Produkt von', 'a product of'],
                helpcontact: ['Hilfe & Kontakt', 'Help & contact'],
            };
            var t = {};
            Object.keys(texts).forEach(function (k) {
                t[k] = texts[k][i];
            });
            var B = {
                name: 'Mignuti Consent',
                version: '1.2.0',
                home: base + (en ? '/' : '/de/') + '?' + utm,
                docs: PAGES_LIVE
                    ? base +
                      (en
                          ? '/plugins/consent/help/'
                          : '/de/plugins/consent/hilfe/') +
                      '?' +
                      utm +
                      '#install-shopware'
                    : contact,
                contact: contact,
                logo: 'data:image/png;base64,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',
                steps: [
                    [
                        'Texte, Farben und Dienste des Banners stellen Sie in der Plugin-Konfiguration ein.',
                        'Set texts, colours and services of the banner in the plugin configuration.',
                    ],
                    [
                        'Unter „Website-Prüfung & Import“ finden Sie die Dienste Ihres Shops oder übernehmen sie aus Cookiebot.',
                        '“Site scan & import” finds the services of your shop or imports them from Cookiebot.',
                    ],
                    [
                        'Die Cookie-Tabelle fügen Sie mit dem Platzhalter [mignuti_consent_table] in einen CMS-Text Ihrer Datenschutzseite ein.',
                        'Add the cookie table with the placeholder [mignuti_consent_table] to a CMS text of your privacy page.',
                    ],
                ].map(function (x) {
                    return x[i];
                }),
                t: t,
            };
            return B;
        }
        Shopware.Component.register('mignuti-consent-brand', {
            template:
                '<div class="mig-brand" style="margin-top:32px">' +
                '<details open style="border:1px solid #d1d9e0;border-radius:6px;background:#fff;padding:16px 20px">' +
                '<summary style="cursor:pointer;font-weight:600;color:#1a2b3c">{{ B.t.title }}</summary>' +
                '<div style="margin-top:12px"><ol style="margin:0 0 12px 1.2em;padding:0;color:#1a2b3c"><li v-for="s in B.steps" :key="s" style="margin-bottom:6px">{{ s }}</li></ol>' +
                '<p style="display:flex;flex-wrap:wrap;gap:8px;margin:0">' +
                '<a class="sw-button sw-button--small" style="color:#1a4d8f;border:1px solid #1a4d8f;background:#fff" :href="B.docs" target="_blank" rel="noopener">{{ B.t.docs }}<span style="position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);border:0"> {{ B.t.newtab }}</span></a>' +
                '<a class="sw-button sw-button--small" style="color:#1a4d8f;border:1px solid #1a4d8f;background:#fff" :href="B.contact" target="_blank" rel="noopener">{{ B.t.support }}<span style="position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);border:0"> {{ B.t.newtab }}</span></a></p></div></details>' +
                '<p class="mig-brand-footer" style="margin:16px 0 0;padding-top:12px;border-top:1px solid #d1d9e0;color:#4a5a6a;font-size:13px">' +
                '<img :src="B.logo" width="19" height="16" alt="" style="vertical-align:middle;margin-right:4px">{{ B.name }} {{ B.version }} · {{ B.t.by }} ' +
                '<a :href="B.home" target="_blank" rel="noopener" style="color:#1a4d8f">' +
                'Mignuti Media' +
                '<span style="position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);border:0"> {{ B.t.newtab }}</span></a>' +
                ' · ' +
                '<a :href="B.docs" target="_blank" rel="noopener" style="color:#1a4d8f">' +
                '{{ B.t.helpcontact }}' +
                '<span style="position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);border:0"> {{ B.t.newtab }}</span></a>' +
                '</p></div>',
            computed: {
                // Computed, not data: the admin language is set after login, the footer follows it.
                B: function () {
                    return build();
                },
            },
        });
    })();
    /* mig-brand:end */

    Shopware.Module.register('mignuti-consent', {
        type: 'plugin',
        name: 'mignuti-consent',
        title: 'Mignuti Consent',
        description: T.title,
        color: '#0f6b5c',
        icon: 'regular-shield',
        routes: {
            tools: {
                component: 'mignuti-consent-tools',
                path: 'tools',
                meta: {
                    parentPath: 'mignuti.consent.index',
                    privilege: 'system.system_config',
                },
            },
            index: {
                component: 'mignuti-consent-log',
                path: 'index',
                meta: {
                    parentPath: 'sw.settings.index.plugins',
                    privilege: 'system.system_config',
                },
            },
        },
        settingsItem: [
            {
                group: 'plugins',
                to: 'mignuti.consent.index',
                icon: 'regular-shield',
                name: 'mignuti-consent',
                label: 'Mignuti Consent',
                privilege: 'system.system_config',
            },
        ],
    });
})();
