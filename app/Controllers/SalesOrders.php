<?php
namespace App\Controllers;
use App\Models\CustomerModel;
use App\Models\ProductModel;
use App\Models\WarehouseModel;
use App\Models\SalesOrderModel;
class SalesOrders extends BaseController
{
    public function index()
    {
        if ($r = $this->requireRole(['sales', 'manajemen'], '/dashboard', 'Peran Anda tidak diizinkan melihat Pesanan Jual.')) return $r;
        $q = trim((string) ($this->request->getGet('q') ?? ''));
        $status = (string) ($this->request->getGet('status') ?? '');
        $start = (string) ($this->request->getGet('start_date') ?? '');
        $end = (string) ($this->request->getGet('end_date') ?? '');
        $statuses = ['revision', 'confirmed', 'delivered', 'cancelled'];
        if (! in_array($status, $statuses, true)) $status = '';
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) $start = '';
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) $end = '';
        $perPage = $this->resolvePerPage(8);
        $total = count($this->soListBuilder($q, $status, $start, $end)->get()->getResultArray());
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = (int) ($this->request->getGet('page') ?? 1);
        if ($page < 1) $page = 1;
        if ($page > $lastPage) $page = $lastPage;
        $items = $this->soListBuilder($q, $status, $start, $end)->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();

        $db = \Config\Database::connect();
        $statusCounts = [
            'all' => (int) $db->table('sales_orders')->select('so_number')->distinct()->countAllResults(),
            'revision' => (int) $db->table('sales_orders')->where('status', 'revision')->select('so_number')->distinct()->countAllResults(),
            'confirmed' => (int) $db->table('sales_orders')->where('status', 'confirmed')->select('so_number')->distinct()->countAllResults(),
            'delivered' => (int) $db->table('sales_orders')->where('status', 'delivered')->select('so_number')->distinct()->countAllResults(),
            'cancelled' => (int) $db->table('sales_orders')->where('status', 'cancelled')->select('so_number')->distinct()->countAllResults(),
        ];

        return view('sales_orders/index', [
            'title' => 'Pesanan Jual',
            'items' => $items,
            'q' => $q,
            'status' => $status,
            'statuses' => $statuses,
            'start_date' => $start,
            'end_date' => $end,
            'statusCounts' => $statusCounts,
            'pager' => [
                'page' => $page,
                'lastPage' => $lastPage,
                'total' => $total,
                'perPage' => $perPage,
                'from' => $total ? ($page - 1) * $perPage + 1 : 0,
                'to' => min($total, $page * $perPage),
            ],
        ]);
    }
    protected function soListBuilder(string $q, string $status, string $start, string $end)
    {
        $db = \Config\Database::connect();
        $builder = $db->table('sales_orders so')->select('MIN(so.id) AS id, so.so_number, so.customer_id, c.name AS customer_name, MIN(so.order_date) AS order_date, MIN(so.status) AS status, SUM(so.qty * so.unit_price) AS total_amount, MIN(u.name) AS creator_name, MAX(so.created_at) AS created_at')->join('customers c', 'c.id = so.customer_id')->join('users u', 'u.id = so.created_by');
        if ($q !== '') {
            $builder->groupStart()->like('so.so_number', $q, 'both', null, true)->orLike('c.name', $q, 'both', null, true)->groupEnd();
        }
        if ($status !== '') $builder->where('so.status', $status);
        if ($start !== '') $builder->where('so.order_date >=', $start);
        if ($end !== '') $builder->where('so.order_date <=', $end);
        return $builder->groupBy('so.so_number, so.customer_id, c.name')->orderBy('order_date', 'DESC')->orderBy('created_at', 'DESC')->orderBy('so.so_number', 'DESC');
    }
    public function create()
    {
        if ($r = $this->requireRole(['sales'], '/sales-orders', 'Hanya Staff Sales yang bisa membuat Pesanan Jual.')) return $r;
        $db = \Config\Database::connect();
        $stockRows = $db->query('SELECT DISTINCT ON (warehouse_id, product_id) warehouse_id, product_id, qty_after FROM stock_movements ORDER BY warehouse_id, product_id, created_at DESC, id DESC')->getResultArray();
        $warehouseStocks = [];
        foreach ($stockRows as $sr) {
            $warehouseStocks[(int) $sr['warehouse_id']][(int) $sr['product_id']] = (int) $sr['qty_after'];
        }
        return view('sales_orders/create', [
            'title' => 'Buat Pesanan Jual',
            'customers' => (new CustomerModel())->orderBy('name', 'ASC')->findAll(),
            'warehouses' => (new WarehouseModel())->orderBy('name', 'ASC')->findAll(),
            'products' => (new ProductModel())->where('is_active', true)->orderBy('code', 'ASC')->findAll(),
            'warehouseStocks' => $warehouseStocks,
        ]);
    }
    public function store()
    {
        if ($r = $this->requireRole(['sales'], '/sales-orders', 'Hanya Staff Sales yang bisa membuat Pesanan Jual.')) return $r;
        $customerId = (int) $this->request->getPost('customer_id');
        $warehouseId = (int) $this->request->getPost('warehouse_id');
        $orderDate = $this->request->getPost('order_date');
        $productIds = (array) $this->request->getPost('product_id');
        $qtys = (array) $this->request->getPost('qty');
        $prices = (array) $this->request->getPost('unit_price');
        $errors = [];
        if (! $customerId) $errors[] = 'Pelanggan wajib dipilih.';
        $warehouseId = $this->resolveWarehouseId($warehouseId);
        if (! $orderDate) $errors[] = 'Tanggal pesanan wajib diisi.';
        if (empty($productIds)) $errors[] = 'Minimal satu detail produk wajib diisi.';
        if ($errors) {
            return redirect()->back()->withInput()->with('errors', $errors);
        }
        $db = \Config\Database::connect();
        $db->transBegin();
        try {
            $lines = [];
            $seen = [];
            $priceOverrides = [];
            foreach ($productIds as $i => $pid) {
                $pid = (int) $pid;
                $qty = (int) ($qtys[$i] ?? 0);
                $rawPrice = (string) ($prices[$i] ?? '0');
                $price = (float) str_replace(['.', ','], ['', '.'], $rawPrice);
                $row = $i + 1;
                if ($pid <= 0) {
                    throw new \RuntimeException('Baris ' . $row . ': produk wajib dipilih.');
                }
                $prod = (new ProductModel())->find($pid);
                if (! $prod) {
                    throw new \RuntimeException('Baris ' . $row . ': produk tidak ditemukan.');
                }
                $prodName = $prod['name'] . ' (' . $prod['code'] . ')';
                $masterPrice = (float) $prod['selling_price'];
                if ($qty <= 0) {
                    throw new \RuntimeException($prodName . ': jumlah harus lebih dari nol, diisi ' . $qty . '.');
                }
                if ($price < 0) {
                    throw new \RuntimeException($prodName . ': harga jual tidak boleh negatif.');
                }
                if ($price < (float) $prod['purchase_price']) {
                    $minFmt = 'Rp ' . number_format((float) $prod['purchase_price'], 0, ',', '.');
                    $priceFmt = 'Rp ' . number_format($price, 0, ',', '.');
                    throw new \RuntimeException("Harga jual {$prodName} ({$priceFmt}) tidak boleh lebih rendah dari harga belinya ({$minFmt}).");
                }
                if (abs($price - $masterPrice) > 0.01) {
                    $priceOverrides[] = $prod['code'] . ' (' . number_format($masterPrice, 0, ',', '.') . ' -> ' . number_format($price, 0, ',', '.') . ')';
                }
                $stockSvc = new \App\Libraries\StockService();
                $availInWh = $stockSvc->stockInWarehouse($pid, $warehouseId);
                $deductQty = min($qty, max(0, $availInWh));
                $shortageQty = max(0, $qty - $deductQty);
                if (isset($seen[$pid])) {
                    throw new \RuntimeException($prodName . ' hanya boleh sekali dalam satu SO.');
                }
                $seen[$pid] = true;
                $lines[] = [
                    'product_id' => $pid,
                    'qty' => $qty,
                    'unit_price' => $price,
                    'avail_qty' => max(0, $availInWh),
                    'deduct_qty' => $deductQty,
                    'shortage_qty' => $shortageQty,
                ];
            }
            if (empty($lines)) {
                throw new \RuntimeException('Minimal satu detail produk wajib diisi.');
            }
            if (! empty($priceOverrides)) {
                $authCode = (string) $this->request->getPost('manager_auth_code');
                if (! (new \App\Libraries\PriceAuthService())->verifyCode($authCode)) {
                    throw new \RuntimeException('Harga jual diubah dari harga master. Kode otorisasi Manajer wajib diisi dengan benar.');
                }
            }
            $soNumber = $this->nextNumber('sales_orders', 'so_number', 'SO', 1002);
            $firstId = 0;
            $hasShortage = false;
            $stockSvc = new \App\Libraries\StockService();
            foreach ($lines as $line) {
                $id = (new SalesOrderModel())->insert([
                    'so_number' => $soNumber,
                    'customer_id' => $customerId, 'warehouse_id' => $warehouseId, 'product_id' => $line['product_id'],
                    'qty' => $line['qty'], 'unit_price' => $line['unit_price'],
                    'order_date' => $orderDate, 'status' => 'confirmed',
                    'notes' => $this->request->getPost('notes'), 'created_by' => $this->userId(),
                ], true);
                if (! $firstId) $firstId = (int) $id;

                if ($line['deduct_qty'] > 0) {
                    $stockSvc->deliverStock($line['product_id'], $line['deduct_qty'], 'SALES_ORDER', (int) $id, $this->userId(), 'Pesanan Jual ' . $soNumber, $warehouseId);
                }

                if ($line['shortage_qty'] > 0) {
                    $hasShortage = true;
                    $db->table('restock_alerts')->insert([
                        'sales_order_number' => $soNumber,
                        'product_id' => $line['product_id'],
                        'warehouse_id' => $warehouseId,
                        'requested_qty' => $line['qty'],
                        'available_qty' => $line['avail_qty'],
                        'shortage_qty' => $line['shortage_qty'],
                        'status' => 'open',
                        'created_by' => $this->userId(),
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                }
            }
            $db->transCommit();
            $logDesc = 'Membuat & mengonfirmasi SO baru (' . count($lines) . ' item produk).';
            if (! empty($priceOverrides)) {
                $logDesc .= ' Perubahan harga (otorisasi Manajer): ' . implode('; ', $priceOverrides) . '.';
            }
            $this->logActivity('Pesanan Jual (SO)', 'Tambah', $soNumber, $logDesc);
            $msg = $hasShortage
                ? 'Pesanan Jual berhasil dibuat & langsung dikonfirmasi. Stok tersedia berkurang dan notifikasi kekurangan stok telah dikirim ke Staff Purchasing.'
                : 'Pesanan Jual berhasil dibuat & langsung dikonfirmasi. Stok gudang berkurang sesuai jumlah pesanan.';
            return redirect()->to('/sales-orders/show/' . $firstId)->with('success', $msg);
        } catch (\Throwable $e) {
            $db->transRollback();
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }
    protected function soById(int $id): ?array
    {
        $db = \Config\Database::connect();
        $row = $db->table('sales_orders so')->select('so.*, c.name AS customer_name, c.code AS customer_code, u.name AS creator_name, w.name AS warehouse_name')->join('customers c', 'c.id = so.customer_id')->join('users u', 'u.id = so.created_by')->join('warehouses w', 'w.id = so.warehouse_id')->where('so.id', $id)->get()->getRowArray();
        if (! $row) return null;
        $row['total_amount'] = (new SalesOrderModel())->totalAmount($row['so_number']);
        return $row;
    }
    public function show($id)
    {
        if ($r = $this->requireRole(['sales', 'manajemen'], '/dashboard', 'Peran Anda tidak diizinkan melihat Pesanan Jual.')) return $r;
        $so = $this->soById((int) $id);
        if (! $so) return redirect()->to('/sales-orders')->with('error', 'Pesanan Jual tidak ditemukan.');
        $db = \Config\Database::connect();
        $items = $db->table('sales_orders so')->select('so.id, so.product_id, so.qty, so.unit_price, (so.qty * so.unit_price) AS subtotal, p.code, p.name AS product_name, p.unit, p.stock_qty, COALESCE((SELECT SUM(d.qty_delivered) FROM deliveries d WHERE d.sales_order_id = so.id AND d.status <> \'cancelled\'), 0) AS delivered_qty')->join('products p', 'p.id = so.product_id')->where('so.so_number', $so['so_number'])->orderBy('so.id', 'ASC')->get()->getResultArray();
        $deliveries = $db->table('deliveries d')->select('MIN(d.id) AS id, d.delivery_number, MIN(d.delivery_date) AS delivery_date, MIN(d.delivery_time) AS delivery_time, MIN(d.status) AS status, MIN(d.cancel_reason) AS cancel_reason')->whereIn('d.sales_order_id', array_column($items, 'id'))->groupBy('d.delivery_number')->orderBy('delivery_date', 'DESC')->get()->getResultArray();
        return view('sales_orders/show', ['title' => 'Detail Pesanan Jual', 'so' => $so, 'items' => $items, 'deliveries' => $deliveries]);
    }
    public function confirm($id)
    {
        return redirect()->to('/sales-orders/show/' . (int) $id)->with('info', 'Pesanan Jual otomatis berstatus Dikonfirmasi saat dibuat.');
    }
    public function cancel($id)
    {
        if ($r = $this->requireRole(['sales'], '/sales-orders', 'Hanya Staff Sales yang bisa membatalkan Pesanan Jual.')) return $r;
        $so = (new SalesOrderModel())->find((int) $id);
        if (! $so) return redirect()->to('/sales-orders')->with('error', 'Pesanan Jual tidak ditemukan.');
        if ($so['status'] === 'delivered') {
            return redirect()->to('/sales-orders/show/' . $id)->with('error', 'SO yang sudah terkirim penuh tidak bisa dibatalkan.');
        }
        if ($so['status'] === 'cancelled') {
            return redirect()->to('/sales-orders/show/' . $id)->with('error', 'SO sudah dibatalkan.');
        }

        $reason = trim((string) $this->request->getPost('cancel_reason'));
        if ($reason === '') {
            return redirect()->to('/sales-orders/show/' . $id)->with('error', 'Wajib menyertakan alasan pembatalan pesanan.');
        }

        $existingNotes = $so['notes'] ? trim($so['notes']) : '';
        $canceller = session()->get('user_name') ?: 'User';
        $cancelNote = "[Dibatalkan • " . date('d/m/Y H:i') . "] {$reason} (oleh {$canceller})";
        $updatedNotes = $existingNotes !== '' ? $existingNotes . "\n" . $cancelNote : $cancelNote;

        $db = \Config\Database::connect();
        $activeDoCount = $db->table('deliveries d')
            ->join('sales_orders so', 'so.id = d.sales_order_id')
            ->where('so.so_number', $so['so_number'])
            ->where('d.status <>', 'cancelled')
            ->countAllResults();
        if ($activeDoCount > 0) {
            return redirect()->to('/sales-orders/show/' . $id)->with('error', 'Pesanan Jual ini masih memiliki Pengiriman (DO) aktif. Minta Staff Gudang membatalkan DO terlebih dahulu sebelum membatalkan SO.');
        }

        $db->transBegin();
        try {
            $soRows = $db->table('sales_orders')->select('id')->where('so_number', $so['so_number'])->get()->getResultArray();
            $soRowIds = array_column($soRows, 'id');
            if (! empty($soRowIds)) {
                $movements = $db->table('stock_movements')
                    ->where('reference_type', 'SALES_ORDER')
                    ->where('movement_type', 'OUT')
                    ->whereIn('reference_id', $soRowIds)
                    ->get()
                    ->getResultArray();
                $stockSvc = new \App\Libraries\StockService();
                foreach ($movements as $mov) {
                    $stockSvc->receiveStock(
                        (int) $mov['product_id'],
                        (int) $mov['qty'],
                        'CANCEL_SALES_ORDER',
                        (int) $mov['reference_id'],
                        $this->userId(),
                        'Batal SO ' . $so['so_number'],
                        (int) $mov['warehouse_id']
                    );
                }
            }

            $db->table('sales_orders')
                ->where('so_number', $so['so_number'])
                ->where('status <>', 'cancelled')
                ->update([
                    'status' => 'cancelled',
                    'notes' => $updatedNotes,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);

            $db->table('restock_alerts')
                ->where('sales_order_number', $so['so_number'])
                ->where('status', 'open')
                ->update([
                    'status' => 'cancelled',
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            return redirect()->to('/sales-orders/show/' . $id)->with('error', 'Gagal membatalkan Pesanan Jual: ' . $e->getMessage());
        }
        $this->logActivity('Pesanan Jual (SO)', 'Batalkan', $so['so_number'], 'Membatalkan SO dan mengembalikan stok. Alasan: ' . $reason);
        return redirect()->to('/sales-orders/show/' . $id)->with('success', 'Pesanan Jual berhasil dibatalkan dan stok yang telah dialokasikan sudah dikembalikan.');
    }

    public function edit($id)
    {
        if ($r = $this->requireRole(['sales'], '/sales-orders', 'Hanya Staff Sales yang bisa merevisi Pesanan Jual.')) return $r;
        $so = $this->soById((int) $id);
        if (! $so) return redirect()->to('/sales-orders')->with('error', 'Pesanan Jual tidak ditemukan.');
        if (! in_array($so['status'], ['draft', 'confirmed', 'revision'], true)) {
            return redirect()->to('/sales-orders/show/' . $id)->with('error', 'Hanya SO berstatus Draf, Dikonfirmasi, atau Butuh Revisi yang dapat direvisi.');
        }

        $db = \Config\Database::connect();
        $doCount = $db->table('deliveries d')
            ->join('sales_orders so', 'so.id = d.sales_order_id')
            ->where('so.so_number', $so['so_number'])
            ->where('d.status <>', 'cancelled')
            ->countAllResults();
        if ($doCount > 0) {
            return redirect()->to('/sales-orders/show/' . $id)->with('error', 'Pesanan ini sudah memiliki jadwal pengiriman aktif. Minta staf gudang membatalkan pengirimannya dulu sebelum mengubah pesanan.');
        }

        $items = $db->table('sales_orders so')
            ->select('so.id, so.product_id, so.qty, so.unit_price')
            ->where('so.so_number', $so['so_number'])
            ->orderBy('so.id', 'ASC')
            ->get()
            ->getResultArray();

        $stockRows = $db->query('SELECT DISTINCT ON (warehouse_id, product_id) warehouse_id, product_id, qty_after FROM stock_movements ORDER BY warehouse_id, product_id, created_at DESC, id DESC')->getResultArray();
        $warehouseStocks = [];
        foreach ($stockRows as $sr) {
            $warehouseStocks[(int) $sr['warehouse_id']][(int) $sr['product_id']] = (int) $sr['qty_after'];
        }

        // Tambahkan kembali stok yang sudah dialokasikan oleh SO ini ke tampilan stok gudang agar sales melihat kapasitas riil untuk revisi
        $soRowIds = array_column($items, 'id');
        if (! empty($soRowIds)) {
            $allocatedMovements = $db->table('stock_movements')
                ->where('reference_type', 'SALES_ORDER')
                ->where('movement_type', 'OUT')
                ->whereIn('reference_id', $soRowIds)
                ->get()
                ->getResultArray();
            foreach ($allocatedMovements as $mov) {
                $wh = (int) $mov['warehouse_id'];
                $pid = (int) $mov['product_id'];
                $warehouseStocks[$wh][$pid] = ($warehouseStocks[$wh][$pid] ?? 0) + (int) $mov['qty'];
            }
        }

        return view('sales_orders/edit', [
            'title' => 'Revisi Pesanan Jual ' . $so['so_number'],
            'so' => $so,
            'items' => $items,
            'customers' => (new CustomerModel())->orderBy('name', 'ASC')->findAll(),
            'warehouses' => (new WarehouseModel())->orderBy('name', 'ASC')->findAll(),
            'products' => (new ProductModel())->where('is_active', true)->orderBy('code', 'ASC')->findAll(),
            'warehouseStocks' => $warehouseStocks,
        ]);
    }

    public function update($id)
    {
        if ($r = $this->requireRole(['sales'], '/sales-orders', 'Hanya Staff Sales yang bisa merevisi Pesanan Jual.')) return $r;
        $so = (new SalesOrderModel())->find((int) $id);
        if (! $so) return redirect()->to('/sales-orders')->with('error', 'Pesanan Jual tidak ditemukan.');
        if (! in_array($so['status'], ['draft', 'confirmed', 'revision'], true)) {
            return redirect()->to('/sales-orders/show/' . $id)->with('error', 'Hanya SO berstatus Draf, Dikonfirmasi, atau Butuh Revisi yang dapat direvisi.');
        }

        $db = \Config\Database::connect();
        $activeDoCount = $db->table('deliveries d')
            ->join('sales_orders so', 'so.id = d.sales_order_id')
            ->where('so.so_number', $so['so_number'])
            ->where('d.status <>', 'cancelled')
            ->countAllResults();
        if ($activeDoCount > 0) {
            return redirect()->to('/sales-orders/show/' . $id)->with('error', 'Pesanan ini sudah memiliki jadwal pengiriman aktif. Minta staf gudang membatalkan pengirimannya dulu sebelum mengubah pesanan.');
        }

        $customerId = (int) $this->request->getPost('customer_id');
        $warehouseId = $this->resolveWarehouseId((int) $this->request->getPost('warehouse_id'));
        $orderDate = $this->request->getPost('order_date');
        $productIds = (array) $this->request->getPost('product_id');
        $qtys = (array) $this->request->getPost('qty');
        $prices = (array) $this->request->getPost('unit_price');
        $errors = [];
        if (! $customerId) $errors[] = 'Pelanggan wajib dipilih.';
        if (! $orderDate) $errors[] = 'Tanggal pesanan wajib diisi.';
        if (empty($productIds)) $errors[] = 'Minimal satu detail produk wajib diisi.';
        if ($errors) {
            return redirect()->back()->withInput()->with('errors', $errors);
        }

        $db->transBegin();
        try {
            $stockSvc = new \App\Libraries\StockService();

            // 1. Kembalikan seluruh alokasi stok lama dari SO ini sebelum menghitung ulang item baru
            $oldRows = $db->table('sales_orders')->select('id')->where('so_number', $so['so_number'])->get()->getResultArray();
            $oldRowIds = array_column($oldRows, 'id');
            if (! empty($oldRowIds)) {
                $oldMovements = $db->table('stock_movements')
                    ->where('reference_type', 'SALES_ORDER')
                    ->where('movement_type', 'OUT')
                    ->whereIn('reference_id', $oldRowIds)
                    ->get()
                    ->getResultArray();
                foreach ($oldMovements as $mov) {
                    $stockSvc->receiveStock(
                        (int) $mov['product_id'],
                        (int) $mov['qty'],
                        'CANCEL_SALES_ORDER',
                        (int) $mov['reference_id'],
                        $this->userId(),
                        'Revisi ' . $so['so_number'] . ' (kembalikan alokasi lama)',
                        (int) $mov['warehouse_id']
                    );
                }
            }

            // Tutup notifikasi kekurangan stok lama milik SO ini
            $db->table('restock_alerts')
                ->where('sales_order_number', $so['so_number'])
                ->whereIn('status', ['open', 'ordered'])
                ->update(['status' => 'cancelled', 'updated_at' => date('Y-m-d H:i:s')]);

            // 2. Validasi seluruh item baru setelah stok lama dikembalikan
            $lines = [];
            $seen = [];
            $priceOverrides = [];
            foreach ($productIds as $i => $pid) {
                $pid = (int) $pid;
                $qty = (int) ($qtys[$i] ?? 0);
                $rawPrice = (string) ($prices[$i] ?? '0');
                $price = (float) str_replace(['.', ','], ['', '.'], $rawPrice);
                $row = $i + 1;
                if ($pid <= 0) {
                    throw new \RuntimeException('Baris ' . $row . ': produk wajib dipilih.');
                }
                $prod = (new ProductModel())->find($pid);
                if (! $prod) {
                    throw new \RuntimeException('Baris ' . $row . ': produk tidak ditemukan.');
                }
                $prodName = $prod['name'] . ' (' . $prod['code'] . ')';
                $masterPrice = (float) $prod['selling_price'];
                if ($qty <= 0) {
                    throw new \RuntimeException($prodName . ': jumlah harus lebih dari nol, diisi ' . $qty . '.');
                }
                if ($price < 0) {
                    throw new \RuntimeException($prodName . ': harga jual tidak boleh negatif.');
                }
                if ($price < (float) $prod['purchase_price']) {
                    $minFmt = 'Rp ' . number_format((float) $prod['purchase_price'], 0, ',', '.');
                    $priceFmt = 'Rp ' . number_format($price, 0, ',', '.');
                    throw new \RuntimeException("Harga jual {$prodName} ({$priceFmt}) tidak boleh lebih rendah dari harga belinya ({$minFmt}).");
                }
                if (abs($price - $masterPrice) > 0.01) {
                    $priceOverrides[] = $prod['code'] . ' (' . number_format($masterPrice, 0, ',', '.') . ' -> ' . number_format($price, 0, ',', '.') . ')';
                }
                $availInWh = $stockSvc->stockInWarehouse($pid, $warehouseId);
                $deductQty = min($qty, max(0, $availInWh));
                $shortageQty = max(0, $qty - $deductQty);
                if (isset($seen[$pid])) {
                    throw new \RuntimeException($prodName . ' hanya boleh sekali dalam satu SO.');
                }
                $seen[$pid] = true;
                $lines[] = [
                    'product_id' => $pid,
                    'qty' => $qty,
                    'unit_price' => $price,
                    'avail_qty' => max(0, $availInWh),
                    'deduct_qty' => $deductQty,
                    'shortage_qty' => $shortageQty,
                ];
            }

            if (empty($lines)) {
                throw new \RuntimeException('Minimal satu detail produk wajib diisi.');
            }
            if (! empty($priceOverrides)) {
                $authCode = (string) $this->request->getPost('manager_auth_code');
                if (! (new \App\Libraries\PriceAuthService())->verifyCode($authCode)) {
                    throw new \RuntimeException('Harga jual diubah dari harga master. Kode otorisasi Manajer wajib diisi dengan benar.');
                }
            }

            // 3. Hapus baris lama (bersihkan dulu baris DO yang sudah dibatalkan agar tidak terhalang FK) dan simpan baris baru
            if (! empty($oldRowIds)) {
                $db->table('deliveries')->whereIn('sales_order_id', $oldRowIds)->where('status', 'cancelled')->delete();
            }
            $db->table('sales_orders')->where('so_number', $so['so_number'])->delete();

            $newStatus = $so['status'] === 'revision' ? 'confirmed' : $so['status'];
            $firstId = 0;
            $hasShortage = false;
            foreach ($lines as $line) {
                $newRowId = (new SalesOrderModel())->insert([
                    'so_number' => $so['so_number'],
                    'customer_id' => $customerId,
                    'warehouse_id' => $warehouseId,
                    'product_id' => $line['product_id'],
                    'qty' => $line['qty'],
                    'unit_price' => $line['unit_price'],
                    'order_date' => $orderDate,
                    'status' => $newStatus,
                    'notes' => $this->request->getPost('notes'),
                    'created_by' => $so['created_by'],
                ], true);
                if (! $firstId) $firstId = (int) $newRowId;

                if ($line['deduct_qty'] > 0) {
                    $stockSvc->deliverStock($line['product_id'], $line['deduct_qty'], 'SALES_ORDER', (int) $newRowId, $this->userId(), 'Revisi Pesanan Jual ' . $so['so_number'], $warehouseId);
                }

                if ($line['shortage_qty'] > 0) {
                    $hasShortage = true;
                    $db->table('restock_alerts')->insert([
                        'sales_order_number' => $so['so_number'],
                        'product_id' => $line['product_id'],
                        'warehouse_id' => $warehouseId,
                        'requested_qty' => $line['qty'],
                        'available_qty' => $line['avail_qty'],
                        'shortage_qty' => $line['shortage_qty'],
                        'status' => 'open',
                        'created_by' => $this->userId(),
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                }
            }

            $db->transCommit();
            $logDesc = 'Menyimpan revisi SO (' . count($lines) . ' item produk).';
            if (! empty($priceOverrides)) {
                $logDesc .= ' Perubahan harga (otorisasi Manajer): ' . implode('; ', $priceOverrides) . '.';
            }
            $this->logActivity('Pesanan Jual (SO)', 'Revisi', $so['so_number'], $logDesc);
            $msg = $hasShortage
                ? 'Revisi Pesanan Jual ' . $so['so_number'] . ' berhasil disimpan. Stok diperbarui dan notifikasi kekurangan baru dikirim ke Purchasing.'
                : 'Revisi Pesanan Jual ' . $so['so_number'] . ' berhasil disimpan dan stok gudang otomatis disesuaikan.';
            return redirect()->to('/sales-orders/show/' . $firstId)->with('success', $msg);
        } catch (\Throwable $e) {
            $db->transRollback();
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }
}
