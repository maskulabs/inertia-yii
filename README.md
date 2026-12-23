# inertia-yii

[![Tests](https://github.com/maskulabs/inertia-yii/actions/workflows/tests.yml/badge.svg?branch=master)](https://github.com/maskulabs/inertia-yii/actions/workflows/tests.yml)
[![Mutation](https://github.com/maskulabs/inertia-yii/actions/workflows/mutation.yml/badge.svg?branch=master)](https://github.com/maskulabs/inertia-yii/actions/workflows/mutation.yml)
[![Quality](https://github.com/maskulabs/inertia-yii/actions/workflows/quality.yml/badge.svg?branch=master)](https://github.com/maskulabs/inertia-yii/actions/workflows/quality.yml)
[![Security](https://github.com/maskulabs/inertia-yii/actions/workflows/security.yml/badge.svg?branch=master)](https://github.com/maskulabs/inertia-yii/actions/workflows/security.yml)

Yii integration for [`maskulabs/inertia-psr`](https://github.com/maskulabs/inertia-psr).

`inertia-yii` provides the Yii-specific pieces needed to use **Inertia.js v3** in Yii applications, including rendering, middleware, validation error handling, session / flash adapters, and Vite integration.

Official Inertia.js documentation:

- <https://inertiajs.com/docs/v3/getting-started/index>

## Features

- Yii-specific `Inertia` implementation
- HTML and JSON Inertia responses
- Shared props middleware
- Validation exception middleware with flashed errors
- Yii session and flash adapters
- Yii response and stream factories
- Vite dev server and manifest integration

## Requirements

- PHP 8.5+
- `maskulabs/inertia-psr` ^3.8
- Yii packages required by `composer.json`

## Installation

Install the package with Composer:
```bash
composer require maskulabs/inertia-yii
```
## Looking for a ready application template?

If you want a ready starting point instead of wiring everything manually, see [`maskulabs/inertia-app`](https://github.com/maskulabs/inertia-app).

It is an application template based on `yiisoft/app` with **Inertia.js integration already configured**.

## Quick start
```php
<?php

use MaskuLabs\InertiaPsr\InertiaInterface;
use MaskuLabs\InertiaPsr\Response\ResponseInterface;

final readonly class DashboardAction
{
    public function __construct(
        private InertiaInterface $inertia,
    ) {}

    public function __invoke(): ResponseInterface
    {
        return $this->inertia->render('Dashboard', [
            'stats' => [
                'users' => 120,
                'sales' => 54,
            ],
        ]);
    }
}
```
## Root view

The package ships with a default root view, but you can also configure your own.

The bundled root view (`src/resources/app.php`) renders the application
markup inside the Yii layout. A custom root view should:

- output the SSR body from `$ssrResponse` when available
- otherwise render the serialized Inertia page data using `JSON_HEX_TAG` in the HTML script element and provide the frontend mount element

The layout is responsible for including the frontend JavaScript and CSS
assets and, when SSR is enabled, the SSR head.

## Shared props

`ShareMiddleware` is intended to be configured in the Yii middleware stack.

Example:
```php
<?php

use MaskuLabs\InertiaPsr\Middleware\Middleware as InertiaMiddleware;
use MaskuLabs\InertiaYii\Middleware\ShareMiddleware as InertiaShareMiddleware;
use Yiisoft\Definitions\Reference;

return [
    InertiaMiddleware::class,
    [
        'class' => InertiaShareMiddleware::class,
        'withDefinitions()' => [
            Reference::to(I18n::class),
            Reference::to(Layout::class),
        ],
    ],
];
```

Register `Yiisoft\Session\SessionMiddleware` before the core Inertia middleware
in the middleware stack so the final page data is resolved before the session
is committed, including on initial HTML requests.

Callable-looking arrays and strings in prop values are treated as ordinary data.
Closures and invokable objects are resolved through the Yii injector. To invoke
a method explicitly, pass a first-class callable (e.g. `$service->getProps(...)`).
For explicit shared prop definitions, use `ShareMiddleware::withDefinitions()`.

## Validation errors

`ValidationExceptionMiddleware` catches validation exceptions for Inertia requests and flashes formatted errors before a 303 redirect through Inertia's same-origin `back()` method. If the Referer is missing or invalid, Inertia uses its previous-URL or default fallback.

Example:
```php
<?php

use MaskuLabs\InertiaYii\Exception\ValidationException;

if (!$formHydrator->populateFromPostAndValidate($loginForm, $request)) {
    throw new ValidationException($loginForm->getValidationResult());
}
```

## HTTP error pages

`ErrorPageMiddleware` delegates exception handling to Yii's existing
`ErrorCatcher` and converts selected HTTP error responses into Inertia pages.
The middleware is opt-in: set the `component` constructor option to the name
of your error page. The default `null` value disables the middleware.

Register it after the Inertia and SSR middleware, but before validation exception
handling and routing. Keep the standard Yii `ErrorCatcher` at the beginning
of the stack as a fallback for errors outside the Inertia page lifecycle.

```php
use MaskuLabs\InertiaYii\Middleware\ErrorPageMiddleware;

[
    'class' => ErrorPageMiddleware::class,
    '__construct()' => [
        'component' => 'error',
        'statuses' => [403, 404, 500, 503],
    ],
]
```

The component receives the HTTP status as its `status` prop. The original
status and relevant response headers (such as `Retry-After` and cookies) are
preserved, without passing exception details to the client. Existing Inertia
responses, non-HTML API responses and HEAD requests are not converted.

In development, leave the middleware disabled or restrict its statuses to 404
to preserve Yii's diagnostic responses. Errors raised upstream of this middleware,
or while rendering the error page itself, continue to be handled by the outer
Yii error catcher.

## Flash data

The Yii adapter implements immediate flash consumption and replacing an
existing flash without extending its lifetime. The latter uses the native
`yiisoft/session` 3.x storage format (verified against 3.0.4); if you replace
Yii's native flash implementation, provide a corresponding Inertia
`FlashInterface` adapter.

The adapter remembers flash data consumed during page resolution in its
request-local state, allowing Inertia to restore that data if the page is
discarded. The core Inertia flash service remains stateless.

## Long-running workers

The Yii integration uses the current request from `RequestProviderInterface`
and creates the CSRF cookie using the current token when rendering a response.
Register Yii's `RequestCatcherMiddleware` before the Inertia service is first
resolved and before it handles each request.

The DI configuration provides reset callbacks for Inertia, the HTTP SSR
gateway, and the Inertia flash adapter. In a long-running worker, such as
RoadRunner, run Yii's `StateResetter` after the response has finished rendering
and has been emitted, before processing another request.

The Inertia reset clears shared props, asset version, history encryption and
URL/component callbacks, restores the configured root view, and leaves global
constructor options intact. The gateway restores its configured enabled
condition and removes the request-specific HTTP configurator. If you configure
additional persistent state in your own DI definitions, restore those settings
in your reset callback.

The Inertia flash reset clears only remembered data consumed during page
resolution, without deleting session flash data.

Services shared across requests must be used sequentially, not by concurrent
requests within the same process.

### Known limitation in Yii Flash

In `yiisoft/session` 3.x, native Flash caches a session ID independently of
the Session service. Yii resets the Session service between requests, but
does not reset the native Flash instance. When consecutive requests handled
by a worker use the same session ID, flash expiration counters may not advance,
causing read flash messages to remain in the session.

This is a limitation of the native Yii Flash implementation. Inertia Yii
does not override its service definition or reset its private state.

Until the issue is resolved upstream, applications using affected versions can
opt in to a temporary workaround in their own DI configuration:

```php
\Yiisoft\Session\Flash\FlashInterface::class => [
    'class' => \Yiisoft\Session\Flash\Flash::class,
    'reset' => function (): void {
        $this->sessionId = null;
    },
],
```

This workaround relies on a private implementation detail of
`yiisoft/session` 3.x. Remove it once the upstream issue is fixed, and
verify compatibility when upgrading the session package.

## Previous URL and redirects

Set `storePreviousUrl` to true in your application's `maskulabs/inertia-yii`
parameters to store the previous URL in the Yii session. Tracking is disabled
by default and uses the existing core Inertia middleware.

Only Inertia GET requests with `X-Requested-With: XMLHttpRequest` are tracked.
Prefetches and partial reloads of the same component are excluded, so they do
not replace the previous location. The saved URL includes its query string.

Inertia's `back()` method uses the saved URL when the Referer is missing or
invalid, after validating that it is local to the application. Reads do not
remove the saved URL from the session.

For redirects returned before reaching the Inertia middleware, you can register
`MaskuLabs\InertiaPsr\Middleware\EnsureGetOnRedirect` earlier in the middleware
stack to convert Inertia 302 redirects from PUT, PATCH and DELETE to 303.

## SSR and Inertia settings

Use the `maskulabs/inertia-yii` section of your Yii application parameters:

```php
return [
    'maskulabs/inertia-yii' => [
        'preserveBigIntegers' => false,
        'storePreviousUrl' => false,
        'gateway' => [
            'enabled' => false,
            'devMode' => true,
            'url' => 'http://localhost:13714',
            'timeout' => null,
            'throwOnError' => false,
        ],
    ],
];
```

With SSR enabled, register `MaskuLabs\InertiaPsr\Ssr\Middleware` on your Inertia routes.
The same configured gateway is injected into the Inertia service, so
`disableSsr()` and `configureSsrRequestUsing()` affect that gateway.

The bundled root view renders the SSR body when available, otherwise it
renders the client-side JSON bootstrap and empty application root. The
bundled layout already supports the SSR head and body and remains compatible
with custom root views that rely on its SSR body fallback.

If you use your own Yii layout with the bundled root view, render
`$content` in the document body as usual and include the SSR head inside
the document's head:

```php
<?= $ssrResponse?->head ?? '' ?>
```

The stream factory exposes `$ssrResponse` as a common view parameter
(`MaskuLabs\InertiaPsr\Ssr\Response|null`). Keep the frontend assets
available in both SSR and client-side rendering modes.

By default SSR failures fall back to client-side rendering. Set
`throwOnError` to true to make failures throw.

The Yii adapter also supports the core Inertia APIs for asset versions,
component transformations, URL resolution, deferred and once props, live
props and broadcast payloads. Register a `RequestRecorderInterface` service
if integrating your own DevTools recorder. No broadcaster or DevTools UI is
bundled. Set `preserveBigIntegers` to true to preserve unsafe integer values
in Inertia's BigInt wire format.

## Vite integration

`ViteAsset` supports two common modes:

- **development mode** using the Vite dev server
- **production mode** using `.vite/manifest.json`

The production configuration includes CSS from the JavaScript entry point
and all of its transitive static imports, without duplicate stylesheet links.
CSS from dynamic imports remains lazy-loaded by Vite. JavaScript imports
continue to be resolved by the browser's module loader.

See [Vite backend integration](https://vite.dev/guide/backend-integration)
for the manifest structure.

## License

MIT
