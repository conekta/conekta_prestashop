<?php

use Conekta\ApiException;

class NotificationOrderEventsTest extends WebhookTestCase
{
    public function testPaidEventConfirmedByApiMarksOrderAsPaid(): void
    {
        $this->apiReturns($this->conektaOrder());

        $response = $this->send($this->event('order.paid', self::CONEKTA_ORDER_ID));

        $this->assertTrue($response['success']);
        $this->assertSame((int) Configuration::get('PS_OS_PAYMENT'), $this->orderState());
        $this->assertSame(1, $this->newHistoryCount());
        $this->assertSame('paid', $this->transactionStatus());
    }

    public function testPaidEventIgnoresBodyFieldsAndUsesApiData(): void
    {
        $this->apiReturns($this->conektaOrder(['payment_status' => 'pending_payment']));

        $response = $this->send([
            'type' => 'order.paid',
            'data' => ['object' => [
                'id' => self::CONEKTA_ORDER_ID,
                'payment_status' => 'paid',
                'amount' => self::AMOUNT,
                'currency' => self::CURRENCY,
                'metadata' => ['reference_id' => (string) self::CART_ID],
            ]],
        ]);

        $this->assertFalse($response['success']);
        $this->assertSame(self::INITIAL_STATE, $this->orderState());
    }

    /**
     * @dataProvider mismatchedOrders
     */
    public function testPaidEventIsRejectedWhenApiOrderDoesNotMatch(array $overrides): void
    {
        $this->apiReturns($this->conektaOrder($overrides));

        $response = $this->send($this->event('order.paid', self::CONEKTA_ORDER_ID));

        $this->assertFalse($response['success']);
        $this->assertSame(self::INITIAL_STATE, $this->orderState());
        $this->assertSame(0, $this->newHistoryCount());
        $this->assertSame('unpaid', $this->transactionStatus());
    }

    public function mismatchedOrders(): array
    {
        return [
            'not paid' => [['payment_status' => 'pending_payment']],
            'declined' => [['payment_status' => 'declined']],
            'lower amount' => [['amount' => 100]],
            'higher amount' => [['amount' => 16991]],
            'other currency' => [['currency' => 'MXN']],
            'other cart' => [['metadata' => ['reference_id' => '999']]],
            'without reference' => [['metadata' => []]],
            'other conekta order' => [['id' => 'ord_other']],
        ];
    }

    public function testPaidEventForAlreadyPaidOrderSkipsApiAndHistory(): void
    {
        $this->expectNoApiCall();
        $this->execute('UPDATE ' . _DB_PREFIX_ . 'orders SET current_state = ' . (int) Configuration::get('PS_OS_PAYMENT') . ' WHERE id_order = ' . self::ORDER_ID);

        $response = $this->send($this->event('order.paid', self::CONEKTA_ORDER_ID));

        $this->assertTrue($response['success']);
        $this->assertSame(0, $this->newHistoryCount());
    }

    public function testApiFailureReturnsErrorAndKeepsOrder(): void
    {
        $this->ordersApi->expects($this->once())
            ->method('getOrderById')
            ->willThrowException(new ApiException('timeout', 0));

        $response = $this->send($this->event('order.paid', self::CONEKTA_ORDER_ID));

        $this->assertFalse($response['success']);
        $this->assertSame('No fue posible validar el evento con Conekta', $response['message']);
        $this->assertSame(self::INITIAL_STATE, $this->orderState());
    }

    /**
     * @dataProvider cancelStatuses
     */
    public function testCancelAndExpireEventsConfirmedByApiCancelOrder(string $event, string $status): void
    {
        $this->apiReturns($this->conektaOrder(['payment_status' => $status]));

        $response = $this->send($this->event($event, self::CONEKTA_ORDER_ID));

        $this->assertTrue($response['success']);
        $this->assertSame(ConektaNotificationModuleFrontController::ORDER_CANCELED, $this->orderState());
    }

    public function cancelStatuses(): array
    {
        return [
            'canceled' => ['order.canceled', 'canceled'],
            'voided' => ['order.canceled', 'voided'],
            'expired' => ['order.expired', 'expired'],
        ];
    }

    public function testCancelEventForPaidOrderIsRejected(): void
    {
        $this->apiReturns($this->conektaOrder(['payment_status' => 'paid']));

        $response = $this->send($this->event('order.canceled', self::CONEKTA_ORDER_ID));

        $this->assertFalse($response['success']);
        $this->assertSame(self::INITIAL_STATE, $this->orderState());
    }

    public function testCancelEventOnlyTouchesTheMatchedOrder(): void
    {
        $this->apiReturns($this->conektaOrder(['payment_status' => 'canceled']));
        $statesBefore = $this->allOrderStates();

        $this->send($this->event('order.canceled', self::CONEKTA_ORDER_ID));

        $statesAfter = $this->allOrderStates();
        unset($statesBefore[self::ORDER_ID], $statesAfter[self::ORDER_ID]);
        $this->assertSame($statesBefore, $statesAfter);
    }

    public function testRefundEventConfirmedByApiRefundsOrder(): void
    {
        $this->apiReturns($this->conektaOrder(['payment_status' => 'refunded']));

        $response = $this->send($this->event('order.refunded', self::CONEKTA_ORDER_ID));

        $this->assertTrue($response['success']);
        $this->assertSame(ConektaNotificationModuleFrontController::ORDER_REFUNDED, $this->orderState());
    }

    public function testPartialRefundDoesNotRefundOrder(): void
    {
        $this->apiReturns($this->conektaOrder(['payment_status' => 'partially_refunded']));

        $response = $this->send($this->event('order.refunded', self::CONEKTA_ORDER_ID));

        $this->assertFalse($response['success']);
        $this->assertSame(self::INITIAL_STATE, $this->orderState());
    }

    public function testPendingPaymentForCashSetsWaitingCashState(): void
    {
        $this->apiReturns($this->conektaOrder([
            'payment_status' => 'pending_payment',
            'charges' => $this->chargesWithPaymentObject('cash_payment'),
        ]));

        $response = $this->send($this->event('order.pending_payment', self::CONEKTA_ORDER_ID));

        $this->assertTrue($response['success']);
        $this->assertSame((int) Configuration::get('waiting_cash_payment'), $this->orderState());
    }

    public function testPendingPaymentForSpeiSetsWaitingSpeiState(): void
    {
        $this->apiReturns($this->conektaOrder([
            'payment_status' => 'pending_payment',
            'charges' => $this->chargesWithPaymentObject('bank_transfer_payment'),
        ]));

        $response = $this->send($this->event('order.pending_payment', self::CONEKTA_ORDER_ID));

        $this->assertTrue($response['success']);
        $this->assertSame((int) Configuration::get('waiting_spei_payment'), $this->orderState());
    }

    public function testPendingPaymentWithoutChargesDefaultsToCashState(): void
    {
        $this->apiReturns($this->conektaOrder(['payment_status' => 'pending_payment']));

        $response = $this->send($this->event('order.pending_payment', self::CONEKTA_ORDER_ID));

        $this->assertTrue($response['success']);
        $this->assertSame((int) Configuration::get('waiting_cash_payment'), $this->orderState());
    }

    public function testPaidEventAcceptsApiVersion230NullFields(): void
    {
        $this->apiReturns($this->conektaOrder($this->apiVersion230NullFields()));

        $response = $this->send($this->event('order.paid', self::CONEKTA_ORDER_ID));

        $this->assertTrue($response['success']);
        $this->assertSame((int) Configuration::get('PS_OS_PAYMENT'), $this->orderState());
        $this->assertSame('paid', $this->transactionStatus());
    }

    public function testPendingPaymentWithNullChargesDefaultsToCashState(): void
    {
        $this->apiReturns($this->conektaOrder(['payment_status' => 'pending_payment'] + $this->apiVersion230NullFields()));

        $response = $this->send($this->event('order.pending_payment', self::CONEKTA_ORDER_ID));

        $this->assertTrue($response['success']);
        $this->assertSame((int) Configuration::get('waiting_cash_payment'), $this->orderState());
    }

    public function testCanceledEventAcceptsApiVersion230NullFields(): void
    {
        $this->apiReturns($this->conektaOrder(['payment_status' => 'canceled'] + $this->apiVersion230NullFields()));

        $response = $this->send($this->event('order.canceled', self::CONEKTA_ORDER_ID));

        $this->assertTrue($response['success']);
        $this->assertSame(ConektaNotificationModuleFrontController::ORDER_CANCELED, $this->orderState());
    }

    private function apiVersion230NullFields(): array
    {
        return [
            'charges' => null,
            'discount_lines' => null,
            'shipping_lines' => null,
            'tax_lines' => null,
            'shipping_contact' => null,
            'checkout' => null,
            'next_action' => null,
            'external_reference' => null,
            'is_refundable' => false,
            'processing_mode' => null,
        ];
    }
}
