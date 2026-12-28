<?php

declare(strict_types=1);

namespace SwagExtensionStore\Struct;

use Shopware\Core\Framework\Log\Package;
use Shopware\Core\Framework\Store\Struct\CartPositionCollection;
use Shopware\Core\Framework\Store\Struct\CartStruct;
use SwagExtensionStore\Exception\ExtensionStoreException;

/**
 * @internal
 */
#[Package('checkout')]
final class ExtensionStoreCartStruct extends CartStruct
{
    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $positions = $data['positions'] ?? null;
        if (!\is_array($positions)) {
            throw ExtensionStoreException::invalidExtensionCart('Cart positions must be an array.');
        }

        $data['positions'] = new CartPositionCollection(array_map(ExtensionStoreCartPositionStruct::fromArray(...), $positions));

        return (new self())->assign($data);
    }
}
