<?php

use Conekta\ApiException;
use Conekta\Model\PlanResponse;

class NotificationPlanDeletedTest extends WebhookTestCase
{
    private const PLAN_ID = 'plan_real';

    protected function setUp(): void
    {
        parent::setUp();

        $this->execute(
            'CREATE TABLE IF NOT EXISTS ' . _DB_PREFIX_ . 'conekta_product_data '
            . '(id int AUTO_INCREMENT PRIMARY KEY, id_product int, product_attribute varchar(255), product_value varchar(255))'
        );
        $this->execute('DELETE FROM ' . _DB_PREFIX_ . 'conekta_product_data');
        $this->execute(
            'INSERT INTO ' . _DB_PREFIX_ . 'conekta_product_data (id_product, product_attribute, product_value) '
            . "VALUES (1, 'is_subscription', 'true'), (1, 'subscription_plan', '" . self::PLAN_ID . "')"
        );
    }

    private function productData(): array
    {
        return array_column(
            Db::getInstance()->executeS('SELECT product_attribute, product_value FROM ' . _DB_PREFIX_ . 'conekta_product_data WHERE id_product = 1'),
            'product_value',
            'product_attribute'
        );
    }

    public function testUnknownPlanIsRejectedWithoutApiCall(): void
    {
        $this->plansApi->expects($this->never())->method('getPlan');

        $response = $this->send($this->event('plan.deleted', 'plan_unknown'));

        $this->assertFalse($response['success']);
        $this->assertSame(['is_subscription' => 'true', 'subscription_plan' => self::PLAN_ID], $this->productData());
    }

    public function testSqlInjectionInPlanIdIsRejected(): void
    {
        $this->plansApi->expects($this->never())->method('getPlan');
        $start = microtime(true);

        $response = $this->send($this->event('plan.deleted', "x' OR SLEEP(2)-- "));

        $this->assertFalse($response['success']);
        $this->assertLessThan(1.0, microtime(true) - $start);
    }

    public function testPlanStillActiveInConektaIsNotRemoved(): void
    {
        $this->plansApi->expects($this->once())
            ->method('getPlan')
            ->with(self::PLAN_ID)
            ->willReturn(new PlanResponse(['id' => self::PLAN_ID]));

        $response = $this->send($this->event('plan.deleted', self::PLAN_ID));

        $this->assertFalse($response['success']);
        $this->assertSame(['is_subscription' => 'true', 'subscription_plan' => self::PLAN_ID], $this->productData());
    }

    public function testPlanDeletedInConektaRemovesSubscription(): void
    {
        $this->plansApi->expects($this->once())
            ->method('getPlan')
            ->willThrowException(new ApiException('not found', 404));

        $response = $this->send($this->event('plan.deleted', self::PLAN_ID));

        $this->assertTrue($response['success']);
        $this->assertSame(['is_subscription' => 'false', 'subscription_plan' => ''], $this->productData());
    }

    public function testApiFailureKeepsSubscription(): void
    {
        $this->plansApi->expects($this->once())
            ->method('getPlan')
            ->willThrowException(new ApiException('server error', 500));

        $response = $this->send($this->event('plan.deleted', self::PLAN_ID));

        $this->assertFalse($response['success']);
        $this->assertSame('No fue posible validar el evento con Conekta', $response['message']);
        $this->assertSame(['is_subscription' => 'true', 'subscription_plan' => self::PLAN_ID], $this->productData());
    }
}
