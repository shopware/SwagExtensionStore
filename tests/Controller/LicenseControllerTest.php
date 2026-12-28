<?php

declare(strict_types=1);

namespace SwagExtensionStore\Tests\Controller;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response as StoreResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Log\Package;
use Shopware\Core\Framework\Store\Authentication\AbstractStoreRequestOptionsProvider;
use Shopware\Core\Framework\Store\Exception\InvalidExtensionIdException;
use Shopware\Core\Framework\Store\Exception\InvalidVariantIdException;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use SwagExtensionStore\Controller\LicenseController;
use SwagExtensionStore\Exception\ExtensionStoreException;
use SwagExtensionStore\Services\LicenseService;
use SwagExtensionStore\Services\StoreClient;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * @internal
 */
#[Package('checkout')]
class LicenseControllerTest extends TestCase
{
    public function testPurchaseExtensionWithInvalidExtensionId(): void
    {
        $controller = new LicenseController($this->createMock(LicenseService::class));

        $request = new Request();
        $request->request->set('extensionId', true);
        $request->request->set('variantId', 2);

        $this->expectException(InvalidExtensionIdException::class);
        $controller->createCart($request, Context::createDefaultContext());
    }

    public function testPurchaseExtensionWithInvalidVariantId(): void
    {
        $controller = new LicenseController($this->createMock(LicenseService::class));

        $request = new Request();
        $request->request->set('extensionId', 1);
        $request->request->set('variantId', true);

        $this->expectException(InvalidVariantIdException::class);
        $controller->createCart($request, Context::createDefaultContext());
    }

    public function testPurchaseExtension(): void
    {
        $controller = new LicenseController($this->createMock(LicenseService::class));

        $request = new Request();
        $request->request->set('extensionId', 1);
        $request->request->set('variantId', 1);

        $response = $controller->createCart($request, Context::createDefaultContext());

        static::assertSame(Response::HTTP_OK, $response->getStatusCode());
    }

    public function testAvailablePaymentMeans(): void
    {
        $service = $this->createMock(LicenseService::class);
        $service->expects($this->once())
            ->method('availablePaymentMeans')
            ->willReturn(['payment-mean-1', 'payment-mean-2']);

        $response = (new LicenseController($service))->availablePaymentMeans(Context::createDefaultContext());

        static::assertSame(Response::HTTP_OK, $response->getStatusCode());
        static::assertSame(json_encode(['payment-mean-1', 'payment-mean-2']), $response->getContent());
    }

    public function testOrderCart(): void
    {
        $requestDataBag = new RequestDataBag([
            'positions' => [],
        ]);

        $service = $this->createMock(LicenseService::class);
        $service->expects($this->once())
            ->method('orderCart');

        $response = (new LicenseController($service))->orderCart($requestDataBag, Context::createDefaultContext());

        static::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
        static::assertSame('', $response->getContent());
    }

    public function testOrderCartWithEmptyRequestDataBag(): void
    {
        $requestDataBag = new RequestDataBag([
            'positions' => null,
        ]);

        $controller = new LicenseController($this->createMock(LicenseService::class));

        $this->expectExceptionObject(ExtensionStoreException::invalidExtensionCart('Cart positions must be an array.'));
        $controller->orderCart($requestDataBag, Context::createDefaultContext());
    }

    /**
     * @param array{dataSharingConsent?: bool|string|null} $choice
     * @param array{dataSharingConsent?: bool|null} $expectedConsent
     */
    #[DataProvider('orderConsentProvider')]
    public function testOrderCartPreservesDataSharingConsent(array $choice, array $expectedConsent): void
    {
        $cart = [
            'netPrice' => 100,
            'taxValue' => 19,
            'taxRate' => 19,
            'grossPrice' => 119,
            'positions' => [[
                'netPrice' => 100,
                'taxValue' => 19,
                'grossPrice' => 119,
                'pseudoPrice' => 100,
                'extension' => ['id' => 1, 'dataSharingEnabled' => true],
                'variant' => ['id' => 1],
                'dataSharingConsent' => null,
            ]],
        ];
        $history = [];
        $handler = HandlerStack::create(new MockHandler([
            new StoreResponse(200, [], json_encode($cart, \JSON_THROW_ON_ERROR)),
            new StoreResponse(201),
        ]));
        $handler->push(Middleware::history($history));
        $storeClient = new StoreClient(
            ['create_basket' => '/swplatform/extensionstore/baskets', 'order_basket' => '/swplatform/extensionstore/orders'],
            static::createStub(AbstractStoreRequestOptionsProvider::class),
            new Client(['base_uri' => 'https://store.example', 'handler' => $handler]),
        );
        $controller = new LicenseController(new LicenseService($storeClient));
        $context = Context::createDefaultContext();

        $cartResponse = $controller->createCart(new Request(request: ['extensionId' => 1, 'variantId' => 1]), $context);
        $orderCart = json_decode((string) $cartResponse->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        static::assertTrue($orderCart['positions'][0]['extension']['dataSharingEnabled']);
        static::assertArrayHasKey('dataSharingConsent', $orderCart['positions'][0]);
        static::assertNull($orderCart['positions'][0]['dataSharingConsent']);

        unset($orderCart['positions'][0]['dataSharingConsent']);
        $orderCart['positions'][0] += $choice;
        $orderResponse = $controller->orderCart(new RequestDataBag($orderCart), $context);

        static::assertSame(Response::HTTP_NO_CONTENT, $orderResponse->getStatusCode());
        static::assertIsArray($history);
        static::assertCount(2, $history);
        $orderRequest = $history[1]['request'];
        static::assertInstanceOf(RequestInterface::class, $orderRequest);
        static::assertSame('/swplatform/extensionstore/orders', $orderRequest->getUri()->getPath());
        $outgoingCart = json_decode((string) $orderRequest->getBody(), true, flags: \JSON_THROW_ON_ERROR);
        static::assertSame($expectedConsent, array_intersect_key($outgoingCart['positions'][0], ['dataSharingConsent' => true]));
    }

    /**
     * @return \Generator<string, array{array{dataSharingConsent?: bool|string|null}, array{dataSharingConsent?: bool|null}}>
     */
    public static function orderConsentProvider(): \Generator
    {
        yield 'opt-in is forwarded' => [['dataSharingConsent' => true], ['dataSharingConsent' => true]];
        yield 'opt-out is forwarded' => [['dataSharingConsent' => false], ['dataSharingConsent' => false]];
        yield 'explicit unavailability is forwarded' => [['dataSharingConsent' => null], ['dataSharingConsent' => null]];
        yield 'an older client can omit consent' => [[], []];
        yield 'a string cannot become consent' => [['dataSharingConsent' => 'false'], []];
    }
}
