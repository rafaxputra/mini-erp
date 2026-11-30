<?php
namespace App\Controllers;
use App\Models\CategoryModel;
use App\Models\ProductModel;
class Products extends BaseController
{
    public function index()
    {
        if ($r = $this->requireRole(['admin'], '/dashboard', 'Hanya Admin yang dapat mengakses Master Data Produk.')) return $r;
        $db = \Config\Database::connect();
        $q = trim((string) ($this->request->getGet('q') ?? ''));
        $builder = $db->table('products p')->select('p.*, c.name AS category_name')->join('categories c', 'c.id = p.category_id');

        if ($q !== '') {
            $builder->groupStart()
                ->like('p.code', $q, 'both', null, true)
                ->orLike('p.name', $q, 'both', null, true)
                ->orLike('c.name', $q, 'both', null, true)
            ->groupEnd();
        }

        $total = $builder->countAllResults(false);
        $perPage = $this->resolvePerPage(8);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = (int) ($this->request->getGet('page') ?? 1);
        if ($page < 1) $page = 1;
        if ($page > $lastPage) $page = $lastPage;

        $items = $builder->orderBy('p.code', 'ASC')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();

        $pager = [
            'page' => $page,
            'lastPage' => $lastPage,
            'total' => $total,
            'perPage' => $perPage,
            'from' => $total ? ($page - 1) * $perPage + 1 : 0,
            'to' => min($total, $page * $perPage),
        ];

        return view('products/index', ['title' => 'Produk', 'items' => $items, 'q' => $q, 'pager' => $pager]);
    }
    public function create()
    {
        if ($r = $this->requireRole(['admin'], '/products', 'Hanya Admin yang bisa mengelola produk.')) return $r;
        return view('products/form', [
            'title' => 'Tambah Produk',
            'item' => null,
            'nextCode' => $this->nextMasterCode('products', 'PRD'),
            'categories' => (new CategoryModel())->orderBy('name', 'ASC')->findAll(),
            'units' => (new \App\Models\UnitModel())->orderBy('name', 'ASC')->findAll(),
        ]);
    }
    public function store()
    {
        if ($r = $this->requireRole(['admin'], '/products', 'Hanya Admin yang bisa mengelola produk.')) return $r;
        if ($err = $this->rejectDangerousChars(['name' => 'Nama produk'])) return $err;

        // Bersihkan format titik ribuan pada harga beli dan harga jual
        $cleanBuyPrice = (float) str_replace(['.', ','], ['', '.'], (string) $this->request->getPost('purchase_price'));
        $cleanSellPrice = (float) str_replace(['.', ','], ['', '.'], (string) $this->request->getPost('selling_price'));
        $postMerged = [
            'name' => trim((string) $this->request->getPost('name')),
            'purchase_price' => $cleanBuyPrice,
            'selling_price' => $cleanSellPrice,
        ];
        $_POST['name'] = $postMerged['name'];
        $_POST['purchase_price'] = $cleanBuyPrice;
        $_POST['selling_price'] = $cleanSellPrice;
        $_REQUEST['name'] = $postMerged['name'];
        $_REQUEST['purchase_price'] = $cleanBuyPrice;
        $_REQUEST['selling_price'] = $cleanSellPrice;
        $this->request->setGlobal('post', array_merge($this->request->getPost(), $postMerged));
        $this->request->setGlobal('request', array_merge($_REQUEST, $postMerged));

        $rules = [
            'name' => 'required|min_length[2]|max_length[150]',
            'category_id' => 'required|integer',
            'unit_id' => 'required|integer',
            'purchase_price' => 'required|numeric|greater_than_equal_to[0]',
            'selling_price' => 'required|numeric|greater_than_equal_to[0]',
            'min_stock' => 'required|integer|greater_than_equal_to[0]',
            'max_stock' => 'permit_empty|integer|greater_than_equal_to[0]',
        ];
        $messages = [
            'name' => ['required' => 'Nama produk wajib diisi.', 'min_length' => 'Nama produk minimal 2 karakter.', 'max_length' => 'Nama produk maksimal 150 karakter.'],
            'category_id' => ['required' => 'Kategori wajib dipilih.', 'integer' => 'Kategori tidak valid.'],
            'unit_id' => ['required' => 'Satuan wajib dipilih.', 'integer' => 'Satuan tidak valid.'],
            'purchase_price' => ['required' => 'Harga beli wajib diisi.', 'numeric' => 'Harga beli harus berupa angka.', 'greater_than_equal_to' => 'Harga beli tidak boleh negatif.'],
            'selling_price' => ['required' => 'Harga jual wajib diisi.', 'numeric' => 'Harga jual harus berupa angka.', 'greater_than_equal_to' => 'Harga jual tidak boleh negatif.'],
            'min_stock' => ['required' => 'Stok minimum wajib diisi.', 'integer' => 'Stok minimum harus berupa bilangan bulat.', 'greater_than_equal_to' => 'Stok minimum tidak boleh negatif.'],
            'max_stock' => ['integer' => 'Stok maksimum harus berupa bilangan bulat.', 'greater_than_equal_to' => 'Stok maksimum tidak boleh negatif.'],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $minStock = (int) $this->request->getPost('min_stock');
        $maxStock = (int) $this->request->getPost('max_stock');
        if ($maxStock > 0 && $maxStock < $minStock) {
            return redirect()->back()->withInput()->with('error', 'Batas stok maksimum (' . $maxStock . ') tidak boleh lebih kecil dari stok minimum (' . $minStock . ').');
        }

        if ($cleanSellPrice < $cleanBuyPrice) {
            return redirect()->back()->withInput()->with('error', 'Harga jual standar (Rp ' . number_format($cleanSellPrice, 0, ',', '.') . ') tidak boleh lebih rendah dari harga modal beli (Rp ' . number_format($cleanBuyPrice, 0, ',', '.') . ').');
        }

        $unitId = (int) $this->request->getPost('unit_id');
        $unitRow = (new \App\Models\UnitModel())->find($unitId);
        $unitCode = $unitRow ? $unitRow['code'] : 'pcs';

        $newCode = $this->nextMasterCode('products', 'PRD');
        (new ProductModel())->insert([
            'code' => $newCode,
            'name' => $postMerged['name'],
            'category_id' => (int) $this->request->getPost('category_id'),
            'unit_id' => $unitId,
            'unit' => $unitCode,
            'purchase_price' => $this->request->getPost('purchase_price'),
            'selling_price' => $this->request->getPost('selling_price'),
            'stock_qty' => 0,
            'min_stock' => $minStock,
            'max_stock' => $maxStock,
        ]);
        $this->logActivity('Produk', 'Tambah', $newCode, 'Menambah produk ' . $postMerged['name'] . ' (Harga Beli: ' . $this->fmtRupiah($cleanBuyPrice) . ', Harga Jual: ' . $this->fmtRupiah($cleanSellPrice) . ')');

        return redirect()->to('/products')->with('success', 'Produk berhasil ditambahkan dengan stok awal 0.');
    }
    public function edit($id)
    {
        if ($r = $this->requireRole(['admin'], '/products', 'Hanya Admin yang bisa mengelola produk.')) return $r;
        $item = (new ProductModel())->find($id);
        if (! $item) return redirect()->to('/products')->with('error', 'Produk tidak ditemukan.');

        $db = \Config\Database::connect();
        $hasTransactions = $db->table('stock_movements')->where('product_id', $id)->countAllResults() > 0
            || $db->table('purchase_orders')->where('product_id', $id)->countAllResults() > 0
            || $db->table('sales_orders')->where('product_id', $id)->countAllResults() > 0;

        return view('products/form', [
            'title' => 'Ubah Produk',
            'item' => $item,
            'categories' => (new CategoryModel())->orderBy('name', 'ASC')->findAll(),
            'units' => (new \App\Models\UnitModel())->orderBy('name', 'ASC')->findAll(),
            'hasTransactions' => $hasTransactions,
        ]);
    }
    public function update($id)
    {
        if ($r = $this->requireRole(['admin'], '/products', 'Hanya Admin yang bisa mengelola produk.')) return $r;
        $item = (new ProductModel())->find($id);
        if (! $item) return redirect()->to('/products')->with('error', 'Produk tidak ditemukan.');
        if ($err = $this->rejectDangerousChars(['name' => 'Nama produk'])) return $err;

        // Bersihkan format titik ribuan pada harga beli dan harga jual
        $cleanBuyPrice = (float) str_replace(['.', ','], ['', '.'], (string) $this->request->getPost('purchase_price'));
        $cleanSellPrice = (float) str_replace(['.', ','], ['', '.'], (string) $this->request->getPost('selling_price'));
        $postMerged = [
            'name' => trim((string) $this->request->getPost('name')),
            'purchase_price' => $cleanBuyPrice,
            'selling_price' => $cleanSellPrice,
        ];
        $_POST['name'] = $postMerged['name'];
        $_POST['purchase_price'] = $cleanBuyPrice;
        $_POST['selling_price'] = $cleanSellPrice;
        $_REQUEST['name'] = $postMerged['name'];
        $_REQUEST['purchase_price'] = $cleanBuyPrice;
        $_REQUEST['selling_price'] = $cleanSellPrice;
        $this->request->setGlobal('post', array_merge($this->request->getPost(), $postMerged));
        $this->request->setGlobal('request', array_merge($_REQUEST, $postMerged));

        $db = \Config\Database::connect();
        $hasTransactions = $db->table('stock_movements')->where('product_id', $id)->countAllResults() > 0
            || $db->table('purchase_orders')->where('product_id', $id)->countAllResults() > 0
            || $db->table('sales_orders')->where('product_id', $id)->countAllResults() > 0;

        $rules = [
            'name' => 'required|min_length[2]|max_length[150]',
            'category_id' => 'required|integer',
            'unit_id' => 'required|integer',
            'purchase_price' => 'required|numeric|greater_than_equal_to[0]',
            'selling_price' => 'required|numeric|greater_than_equal_to[0]',
            'min_stock' => 'required|integer|greater_than_equal_to[0]',
            'max_stock' => 'permit_empty|integer|greater_than_equal_to[0]',
        ];
        $messages = [
            'name' => ['required' => 'Nama produk wajib diisi.', 'min_length' => 'Nama produk minimal 2 karakter.', 'max_length' => 'Nama produk maksimal 150 karakter.'],
            'category_id' => ['required' => 'Kategori wajib dipilih.', 'integer' => 'Kategori tidak valid.'],
            'unit_id' => ['required' => 'Satuan wajib dipilih.', 'integer' => 'Satuan tidak valid.'],
            'purchase_price' => ['required' => 'Harga beli wajib diisi.', 'numeric' => 'Harga beli harus berupa angka.', 'greater_than_equal_to' => 'Harga beli tidak boleh negatif.'],
            'selling_price' => ['required' => 'Harga jual wajib diisi.', 'numeric' => 'Harga jual harus berupa angka.', 'greater_than_equal_to' => 'Harga jual tidak boleh negatif.'],
            'min_stock' => ['required' => 'Stok minimum wajib diisi.', 'integer' => 'Stok minimum harus berupa bilangan bulat.', 'greater_than_equal_to' => 'Stok minimum tidak boleh negatif.'],
            'max_stock' => ['integer' => 'Stok maksimum harus berupa bilangan bulat.', 'greater_than_equal_to' => 'Stok maksimum tidak boleh negatif.'],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $minStock = (int) $this->request->getPost('min_stock');
        $maxStock = (int) $this->request->getPost('max_stock');
        if ($maxStock > 0 && $maxStock < $minStock) {
            return redirect()->back()->withInput()->with('error', 'Batas stok maksimum (' . $maxStock . ') tidak boleh lebih kecil dari stok minimum (' . $minStock . ').');
        }

        if ($cleanSellPrice < $cleanBuyPrice) {
            return redirect()->back()->withInput()->with('error', 'Harga jual standar (Rp ' . number_format($cleanSellPrice, 0, ',', '.') . ') tidak boleh lebih rendah dari harga modal beli (Rp ' . number_format($cleanBuyPrice, 0, ',', '.') . ').');
        }

        if ($hasTransactions) {
            $unitId = (int) ($item['unit_id'] ?: 0);
            $unitCode = ! empty($item['unit']) ? $item['unit'] : 'pcs';
        } else {
            $unitId = (int) $this->request->getPost('unit_id');
            $unitRow = (new \App\Models\UnitModel())->find($unitId);
            $unitCode = $unitRow ? $unitRow['code'] : 'pcs';
        }

        $updateData = [
            'name' => $postMerged['name'],
            'category_id' => (int) $this->request->getPost('category_id'),
            'unit_id' => $unitId,
            'unit' => $unitCode,
            'purchase_price' => $this->request->getPost('purchase_price'),
            'selling_price' => $this->request->getPost('selling_price'),
            'min_stock' => $minStock,
            'max_stock' => $maxStock,
        ];

        (new ProductModel())->update($id, $updateData);
        $diff = $this->buildDiffSummary($item, $updateData, [
            'name' => 'Nama',
            'unit' => 'Satuan',
            'purchase_price' => 'Harga Beli',
            'selling_price' => 'Harga Jual',
            'min_stock' => 'Stok Min',
            'max_stock' => 'Stok Maks',
        ], ['purchase_price', 'selling_price']);
        $this->logActivity('Produk', 'Ubah', $item['code'], $diff);
        return redirect()->to('/products')->with('success', 'Produk berhasil diubah.');
    }
    public function delete($id)
    {
        if ($r = $this->requireRole(['admin'], '/products', 'Hanya Admin yang bisa mengelola produk.')) return $r;
        $prod = (new ProductModel())->find($id);
        if (! $prod) return redirect()->to('/products')->with('error', 'Produk tidak ditemukan.');

        $db = \Config\Database::connect();
        // 1. Cek riwayat transaksi / mutasi terlebih dahulu
        $hasTransactions = $db->table('stock_movements')->where('product_id', $id)->countAllResults() > 0
            || $db->table('purchase_orders')->where('product_id', $id)->countAllResults() > 0
            || $db->table('sales_orders')->where('product_id', $id)->countAllResults() > 0;

        if ($hasTransactions) {
            return redirect()->to('/products')->with('error', 'Produk tidak bisa dihapus karena sudah pernah dipakai dalam transaksi atau riwayat keluar-masuk barang.');
        }

        // 2. Jika belum pernah ada transaksi, pastikan saldo stok fisik = 0
        if ((int) $prod['stock_qty'] > 0) {
            return redirect()->to('/products')->with('error', 'Produk tidak bisa dihapus karena masih tercatat memiliki saldo stok fisik (' . $prod['stock_qty'] . ' ' . $prod['unit'] . ').');
        }

        try {
            (new ProductModel())->delete($id);
            $this->logActivity('Produk', 'Hapus', $prod['code'], 'Menghapus produk ' . $prod['name']);
            return redirect()->to('/products')->with('success', 'Produk berhasil dihapus.');
        } catch (\Throwable $e) {
            return redirect()->to('/products')->with('error', 'Produk tidak bisa dihapus karena masih memiliki keterikatan data lain.');
        }
    }
}
