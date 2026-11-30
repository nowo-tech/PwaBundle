# Usage

## Table of contents

- [Layout integration](#layout-integration)
- [Icons](#icons)
- [Brand from a brand provider](#brand-from-a-brand-provider)
- [Route targeting](#route-targeting)
- [Install prompt display modes](#install-prompt-display-modes)
- [Service worker strategies](#service-worker-strategies)
  - [Exclude authenticated routes from cache](#exclude-authenticated-routes-from-cache)
- [Browser and platform notes](#browser-and-platform-notes)
- [Share target (Web Share Target API)](#share-target-web-share-target-api)
- [Push diagnostics, test notification and browser hints](#push-diagnostics-test-notification-and-browser-hints)
  - [1. Server side (optional)](#1-server-side-optional)
  - [2. Stimulus peers (Vite / AssetMapper)](#2-stimulus-peers-vite--assetmapper)
  - [3. Twig partials](#3-twig-partials)
- [Using it from a DDD / hexagonal application](#using-it-from-a-ddd--hexagonal-application)
  - [Standard Symfony host](#standard-symfony-host)
  - [DDD / hexagonal host](#ddd--hexagonal-host)
- [Runtime settings from .env or the database](#runtime-settings-from-env-or-the-database)
- [Content Security Policy](#content-security-policy)
- [Overrides](#overrides)
- [Assets](#assets)
- [Web Profiler (dev)](#web-profiler-dev)
- [Browser console](#browser-console)

## Layout integration

Add to your base Twig layout (e.g. `templates/base.html.twig`):

```twig
<!DOCTYPE html>
<html lang="{{ app.request.locale|default('en') }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{% block title %}App{% endblock %}</title>
    {{ nowo_pwa_head() }}
    {% block stylesheets %}{% endblock %}
</head>
<body>
    {% block body %}{% endblock %}
    {{ nowo_pwa_install_prompt() }}
    {{ nowo_pwa_install_links() }}
    {% block javascripts %}{% endblock %}
</body>
</html>
```

`nowo_pwa_head()` is a no-op when PWA is disabled or the current route is excluded via `route_targeting`.

## Icons

Place PNG icons in `public/icons/` (or your asset pipeline) and reference them in config:

```yaml
nowo_pwa:
    manifest:
        icons:
            - { src: '/icons/icon-192.png', sizes: '192x192', type: image/png }
            - { src: '/icons/icon-512.png', sizes: '512x512', type: image/png, purpose: 'any maskable' }
```

## Brand from a brand provider

Spec 220 S4. When the app has a `Nowo\Brand\Contract\BrandProviderInterface` service (`nowo-tech/brand-contracts`
^1.0: InstanceSettingsBundle's brand bridge, or a host class), the bundle maps the brand like this:

| Brand | Manifest | Head |
|-------|----------|------|
| `name`, `shortName` (only when `!isDefault`, or with `brand.override_name: true`) | `name`, `short_name` | `apple-mobile-web-app-title` |
| `light->primary` | `theme_color` | |
| `light->paper` | `background_color` | `<meta name="theme-color" media="(prefers-color-scheme: light)">` |
| `dark->paper` | | `<meta name="theme-color" media="(prefers-color-scheme: dark)">` |
| `asset('app_icon')` (PNG / JPEG / WebP, square, ≥ 192 px) | `icons`: `any`, plus `maskable` for an `app_icon` ≥ 512 px | `<link rel="icon">`, `apple-touch-icon` |
| `version` | `ETag` of the manifest response | `?v=` on the manifest link |

- The configuration is the fallback: anything the brand does not give (an SVG or too small icon, no provider, a
  provider that throws) keeps the `nowo_pwa` value. A failing provider is logged as a warning.
- Icons are declared with their real size (`sizes` is the uploaded width × height). The manifest icons and the
  `apple-touch-icon` use the full-size original upload, not the 192 / 512 / 180 px variants, until BrandContracts gains
  variant URLs (planned for 1.1, then a Pwa minor; audit IU-L2). Browsers scale the image, but download it whole. A `mark` reached through the contract's fallback chain is used as `any` only,
  because only the `app_icon` slot is drawn with the maskable safe zone.
- Host overlays (`ManifestOverlayProviderInterface`) at a priority below 1024 (the default is 0) run after the brand
  overlay and can change any value **of the manifest JSON**. An overlay with a priority above 1024 runs first, and the
  brand overwrites what it set. The head tags (`theme-color`, icon links, Apple title) are built from the
  configuration and the brand only and never see overlays, so an overlay that pins `theme_color` makes the manifest and
  the head disagree; set the matching `meta.*` value or override the head template (audit IU-I6).
- The manifest is served `public, max-age=3600` by default, which fits the contract's single brand per instance. A
  provider that varies per session, cookie or tenant needs `nowo_pwa.http.manifest_public_cache: false`, or a shared
  cache could serve one tenant's manifest to another (audit IU-I7).
- Nothing is cached between requests: each manifest or page asks the provider again (providers memoise per request).

## Route targeting

Limit PWA injection to specific pages by Symfony route name or URL path:

```yaml
nowo_pwa:
    route_targeting:
        match_by: name    # name (default) | path
        mode: except
        routes:
            - admin_dashboard
            - api_docs
```

Path examples (`match_by: path`): exact `/vault`, prefix `/vault*`, regex `regex:/^\/admin/` or `#^/admin(/|$)#`. Regexes need an explicit marker: a plain `/blog/` is the path `/blog` (see [Configuration](CONFIGURATION.md)).

Modes: `all` (default), `only`, `except`.

`install_prompt` and `install_links` support their own `route_targeting` block (independent from the global one). See [Configuration — Install prompt](CONFIGURATION.md#install-prompt).

## Install prompt display modes

| Mode | Where to place Twig | Behaviour |
|------|---------------------|-----------|
| `banner` (default) | Layout footer / end of `<body>` | Fixed bar at top or bottom |
| `flash` | Inline in page content | Alert-style block where the helper is called |
| `modal` | Layout footer / end of `<body>` | Centered dialog with backdrop |

```yaml
nowo_pwa:
    install_prompt:
        display: modal
        show_never_option: true
```

## Service worker strategies

| Strategy | Behaviour |
|----------|-----------|
| `network-first` | Try network; fall back to cache / offline page on failure |
| `cache-first` | Serve cache when available |
| `stale-while-revalidate` | Return cache immediately, refresh in background |

Bump `service_worker.cache_version` when you change precache lists to invalidate old caches.

### Exclude authenticated routes from cache

The service worker skips responses with `Cache-Control: private` / `no-store`, and ships default `deny_cache_patterns` for login, admin, API, and profiler paths. Extend the list for app-specific private areas (config replaces defaults; it does not merge):

```yaml
nowo_pwa:
    service_worker:
        deny_cache_patterns:
            - '/login'
            - '/logout'
            - '/register'
            - '/reset-password'
            - '/admin'
            - '/api/'
            - '/_profiler'
            - '/_wdt'
            - '/setup'
            - '/_site_backup'
            - '/staff'   # example app path
```

Do not put auth URLs in `precache_urls`. See [Security — Caching authenticated routes](SECURITY.md#caching-authenticated-routes).

## Browser and platform notes

| Platform | Install prompt / links | Service worker | Add to home screen |
|----------|------------------------|----------------|--------------------|
| **Chrome / Edge (desktop & Android)** | `beforeinstallprompt` supported | Full support | Via install UI |
| **Firefox** | Limited install UI | Full support | Manual bookmark / install |
| **Safari (macOS / iOS)** | No `beforeinstallprompt`; banner stays hidden | Supported (iOS 11.3+) | **Share → Add to Home Screen** only |
| **iOS installed PWA** | Uninstall via home screen (no programmatic API) | Separate storage from Safari tab | Standalone display mode |

On iOS, rely on translated copy in `install_links` / custom UI to explain **Add to Home Screen**; the bundle cannot trigger a native install dialog.

## Share target (Web Share Target API)

Manifest `share_target` declares that your PWA accepts shares from other apps. **You must implement the action route** in your application — the bundle only emits the manifest entry.

**1. Manifest config:**

```yaml
nowo_pwa:
    manifest:
        share_target:
            action: /share
            method: POST
            enctype: multipart/form-data
            params:
                title: title
                text: text
                url: url
```

**2. Symfony controller (example):**

```php
<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ShareController extends AbstractController
{
    #[Route('/share', name: 'app_share_target', methods: ['POST'])]
    public function share(Request $request): Response
    {
        $title = $request->request->getString('title');
        $text = $request->request->getString('text');
        $url = $request->request->getString('url');

        // Persist or redirect — e.g. create a draft note from shared content
        return $this->redirectToRoute('app_home', [
            'shared' => $url ?: $text ?: $title,
        ]);
    }
}
```

Validate and sanitize shared input before storing or displaying it.

## Push diagnostics, test notification and browser hints

Optional building blocks extracted from Symfony Beacon (all host-agnostic, translated in the 7 bundle locales, domain `NowoPwaBundle`).

### 1. Server side (optional)

Enable the sender and the test endpoint (see [Configuration](CONFIGURATION.md#web-push-sender-and-test-notification)) and bridge your subscription storage:

```php
use Nowo\PwaBundle\WebPush\Exception\PushTestDeniedException;
use Nowo\PwaBundle\WebPush\PushRecipientSubscriptionProviderInterface;
use Nowo\PwaBundle\WebPush\PushSubscriptionData;

final class AppPushSubscriptionProvider implements PushRecipientSubscriptionProviderInterface
{
    public function __construct(private UserRepository $users, private PushSubscriptionRepository $repository) {}

    // $userIdentifier is the authenticated user's getUserIdentifier() (e.g. the e-mail address).
    public function findRecipientSubscriptions(string $userIdentifier): iterable
    {
        $user = $this->users->findOneByEmail($userIdentifier);
        if ($user === null || !$user->isPushNotificationsEnabled()) {
            throw new PushTestDeniedException('preference_disabled'); // JSON {"error":"preference_disabled"}, HTTP 400
        }
        foreach ($this->repository->findByUser($user) as $row) {
            yield new PushSubscriptionData($row->getEndpoint(), $row->getP256dh(), $row->getAuthToken(), $row->getContentEncoding());
        }
    }

    public function removeRecipientSubscription(string $userIdentifier, PushSubscriptionData $subscription): void
    {
        $this->repository->deleteByEndpointHashForUserEmail(hash('sha256', $subscription->endpoint), $userIdentifier);
    }
}
```

Return only that user's subscriptions: the endpoint pushes to every subscription you return. Before 1.16 the port
was `PushSubscriptionProviderInterface` (keyed by the Symfony `UserInterface`); it still works until 2.0 through an
adapter that only answers for the current user, and is deprecated (see [UPGRADING](UPGRADING.md#to-1170)).

`POST nowo_pwa_push_test` (default `/pwa/push/test`) answers JSON:

| Status | Body |
|--------|------|
| 200 | `{ok: true, results: [{host, ok, status, reason, expired}]}` (at least one device accepted) |
| 502 | `{ok: false, results: […]}` (every push service rejected it) |
| 401 / 403 | `{ok: false, error: "unauthenticated" \| "forbidden" \| "invalid_csrf"}` |
| 503 / 404 | `{ok: false, error: "push_not_configured" \| "no_subscription"}` |
| 400 (or custom) | `{ok: false, error: <PushTestDeniedException::$errorCode>}` |
| 500 | `{ok: false, error: "client_error", reason: "…"}` (missing PSR-18/PSR-17 implementation) |

Subscriptions reported as gone (HTTP 404/410) or whose endpoint is not an allowed push host are passed to `removeSubscription()`. You can also inject `Nowo\PwaBundle\WebPush\WebPushSenderInterface` in your own handlers (`send(PushSubscriptionData, string $jsonPayload, ['TTL' => …, 'urgency' => …])`).

### 2. Stimulus peers (Vite / AssetMapper)

TypeScript sources (not part of `pwa.js`; the host compiles them and provides `@hotwired/stimulus`):

| Path under `vendor/nowo-tech/pwa-bundle/src/Resources/assets/` | Purpose |
|----------------------------------------------------------------|---------|
| `src/push-checks.ts` | **Public entry** (covered by semver): `runPushChecks()`, `applicableChecks()`, `urlBase64ToUint8Array()`, `PUSH_CHECK_ORDER`, types `PushConfig` / `PushCheckOptions` / `PushCheck` / `PushCheckReport`. Its other exports are internal |
| `src/browser-detect.ts` | `detectBrowser()`, `BROWSER_IDS`, type `BrowserId` |
| `stimulus-peers/push_diagnostics_controller.ts` | Stimulus controller, identifier **`push-diagnostics`** |
| `stimulus-peers/browser_hint_controller.ts` | Stimulus controller, identifier **`browser-hint`** (also re-exports `detectBrowser`) |

Vite + pnpm host (`assets/stimulus_bootstrap.ts`):

```ts
import PushDiagnosticsController from '../vendor/nowo-tech/pwa-bundle/src/Resources/assets/stimulus-peers/push_diagnostics_controller';
import BrowserHintController from '../vendor/nowo-tech/pwa-bundle/src/Resources/assets/stimulus-peers/browser_hint_controller';

app.register('push-diagnostics', PushDiagnosticsController);
app.register('browser-hint', BrowserHintController);
```

Or keep `assets/controllers/*_controller.ts` files that re-export the peer (`export { default } from '../../vendor/nowo-tech/pwa-bundle/src/Resources/assets/stimulus-peers/push_diagnostics_controller';`). Keep the vendor layout intact (the peers import `../src/*.ts`). Silent re-subscription code can reuse the same flow: `import { runPushChecks } from '../vendor/nowo-tech/pwa-bundle/src/Resources/assets/src/push-checks';`.

`push-checks` steps: `support` (SW + PushManager + Notification + secure context) → `server_config` (VAPID key) → `preference` (only when the config has `preferenceEnabled`) → `permission` → `service_worker` (ready, 8 s timeout) → `browser_subscription` (re-created when the browser subscription was made with another VAPID key) → `server_subscription` (only with a `subscribeUrl`). The first failure stops the run; later steps are reported as `skip`.

### 3. Twig partials

```twig
{# VAPID key + test URL + CSRF token come from nowo_pwa_web_push() when web_push is enabled #}
{% include '@NowoPwaBundle/pwa/push_diagnostics.html.twig' %}

{# Host-owned config/subscribe endpoints (e.g. a preference flag and a custom CSRF id) #}
{% include '@NowoPwaBundle/pwa/push_diagnostics.html.twig' with {
    config_url: path('account_realtime_config'),
    subscribe_url: path('account_push_subscribe'),
    csrf_token: csrf_token('account_push'),
    auto: user.pushNotificationsEnabled,
    css_class: 'panel',
    check_class_prefix: 'push-check',
    button_class: 'btn-ghost',
} %}

{% include '@NowoPwaBundle/pwa/browser_hint.html.twig' with {guide_url: path('app_browser_guide')} %}
{% include '@NowoPwaBundle/pwa/browser_guide.html.twig' %}   {# per-browser install + push steps, anchors #browser-<id> #}
```

`nowo_pwa_web_push()` returns `{enabled, configured, vapid_public_key, test_url, csrf_token_id, csrf_token}`.

The diagnostics controller sets `<html data-push-blocked="1">` when the browser refuses the subscription; `browser-hint` sets `<html data-browser="brave|chrome|edge|firefox|safari|ios|opera|samsung|other">`, so CSS can show browser-specific hints. Default styles live in `pwa.css` (`.nowo-pwa-push-check*`, `.nowo-pwa-browser-hint*`).

## Using it from a DDD / hexagonal application

The bundle is a **presentation / delivery** component (manifest, service worker, offline page, Twig partials) with an
optional Web Push adapter. It has no entities and no Doctrine mapping, and it never stores push subscriptions: your
application owns them. Both host kinds use the same configuration; only the adapters you write differ.

### Standard Symfony host

- Configure `nowo_pwa` (manifest, icons, service worker) and, for push, `web_push` (see
  [Configuration](CONFIGURATION.md#web-push-sender-and-test-notification)). Nothing else is required.
- Implement `PushRecipientSubscriptionProviderInterface` over your Doctrine repository as in
  [Server side](#1-server-side-optional); autowiring aliases a single implementation in `src/`.
- Override templates with Twig blocks ([Overrides](#overrides)).

### DDD / hexagonal host

- **Manifest values from your own model** (tenant name, colours, icons): implement
  `Nowo\PwaBundle\Service\ManifestOverlayProviderInterface` in your infrastructure layer and read your settings
  through your own application service; or expose a `Nowo\Brand\Contract\BrandProviderInterface`
  (`nowo-tech/brand-contracts`).
- **Push subscriptions** stay in your repository, mapped however you like (XML mapping, a dedicated entity manager,
  references to the user by id). Implement `PushRecipientSubscriptionProviderInterface`: it receives the user
  identifier string and returns `PushSubscriptionData` value objects, with no Symfony or Doctrine type:

```php
use Nowo\PwaBundle\WebPush\PushRecipientSubscriptionProviderInterface;
use Nowo\PwaBundle\WebPush\PushSubscriptionData;

final readonly class PushSubscriptionProvider implements PushRecipientSubscriptionProviderInterface
{
    public function __construct(private PushSubscriptions $subscriptions) {}   // your domain repository port

    public function findRecipientSubscriptions(string $userIdentifier): iterable
    {
        foreach ($this->subscriptions->ofUser(UserId::fromString($userIdentifier)) as $s) {
            yield new PushSubscriptionData($s->endpoint(), $s->p256dh(), $s->authToken(), $s->contentEncoding());
        }
    }

    public function removeRecipientSubscription(string $userIdentifier, PushSubscriptionData $subscription): void
    {
        $this->subscriptions->removeByEndpoint(UserId::fromString($userIdentifier), $subscription->endpoint);
    }
}
```

  The identifier is what your firewall authenticates with (`getUserIdentifier()` of your security user). If that is
  not your domain id, translate it in this adapter.
- **Sending** from your own use cases: depend on your own `Notifier` port and implement it with
  `WebPushSenderInterface::send()`. Check `WebPushDeliveryReport::$expired` and remove the subscription in your
  repository when it is true.
- Tested: `tests/Integration/DddHostPushTest.php` boots a kernel whose host stores subscriptions in an XML-mapped
  entity on a dedicated `push` entity manager, references users by id string and implements only this port.

Known limitations: no event is dispatched when a push service reports a subscription as gone (only the test endpoint
calls `removeRecipientSubscription()`); the offline page requires `nowo-tech/ui-kit-bundle`.

## Runtime settings from .env or the database

Since 1.18 the VAPID keys and the manifest / service worker cache lifetimes are served by
`Nowo\PwaBundle\Settings\PwaConfigProviderInterface`, asked on every push and every response (no container rebuild,
worker-safe). Pick one source:

1. **`.env` (default, nothing to do)**: `nowo_pwa.web_push.vapid.*` with `%env(VAPID_PUBLIC_KEY)%` and friends.
2. **InstanceSettings** (admin screen, private key encrypted): install `nowo-tech/instance-settings-bundle` and set
   `nowo_pwa.settings.instance_settings: true`. The `pwa` section appears on the settings screen; empty fields keep the
   `.env` values. Run `bin/console nowo:instance-settings:seed-from-fallbacks` once to copy the `.env` values into it.
3. **Your own store**: implement the interface and alias it:

```php
use Nowo\PwaBundle\Settings\PwaConfigProviderInterface;
use Nowo\PwaBundle\Settings\VapidCredentials;

final class VaultPwaConfigProvider implements PwaConfigProviderInterface
{
    public function __construct(private SecretVault $vault) {}

    public function vapid(): VapidCredentials
    {
        // Read per call (worker mode): never cache across requests.
        return new VapidCredentials($this->vault->get('vapid_public'), $this->vault->get('vapid_private'), 'mailto:ops@example.com');
    }

    public function manifestCacheMaxAge(): int { return 3600; }

    public function serviceWorkerCacheMaxAge(): int { return 0; }
}
```

```yaml
# config/services.yaml
services:
    Nowo\PwaBundle\Settings\PwaConfigProviderInterface: '@App\Pwa\VaultPwaConfigProvider'
```

The bundle validates whatever the provider returns. Invalid or missing VAPID keys switch Web Push off (logged, the key
is never logged). Cache lifetimes are clamped. Changing the key pair invalidates every existing push subscription: see
[VAPID key rotation](CONFIGURATION.md#vapid-key-rotation). The declared settings, with their env-only flags, are listed
in [Configuration](CONFIGURATION.md#settings-table) and in `PwaSettings::settings()`.

## Content Security Policy

If you enforce CSP in production, allow the service worker URL and `pwa.js`. See [Security — Content Security Policy](SECURITY.md#content-security-policy).

## Overrides

| Resource | Override path |
|----------|---------------|
| Head partial | `templates/bundles/NowoPwaBundle/pwa/head.html.twig` |
| Install banner | `templates/bundles/NowoPwaBundle/pwa/install_prompt.html.twig` (or `nowo_pwa.web_ui.templates.install_prompt`) |
| Install / uninstall links | `templates/bundles/NowoPwaBundle/pwa/install_links.html.twig` |
| Offline page | `templates/bundles/NowoPwaBundle/pwa/offline.html.twig` |
| Translations | `translations/NowoPwaBundle.{locale}.yaml` |

Bundled locales: **en**, **es**, **fr**, **it**, **pt**, **de**, **nl** (domain `NowoPwaBundle`). Symfony uses the request locale; override or add languages from your app as shown above.

Do not copy full templates: extend the bundle template with `{% extends '@!NowoPwaBundle/pwa/….html.twig' %}` and
redefine one block (REQ-UI-003):

- Install prompt: `pwa_install_backdrop`, `pwa_install_panel`, `pwa_install_mark`, `pwa_install_text`,
  `pwa_install_eyebrow`, `pwa_install_title`, `pwa_install_message`, `pwa_install_actions`,
  `pwa_install_button_install`, `pwa_install_button_remind`, `pwa_install_button_never`
- Install links: `pwa_install_link`, `pwa_uninstall_link`
- Offline page: `pwa_offline_head`, `pwa_offline_brand`, `pwa_offline_content`, `pwa_offline_actions`

Classes come from the UiKit theme slots (`nowo_ui_kit.theme`, per bundle `theme.bundles.NowoPwaBundle`) and colours
from the `--nowo-pwa-*` custom properties, which default to the UiKit `--nowo-ui-*` tokens. See
[Templates](TEMPLATES.md) and [Configuration — Install prompt](CONFIGURATION.md#install-prompt).

## Assets

After installing the bundle in your app:

```bash
php bin/console assets:install
```

The client script is published as `/bundles/pwa/pwa.js` (package `nowo_pwa`).

## Web Profiler (dev)

When `APP_DEBUG=1` and `symfony/web-profiler-bundle` is installed, a **PWA** toolbar item shows:

- Whether the bundle is active on the current route (respecting `route_targeting`)
- Manifest summary (name, display, lang, URLs)
- Service worker strategy, cache version, and install UI flags

Click the toolbar entry or open the **PWA** panel in the profiler for full details.

## Browser console

The bundle's script logs one line when it loads (`📦 [pwa] script loaded, build: 2026-11-23 14:05 UTC`) so a developer can tell which build a page runs. To silence it, set `<html data-nowo-console="quiet">` or `globalThis.NOWO_CONSOLE = 'quiet'` before the script loads; nothing is printed then. The default is unchanged.
