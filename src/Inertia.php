<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaYii;

use BackedEnum;
use Closure;
use MaskuLabs\InertiaPsr\DevTools\RequestRecorderInterface;
use MaskuLabs\InertiaPsr\Flash\Flash;
use MaskuLabs\InertiaPsr\Property\ProvidesInertiaPropertiesInterface;
use MaskuLabs\InertiaPsr\Response\ResponseFactoryInterface;
use MaskuLabs\InertiaPsr\Response\ResponseInterface;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolverInterface;
use MaskuLabs\InertiaPsr\Service\PropsResolver\BroadcastPropsResolverInterface;
use MaskuLabs\InertiaPsr\Session\SessionInterface;
use MaskuLabs\InertiaPsr\Ssr\GatewayInterface;
use Override;
use Psr\Http\Message\ResponseFactoryInterface as PsrResponseFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use UnitEnum;
use Yiisoft\Arrays\ArrayableInterface;
use Yiisoft\Cookies\Cookie;
use Yiisoft\Http\Header;
use Yiisoft\RequestProvider\RequestProviderInterface;

final class Inertia extends \MaskuLabs\InertiaPsr\Inertia
{
    #[Override]
    protected string $rootView = __DIR__ . '/resources/app.php';

    private readonly ?RequestProviderInterface $requestProvider;

    /**
     * @param Cookie|string|(Closure(): (Cookie|string|null))|null $csrfCookie
     */
    public function __construct(
        ServerRequestInterface|RequestProviderInterface $request,
        PsrResponseFactoryInterface $psrResponseFactory,
        ResponseFactoryInterface $responseFactory,
        SessionInterface $session,
        CallableResolverInterface $callableResolver,
        Flash $flash,
        protected Cookie|string|Closure|null $csrfCookie = null,
        ?GatewayInterface $gateway = null,
        ?RequestRecorderInterface $recorder = null,
        bool $preserveBigIntegers = false,
        ?BroadcastPropsResolverInterface $broadcastPropsResolver = null,
    ) {
        $this->requestProvider = $request instanceof RequestProviderInterface ? $request : null;

        parent::__construct(
            $request instanceof RequestProviderInterface ? $request->get() : $request,
            $psrResponseFactory,
            $responseFactory,
            $session,
            $callableResolver,
            $flash,
            $gateway,
            $recorder,
            $preserveBigIntegers,
            $broadcastPropsResolver,
        );

        if ($this->requestProvider !== null) {
            // The provider owns the request lifetime; do not retain the initial request.
            unset($this->request);
        }
    }

    public function reset(string $rootView = __DIR__ . '/resources/app.php'): void
    {
        $this->flushShared();
        $this->version(null);
        $this->encryptHistory(false);
        $this->resolveUrlUsing();
        $this->transformComponentUsing();
        $this->setRootView($rootView);
    }

    #[Override]
    public function render(BackedEnum|UnitEnum|string $component, ProvidesInertiaPropertiesInterface|ArrayableInterface|array $props = []): ResponseInterface
    {
        $response = parent::render($component, $props);

        $csrfCookie = $this->csrfCookie instanceof Closure ? ($this->csrfCookie)() : $this->csrfCookie;

        if ($csrfCookie === null) {
            return $response;
        }

        return $response->withAddedHeader(Header::SET_COOKIE, (string) $csrfCookie);
    }

    #[Override]
    protected function getRequest(): ServerRequestInterface
    {
        return $this->requestProvider?->get() ?? parent::getRequest();
    }
}
