<?php

declare(strict_types=1);

namespace SwagExtensionStore\Struct;

use Shopware\Core\Framework\Log\Package;
use Shopware\Core\Framework\Store\Struct\CartPositionStruct;

/**
 * @internal
 */
#[Package('checkout')]
final class ExtensionStoreCartPositionStruct extends CartPositionStruct
{
    protected ?bool $dataSharingConsent;

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return (new self())->assign($data);
    }
}
