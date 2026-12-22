<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaYii\Session;

use MaskuLabs\InertiaPsr\Session\PreviousLocationInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Session\SessionInterface as YiiSessionInterface;

use function is_string;

final readonly class Session implements PreviousLocationInterface
{
    private const string PREVIOUS_URL = 'inertia.previous_url';

    public function __construct(
        private YiiSessionInterface $session,
    ) {}

    /**
     * @inheritDoc
     */
    public function set(string $key, mixed $value): void
    {
        $this->session->set($key, $value);
    }

    /**
     * @inheritDoc
     */
    public function pull(string $key, mixed $default = null): mixed
    {
        return $this->session->pull($key, $default);
    }

    /**
     * @inheritDoc
     */
    public function getPreviousUrl(): ?string
    {
        $url = $this->session->get(self::PREVIOUS_URL);

        return is_string($url) ? $url : null;
    }

    /**
     * @inheritDoc
     */
    public function storePreviousLocation(ServerRequestInterface $request): void
    {
        $this->session->set(self::PREVIOUS_URL, (string) $request->getUri());
    }
}
