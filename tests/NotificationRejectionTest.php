<?php

class NotificationRejectionTest extends WebhookTestCase
{
    public function testRejectsInvalidJson(): void
    {
        $this->expectNoApiCall();

        $response = $this->sendRaw('not json');

        $this->assertFalse($response['success']);
        $this->assertSame(self::INITIAL_STATE, $this->orderState());
    }

    public function testRejectsUnknownEventType(): void
    {
        $this->expectNoApiCall();

        $response = $this->send($this->event('charge.paid', self::CONEKTA_ORDER_ID));

        $this->assertFalse($response['success']);
        $this->assertSame(self::INITIAL_STATE, $this->orderState());
    }

    public function testRejectsEventWithoutObjectId(): void
    {
        $this->expectNoApiCall();

        $response = $this->send([
            'type' => 'order.paid',
            'data' => ['object' => ['metadata' => ['reference_id' => (string) self::CART_ID]]],
        ]);

        $this->assertFalse($response['success']);
        $this->assertSame(self::INITIAL_STATE, $this->orderState());
    }

    public function testRejectsNonStringObjectId(): void
    {
        $this->expectNoApiCall();

        $response = $this->send($this->event('order.paid', ['ord_x']));

        $this->assertFalse($response['success']);
    }

    public function testRejectsNonStringEventType(): void
    {
        $this->expectNoApiCall();

        $response = $this->send(['type' => ['order.paid'], 'data' => ['object' => ['id' => self::CONEKTA_ORDER_ID]]]);

        $this->assertFalse($response['success']);
    }

    public function testRejectsForgedPaidEventUsingOnlyBodyData(): void
    {
        $this->expectNoApiCall();

        $response = $this->send([
            'type' => 'order.paid',
            'data' => ['object' => [
                'id' => 'ord_forged',
                'metadata' => ['reference_id' => (string) self::CART_ID],
                'currency' => self::CURRENCY,
                'amount' => self::AMOUNT,
            ]],
        ]);

        $this->assertFalse($response['success']);
        $this->assertSame(self::INITIAL_STATE, $this->orderState());
        $this->assertSame(0, $this->newHistoryCount());
    }

    public function testRejectsIdWithInvalidFormat(): void
    {
        $this->expectNoApiCall();

        $response = $this->send($this->event('order.paid', 'chr_' . substr(self::CONEKTA_ORDER_ID, 4)));

        $this->assertFalse($response['success']);
    }

    /**
     * @dataProvider sqlInjectionPayloads
     */
    public function testSqlInjectionInObjectIdDoesNotReachTheDatabase(string $type, string $payload): void
    {
        $this->expectNoApiCall();
        $statesBefore = $this->allOrderStates();
        $start = microtime(true);

        $response = $this->send($this->event($type, $payload));

        $this->assertFalse($response['success']);
        $this->assertLessThan(1.0, microtime(true) - $start);
        $this->assertSame($statesBefore, $this->allOrderStates());
    }

    public function sqlInjectionPayloads(): array
    {
        return [
            'time based' => ['order.paid', "ord_x' OR SLEEP(2)-- "],
            'mass update' => ['order.canceled', "0' UNION SELECT '1 OR 1=1"],
            'quote only' => ['order.refunded', "ord_x'"],
            'stacked' => ['order.expired', "ord_x'; UPDATE ps_orders SET current_state=6; -- "],
        ];
    }

    public function testIgnoresReferenceIdInjectionFromBody(): void
    {
        $this->expectNoApiCall();
        $statesBefore = $this->allOrderStates();

        $response = $this->send([
            'type' => 'order.canceled',
            'data' => ['object' => [
                'id' => 'ord_unknown',
                'metadata' => ['reference_id' => "0' UNION SELECT '1 OR 1=1"],
            ]],
        ]);

        $this->assertFalse($response['success']);
        $this->assertSame($statesBefore, $this->allOrderStates());
    }

    public function testRejectsTransactionWhoseOrderBelongsToAnotherCart(): void
    {
        $this->expectNoApiCall();
        $this->execute('UPDATE ' . _DB_PREFIX_ . "conekta_transaction SET id_cart = 999 WHERE id_conekta_order = '" . self::CONEKTA_ORDER_ID . "'");

        $response = $this->send($this->event('order.paid', self::CONEKTA_ORDER_ID));

        $this->assertFalse($response['success']);
        $this->assertSame(self::INITIAL_STATE, $this->orderState());
    }

    public function testResponseDoesNotExposeOrderId(): void
    {
        $this->apiReturns($this->conektaOrder(['payment_status' => 'canceled']));

        $response = $this->send($this->event('order.canceled', self::CONEKTA_ORDER_ID));

        $this->assertTrue($response['success']);
        $this->assertArrayNotHasKey('orderID', $response);
    }
}
