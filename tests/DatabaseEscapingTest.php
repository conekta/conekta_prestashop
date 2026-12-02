<?php

use PHPUnit\Framework\TestCase;

class DatabaseEscapingTest extends TestCase
{
    private const MALICIOUS = "x' OR '1'='1";

    protected function setUp(): void
    {
        Db::getInstance()->execute(
            'CREATE TABLE IF NOT EXISTS ' . _DB_PREFIX_ . 'conekta_product_data '
            . '(id int AUTO_INCREMENT PRIMARY KEY, id_product int, product_attribute varchar(255), product_value varchar(255))'
        );
        Db::getInstance()->execute('DELETE FROM ' . _DB_PREFIX_ . 'conekta_product_data');
        Db::getInstance()->execute('DELETE FROM ' . _DB_PREFIX_ . "conekta_metadata WHERE id_user = 900");
        Db::getInstance()->execute('DELETE FROM ' . _DB_PREFIX_ . "conekta_order_checkout WHERE id_user = 900");
        Db::getInstance()->execute('DELETE FROM ' . _DB_PREFIX_ . 'conekta_transaction');
    }

    public function testProductDataLookupDoesNotMatchEverythingWithInjectedValue(): void
    {
        Database::updateConektaProductData(1, 'subscription_plan', 'plan_a');
        Database::updateConektaProductData(2, 'subscription_plan', 'plan_b');

        $this->assertSame([], Database::getProductIdProductData(self::MALICIOUS));
        $this->assertCount(1, Database::getProductIdProductData('plan_a'));
    }

    public function testProductDataStoresQuotedValuesLiterally(): void
    {
        Database::updateConektaProductData(1, 'subscription_plan', self::MALICIOUS);

        $this->assertSame(self::MALICIOUS, Database::getIdPlan(1));
        $this->assertCount(1, Database::getProductIdProductData(self::MALICIOUS));
    }

    public function testProductIdIsCastToInteger(): void
    {
        Database::updateConektaProductData(1, 'is_subscription', 'true');

        $this->assertFalse(Database::isProductSubscription("0' OR '1'='1"));
        $this->assertTrue(Database::isProductSubscription(1));
    }

    public function testMetadataStoresQuotedValuesLiterally(): void
    {
        Database::updateConektaMetadata(900, 'test', 'conekta_customer_id', self::MALICIOUS);
        Database::updateConektaMetadata(900, 'test', 'conekta_customer_id', self::MALICIOUS . '2');

        $row = Database::getConektaMetadata(900, 'test', 'conekta_customer_id');

        $this->assertSame(self::MALICIOUS . '2', $row['meta_value']);
        $this->assertEmpty(Database::getConektaMetadata(900, 'test', self::MALICIOUS));
    }

    public function testConektaOrderCheckoutStoresQuotedValuesLiterally(): void
    {
        Database::updateConektaOrder(900, 55, 'test', self::MALICIOUS, 'unpaid');

        $row = Database::getConektaOrder(900, 'test', 55);

        $this->assertSame(self::MALICIOUS, $row['id_conekta_order']);
        $this->assertEmpty(Database::getConektaOrder(900, self::MALICIOUS, 55));
    }

    public function testOrderByReferenceIdCastsToInteger(): void
    {
        $this->assertFalse(Database::getOrderByReferenceId("0' UNION SELECT '1 OR 1=1"));
        $this->assertEquals(2, Database::getOrderByReferenceId('2')['id_order']);
    }

    public function testTransactionLookupByConektaOrderId(): void
    {
        Db::getInstance()->execute(
            'INSERT INTO ' . _DB_PREFIX_ . 'conekta_transaction '
            . '(type, id_cart, id_order, id_conekta_order, id_transaction, amount, status, currency, mode, date_add, reference, barcode, captured) '
            . "VALUES ('payment', 2, 2, 'ord_abc', 'chr_abc', 1, 'unpaid', 'EUR', 'test', NOW(), '', '', 1)"
        );

        $this->assertEquals(['id_order' => 2, 'id_cart' => 2], Database::getTransactionByConektaOrderId('ord_abc'));
        $this->assertFalse(Database::getTransactionByConektaOrderId("ord_abc' OR '1'='1"));
    }
}
