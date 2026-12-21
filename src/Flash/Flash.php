<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaYii\Flash;

use LogicException;
use MaskuLabs\InertiaPsr\Flash\FlashInterface;
use Yiisoft\Session\Flash\Flash as YiiFlash;
use Yiisoft\Session\Flash\FlashInterface as YiiFlashInterface;
use Yiisoft\Session\SessionInterface;

use function is_array;
use function array_key_exists;

final class Flash implements FlashInterface
{
    // Yii's native Flash stores the values and their expiration counters together.
    private const string FLASH_PARAM = '__flash';

    /**
     * @var array<string, array<string, mixed>>
     */
    private array $pulled = [];

    public function __construct(
        private readonly YiiFlashInterface $flash,
        private readonly SessionInterface $session,
    ) {}

    /**
     * @inheritDoc
     */
    public function get(string $key): mixed
    {
        return $this->flash->get($key);
    }

    /**
     * @inheritDoc
     */
    public function pull(string $key): mixed
    {
        $value = $this->flash->get($key);
        $this->flash->remove($key);

        return $value;
    }

    /**
     * @inheritDoc
     */
    public function rememberPulled(string $key, array $data): void
    {
        $this->pulled[$key] = [
            ...($this->pulled[$key] ?? []),
            ...$data,
        ];
    }

    /**
     * @inheritDoc
     */
    public function pullRemembered(string $key): array
    {
        $data = $this->pulled[$key] ?? [];
        unset($this->pulled[$key]);

        return $data;
    }

    /**
     * @inheritDoc
     */
    public function set(string $key, mixed $value = true): void
    {
        $this->flash->set($key, $value);
    }

    /**
     * @inheritDoc
     */
    public function replace(string $key, mixed $value): void
    {
        // has() initializes the flash data and ages the counters without marking
        // the message as read. set() would reset its expiration.
        if (!$this->flash->has($key)) {
            return;
        }

        if (!$this->flash instanceof YiiFlash) {
            throw new LogicException('A custom Yii flash implementation requires a matching Inertia flash adapter.');
        }

        $flashes = $this->session->get(self::FLASH_PARAM);

        if (!is_array($flashes) || !array_key_exists($key, $flashes)) {
            throw new LogicException('Unexpected Yii flash storage format.');
        }

        $flashes[$key] = $value;
        $this->session->set(self::FLASH_PARAM, $flashes);
    }

    /**
     * @inheritDoc
     */
    public function reflash(): void
    {
        $flashes = $this->flash->getAll();
        foreach ($flashes as $key => $value) {
            $this->flash->set($key, $value);
        }
    }

    public function reset(): void
    {
        $this->pulled = [];
    }
}
