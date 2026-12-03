<?php
namespace App\Controllers;
use App\Libraries\StockService;
use App\Models\ProductModel;
use App\Models\WarehouseModel;
class Inventory extends BaseController
{
    public function index()
    {
        if ($r = $this->requireRole(['gudang', 'purchasing', 'sales', 'manajemen'], '/dashboard', 'Peran Anda tidak diizinkan melihat Stok Produk.')) return $r;
        $db = \Config\Database::connect();
        $q = trim((string) ($this->request->getGet('q') ?? ''));
        $warehouseId = (int) ($this->request->getGet('warehouse_id') ?? 0);
        $categoryId = (int) ($this->request->getGet('category_id') ?? 0);
        $stockStatus = trim((string) ($this->request->getGet('stock_status') ?? ''));

        $warehouses = (new WarehouseModel())->orderBy('id', 'ASC')->findAll();
        $categories = (new \App\Models\CategoryModel())->orderBy('name', 'ASC')->findAll();

        $builder = $db->table('products p')->select('p.*, c.name AS category_name')->join('categories c', 'c.id = p.category_id');
        if ($q !== '') {
            $builder->groupStart()
                ->like('p.name', $q, 'both', null, true)
                ->orLike('p.code', $q, 'both', null, true)
                ->orLike('c.name', $q, 'both', null, true)
            ->groupEnd();
        }
        if ($categoryId > 0) {
            $builder->where('p.category_id', $categoryId);
        }
        $items = $builder->orderBy('p.code', 'ASC')->get()->getResultArray();

        // Saldo terkini per (product_id, warehouse_id) dari mutasi stok terakhir
        $stockRows = $db->query('SELECT DISTINCT ON (warehouse_id, product_id) warehouse_id, product_id, qty_after FROM stock_movements ORDER BY warehouse_id, product_id, created_at DESC, id DESC')->getResultArray();
        $stocksMap = [];
        foreach ($stockRows as $sr) {
            $stocksMap[(int) $sr['product_id']][(int) $sr['warehouse_id']] = (int) $sr['qty_after'];
        }

        // Filter berdasarkan Status Stok (Aman / Menipis / Habis)
        if ($stockStatus !== '') {
            $items = array_values(array_filter($items, function ($it) use ($warehouseId, $stocksMap, $stockStatus) {
                $qty = $warehouseId > 0 ? ($stocksMap[$it['id']][$warehouseId] ?? 0) : (int) $it['stock_qty'];
                $min = (int) $it['min_stock'];
                if ($stockStatus === 'out') {
                    return $qty <= 0;
                }
                if ($stockStatus === 'low') {
                    return $qty > 0 && $qty <= $min;
                }
                if ($stockStatus === 'safe') {
                    return $qty > $min;
                }
                return true;
            }));
        }

        $total = 0;
        foreach ($items as $it) {
            $qty = $warehouseId > 0 ? ($stocksMap[$it['id']][$warehouseId] ?? 0) : (int) $it['stock_qty'];
            $total += $qty * (float) $it['purchase_price'];
        }

        return view('inventory/index', [
            'title' => 'Stok Produk',
            'items' => $items,
            'totalValue' => $total,
            'q' => $q,
            'warehouses' => $warehouses,
            'warehouseId' => $warehouseId,
            'categories' => $categories,
            'categoryId' => $categoryId,
            'stockStatus' => $stockStatus,
            'stocksMap' => $stocksMap,
        ]);
    }
    public function movements()
    {
        if ($r = $this->requireRole(['gudang', 'purchasing', 'sales', 'manajemen'], '/inventory', 'Peran Anda tidak diizinkan melihat Riwayat/Mutasi Stok.')) return $r;
        $db = \Config\Database::connect();
        $q = trim((string) ($this->request->getGet('q') ?? ''));
        $productId = (int) ($this->request->getGet('product_id') ?? 0);
        $warehouseId = (int) ($this->request->getGet('warehouse_id') ?? 0);
        $movementType = strtoupper(trim((string) ($this->request->getGet('movement_type') ?? '')));
        $sort = strtoupper(trim((string) ($this->request->getGet('sort') ?? 'DESC')));
        if (! in_array($sort, ['ASC', 'DESC'], true)) {
            $sort = 'DESC';
        }

        $hasAnyGet = $this->request->getGet('start_date') !== null || $this->request->getGet('end_date') !== null || $this->request->getGet('q') !== null || $this->request->getGet('product_id') !== null || $this->request->getGet('warehouse_id') !== null || $this->request->getGet('movement_type') !== null || $this->request->getGet('sort') !== null;
        $start = trim((string) ($this->request->getGet('start_date') ?? ''));
        $end = trim((string) ($this->request->getGet('end_date') ?? ''));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) $start = '';
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) $end = '';
        $effectiveStart = $start !== '' ? $start : ($hasAnyGet ? date('Y-m-d', strtotime('-1 month')) : '');

        $openingRows = [];
        if ($effectiveStart !== '') {
            $openSql = 'SELECT sub.warehouse_id, sub.warehouse_name, COALESCE(SUM(sub.qty_after), 0) AS total_opening
                        FROM (
                            SELECT DISTINCT ON (sm.warehouse_id, sm.product_id) sm.warehouse_id, w.name AS warehouse_name, sm.qty_after
                            FROM stock_movements sm
                            JOIN products p ON p.id = sm.product_id
                            JOIN warehouses w ON w.id = sm.warehouse_id
                            WHERE DATE(sm.created_at) < ?';
            $openParams = [$effectiveStart];
            if ($q !== '') {
                $openSql .= ' AND (p.code ILIKE ? OR p.name ILIKE ?)';
                $like = '%' . $q . '%';
                $openParams[] = $like;
                $openParams[] = $like;
            }
            if ($productId > 0) {
                $openSql .= ' AND sm.product_id = ?';
                $openParams[] = $productId;
            }
            if ($warehouseId > 0) {
                $openSql .= ' AND sm.warehouse_id = ?';
                $openParams[] = $warehouseId;
            }
            $openSql .= ' ORDER BY sm.warehouse_id, sm.product_id, sm.created_at DESC, sm.id DESC
                        ) sub
                        GROUP BY sub.warehouse_id, sub.warehouse_name
                        ORDER BY sub.warehouse_id ASC';
            $openingRows = $db->query($openSql, $openParams)->getResultArray();
            if (empty($openingRows) && $warehouseId > 0) {
                $whRow = (new WarehouseModel())->find($warehouseId);
                $openingRows[] = [
                    'warehouse_id' => $warehouseId,
                    'warehouse_name' => $whRow['name'] ?? 'Gudang #' . $warehouseId,
                    'total_opening' => 0,
                ];
            }
        }

        $builder = $db->table('stock_movements sm')
            ->select('sm.*, p.code, p.name AS product_name, u.name AS user_name, w.name AS warehouse_name, gr_ref.purchase_order_id AS ref_po_id, gr_ref.gr_number AS ref_gr_number, so_ref.so_number AS ref_so_number')
            ->join('products p', 'p.id = sm.product_id')
            ->join('users u', 'u.id = sm.created_by')
            ->join('warehouses w', 'w.id = sm.warehouse_id')
            ->join('goods_receipts gr_ref', "gr_ref.id = sm.reference_id AND sm.reference_type = 'PURCHASE_RECEIPT'", 'left')
            ->join('sales_orders so_ref', "so_ref.id = sm.reference_id AND sm.reference_type = 'SALES_ORDER'", 'left');

        if ($q !== '') {
            $builder->groupStart()
                ->like('p.code', $q, 'both', null, true)
                ->orLike('p.name', $q, 'both', null, true)
                ->groupEnd();
        }
        if ($productId > 0) $builder->where('sm.product_id', $productId);
        if ($warehouseId > 0) $builder->where('sm.warehouse_id', $warehouseId);
        if (in_array($movementType, ['IN', 'OUT', 'ADJUSTMENT'], true)) $builder->where('sm.movement_type', $movementType);
        if ($effectiveStart !== '') $builder->where('DATE(sm.created_at) >=', $effectiveStart);
        if ($end !== '') $builder->where('DATE(sm.created_at) <=', $end);

        $items = $builder->orderBy('sm.created_at', $sort)->orderBy('sm.id', $sort)->limit(200)->get()->getResultArray();
        $warehouses = (new WarehouseModel())->orderBy('id', 'ASC')->findAll();

        return view('inventory/movements', [
            'title' => 'Riwayat Stok',
            'items' => $items,
            'products' => (new ProductModel())->orderBy('code', 'ASC')->findAll(),
            'warehouses' => $warehouses,
            'q' => $q,
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'movement_type' => $movementType,
            'sort' => $sort,
            'start_date' => $start,
            'effective_start_date' => $effectiveStart,
            'end_date' => $end,
            'openingRows' => $openingRows,
        ]);
    }
}
