<?php

use Conekta\Api\OrdersApi;
use Conekta\Api\PlansApi;
use Conekta\Model\OrderResponse;
use Conekta\ObjectSerializer;
use PHPUnit\Framework\TestCase;

abstract class WebhookTestCase extends TestCase
{
    protected const ORDER_ID = 2;

    protected const CART_ID = 2;

    protected const CONEKTA_ORDER_ID = 'ord_2tUigJ8DgBhbp6w5D';

    protected const AMOUNT = 16990;

    protected const CURRENCY = 'EUR';

    protected const INITIAL_STATE = 1;

    protected $ordersApi;

    protected $plansApi;

    protected $controller;

    protected $initialHistoryId;

    protected function setUp(): void
    {
        Cache::clean('*');
        Context::getContext()->currency = new Currency((int) Configuration::get('PS_CURRENCY_DEFAULT'));

        $this->ordersApi = $this->createMock(OrdersApi::class);
        $this->plansApi = $this->createMock(PlansApi::class);
        $ordersApi = $this->ordersApi;

        $module = new class($ordersApi) {
            private $ordersApi;

            public function __construct($ordersApi)
            {
                $this->ordersApi = $ordersApi;
            }

            public function getApiOrderInstance()
            {
                return $this->ordersApi;
            }

            public function getConektaApiKey(): string
            {
                return 'key_test';
            }
        };

        $this->controller = new TestableNotificationController($module, $this->plansApi);

        $this->execute('UPDATE ' . _DB_PREFIX_ . 'orders SET current_state = ' . self::INITIAL_STATE . ' WHERE id_order IN (2, 4)');
        $this->execute('DELETE FROM ' . _DB_PREFIX_ . 'conekta_transaction');
        $this->execute(
            'INSERT INTO ' . _DB_PREFIX_ . 'conekta_transaction '
            . '(type, id_cart, id_order, id_conekta_order, id_transaction, amount, status, currency, mode, date_add, reference, barcode, captured) '
            . "VALUES ('payment', " . self::CART_ID . ', ' . self::ORDER_ID . ", '" . self::CONEKTA_ORDER_ID . "', 'chr_test', 169.9, 'unpaid', 'EUR', 'test', NOW(), '', '', 1)"
        );
        $this->initialHistoryId = (int) Db::getInstance()->getValue('SELECT MAX(id_order_history) FROM ' . _DB_PREFIX_ . 'order_history');
    }

    protected function execute(string $sql): void
    {
        if (!Db::getInstance()->execute($sql)) {
            throw new RuntimeException(Db::getInstance()->getMsgError());
        }
    }

    protected function send(array $payload): array
    {
        $this->controller->body = json_encode($payload);

        return $this->controller->postProcess();
    }

    protected function sendRaw(string $body): array
    {
        $this->controller->body = $body;

        return $this->controller->postProcess();
    }

    protected function event(string $type, $objectId): array
    {
        return ['type' => $type, 'data' => ['object' => ['id' => $objectId]]];
    }

    protected function conektaOrder(array $overrides = []): OrderResponse
    {
        $order = array_merge([
            'id' => self::CONEKTA_ORDER_ID,
            'object' => 'order',
            'payment_status' => 'paid',
            'amount' => self::AMOUNT,
            'currency' => self::CURRENCY,
            'metadata' => ['reference_id' => (string) self::CART_ID],
        ], $overrides);

        return ObjectSerializer::deserialize(json_decode(json_encode($order)), OrderResponse::class);
    }

    protected function chargesWithPaymentObject(string $object): array
    {
        return [
            'object' => 'list',
            'data' => [
                [
                    'id' => 'chr_test',
                    'object' => 'charge',
                    'payment_method' => ['object' => $object, 'type' => $object === 'bank_transfer_payment' ? 'spei' : 'cash'],
                ],
            ],
        ];
    }

    protected function orderState(int $orderId = self::ORDER_ID): int
    {
        return (int) Db::getInstance()->getValue(
            'SELECT current_state FROM ' . _DB_PREFIX_ . 'orders WHERE id_order = ' . $orderId
        );
    }

    protected function allOrderStates(): array
    {
        return array_column(
            Db::getInstance()->executeS('SELECT id_order, current_state FROM ' . _DB_PREFIX_ . 'orders ORDER BY id_order'),
            'current_state',
            'id_order'
        );
    }

    protected function newHistoryCount(): int
    {
        return (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM ' . _DB_PREFIX_ . 'order_history WHERE id_order_history > ' . $this->initialHistoryId
        );
    }

    protected function transactionStatus(): string
    {
        return (string) Db::getInstance()->getValue(
            'SELECT status FROM ' . _DB_PREFIX_ . "conekta_transaction WHERE id_conekta_order = '" . self::CONEKTA_ORDER_ID . "'"
        );
    }

    protected function expectNoApiCall(): void
    {
        $this->ordersApi->expects($this->never())->method('getOrderById');
    }

    protected function apiReturns(OrderResponse $order): void
    {
        $this->ordersApi->expects($this->once())
            ->method('getOrderById')
            ->with(self::CONEKTA_ORDER_ID)
            ->willReturn($order);
    }
}
