<?php
namespace App\Controllers;
use App\Models\ProductModel;
use App\Models\PurchaseOrderModel;
use App\Models\SupplierModel;
use App\Models\WarehouseModel;
class PurchaseOrders extends BaseController
{
    public function index()
    {
        if ($r = $this->requireRole(['purchasing', 'manajemen'], '/dashboard', 'Peran Anda tidak diizinkan melihat Pesanan Beli.')) return $r;
        $q = trim((string) ($this->request->getGet('q') ?? ''));
        $status = (string) ($this->request->getGet('status') ?? '');
        $start = (string) ($this->request->getGet('start_date') ?? '');
        $end = (string) ($this->request->getGet('end_date') ?? '');
        $statuses = ['draft', 'approved', 'received', 'cancelled'];
        if (! in_array($status, $statuses, true)) $status = '';
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) $start = '';
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) $end = '';
        $perPage = $this->resolvePerPage(8);
        $total = count($this->poListBuilder($q, $status, $start, $end)->get()->getResultArray());
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = (int) ($this->request->getGet('page') ?? 1);
        if ($page < 1) $page = 1;
        if ($page > $lastPage) $page = $lastPage;
        $items = $this->poListBuilder($q, $status, $start, $end)->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();

        $db = \Config\Database::connect();
        $statusCounts = [
            'all' => (int) $db->table('purchase_orders')->select('po_number')->distinct()->countAllResults(),
            'draft' => (int) $db->table('purchase_orders')->where('status', 'draft')->select('po_number')->distinct()->countAllResults(),
            'approved' => (int) $db->table('purchase_orders')->where('status', 'approved')->select('po_number')->distinct()->countAllResults(),
            'received' => (int) $db->table('purchase_orders')->where('status', 'received')->select('po_number')->distinct()->countAllResults(),
            'cancelled' => (int) $db->table('purchase_orders')->where('status', 'cancelled')->select('po_number')->distinct()->countAllResults(),
        ];
        $pendingDraftCount = $statusCounts['draft'];

        return view('purchase_orders/index', [
            'title' => 'Pesanan Beli',
            'items' => $items,
            'q' => $q,
            'status' => $status,
            'statuses' => $statuses,
            'start_date' => $start,
            'end_date' => $end,
            'statusCounts' => $statusCounts,
            'pendingDraftCount' => $pendingDraftCount,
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
    protected function poListBuilder(string $q, string $status, string $start, string $end)
    {
        $db = \Config\Database::connect();
        $builder = $db->table('purchase_orders po')->select('MIN(po.id) AS id, po.po_number, po.supplier_id, s.name AS supplier_name, MIN(po.order_date) AS order_date, MIN(po.status) AS status, SUM(po.qty * po.unit_price) AS total_amount, MIN(u.name) AS creator_name, MAX(po.created_at) AS created_at')->join('suppliers s', 's.id = po.supplier_id')->join('users u', 'u.id = po.created_by');
        if ($q !== '') {
            $builder->groupStart()->like('po.po_number', $q, 'both', null, true)->orLike('s.name', $q, 'both', null, true)->groupEnd();
        }
        if ($status !== '') $builder->where('po.status', $status);
        if ($start !== '') $builder->where('po.order_date >=', $start);
        if ($end !== '') $builder->where('po.order_date <=', $end);
        
        $builder->groupBy('po.po_number, po.supplier_id, s.name');
        if (session()->get('user_role') === 'manajemen' && $status === '') {
            $builder->orderBy("CASE WHEN MIN(po.status) = 'draft' THEN 0 ELSE 1 END", 'ASC', false);
        }
        return $builder->orderBy('order_date', 'DESC')->orderBy('created_at', 'DESC')->orderBy('po.po_number', 'DESC');
    }
    public function create()
    {
        if ($r = $this->requireRole(['purchasing'], '/purchase-orders', 'Hanya Staff Purchasing yang bisa membuat Pesanan Beli.')) return $r;
        $selectedProductId = (int) ($this->request->getGet('product_id') ?? 0);
        $suggestedQty = max(1, (int) ($this->request->getGet('qty') ?? 1));

        $existingActivePo = null;
        if ($selectedProductId > 0) {
            $existingActivePo = \Config\Database::connect()->table('purchase_orders')
                ->select('MIN(id) AS id, po_number, status, SUM(qty) AS ordered_qty')
                ->where('product_id', $selectedProductId)
                ->whereIn('status', ['draft', 'approved'])
                ->groupBy('po_number, status')
                ->orderBy('MIN(order_date)', 'DESC')
                ->get()
                ->getRowArray();
        }

        $products = \Config\Database::connect()->table('products p')
            ->select('p.id, p.code, p.name, p.unit, p.purchase_price, p.stock_qty, p.min_stock, p.max_stock,
                COALESCE((
                    SELECT SUM(po.qty - COALESCE((SELECT SUM(gr.qty_received) FROM goods_receipts gr WHERE gr.purchase_order_id = po.id), 0))
                    FROM purchase_orders po
                    WHERE po.product_id = p.id AND po.status IN (\'draft\', \'approved\')
                ), 0) AS on_order_qty')
            ->where('p.is_active', true)
            ->orderBy('p.code', 'ASC')
            ->get()
            ->getResultArray();

        return view('purchase_orders/create', [
            'title' => 'Buat Pesanan Beli',
            'suppliers' => (new SupplierModel())->orderBy('name', 'ASC')->findAll(),
            'products' => $products,
            'selectedProductId' => $selectedProductId,
            'suggestedQty' => $suggestedQty,
            'existingActivePo' => $existingActivePo,
        ]);
    }
    public function store()
    {
        if ($r = $this->requireRole(['purchasing'], '/purchase-orders', 'Hanya Staff Purchasing yang bisa membuat Pesanan Beli.')) return $r;
        $supplierId = (int) $this->request->getPost('supplier_id');
        $orderDate = $this->request->getPost('order_date');
        $productIds = (array) $this->request->getPost('product_id');
        $qtys = (array) $this->request->getPost('qty');
        $prices = (array) $this->request->getPost('unit_price');
        $errors = [];
        if (! $supplierId) $errors[] = 'Pemasok wajib dipilih.';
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
                if ($qty <= 0) {
                    throw new \RuntimeException($prodName . ': jumlah harus lebih dari nol, diisi ' . $qty . '.');
                }
                if ($price < 0) {
                    throw new \RuntimeException($prodName . ': harga satuan tidak boleh negatif, diisi ' . $price . '.');
                }
                if (isset($seen[$pid])) {
                    throw new \RuntimeException($prodName . ' hanya boleh sekali dalam satu PO.');
                }

                // Validasi Batas Stok Maksimum (Max Stock Guard)
                $maxStock = (int) ($prod['max_stock'] ?? 0);
                if ($maxStock > 0) {
                    $onOrderRow = $db->table('purchase_orders po')
                        ->select('COALESCE(SUM(po.qty - COALESCE((SELECT SUM(gr.qty_received) FROM goods_receipts gr WHERE gr.purchase_order_id = po.id), 0)), 0) AS pending_qty')
                        ->where('po.product_id', $pid)
                        ->whereIn('po.status', ['draft', 'approved'])
                        ->get()
                        ->getRowArray();
                    $pendingQty = (int) ($onOrderRow['pending_qty'] ?? 0);
                    $totalProjected = (int) $prod['stock_qty'] + $pendingQty;

                    if ($totalProjected >= $maxStock) {
                        throw new \RuntimeException("Stok {$prodName} sudah penuh (maksimal {$maxStock} {$prod['unit']}). Saat ini ada {$prod['stock_qty']} {$prod['unit']} di gudang dan {$pendingQty} {$prod['unit']} sedang dipesan, jadi belum bisa memesan lagi.");
                    }

                    if ($totalProjected + $qty > $maxStock) {
                        $availableQuota = max(0, $maxStock - $totalProjected);
                        throw new \RuntimeException("Pesanan {$prodName} sebanyak {$qty} {$prod['unit']} melebihi batas gudang. Anda maksimal hanya bisa memesan {$availableQuota} {$prod['unit']} lagi, karena kapasitas gudang {$maxStock} {$prod['unit']}, stok saat ini {$prod['stock_qty']} {$prod['unit']}, dan sedang ada pesanan berjalan {$pendingQty} {$prod['unit']}.");
                    }
                }

                $seen[$pid] = true;
                $masterPrice = (float) $prod['purchase_price'];
                if (abs($price - $masterPrice) > 0.01) {
                    $priceOverrides[] = $prod['code'] . ' - ' . $prod['name'] . ' (Rp ' . number_format($masterPrice, 0, ',', '.') . ' -> Rp ' . number_format($price, 0, ',', '.') . ')';
                }
                $lines[] = ['product_id' => $pid, 'qty' => $qty, 'unit_price' => $price];
            }
            if (empty($lines)) {
                throw new \RuntimeException('Minimal satu detail produk wajib diisi.');
            }
            $this->assertManagerPriceAuth('Pesanan Beli (PO)', 'PO-Baru', $priceOverrides, 'beli', $db);
            $poNumber = $this->nextNumber('purchase_orders', 'po_number', 'PO', 1001);
            $firstId = 0;
            foreach ($lines as $line) {
                $id = (new PurchaseOrderModel())->insert([
                    'po_number' => $poNumber,
                    'supplier_id' => $supplierId,
                    'product_id' => $line['product_id'],
                    'qty' => $line['qty'],
                    'unit_price' => $line['unit_price'],
                    'order_date' => $orderDate,
                    'status' => 'draft',
                    'notes' => $this->request->getPost('notes'),
                    'created_by' => $this->userId(),
                ], true);
                if (! $firstId) $firstId = (int) $id;

                $db->table('restock_alerts')
                    ->where('product_id', $line['product_id'])
                    ->where('status', 'open')
                    ->update(['status' => 'ordered', 'updated_at' => date('Y-m-d H:i:s')]);
            }
            $db->transCommit();
            $this->logPriceOverride('Pesanan Beli (PO)', $poNumber, $priceOverrides);
            return redirect()->to('/purchase-orders/show/' . $firstId)->with('success', 'Pesanan Beli berhasil dibuat dengan status Draft. Menunggu persetujuan (ACC) Manajer.');
        } catch (\Throwable $e) {
            $db->transRollback();
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }
    protected function poById(int $id): ?array
    {
        $db = \Config\Database::connect();
        $row = $db->table('purchase_orders po')
            ->select('po.*, s.name AS supplier_name, s.code AS supplier_code, u.name AS creator_name')
            ->join('suppliers s', 's.id = po.supplier_id')
            ->join('users u', 'u.id = po.created_by')
            ->where('po.id', $id)
            ->get()
            ->getRowArray();
        if (! $row) return null;
        $row['total_amount'] = (new PurchaseOrderModel())->totalAmount($row['po_number']);
        return $row;
    }
    public function show($id)
    {
        if ($r = $this->requireRole(['purchasing', 'manajemen'], '/dashboard', 'Peran Anda tidak diizinkan melihat Pesanan Beli.')) return $r;
        $po = $this->poById((int) $id);
        if (! $po) return redirect()->to('/purchase-orders')->with('error', 'Pesanan Beli tidak ditemukan.');
        $db = \Config\Database::connect();
        $items = $db->table('purchase_orders po')->select('po.id, po.product_id, po.qty, po.unit_price, (po.qty * po.unit_price) AS subtotal, p.code, p.name AS product_name, p.unit, COALESCE((SELECT SUM(gr.qty_received) FROM goods_receipts gr WHERE gr.purchase_order_id = po.id), 0) AS received_qty')->join('products p', 'p.id = po.product_id')->where('po.po_number', $po['po_number'])->orderBy('po.id', 'ASC')->get()->getResultArray();
        $receipts = $db->table('goods_receipts gr')->select('MIN(gr.id) AS id, gr.gr_number, MIN(gr.receipt_date) AS receipt_date')->whereIn('gr.purchase_order_id', array_column($items, 'id'))->groupBy('gr.gr_number')->orderBy('receipt_date', 'DESC')->get()->getResultArray();
        return view('purchase_orders/show', ['title' => 'Detail Pesanan Beli', 'po' => $po, 'items' => $items, 'receipts' => $receipts]);
    }
    protected function resolveReturnUrl(string $fallback): string
    {
        $returnTo = trim((string) $this->request->getPost('return_to'));
        if ($returnTo !== '' && str_starts_with($returnTo, '/') && ! str_starts_with($returnTo, '//')) {
            return $returnTo;
        }
        return $fallback;
    }

    public function approve($id)
    {
        if ($r = $this->requireRole(['manajemen'], '/purchase-orders', 'Hanya Manajer yang berhak menyetujui (ACC) Pesanan Beli (Sistem Approval 1 Pintu).')) return $r;
        $redirectTarget = $this->resolveReturnUrl('/purchase-orders/show/' . $id);
        $po = (new PurchaseOrderModel())->find((int) $id);
        if (! $po) return redirect()->to('/purchase-orders')->with('error', 'Pesanan Beli tidak ditemukan.');
        if ($po['status'] !== 'draft') {
            return redirect()->to($redirectTarget)->with('error', 'Hanya pesanan pembelian berstatus Draf yang bisa disetujui.');
        }
        $db = \Config\Database::connect();
        $db->transBegin();
        try {
            $db->table('purchase_orders')->where('po_number', $po['po_number'])->where('status', 'draft')->update(['status' => 'approved', 'updated_at' => date('Y-m-d H:i:s')]);
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            return redirect()->to($redirectTarget)->with('error', 'Gagal menyetujui Pesanan Beli.');
        }
        return redirect()->to($redirectTarget)->with('success', 'Pesanan Beli berhasil disetujui (ACC). Stok siap diterima oleh petugas Gudang saat barang tiba.');
    }
    public function cancel($id)
    {
        if ($r = $this->requireRole(['purchasing', 'manajemen'], '/purchase-orders', 'Hanya Staff Purchasing dan Manajemen yang bisa membatalkan atau menolak Pesanan Beli.')) return $r;
        $redirectTarget = $this->resolveReturnUrl('/purchase-orders/show/' . $id);
        $po = (new PurchaseOrderModel())->find((int) $id);
        if (! $po) return redirect()->to('/purchase-orders')->with('error', 'Pesanan Beli tidak ditemukan.');
        if ($po['status'] === 'received') {
            return redirect()->to($redirectTarget)->with('error', 'Pesanan pembelian yang barangnya sudah diterima di gudang tidak bisa dibatalkan.');
        }
        if ($po['status'] === 'cancelled') {
            return redirect()->to($redirectTarget)->with('error', 'PO sudah dibatalkan/ditolak.');
        }

        $reason = trim((string) $this->request->getPost('cancel_reason'));
        if ($reason === '') {
            return redirect()->to($redirectTarget)->with('error', 'Wajib menyertakan alasan pembatalan/penolakan pesanan.');
        }

        $userRole = session()->get('user_role');
        $canceller = session()->get('user_name') ?: 'User';

        $db = \Config\Database::connect();
        $poRows = $db->table('purchase_orders po')
            ->select('po.id, po.product_id, po.qty, p.code AS product_code')
            ->join('products p', 'p.id = po.product_id', 'left')
            ->where('po.po_number', $po['po_number'])
            ->orderBy('po.id', 'ASC')
            ->get()
            ->getResultArray();

        $receivedByRow = [];
        $totalReceived = 0;
        foreach ($poRows as $r) {
            $rec = (int) ($db->query('SELECT COALESCE(SUM(qty_received), 0) AS total FROM goods_receipts WHERE purchase_order_id = ?', [(int) $r['id']])->getRowArray()['total']);
            $receivedByRow[(int) $r['id']] = $rec;
            $totalReceived += $rec;
        }

        $isPartialClose = $totalReceived > 0;
        $label = $isPartialClose ? 'Sisa PO Dibatalkan' : ($userRole === 'manajemen' ? 'Ditolak' : 'Dibatalkan');
        $cancelNote = "[{$label} • " . date('d/m/Y H:i') . "] {$reason} (oleh {$canceller})";
        $existingNotes = $po['notes'] ? trim($po['notes']) : '';
        $updatedNotes = $existingNotes !== '' ? $existingNotes . "\n" . $cancelNote : $cancelNote;

        $db->transBegin();
        try {
            if ($isPartialClose) {
                $remainingId = $this->closeRemainingPo($po['po_number'], $reason, 'Sisa PO Dibatalkan');
                if ($remainingId && str_contains($redirectTarget, '/purchase-orders/show/')) {
                    $redirectTarget = '/purchase-orders/show/' . $remainingId;
                }
            } else {
                $db->table('purchase_orders')
                    ->where('po_number', $po['po_number'])
                    ->where('status <>', 'cancelled')
                    ->update([
                        'status' => 'cancelled',
                        'notes' => $updatedNotes,
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            return redirect()->to($redirectTarget)->with('error', 'Gagal membatalkan/menolak Pesanan Beli.');
        }

        if ($isPartialClose) {
            $successMsg = 'Sisa Pesanan Beli yang belum diterima berhasil dibatalkan. PO kini berstatus Diterima sesuai jumlah barang yang sudah masuk.';
        } else {
            $successMsg = $userRole === 'manajemen'
                ? 'Pesanan Beli berhasil ditolak beserta alasan penolakannya.'
                : 'Pesanan Beli berhasil dibatalkan beserta alasannya.';
        }
        return redirect()->to($redirectTarget)->with('success', $successMsg);
    }
}
