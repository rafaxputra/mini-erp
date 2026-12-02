<?php

use App\Libraries\StockService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;

/**
 * @internal
 */
final class ErpDatabaseFlowTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $dbConfig = config('Database');
        $dbConfig->tests = $dbConfig->default;
    }

    public function testProductStockMatchesStockMovements(): void
    {
        $db = Database::connect('default');
        $products = $db->table('products')->select('id, code, stock_qty')->get()->getResultArray();
        $this->assertNotEmpty($products, 'Tabel products harus berisi data.');

        $stockSvc = new StockService();
        foreach ($products as $p) {
            $fromMov = $stockSvc->stockFromMovements((int) $p['id']);
            $this->assertSame(
                (int) $p['stock_qty'],
                $fromMov,
                "Selisih stok pada produk {$p['code']}"
            );
        }
    }

    public function testDeliverStockPreventsNegativeStock(): void
    {
        $db = Database::connect('default');
        $prod = $db->table('products')->orderBy('id', 'ASC')->get()->getRowArray();
        $this->assertNotNull($prod);

        $stockSvc = new StockService();
        $whId = $stockSvc->defaultWarehouseId();
        $avail = $stockSvc->stockInWarehouse((int) $prod['id'], $whId);

        $this->expectException(RuntimeException::class);
        $stockSvc->deliverStock((int) $prod['id'], $avail + 99999, 'TEST_DO', 0, 1, 'Test over-deliver', $whId);
    }

    public function testUnauthenticatedUserRedirectedToLogin(): void
    {
        $result = $this->get('/dashboard');
        $result->assertRedirectTo('/auth/login');
    }

    public function testRbacBlocksPurchasingFromCreatingProduct(): void
    {
        $result = $this->withSession([
            'user_id' => 2,
            'user_name' => 'Budi Santoso',
            'user_role' => 'purchasing',
        ])->get('/products/create');

        $result->assertRedirectTo('/products');
    }

    public function testRbacBlocksSalesFromCreatingCustomer(): void
    {
        $result = $this->withSession([
            'user_id' => 4,
            'user_name' => 'Siti Aminah',
            'user_role' => 'sales',
        ])->get('/customers/create');

        $result->assertRedirectTo('/customers');
    }

    public function testRbacBlocksGudangFromPoPreviewAndAuditLogs(): void
    {
        $gudangSession = [
            'user_id' => 3,
            'user_name' => 'Agus Prasetyo',
            'user_role' => 'gudang',
        ];

        $preview = $this->withSession($gudangSession)->get('/dashboard/po-preview/1');
        $preview->assertStatus(403);

        $audit = $this->withSession($gudangSession)->get('/audit-logs');
        $audit->assertRedirectTo('/dashboard');
    }
}
