<?php

use Conekta\Api\CustomersApi;
use Conekta\Api\OrdersApi;
use Conekta\Api\PlansApi;
use Conekta\Api\WebhooksApi;
use Conekta\Configuration as ConektaConfiguration;
use Conekta\Model\OrderRefundRequest;
use Conekta\Model\OrderRequest;
use Conekta\Model\OrderUpdate;
use Conekta\Model\WebhookRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

class ApiVersionTest extends TestCase
{
    private const API_VERSION_ACCEPT = 'application/vnd.conekta-v2.3.0+json';

    private $config;

    protected function setUp(): void
    {
        $this->config = (new ConektaConfiguration())->setAccessToken('key_test');
    }

    public function testCheckoutOrderCreationSendsApiVersion230WithSamePayload(): void
    {
        $orderDetails = $this->hostedCheckoutOrderDetails();

        $request = (new OrdersApi(null, $this->config))->createOrderRequest(new OrderRequest($orderDetails), 'es');

        $this->assertRequest($request, 'POST', '/orders');
        $this->assertEquals($orderDetails, $this->body($request));
    }

    public function testCheckoutOrderUpdateSendsApiVersion230WithSamePayload(): void
    {
        $orderDetails = $this->hostedCheckoutOrderDetails();
        unset($orderDetails['customer_info']);

        $request = (new OrdersApi(null, $this->config))->updateOrderRequest('ord_1', new OrderUpdate($orderDetails), 'es');

        $this->assertRequest($request, 'PUT', '/orders/ord_1');
        $this->assertEquals($orderDetails, $this->body($request));
    }

    public function testOrderReadAndRefundSendApiVersion230(): void
    {
        $api = new OrdersApi(null, $this->config);

        $read = $api->getOrderByIdRequest('ord_1', 'es');
        $refund = $api->orderRefundRequest('ord_1', new OrderRefundRequest(['reason' => 'requested_by_client', 'amount' => 16990]));

        $this->assertRequest($read, 'GET', '/orders/ord_1');
        $this->assertRequest($refund, 'POST', '/orders/ord_1/refunds');
        $this->assertEquals(['reason' => 'requested_by_client', 'amount' => 16990], $this->body($refund));
    }

    public function testCustomerPlanAndWebhookCallsSendApiVersion230(): void
    {
        $customer = (new CustomersApi(null, $this->config))->createCustomerRequest(['name' => 'Ana', 'email' => 'ana@example.com', 'phone' => '5555555555']);
        $plan = (new PlansApi(null, $this->config))->getPlanRequest('plan_1');
        $webhooks = new WebhooksApi(null, $this->config);
        $list = $webhooks->getWebhooksRequest('es', null, 1, null, 'https://shop.example/module/conekta/notification');
        $create = $webhooks->createWebhookRequest(new WebhookRequest(['url' => 'https://shop.example/module/conekta/notification', 'synchronous' => false]), 'es');

        $this->assertRequest($customer, 'POST', '/customers');
        $this->assertRequest($plan, 'GET', '/plans/plan_1');
        $this->assertRequest($list, 'GET', '/webhooks');
        $this->assertRequest($create, 'POST', '/webhooks');
        $this->assertSame(['name' => 'Ana', 'email' => 'ana@example.com', 'phone' => '5555555555'], $this->body($customer));
        $this->assertSame(['url' => 'https://shop.example/module/conekta/notification'], $this->body($create));
    }

    private function hostedCheckoutOrderDetails(): array
    {
        return [
            'currency' => 'MXN',
            'line_items' => [['name' => 'Box', 'unit_price' => 16990, 'quantity' => 1]],
            'customer_info' => ['customer_id' => 'cus_1'],
            'discount_lines' => [],
            'shipping_lines' => [['amount' => 0, 'tracking_number' => '', 'carrier' => 'Carrier', 'method' => 'Delivery']],
            'shipping_contact' => ['receiver' => 'Ana', 'phone' => '5555555555', 'address' => ['street1' => 'Calle 1', 'postal_code' => '06100', 'city' => 'CDMX', 'state' => 'CDMX', 'country' => 'MX']],
            'tax_lines' => [],
            'metadata' => ['plugin' => 'Prestashop', 'plugin_version' => '8.1.7', 'reference_id' => 2],
            'checkout' => [
                'type' => 'HostedPayment',
                'redirection_time' => 10,
                'allowed_payment_methods' => ['bank_transfer', 'cash', 'card'],
                'failure_url' => 'https://shop.example/module/conekta/notification',
                'success_url' => 'https://shop.example/module/conekta/notification',
                'monthly_installments_enabled' => true,
                'monthly_installments_options' => [3, 6],
                'expires_at' => 1893456000,
            ],
        ];
    }

    private function assertRequest(RequestInterface $request, string $method, string $path): void
    {
        $this->assertSame($method, $request->getMethod());
        $this->assertSame($path, $request->getUri()->getPath());
        $this->assertSame(self::API_VERSION_ACCEPT, $request->getHeaderLine('Accept'));
        $this->assertSame('Bearer key_test', $request->getHeaderLine('Authorization'));
    }

    private function body(RequestInterface $request): array
    {
        return json_decode((string) $request->getBody(), true);
    }
}
