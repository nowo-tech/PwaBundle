# Configuration

All options live under the `nowo_pwa` root key in `config/packages/nowo_pwa.yaml`.

## Table of contents

- [Master switch](#master-switch)
- [Manifest (W3C Web App Manifest)](#manifest-w3c-web-app-manifest)
  - [Share target](#share-target)
- [Meta tags (HTML head)](#meta-tags-html-head)
- [Service worker](#service-worker)
  - [Web Push SW handlers (`web_push`)](#web-push-sw-handlers-web_push)
- [Web Push sender and test notification](#web-push-sender-and-test-notification)
  - [Dependencies (checked at container compile time)](#dependencies-checked-at-container-compile-time)
  - [HTTP timeouts (REQ-RUNTIME-001)](#http-timeouts-req-runtime-001)
  - [Why the test endpoint is off by default](#why-the-test-endpoint-is-off-by-default)
- [Install prompt](#install-prompt)
  - [Install prompt blocks and CSS tokens](#install-prompt-blocks-and-css-tokens)
- [Install links](#install-links)
- [Client script](#client-script)
- [HTTP caching](#http-caching)
- [Runtime settings (REQ-RUNTIME-004)](#runtime-settings-req-runtime-004)
  - [Settings table](#settings-table)
  - [Sources: configuration, Instance Settings or your own provider](#sources-configuration-instance-settings-or-your-own-provider)
  - [Validation and fail-closed behaviour](#validation-and-fail-closed-behaviour)
  - [VAPID key rotation](#vapid-key-rotation)
- [Brand (spec 220)](#brand-spec-220)
- [Route targeting](#route-targeting)
- [Routes & templates](#routes--templates)
- [Share target and file handlers](#share-target-and-file-handlers)
- [Full example](#full-example)

## Master switch

```yaml
nowo_pwa:
    enabled: true          # false disables manifest, SW, and Twig helpers
    route_prefix: ''       # optional prefix for /manifest.webmanifest, /sw.js, /offline
```

## Manifest (W3C Web App Manifest)

| Key | Default | Description |
|-----|---------|-------------|
| `name` | My Application | Full application name |
| `short_name` | App | Home screen label |
| `description` | — | Store / install description |
| `lang` | en | BCP 47 language tag |
| `dir` | ltr | `ltr`, `rtl`, or `auto` |
| `start_url` | `/` | Launch URL path |
| `absolute_start_url` | true | When true, manifest `start_url` is absolute (recommended) |
| `scope` | `/` | Navigation scope |
| `id` | `/` | Manifest id (defaults to start URL) |
| `display` | standalone | `fullscreen`, `standalone`, `minimal-ui`, `browser` |
| `display_override` | `[]` | Ordered fallback display modes (incl. `window-controls-overlay`) |
| `orientation` | any | Screen orientation lock |
| `theme_color` | `#0f172a` | Browser UI colour |
| `background_color` | `#ffffff` | Splash screen background |
| `categories` | `[]` | Store categories |
| `iarc_rating_id` | — | IARC rating UUID |
| `prefer_related_applications` | false | Prefer native apps when true |
| `icons` | `[]` | `{ src, sizes, type, purpose }` |
| `screenshots` | `[]` | `{ src, sizes, type, label?, form_factor? }` — `narrow` / `wide` |
| `shortcuts` | `[]` | `{ name, url, short_name?, description?, icons? }` |
| `related_applications` | `[]` | `{ platform, url?, id? }` |
| `scope_extensions` | `[]` | `{ origin, type? }` — extended scope origins |
| `launch_handler` | `{ client_mode: auto }` | `auto`, `navigate-existing`, `navigate-new`, `focus-existing` |
| `protocol_handlers` | `[]` | `{ protocol, url }` — custom protocol handling |
| `file_handlers` | `[]` | `{ action, accept_map: { mime: [ext] }, icons? }` |
| `share_target` | — | Web Share Target API (see below) |
| `edge_side_panel` | — | `{ preferred_width }` — Microsoft Edge side panel |

### Share target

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
                files: files
```

Your application must implement the `action` route to receive shared content.

## Meta tags (HTML head)

Injected by `nowo_pwa_head()` in addition to manifest link.

| Key | Default | Description |
|-----|---------|-------------|
| `mobile_web_app_capable` | true | `<meta name="mobile-web-app-capable">` |
| `apple_mobile_web_app_capable` | true | Apple standalone mode |
| `apple_status_bar_style` | default | `default`, `black`, `black-translucent` |
| `apple_mobile_web_app_title` | — | Overrides manifest `short_name` for Apple |
| `viewport_fit` | — | `auto`, `cover`, `contain` — adds viewport-fit for notched devices |
| `theme_color_light` | — | Theme colour for `(prefers-color-scheme: light)` |
| `theme_color_dark` | — | Theme colour for `(prefers-color-scheme: dark)` |
| `color_scheme` | — | e.g. `light dark` |
| `msapplication_tile_color` | — | Windows tile colour |
| `msapplication_tile_image` | — | Windows tile image URL |
| `msapplication_config` | — | Path to `browserconfig.xml` |
| `referrer` | — | Referrer policy meta tag |
| `format_detection` | — | `{ telephone, email, address }` booleans |
| `apple_touch_icons` | `[]` | `{ href, sizes? }` — overrides default from manifest icons |
| `apple_startup_images` | `[]` | `{ href, media? }` splash screens |
| `mask_icon` | — | `{ href, color? }` Safari pinned tab |
| `extra_link_tags` | `[]` | `{ rel, href, type?, sizes? }` arbitrary link tags |

## Service worker

```yaml
nowo_pwa:
    service_worker:
        enabled: true
        scope: /
        cache_version: v1
        cache_name_prefix: nowo-pwa
        strategy: network-first   # cache-first | stale-while-revalidate
        precache_urls: ['/', '/offline']
        runtime_cache_patterns: ['/build/', '/assets/']
        # Defaults deny auth/admin/API/profiler/setup. Explicit [] disables defaults.
        # deny_cache_patterns: ['/login', '/admin', '/api/', '/_profiler', '/_wdt']
        offline_url: /offline          # null = generated from the offline route (honours route_prefix); always precached
        skip_waiting: true
        clients_claim: true
        navigation_preload: false      # when true, navigations use event.preloadResponse
        runtime_cache_max_entries: 0   # 0 = unlimited; trims only the runtime cache (<prefix>-runtime-<version>), never precached URLs
        # Optional kit Web Push handlers (JSON: title, body, url, icon, badge, tag).
        # web_push: true
        # web_push_defaults:
        #     title: Notification
        #     icon: /icons/icon-192.png
        #     badge: /icons/icon-192.png
        #     url: /
        #     tag: nowo-pwa
        # Optional extra JS after kit web_push (raw string or env(file:…) contents).
        # append_script: null
```

Bump `cache_version` when precache lists or `web_push` / `append_script` change to invalidate old caches.

### Web Push SW handlers (`web_push`)

When `service_worker.web_push: true`, the kit appends `src/Resources/js/web_push_sw_append.js` to the generated service worker. The push event expects a JSON body:

| Field | Purpose |
| ----- | ------- |
| `title` | Notification title (fallback: `web_push_defaults.title`) |
| `body` | Notification body |
| `url` | Click target (same-origin; off-origin falls back to `/`) |
| `icon` / `badge` | Optional icons |
| `tag` | Notification tag / renotify key |

Hosts should **compose** `title` / `body` / `url` in PHP (or another producer) before sending the push. Do not put product domain mapping in a forked SW. Extra host JS still goes in `append_script` (concatenated after the kit script).

## Web Push sender and test notification

Server-side sending is **optional** and **off by default** (`nowo_pwa.web_push`). It is independent from `service_worker.web_push`, which only appends the SW `push` / `notificationclick` handlers.

```yaml
nowo_pwa:
    web_push:
        enabled: false                 # registers WebPushSenderInterface (MinishlinkWebPushSender)
        vapid:
            public_key: '%env(VAPID_PUBLIC_KEY)%'    # URL-safe base64
            private_key: '%env(VAPID_PRIVATE_KEY)%'
            subject: 'mailto:ops@example.com'          # empty: mailto:webmaster@localhost
        timeout: 5.0                   # total deadline per push request, seconds (REQ-RUNTIME-001)
        connect_timeout: 3.0           # connect / inactivity deadline per push request, seconds (≤ timeout)
        # Anti-SSRF allow-list of push service host suffixes (defaults below).
        allowed_endpoint_hosts: [fcm.googleapis.com, android.googleapis.com, push.services.mozilla.com, push.apple.com, notify.windows.com]
        test_notification:
            enabled: false             # POST endpoint for the push diagnostics "Send test notification" button
            roles: [ROLE_USER]         # any of these attributes; [] = any authenticated user
            csrf_token_id: nowo_pwa_push   # token expected in the X-CSRF-TOKEN header (or _token body field)
            max_subscriptions: 10      # devices notified per request
            title: null                # translation key / text (default domain); null = bundle catalogue
            body: null
            url: null                  # click URL; null = service_worker.web_push_defaults.url
            route: null                # route name for the click URL (wins over url)
            tag: nowo-pwa-push-test
            icon: null                 # null = service_worker.web_push_defaults.icon
            badge: null                # null = service_worker.web_push_defaults.badge
            ttl: 300
            urgency: high              # very-low | low | normal | high
    routes:
        push_test:
            path: /pwa/push/test       # prefixed by route_prefix
            name: nowo_pwa_push_test
```

### Dependencies (checked at container compile time)

`web_push.enabled: true` requires packages the bundle only **suggests** (most PWAs never send push):

```bash
composer require minishlink/web-push:^11.0 nyholm/psr7
# + a PSR-18 client if the app has none (symfony/http-client provides one)
```

`minishlink/web-push` 11 builds requests through PSR-17 factories and sends them with a PSR-18 client (auto-discovered, or the container services `Psr\Http\Client\ClientInterface`, `Psr\Http\Message\RequestFactoryInterface`, `Psr\Http\Message\StreamFactoryInterface` when they exist). Without a PSR-17 implementation every delivery fails at runtime, so `PwaExtension` runs `WebPushRequirements::assertSatisfied()` and **`cache:clear` fails** with an actionable `WebPushDependencyException` ("Run: composer require nyholm/psr7"). A missing PSR-18 client is reported on the first send (the test endpoint answers `500 {"error":"client_error","reason":"…"}`).

`test_notification.enabled: true` additionally requires `symfony/security-bundle` and `symfony/security-csrf` (also checked at compile time) and a host service implementing `Nowo\PwaBundle\WebPush\PushRecipientSubscriptionProviderInterface` (since 1.16; the deprecated `PushSubscriptionProviderInterface` still works until 2.0).

### HTTP timeouts (REQ-RUNTIME-001)

Every push delivery is an outbound HTTP request to a third-party push service, so the bundle bounds it with its own
deadlines instead of relying on `php.ini` or the host client defaults:

| Key | Default | Meaning |
|-----|---------|---------|
| `web_push.timeout` | `5.0` | Total deadline per push request in seconds (Symfony HttpClient `max_duration`). Min `0.1`. |
| `web_push.connect_timeout` | `3.0` | Connect / inactivity deadline per push request in seconds (Symfony HttpClient `timeout`: bounds the TCP/TLS connect and any stalled read). Min `0.1`; must not exceed `timeout` (checked at container compile time). |

`WebPushHttpClientFactory` resolves the PSR-18 client for each send, in this order of precedence:

1. **Host Symfony `Psr18Client`** (the FrameworkBundle `Psr\Http\Client\ClientInterface` service when
   `symfony/http-client` is installed): kept — proxy, headers, scoped options and the rest of
   `framework.http_client.default_options` still apply — but cloned with `withOptions()` so the bundle `timeout` /
   `connect_timeout` **win** over the host values for push requests only.
2. **Any other host PSR-18 client** (Guzzle, Buzz, a custom decorator…): used **as-is**; the bundle cannot change its
   deadlines, so configure them on that client (e.g. Guzzle `timeout` / `connect_timeout`).
3. **No host client**: when `symfony/http-client` is installed the bundle builds its own `Psr18Client` with the
   deadlines; otherwise minishlink/web-push auto-discovers a client, which only honours `default_socket_timeout` —
   install `symfony/http-client` or register a configured client in production.

A timed-out push is reported as a failed delivery (`WebPushDeliveryReport::$success = false`, `reason` holds the
transport message), never as an uncaught exception in the request — including a push service that sends headers and
then stalls the body.

#### Timeout hierarchy (innermost → outermost)

| Layer | Default / recommendation | Role |
|-------|--------------------------|------|
| `web_push.connect_timeout` | 3 s | Fires first when the push service does not accept or stops sending data. |
| `web_push.timeout` | 5 s | Hard cap per push request. |
| One test-notification request | `test_notification.max_subscriptions × timeout` (10 × 5 s = 50 s worst case) | Sequential sends; lower `max_subscriptions` or `timeout` if this exceeds the outer layers. |
| PHP `max_execution_time` / `max_input_time` | **greater** than the worst case above (e.g. 60 s) | Last resort inside PHP (on Linux it counts CPU time, so the HTTP deadlines are the real guard while waiting on the network). |
| Reverse proxy / Caddy `servers { timeouts { write … } }` | **greater** than PHP (e.g. 75 s) | Keeps the proxy from cutting a response PHP is still allowed to produce. |
| FrankenPHP `max_wait_time` (worker / thread pool) | e.g. 30 s | Caps how long a request waits for a free PHP thread (→ 504) instead of queueing forever. |

When you raise `web_push.timeout`, raise the PHP and proxy write deadlines in the same change. Send bulk pushes from
Messenger workers or console commands rather than in an HTTP request. FrankenPHP specifics:
[DEMO-FRANKENPHP.md › Timeouts](DEMO-FRANKENPHP.md#timeouts-req-runtime-001).

### Why the test endpoint is off by default

It sends real pushes to third-party push services and needs the host's subscription storage, an authenticated firewall and CSRF protection — none of which the bundle can assume. Enabling it is a one-line opt-in once those exist.

## Install prompt

```yaml
nowo_pwa:
    install_prompt:
        enabled: true
        display: banner              # banner | flash | modal
        dismiss_key: nowo_pwa_install_dismissed
        dismiss_days: 7              # remind again after N days (0 = always show)
        never_dismiss_key: nowo_pwa_install_never
        show_never_option: true      # "Don't ask again" button
        position: bottom             # top | bottom (banner mode only)
        css_class: nowo-pwa-install
        mark_asset: null             # optional brand mark <img src>
        mark_template: null          # optional Twig template for the brand mark (wins over mark_asset)
        title: null                  # optional title string or translation key
        eyebrow: null                # optional eyebrow string or translation key
        # Deprecated (1.10): theme the buttons with the UiKit slots btn_primary / btn_secondary / btn_link
        # button_class: ''           # set: replaces the install button classes
        # dismiss_button_class: null # set: replaces the "Not now" button classes
        # never_button_class: null   # set: replaces the "Don't ask again" button classes
        delay_ms: 0
        visibility: all              # all | mobile | desktop
        route_targeting:
            match_by: name           # name | path
            mode: only               # all | only | except
            routes: [app_home]
```

| Key | Default | Description |
|-----|---------|-------------|
| `display` | `banner` | `banner` (fixed bar), `flash` (inline, place `{{ nowo_pwa_install_prompt() }}` in content), `modal` (dialog) |
| `css_class` | `nowo-pwa-install` | Root class(es). BEM suffixes (`__mark`, `--banner`, …) use the **first** token only — prefer a single root class |
| `mark_asset` | `null` | Optional `<img src>` for the prompt brand mark; empty / null disables the image |
| `mark_template` | `null` | Optional Twig template included as the brand mark (e.g. an inline SVG that follows the site theme), inside `<span class="…__mark" aria-hidden="true">`; wins over `mark_asset`, so no template override is needed |
| `title` | `null` | Optional title override; when omitted, the bundle falls back to the translated install action label |
| `eyebrow` | `null` | Optional eyebrow text shown above the title |
| `button_paint` | `kit` | `kit`: `pwa.css` paints the buttons from the tokens. `host`: the buttons carry only the UiKit slot classes (`btn_primary`, `btn_secondary`, `btn_link`), with no `__button*` classes and no kit paint, and the actions wrapper is `__actions-host` instead of `__actions`, so your own button styles win with no specificity override. Set the slots to classes that style a complete button |
| `button_class` | `''` | **Deprecated** — use the UiKit slot `btn_primary` (`nowo_ui_kit.theme.bundles.NowoPwaBundle.classes.btn_primary`). When set, replaces the install button classes |
| `dismiss_button_class` | `null` | **Deprecated** — slot `btn_secondary`. When set, replaces the remind-later button classes |
| `never_button_class` | `null` | **Deprecated** — slot `btn_link`. When set, replaces the never-again button classes |
| `dismiss_days` | 7 | Days before showing again after "Not now" |
| `never_dismiss_key` | `nowo_pwa_install_never` | localStorage key when user chooses "Don't ask again" |
| `show_never_option` | true | Show permanent dismiss button |
| `route_targeting` | all routes | Limit where the prompt HTML is rendered (independent from global targeting) |

**Theme (UiKit, REQ-UI-003).** Panel, title, message, actions and buttons read the UiKit theme slots of
`NowoPwaBundle` (`card`, `card_title`, `card_intro`, `muted`, `toolbar`, `btn_primary`, `btn_secondary`, `btn_link`);
colours come from the `--nowo-pwa-install-*` tokens, which default to the UiKit `--nowo-ui-*` tokens. Theme it once:

```yaml
nowo_ui_kit:
    theme:
        tokens: { primary: '#0f766e', surface: '#fffdf8', text: '#1c2a27', muted: '#6b6a5e', radius: '0.75rem' }
        classes: { btn_primary: 'app-btn app-btn--primary' }
        bundles:
            NowoPwaBundle: { classes: { card: 'app-install-card' } }   # PWA widgets only
```

Blocks and the one-block override recipe: [TEMPLATES.md](TEMPLATES.md).

Path patterns (when `match_by: path`): exact (`/vault`), prefix (`/vault*`), regex (`regex:/^\/admin/` or `#^/admin#`). See [route targeting](#route-targeting) for the full table.

### Install prompt blocks and CSS tokens

Override only the parts you need instead of forking the whole template:

- `pwa_install_mark`
- `pwa_install_eyebrow`
- `pwa_install_title`
- `pwa_install_actions`

The bundled stylesheet exposes neutral custom properties such as:

- `--nowo-pwa-install-bg`
- `--nowo-pwa-install-color`
- `--nowo-pwa-install-mark-size`
- `--nowo-pwa-install-eyebrow-color`
- `--nowo-pwa-install-primary-bg`
- `--nowo-pwa-install-secondary-color`

Placement and typography values have tokens too, with the same values `pwa.css` used before they existed:

| Token | Default |
|-------|---------|
| `--nowo-pwa-install-z-index` | `1050` |
| `--nowo-pwa-install-banner-max-width` | `38rem` |
| `--nowo-pwa-install-banner-inset-x` | `1rem` |
| `--nowo-pwa-install-banner-offset-bottom` | `1rem` |
| `--nowo-pwa-install-banner-offset-top` | `1rem` |
| `--nowo-pwa-install-flash-max-width` | `42rem` |
| `--nowo-pwa-install-modal-padding` | `1rem` |
| `--nowo-pwa-install-modal-panel-padding` | `1.25rem 1.5rem` |
| `--nowo-pwa-install-eyebrow-font-weight` | `700` |
| `--nowo-pwa-install-eyebrow-letter-spacing` | `0.08em` |
| `--nowo-pwa-install-title-line-height` | `1.25` |
| `--nowo-pwa-install-button-border-color` | `transparent` |
| `--nowo-pwa-install-links-font-size` | `0.8125rem` |
| `--nowo-pwa-install-links-font-weight` | `600` |
| `--nowo-pwa-install-links-line-height` | `1.25` |

Set them on `:root` or on the prompt's root class. A safe-area-aware banner, for example:
`--nowo-pwa-install-banner-offset-bottom: max(1rem, env(safe-area-inset-bottom));`.

Remap them from your app theme:

```css
:root {
    --nowo-pwa-install-bg: var(--brand-surface-900);
    --nowo-pwa-install-primary-bg: var(--brand-primary-600);
    --nowo-pwa-install-mark-size: 3rem;
}
```

## Install links

Inject with `{{ nowo_pwa_install_links() }}` in your layout (e.g. footer or navigation). The bundle shows **Install app** or **Uninstall app** — never both at once.

| Key | Default | Description |
|-----|---------|-------------|
| `enabled` | true | Render install / uninstall links |
| `css_class` | `nowo-pwa-install-links` | CSS class on the container |
| `visibility` | all | `all`, `mobile`, or `desktop` |

```yaml
nowo_pwa:
    install_links:
        enabled: true
        css_class: nowo-pwa-install-links
        visibility: all
        route_targeting:
            match_by: name
            mode: only
            routes: [app_home]
```

- **Install link** appears when the browser fires `beforeinstallprompt` (Chromium).
- **Uninstall link** appears when the app is detected as installed (standalone display mode, iOS home screen, or `getInstalledRelatedApps`).
- Uninstall opens a translated help dialog (browsers do not expose a programmatic uninstall API from the page).

Override template: `templates/bundles/NowoPwaBundle/pwa/install_links.html.twig`.

Install links also inherit CSS tokens from `pwa.css`, including `--nowo-pwa-install-links-install-bg`, `--nowo-pwa-install-links-install-color`, `--nowo-pwa-install-links-uninstall-bg`, and `--nowo-pwa-install-links-uninstall-color`.

## Client script

Options passed to `pwa.js` via data attributes:

```yaml
nowo_pwa:
    client:
        register_on_load: true
        check_updates_on_visibility: true
        reload_on_update: false
```

## HTTP caching

Cache headers for dynamically generated manifest and service worker responses:

```yaml
nowo_pwa:
    http:
        manifest_cache_max_age: 3600
        service_worker_cache_max_age: 0
        manifest_public_cache: true
```

## Runtime settings (REQ-RUNTIME-004)

Since 1.18 the bundle reads its env-style settings through one port, `Nowo\PwaBundle\Settings\PwaConfigProviderInterface`
(`vapid()`, `manifestCacheMaxAge()`, `serviceWorkerCacheMaxAge()`). It asks the port **on every use**: each push the
sender signs, each manifest and service worker response. A value changed in the store therefore applies to the next
request in every FrankenPHP worker, without a container rebuild or a restart (REQ-RUNTIME-002).

```yaml
nowo_pwa:
    settings:
        instance_settings: false   # true: the "pwa" Instance Settings section over this configuration
```

### Settings table

The same list is available in code as `Nowo\PwaBundle\Settings\PwaSettings::settings()` (key, type, default, secret,
env-only and the Instance Settings field), so a host can build a settings screen or seed a store generically. Keys are
relative to `nowo_pwa`.

| Key | Type | Default | Secret | Env-only | Instance Settings field |
| --- | --- | --- | --- | --- | --- |
| `web_push.vapid.public_key` | string | `''` | no | no | `pwa.vapid_public_key` |
| `web_push.vapid.private_key` | string | `''` | **yes** | no | `pwa.vapid_private_key` (encrypted secret) |
| `web_push.vapid.subject` | string | `''` (sent as `mailto:webmaster@localhost`) | no | no | `pwa.vapid_subject` |
| `http.manifest_cache_max_age` | int | `3600` | no | no | `pwa.manifest_cache_max_age` |
| `http.service_worker_cache_max_age` | int | `0` | no | no | `pwa.service_worker_cache_max_age` |
| `settings.instance_settings` | bool | `false` | no | **yes** (selects the source; compile time) | — |
| `web_push.enabled` | bool | `false` | no | **yes** (registers the sender; compile time) | — |
| `web_push.allowed_endpoint_hosts` | list | FCM, Mozilla, Apple, WNS hosts | no | **yes** (anti-SSRF security control) | — |
| `web_push.timeout` | float | `5.0` | no | **yes** (HTTP client wiring) | — |
| `web_push.connect_timeout` | float | `3.0` | no | **yes** (HTTP client wiring; validated against `timeout` at compile time) | — |
| `install_prompt.dismiss_key` | string | `nowo_pwa_install_dismissed` | no | **yes** (browser storage key rendered into the page) | — |
| `install_prompt.dismiss_days` | int | `7` | no | **yes** (rendered into the client bootstrap) | — |
| `install_prompt.never_dismiss_key` | string | `nowo_pwa_install_never` | no | **yes** (browser storage key rendered into the page) | — |

Env-only keys stay in the bundle configuration / `.env`. No provider value is read for them, and the `pwa` Instance
Settings section has no field for them. The other options of this page (manifest, meta, templates, routes, …) are
application configuration, not env-style settings.

### Sources: configuration, Instance Settings or your own provider

- **Default (no opt-in)**: `FallbackPwaConfigProvider` serves the bundle configuration, usually `%env(VAPID_*)%`
  placeholders. Behaviour is the same as before 1.18 for every valid configuration.
- **Instance Settings** (`settings.instance_settings: true`, needs `nowo-tech/instance-settings-bundle`; the container
  build fails with a clear message without it): `PwaConfigResolver` reads the `pwa` section and falls back to the
  configuration for every field that is empty. The VAPID private key is an encrypted secret field. The key pair is read
  as a **pair**: both keys from the section, or both from the configuration. With only one stored key Web Push stays
  off (an error is logged that names the empty field). When the store cannot be read, Web Push stays off and the cache
  lifetimes use the configuration. `nowo:instance-settings:seed-from-fallbacks` copies the configuration values into
  the section once ("DB-only mode").
- **Your own provider**: implement `PwaConfigProviderInterface` and alias it. Nothing else changes:

```yaml
# config/services.yaml
services:
    App\Pwa\VaultPwaConfigProvider: ~
    Nowo\PwaBundle\Settings\PwaConfigProviderInterface: '@App\Pwa\VaultPwaConfigProvider'
```

Do not memoize values across requests in your provider (worker mode), or reset the memo per request.

### Validation and fail-closed behaviour

The bundle never trusts a provider. It validates and clamps every value it receives:

- **VAPID keys**: the public key must decode (base64url or base64, no padding or canonical padding) to a 65-byte
  uncompressed P-256 point, the private key to 32 bytes. Accepted keys are passed to minishlink/web-push, and returned
  by `getPublicKey()`, in canonical unpadded base64url, so the library never rejects a key the bundle accepted. A
  missing or invalid key fails closed: `WebPushSenderInterface::isConfigured()` is false, `getPublicKey()` is null (the
  diagnostics panel does not subscribe browsers), and `send()` logs an error and throws before any request leaves.
  Messages name the setting, never its value. The private key is never logged and is hidden from `var_dump()` / stack
  traces.
- **VAPID subject**: any non-empty value is accepted, as minishlink/web-push does (empty: `mailto:webmaster@localhost`).
  A subject that is neither a `mailto:` address nor a URL still signs, and each send logs a warning without any key.
- **Cache lifetimes**: clamped to `0 … 2147483647` seconds (RFC 9111 §1.2.2). `0` or less means
  `no-store, no-cache, must-revalidate`.

### VAPID key rotation

A VAPID key pair is bound to every push subscription created with it: browsers subscribe with the public key, and push
services reject messages signed by another key. A new key pair therefore **invalidates every existing subscription at
once**. There is no overlap window: the bundle signs with one pair only, and keeping the old pair "for a while" would
not make new subscriptions work. Rotate only when the private key leaked or must be replaced. Then:

1. Generate a new pair, for example with `Minishlink\WebPush\VAPID::createVapidKeys()` (PHP) or `npx web-push generate-vapid-keys`.
2. Store **both** keys together (`.env` or the `pwa` Instance Settings section). Never change one key alone.
3. Delete or mark stale every stored push subscription. Sends to old subscriptions fail with `401`/`403`, or `404`/`410`
   (reported as expired), so you can also drop them as the push services reject them.
4. Make clients subscribe again. Pages that render the push diagnostics panel get the new public key on their next
   load. Your own subscribe code must call `pushManager.subscribe()` again with the new key; unsubscribe the old
   subscription first if the browser still holds it.

## Brand (spec 220)

Optional. With `nowo-tech/brand-contracts` installed and a `Nowo\Brand\Contract\BrandProviderInterface` service in the
app, the manifest and the head tags read the brand. See [USAGE](USAGE.md#brand-from-a-brand-provider).

```yaml
nowo_pwa:
    brand:
        mode: auto            # auto (default): use the brand provider when one exists; off: ignore it
        override_name: false  # true: apply the brand name even while the brand is the default one
    # shorthand: brand: off
```

| Option | Default | Effect |
|--------|---------|--------|
| `brand.mode` | `auto` | `auto` registers the brand consumer when brand-contracts is installed; it reads the provider through an optional reference, so an app without a provider sees no change. `off` registers nothing. |
| `brand.override_name` | `false` | The brand name and short name replace `manifest.name` / `short_name` (and the Apple title) only when `Brand::$isDefault` is false. `true` applies them always. |

Every `manifest.*` and `meta.*` value stays the fallback for what the brand does not provide, and for everything when
the provider is missing or fails.

## Route targeting

Limit PWA head tags and client script to specific Symfony routes or URL paths:

```yaml
nowo_pwa:
    route_targeting:
        match_by: name    # name (default) | path
        mode: except      # all | only | except
        routes:
            - admin_dashboard
```

Path patterns when `match_by: path`:

| Pattern | Matches |
|---------|---------|
| `/vault` | Exact path (a trailing slash is ignored: `/blog/` matches `/blog` and `/blog/` only) |
| `/vault*` | Prefix (`/vault` and `/vault/…`) |
| `regex:/^\/admin/` | Regex: `regex:` followed by a delimited PCRE (any delimiter, flags allowed) |
| `#^/admin(/\|$)#i` | Regex: a `#…#` delimited PCRE (flags allowed after the closing `#`) |
| `/^\/admin/` | **Deprecated** legacy regex: a `/…/` pattern is a regex only when it contains `^ $ \ ( ) [ ] { } \| + ? *` (or `.` when there is no inner `/`, e.g. `/admin.*/`); it triggers a deprecation — switch to `regex:` |

Regexes are matched against the normalized request path (leading `/`, no trailing slash). An invalid regex never matches and raises no PHP warning.

Quote regex patterns in YAML with single quotes (an unquoted `#` starts a YAML comment, and single quotes keep backslashes as-is):

```yaml
nowo_pwa:
    route_targeting:
        match_by: path
        mode: except
        routes:
            - '/api*'
            - 'regex:/^\/admin(\/|$)/'
            - '#^/backoffice(/|$)#i'
```

Per-component targeting: `install_prompt.route_targeting` and `install_links.route_targeting` use the same shape and override visibility for those helpers only.

## Routes & templates

The manifest, service-worker, offline and push-test routes are generated by `Routing\PwaRouteLoader` (route type `nowo_pwa`) instead of `#[Route]` attributes because their paths and names come from `nowo_pwa.routes.*` and `route_prefix` at runtime — attribute routes cannot read that configuration (documented REQ-SF-004 exception). Controllers are services with constructor injection.

```yaml
nowo_pwa:
    routes:
        manifest:
            path: /manifest.webmanifest
            name: nowo_pwa_manifest
        service_worker:
            path: /sw.js
            name: nowo_pwa_service_worker
        offline:
            path: /offline
            name: nowo_pwa_offline
    web_ui:
        layout_template: null    # offline page layout; null = @NowoUiKit/layout/status.html.twig (self-contained)
        templates:
            head: '@NowoPwaBundle/pwa/head.html.twig'
            install_prompt: '@NowoPwaBundle/pwa/install_prompt.html.twig'
            install_links: '@NowoPwaBundle/pwa/install_links.html.twig'
            offline: '@NowoPwaBundle/pwa/offline.html.twig'
```

`templates.*` (1.x) is a deprecated alias of `web_ui.templates.*`. Point a template key to a host template that
`{% extends '@!NowoPwaBundle/pwa/….html.twig' %}` and redefines one block ([TEMPLATES.md](TEMPLATES.md)).

The offline page renders on the self-contained UiKit status layout (inline CSS with the CSP nonce, no requests), so
the service worker can serve it from its cache; keep `web_ui.layout_template` null unless your layout and its assets
are cached too. Blocks: `pwa_offline_head`, `pwa_offline_brand`, `pwa_offline_content`, `pwa_offline_actions`. The
1.x standalone page is still available as `@NowoPwaBundle/pwa/offline_standalone.html.twig` (deprecated).

## Share target and file handlers

The bundle serializes `share_target`, `file_handlers`, and `protocol_handlers` into the manifest. **Your app must implement the target routes** (controllers or forms) that receive shared content or opened files. See [Usage — Share target](USAGE.md#share-target-web-share-target-api) for a full Symfony example.

## Full example

```yaml
nowo_pwa:
    enabled: true

    manifest:
        name: '%env(default::APP_NAME)%'
        short_name: App
        description: 'Full-featured Symfony PWA'
        lang: es
        dir: ltr
        start_url: /
        scope: /
        display: standalone
        display_override: [standalone, browser]
        theme_color: '#0f172a'
        background_color: '#ffffff'
        categories: [productivity, utilities]
        icons:
            - { src: '/icons/icon-192.png', sizes: '192x192', type: image/png, purpose: any }
            - { src: '/icons/icon-512.png', sizes: '512x512', type: image/png, purpose: any maskable }
        screenshots:
            - { src: '/screenshots/home-wide.png', sizes: '1280x720', type: image/png, form_factor: wide, label: Home }
        shortcuts:
            - { name: Dashboard, url: /dashboard, icons: [{ src: '/icons/shortcut.png', sizes: '96x96' }] }
        protocol_handlers:
            - { protocol: web+myapp, url: '/handle?url=%s' }
        file_handlers:
            - action: /open-file
              accept_map:
                  application/json: ['.json']
        launch_handler:
            client_mode: navigate-existing

    meta:
        theme_color_light: '#ffffff'
        theme_color_dark: '#0f172a'
        color_scheme: 'light dark'
        apple_startup_images:
            - { href: '/splash/iphone.png', media: '(device-width: 390px)' }
        mask_icon:
            href: '/icons/safari-pinned.svg'
            color: '#0f172a'
        format_detection:
            telephone: false

    service_worker:
        strategy: network-first
        precache_urls: ['/', '/offline']
        runtime_cache_patterns: ['/build/', '/bundles/']
        deny_cache_patterns: ['/login', '/logout', '/register', '/reset-password', '/admin', '/api/', '/_profiler', '/_wdt', '/setup', '/_site_backup']
        navigation_preload: true
        cache_version: v1

    install_prompt:
        enabled: true
        position: bottom
        visibility: mobile
        delay_ms: 1500
        mark_asset: '/icons/mark.svg'
        eyebrow: 'Available offline'

    client:
        check_updates_on_visibility: true
        reload_on_update: false

    http:
        manifest_cache_max_age: 3600
        service_worker_cache_max_age: 0
```

See [Usage](USAGE.md) for Twig integration and overrides.
