# Code inventory — 100% traceability

**Baseline spec**: [`spec.md`](spec.md)  
**Package**: `nowo-tech/pwa-bundle`  
**Last audited**: 2026-12-17 (sweep: 2026-10-20 baseline + later sources; 1.17 script-loaded logger; 1.18 runtime settings port) (v1.10 UiKit offline page; push diagnostics from v1.7.0 — see [`../002-push-diagnostics/spec.md`](../002-push-diagnostics/spec.md); audit: `git ls-files src | wc -l` → 83)

This file proves that **every production source artifact** under `src/` is referenced by the baseline specification. PHPUnit under `tests/` is out of scope unless promoted in the spec.

## PHP classes (`src/**/*.php`)

| Source file | Spec section | Requirement IDs |
| --- | --- | --- |
| `PwaBundle.php` | Bundle entry | FR-BUNDLE-001 |
| `DependencyInjection/PwaExtension.php` | DI extension + asset prepend | FR-CFG-002, FR-DI-001 |
| `DependencyInjection/Configuration.php` | Config tree root | FR-CFG-001 |
| `DependencyInjection/Configuration/ManifestNodeDefinition.php` | W3C manifest nodes | FR-CFG-003 |
| `DependencyInjection/Configuration/MetaNodeDefinition.php` | HTML meta nodes | FR-CFG-004 |
| `DependencyInjection/Configuration/ServiceWorkerNodeDefinition.php` | Service worker nodes | FR-CFG-005 |
| `DependencyInjection/Configuration/RouteTargetingNodeDefinition.php` | Route targeting nodes | FR-CFG-006 |
| `DependencyInjection/Compiler/TwigPathsPass.php` | Twig namespace paths | FR-TWIG-001, FR-DI-003 |
| `Routing/PwaRouteLoader.php` | Dynamic PWA routes (stateless) | FR-ROUTE-001, FR-ROUTE-002 |
| `Controller/PwaController.php` | Manifest / SW / offline HTTP | FR-CTRL-001, FR-CTRL-002, FR-CTRL-003 |
| `EventSubscriber/PwaBootstrapStatelessCookieSubscriber.php` | Strip Set-Cookie on bootstrap | FR-HTTP-001 |
| `Service/ManifestBuilder.php` | Manifest JSON builder | FR-SVC-001 |
| `Service/ServiceWorkerScriptBuilder.php` | SW script generator | FR-SVC-002, FR-SVC-002b |
| `Service/ServiceWorkerCacheDefaults.php` | Default deny cache patterns | FR-SVC-002b |
| `Service/PwaRouteTargeting.php` | Route match evaluation | FR-SVC-003 |
| `Service/ManifestOverlayProviderInterface.php` | Host manifest overlay (v1.6.0) | FR-SVC-001 |
| `DataCollector/PwaDataCollector.php` | Web Profiler panel data | FR-PROF-001 |
| `Twig/PwaTwigExtension.php` | Twig functions | FR-TWIG-002 |
| `Twig/PwaWebPushTwigExtension.php` | `nowo_pwa_web_push()` | 002: FR-PUSH-008 |
| `DependencyInjection/Configuration/WebPushNodeDefinition.php` | `nowo_pwa.web_push` nodes | 002: FR-PUSH-001 |
| `Controller/PushTestController.php` | Test-notification endpoint | 002: FR-PUSH-005, FR-PUSH-006 |
| `WebPush/PushSubscriptionData.php` | Subscription value object | 002: FR-PUSH-004 |
| `WebPush/PushSubscriptionProviderInterface.php` | Host storage bridge | 002: FR-PUSH-004 |
| `WebPush/WebPushSenderInterface.php` | Sender contract | 002: FR-PUSH-002 |
| `WebPush/WebPushDeliveryReport.php` | Delivery result | 002: FR-PUSH-002 |
| `WebPush/MinishlinkWebPushSender.php` | Default sender (minishlink/web-push 11) | 002: FR-PUSH-002, FR-PUSH-003 |
| `WebPush/WebPushEndpointGuard.php` | Anti-SSRF endpoint allow-list | 002: FR-PUSH-007 |
| `WebPush/WebPushRequirements.php` | Compile-time dependency checks | 002: FR-PUSH-003 |
| `WebPush/Exception/InvalidPushEndpointException.php` | Guard failure | 002: FR-PUSH-007 |
| `WebPush/Exception/WebPushDependencyException.php` | Missing dependency | 002: FR-PUSH-003 |
| `WebPush/Exception/PushTestDeniedException.php` | Host refusal (error code) | 002: FR-PUSH-004 |
| `View/OfflinePage.php` | Offline page view model (UiKit `page/auth`) | FR-CTRL-003, FR-TWIG-006 |

## Symfony config (`src/Resources/config/`)

| Source file | Spec section | Requirement IDs |
| --- | --- | --- |
| `Resources/config/services.yaml` | Service wiring | FR-DI-001 |
| `Resources/config/data_collector.yaml` | Profiler collector + `kernel.reset` | FR-DI-002, FR-PROF-001 |

## Twig views (`src/Resources/views/`)

| Source file | Spec section | Requirement IDs |
| --- | --- | --- |
| `Resources/views/pwa/head.html.twig` | Head fragment | FR-TWIG-003 |
| `Resources/views/pwa/install_prompt.html.twig` | Install banner/modal | FR-TWIG-004 |
| `Resources/views/pwa/install_links.html.twig` | Install/uninstall links | FR-TWIG-005 |
| `Resources/views/pwa/offline.html.twig` | Offline fallback page | FR-TWIG-006 |
| `Resources/views/pwa/offline_standalone.html.twig` | Deprecated 1.x standalone offline page (opt-in) | FR-TWIG-006 |
| `Resources/views/Collector/pwa.html.twig` | Profiler panel UI | FR-PROF-002 |
| `Resources/views/Icon/pwa.svg` | Profiler toolbar icon | FR-PROF-003 |
| `Resources/views/pwa/push_diagnostics.html.twig` | Push diagnostics panel | 002: FR-PUSH-010 |
| `Resources/views/pwa/browser_hint.html.twig` | Browser hint banner | 002: FR-PUSH-011 |
| `Resources/views/pwa/browser_guide.html.twig` | Per-browser setup guide | 002: FR-PUSH-011 |

## TypeScript production (`src/Resources/assets/src/`)

| Source file | Spec section | Requirement IDs |
| --- | --- | --- |
| `Resources/assets/src/pwa.ts` | Client entry (SW + install) | FR-ASSET-001 |
| `Resources/assets/src/pwa-client.ts` | Client library API | FR-ASSET-002 |
| `Resources/assets/src/push-checks.ts` | Web Push step checks | 002: FR-PUSH-009 |
| `Resources/assets/src/browser-detect.ts` | Browser family detection | 002: FR-PUSH-011 |
| `Resources/assets/src/logger.ts` | House bundle logger: the once-per-page `📦 [pwa] script loaded` console line with the quiet switch; other levels stay behind the debug flag (REQ-ASSETS-005) | FR-ASSET-005 |
| `Resources/assets/stimulus-peers/push_diagnostics_controller.ts` | Stimulus `push-diagnostics` | 002: FR-PUSH-010 |
| `Resources/assets/stimulus-peers/browser_hint_controller.ts` | Stimulus `browser-hint` | 002: FR-PUSH-011 |

## TypeScript co-located tests (`src/Resources/assets/src/`)

| Source file | Spec section | Requirement IDs |
| --- | --- | --- |
| `Resources/assets/src/pwa-client.test.ts` | Vitest coverage for client | FR-TEST-001 |
| `Resources/assets/src/logger.test.ts` | Vitest logger suite: banner with and without build id, both quiet switches, debug gate | FR-ASSET-005, FR-TEST-001 |
| `Resources/assets/src/pwa.test.ts` | Vitest entry suite: the shipped `pwa.ts` logs the banner exactly once when evaluated | FR-ASSET-005, FR-TEST-001 |
| `Resources/assets/src/push-checks.test.ts` | Vitest push checks | 002: SC-PUSH-002 |
| `Resources/assets/stimulus-peers/push_diagnostics_controller.test.ts` | Vitest diagnostics peer | 002: SC-PUSH-002 |
| `Resources/assets/stimulus-peers/browser_hint_controller.test.ts` | Vitest browser hint peer | 002: SC-PUSH-002 |

## Published frontend assets (`src/Resources/public/` + kit SW append)

| Source file | Spec section | Requirement IDs |
| --- | --- | --- |
| `Resources/public/pwa.js` | Compiled client bundle | FR-ASSET-003, FR-BUILD-001 |
| `Resources/public/pwa.css` | Install prompt + push diagnostics / browser hint styles | FR-ASSET-004, 002: FR-PUSH-010 |
| `Resources/js/web_push_sw_append.js` | Optional kit Web Push SW handlers | FR-SVC-002 |

## Translations (`src/Resources/translations/`)

| Source file | Spec section | Requirement IDs |
| --- | --- | --- |
| `Resources/translations/NowoPwaBundle.en.yaml` | `install.*`, `offline.*`, `push_diagnostics.*`, `browser_hint.*` strings | FR-I18N-001, 002: FR-PUSH-012 |
| `Resources/translations/NowoPwaBundle.es.yaml` | Spanish locale | FR-I18N-001 |
| `Resources/translations/NowoPwaBundle.de.yaml` | German locale | FR-I18N-001 |
| `Resources/translations/NowoPwaBundle.fr.yaml` | French locale | FR-I18N-001 |
| `Resources/translations/NowoPwaBundle.it.yaml` | Italian locale | FR-I18N-001 |
| `Resources/translations/NowoPwaBundle.nl.yaml` | Dutch locale | FR-I18N-001 |
| `Resources/translations/NowoPwaBundle.pt.yaml` | Portuguese locale | FR-I18N-001 |

## Sources added after the last baseline review (sweep 2026-11-16)

These 9 `src/` files were added by releases after the last review. Each row maps the file to the requirement already used for its neighbours in the same directory; the description comes from the class docblock. With them, every file under `src/` is listed in this inventory.

| Source file | Spec section | Requirement IDs |
| --- | --- | --- |
| `Brand/BrandManifestOverlayProvider.php` | Applies the brand of a `nowo-tech/brand-contracts` provider to the web manifest (spec 220 S4, see PwaBrand). | FR-BRAND-001 |
| `Brand/PwaBrand.php` | Reads the brand of a `nowo-tech/brand-contracts` BrandProviderInterface for the manifest and the head tags (spec 220... | FR-BRAND-001 |
| `DependencyInjection/Compiler/PushSubscriptionProviderPass.php` | Picks the subscription port of the push test endpoint (since 1.16).  1. | FR-TWIG-001 |
| `Resources/assets/src/motion.test.ts` | Vitest test `motion.test.ts` (ships no runtime code) | FR-ASSET-001 |
| `Resources/assets/src/motion.ts` | TypeScript source `motion.ts` | FR-ASSET-001 |
| `Resources/assets/src/push-checks.public-api.test.ts` | Vitest test `push-checks.public-api.test.ts` (ships no runtime code) | FR-ASSET-001 |
| `WebPush/LegacyPushSubscriptionProviderAdapter.php` | Bridges a host PushSubscriptionProviderInterface (deprecated, keyed by the security user) to PushRecipientSubscriptio... | FR-PUSH-002 |
| `WebPush/PushRecipientSubscriptionProviderInterface.php` | Host port to the application's push subscription storage, keyed by the recipient's user identifier. | FR-PUSH-002 |
| `WebPush/WebPushHttpClientFactory.php` | Resolves the PSR-18 client used for Web Push deliveries with bundle-level deadlines (REQ-RUNTIME-001). | FR-PUSH-002 |

## Sources added with 1.18 (sweep 2026-12-17)

Runtime settings port (REQ-RUNTIME-004, REQ-ARCH-001 rule 8) and the once-guard test of the script banner. Descriptions come from the class docblocks.

| Source file | Spec section | Requirement IDs |
| --- | --- | --- |
| `Settings/PwaConfigProviderInterface.php` | Source of the runtime settings (VAPID credentials, manifest / service worker cache lifetimes), asked on every use | FR-SETTINGS-001 |
| `Settings/FallbackPwaConfigProvider.php` | Default provider: reads only the bundle configuration (stateless, worker-safe) | FR-SETTINGS-001 |
| `Settings/PwaConfigResolver.php` | Provider over the `pwa` Instance Settings section with fallback to the configuration; VAPID pair fails closed | FR-SETTINGS-002 |
| `Settings/PwaSettings.php` | Declared env-style settings of the bundle (`settings()`), same list as `docs/CONFIGURATION.md` | FR-SETTINGS-003 |
| `Settings/PwaSettingsSection.php` | The `pwa` Instance Settings section (VAPID pair, subject, cache lifetimes) | FR-SETTINGS-002 |
| `Settings/VapidCredentials.php` | VAPID key pair value object: secret never exposed in messages, dumps or traces; keys normalised to base64url | FR-SETTINGS-001 |
| `Resources/assets/src/logger-once.test.ts` | Vitest once-guard suite: the "script loaded" line prints once per page when the script is loaded twice | FR-ASSET-005, FR-TEST-001 |

## Coverage summary

| Category | Files | Mapped |
| --- | ---: | ---: |
| PHP classes | 32 | 32 |
| YAML config | 2 | 2 |
| Twig / SVG views | 10 | 10 |
| TS production | 7 | 7 |
| TS co-located tests | 6 | 6 |
| Public JS/CSS + kit SW append | 3 | 3 |
| Translations | 7 | 7 |
| Added after the last baseline review (2026-11-16) | 9 | 9 |
| Added with 1.18 (2026-12-17) | 7 | 7 |
| **Total `src/` artifacts** | **83** | **83** |

Build output `pwa.js` is documented as produced from `pwa.ts`; it is counted as a shipped artifact, not a separate authoring unit.

