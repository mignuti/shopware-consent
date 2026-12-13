<?php

/**
 * Mignuti Consent – Shopware 6 plugin. Copyright (c) 2026 Mignuti Media, Eduard Ditler, Lahnstein, Germany.
 *
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Mignuti\Consent\Storefront;

use Mignuti\Consent\Scan\Scanner;
use Mignuti\Consent\Support\Settings;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Storefront\Event\StorefrontRenderEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Service\ResetInterface;

/**
 * - StorefrontRenderEvent: hands banner, dialog and scripts to every storefront page as the Twig variable
 *   "mignutiConsent" (Resources/views/storefront/base.html.twig prints it).
 * - kernel.response: replaces iframes of YouTube, Vimeo and Google Maps in the finished HTML page by 2-click
 *   placeholders (EmbedBlocker) – CMS text, product descriptions and other extensions' HTML alike. The page is the
 *   same for every visitor (the decision is applied in the browser), so Shopware's HTTP cache may store it.
 * Never breaks the storefront: any error → the page renders without the banner / unfiltered.
 */
final class StorefrontSubscriber implements EventSubscriberInterface, ResetInterface
{
    /**
     * @var (\Closure(): ?EmbedBlocker)|null embed filter of the page; fragments build it only if they contain an iframe
     */
    private ?\Closure $blocker = null;

    /**
     * @var array{0: array<string, mixed>, 1: string}|null settings + language for the cookie table marker
     */
    private ?array $table = null;

    public function __construct(
        private readonly Settings $settings,
        private readonly Renderer $renderer,
        private readonly SystemConfigService $config,
        private readonly Scanner $scanner,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            StorefrontRenderEvent::class => 'onRender',
            KernelEvents::RESPONSE => ['onResponse', -100],
        ];
    }

    public function reset(): void
    {
        $this->blocker = null;
        $this->table = null;
    }

    public function onRender(StorefrontRenderEvent $event): void
    {
        try {
            // Page fetch of the site scan (signed header): the original HTML, without banner and embed filter.
            if ($this->scanner->isScanRequest($event->getRequest())) {
                return;
            }
            $channel = $event->getSalesChannelContext()->getSalesChannelId();
            $s = $this->settings->forSalesChannel($channel);
            $pages = [
                'privacy' => $this->page('core.basicInformation.privacyPage', $channel),
                'imprint' => $this->page('core.basicInformation.imprintPage', $channel),
            ];
            $lang = self::language($event->getRequest());
            if (self::isFragment($event->getRequest())) {
                // AJAX fragments (off-canvas, modals, CMS widgets) get no second banner – only the embed filter.
                if ($s['active']) {
                    $this->table = [$s, $lang];
                    $this->blocker = fn (): ?EmbedBlocker => $this->renderer->embeds($s, $lang, $pages);
                }

                return;
            }
            $legal = $s['legalNoBanner'] && self::isLegalPage($event->getRequest(), $event->getParameters(), $pages, $s);
            $out = $this->renderer->render($s, $lang, $pages, $legal);
            if ($out === null) {
                return;
            }
            $this->table = [$s, $lang];
            $embeds = $out['embeds'];
            $this->blocker = static fn (): ?EmbedBlocker => $embeds;
            $event->setParameter('mignutiConsent', ['head' => $out['head'], 'body' => $out['body'], 'scripts' => $out['scripts']]);
        } catch (\Throwable) {
        }
    }

    public function onResponse(ResponseEvent $event): void
    {
        // The unfiltered page of a scan must never land in the HTTP cache (visitors would get it without banner).
        if ($event->isMainRequest() && $this->scanner->isScanRequest($event->getRequest())) {
            $event->getResponse()->headers->set('Cache-Control', 'no-store, private');

            return;
        }
        if (($this->blocker === null && $this->table === null) || !$event->isMainRequest()) {
            return;
        }
        try {
            $response = $event->getResponse();
            $type = (string) $response->headers->get('Content-Type', 'text/html');
            if (!\str_contains($type, 'html') || $response->headers->has('Content-Disposition')) {
                return;
            }
            $html = $response->getContent();
            if (!\is_string($html) || $html === '') {
                return;
            }
            $blocker = $this->blocker !== null && \stripos($html, '<iframe') !== false ? ($this->blocker)() : null;
            $filtered = $blocker !== null ? $blocker->filter($html) : $html;
            if ($this->table !== null && \str_contains($filtered, '[mignuti_consent_table')) {
                $filtered = $this->tables($filtered);
            }
            if ($filtered !== $html) {
                $response->setContent($filtered);
                $response->headers->remove('Content-Length');
            }
        } catch (\Throwable) {
        }
    }

    /**
     * The privacy policy or imprint page from Settings → Basic information (or the own URLs from the plugin settings):
     * Shopware's full CMS page route, a category whose layout is one of these CMS pages, or the configured path.
     *
     * @param array<string, mixed> $params Twig parameters of the page
     * @param array{privacy: string, imprint: string} $pages
     * @param array<string, mixed> $s
     */
    public static function isLegalPage(Request $request, array $params, array $pages, array $s): bool
    {
        $ids = \array_filter([$pages['privacy'], $pages['imprint']], static fn (string $id): bool => \preg_match('/^[a-f0-9]{32}$/', $id) === 1);
        $route = (string) $request->attributes->get('_route', '');
        if ($ids !== [] && \str_starts_with($route, 'frontend.cms.page')) {
            $id = \strtolower((string) $request->attributes->get('id', ''));
            if (\in_array($id, $ids, true)) {
                return true;
            }
        }
        if ($ids !== [] && isset($params['page']) && \is_object($params['page'])) {
            if (\in_array(self::cmsPageId($params['page']), $ids, true)) {
                return true;
            }
        }
        $path = \rtrim((string) \parse_url((string) $request->attributes->get('sw-original-request-uri', $request->getPathInfo()), \PHP_URL_PATH), '/');
        foreach (['privacyUrl', 'imprintUrl'] as $key) {
            $own = \rtrim((string) \parse_url((string) $s[$key], \PHP_URL_PATH), '/');
            if ($own !== '' && \strcasecmp($own, $path) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * "de" for German storefront locales, otherwise "en".
     */
    public static function language(Request $request): string
    {
        $locale = (string) ($request->attributes->get('_locale') ?: $request->getLocale());

        return \str_starts_with(\strtolower($locale), 'de') ? 'de' : 'en';
    }

    /**
     * AJAX responses, CMS pages in a modal, header and footer of Shopware 6.7 (ESI): no own page.
     */
    private static function isFragment(Request $request): bool
    {
        return $request->isXmlHttpRequest()
            || \in_array($request->attributes->get('_route'), ['frontend.cms.page', 'frontend.header', 'frontend.footer'], true);
    }

    /**
     * Layout (CMS page) ID of a storefront page: category/navigation page (getCmsPage), landing page (6.5:
     * getLandingPage()->getCmsPageId()) or a category entity; '' if none.
     */
    private static function cmsPageId(object $page): string
    {
        try {
            if (\method_exists($page, 'getCmsPage') && \is_object($cms = $page->getCmsPage()) && \method_exists($cms, 'getId')) {
                return \strtolower((string) $cms->getId());
            }
            foreach (['getLandingPage', 'getCategory'] as $getter) {
                if (\method_exists($page, $getter) && \is_object($e = $page->{$getter}()) && \method_exists($e, 'getCmsPageId')) {
                    return \strtolower((string) $e->getCmsPageId());
                }
            }
        } catch (\Throwable) {
        }

        return '';
    }

    /**
     * Replaces [mignuti_consent_table], [mignuti_consent_table text="yes"] and button="no" (also inside a CMS text
     * paragraph, where the editor wraps it in <p>…</p>) by the cookie table. Only the first 3 markers per page.
     */
    private function tables(string $html): string
    {
        [$s, $lang] = $this->table;
        $re = '#(?:<p>\s*)?\[mignuti_consent_table((?:\s+(?:text|button)=(?:&quot;|"|&\#34;)?(?:yes|no)(?:&quot;|"|&\#34;)?)*)\s*\](?:\s*</p>)?#i';

        return (string) \preg_replace_callback($re, function (array $m) use ($s, $lang): string {
            $a = \strtolower(\html_entity_decode($m[1], \ENT_QUOTES | \ENT_HTML5));

            return $this->renderer->table(
                $s,
                $lang,
                \str_contains($a, 'text="yes"') || \str_contains($a, 'text=yes'),
                !(\str_contains($a, 'button="no"') || \str_contains($a, 'button=no'))
            );
        }, $html, 3);
    }

    private function page(string $key, string $channel): string
    {
        try {
            $v = $this->config->get($key, $channel);
        } catch (\Throwable) {
            return '';
        }

        return \is_string($v) ? \strtolower($v) : '';
    }
}
