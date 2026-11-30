<?php
namespace App\Controllers;
use App\Models\WarehouseModel;
class Warehouses extends BaseController
{
    public function index()
    {
        if ($r = $this->requireRole(['admin'], '/dashboard', 'Hanya Admin yang dapat mengakses Master Data Gudang.')) return $r;
        return view('warehouses/index', ['title' => 'Gudang', 'items' => (new WarehouseModel())->orderBy('code', 'ASC')->findAll()]);
    }
    public function create()
    {
        if ($r = $this->requireRole(['admin'], '/dashboard', 'Hanya admin yang bisa mengelola gudang.')) return $r;
        return view('warehouses/form', [
            'title' => 'Tambah Gudang',
            'item' => null,
            'nextCode' => $this->nextMasterCode('warehouses', 'GDG'),
        ]);
    }
    public function store()
    {
        if ($r = $this->requireRole(['admin'], '/dashboard', 'Hanya admin yang bisa mengelola gudang.')) return $r;
        if ($err = $this->rejectDangerousChars(['name' => 'Nama gudang', 'location' => 'Lokasi gudang'])) return $err;

        $name = trim((string) $this->request->getPost('name'));
        $location = trim((string) $this->request->getPost('location'));
        $_POST['name'] = $name; $_POST['location'] = $location;
        $_REQUEST['name'] = $name; $_REQUEST['location'] = $location;
        $this->request->setGlobal('post', $_POST);
        $this->request->setGlobal('request', $_REQUEST);

        $messages = ['name' => ['required' => 'Nama gudang wajib diisi.', 'min_length' => 'Nama gudang minimal 2 karakter.', 'max_length' => 'Nama gudang maksimal 100 karakter.'], 'location' => ['max_length' => 'Lokasi maksimal 150 karakter.']];
        if (! $this->validate(['name' => 'required|min_length[2]|max_length[100]', 'location' => 'permit_empty|max_length[150]'], $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }
        $isDefault = (bool) $this->request->getPost('is_default');
        $db = \Config\Database::connect();
        $db->transBegin();
        try {
            if ($isDefault) {
                $db->table('warehouses')->update(['is_default' => false]);
            }
            $newCode = $this->nextMasterCode('warehouses', 'GDG');
            (new WarehouseModel())->insert(['code' => $newCode, 'name' => $name, 'location' => $location, 'is_default' => $isDefault]);
            $db->transCommit();
            $this->logActivity('Gudang', 'Tambah', $newCode, 'Menambah gudang ' . $name . ($isDefault ? ' (Gudang Utama)' : ''));
        } catch (\Throwable $e) {
            $db->transRollback();
            return redirect()->back()->withInput()->with('error', 'Gagal menambahkan gudang.');
        }
        return redirect()->to('/warehouses')->with('success', 'Gudang berhasil ditambahkan.');
    }
    public function edit($id)
    {
        if ($r = $this->requireRole(['admin'], '/dashboard', 'Hanya admin yang bisa mengelola gudang.')) return $r;
        $item = (new WarehouseModel())->find($id);
        if (! $item) return redirect()->to('/warehouses')->with('error', 'Gudang tidak ditemukan.');

        $db = \Config\Database::connect();
        $hasTransactions = $db->table('stock_movements')->where('warehouse_id', $id)->countAllResults() > 0
            || $db->table('goods_receipts')->where('warehouse_id', $id)->countAllResults() > 0
            || $db->table('sales_orders')->where('warehouse_id', $id)->countAllResults() > 0;

        return view('warehouses/form', [
            'title' => 'Ubah Gudang',
            'item' => $item,
            'hasTransactions' => $hasTransactions,
        ]);
    }
    public function update($id)
    {
        if ($r = $this->requireRole(['admin'], '/dashboard', 'Hanya admin yang bisa mengelola gudang.')) return $r;
        $item = (new WarehouseModel())->find($id);
        if (! $item) return redirect()->to('/warehouses')->with('error', 'Gudang tidak ditemukan.');
        if ($err = $this->rejectDangerousChars(['name' => 'Nama gudang', 'location' => 'Lokasi gudang'])) return $err;

        $name = trim((string) $this->request->getPost('name'));
        $location = trim((string) $this->request->getPost('location'));
        $_POST['name'] = $name; $_POST['location'] = $location;
        $_REQUEST['name'] = $name; $_REQUEST['location'] = $location;
        $this->request->setGlobal('post', $_POST);
        $this->request->setGlobal('request', $_REQUEST);

        $db = \Config\Database::connect();
        $rules = [
            'name' => 'required|min_length[2]|max_length[100]',
            'location' => 'permit_empty|max_length[150]',
        ];
        $messages = [
            'name' => ['required' => 'Nama gudang wajib diisi.', 'min_length' => 'Nama gudang minimal 2 karakter.', 'max_length' => 'Nama gudang maksimal 100 karakter.'],
            'location' => ['max_length' => 'Lokasi maksimal 150 karakter.'],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }
        $isDefault = (bool) $this->request->getPost('is_default');
        if ($item['is_default'] && ! $isDefault) {
            return redirect()->back()->withInput()->with('error', 'Gudang utama tidak bisa dicabut status utamanya. Jadikan gudang lain sebagai utama dulu.');
        }

        $db->transBegin();
        try {
            if ($isDefault) {
                $db->table('warehouses')->where('id <>', (int) $id)->update(['is_default' => false]);
            }
            $updateData = ['name' => $name, 'location' => $location, 'is_default' => $isDefault];
            (new WarehouseModel())->update($id, $updateData);
            $db->transCommit();
            $diff = $this->buildDiffSummary($item, $updateData, ['name' => 'Nama', 'location' => 'Lokasi']);
            $this->logActivity('Gudang', 'Ubah', $item['code'], $diff);
        } catch (\Throwable $e) {
            $db->transRollback();
            return redirect()->back()->withInput()->with('error', 'Gagal mengubah gudang.');
        }
        return redirect()->to('/warehouses')->with('success', 'Gudang berhasil diubah.');
    }
    public function delete($id)
    {
        if ($r = $this->requireRole(['admin'], '/dashboard', 'Hanya admin yang bisa mengelola gudang.')) return $r;
        $item = (new WarehouseModel())->find($id);
        if (! $item) return redirect()->to('/warehouses')->with('error', 'Gudang tidak ditemukan.');
        if ($item['is_default']) {
            return redirect()->to('/warehouses')->with('error', 'Gudang utama tidak bisa dihapus.');
        }

        $db = \Config\Database::connect();
        $hasTransactions = $db->table('stock_movements')->where('warehouse_id', $id)->countAllResults() > 0
            || $db->table('goods_receipts')->where('warehouse_id', $id)->countAllResults() > 0
            || $db->table('sales_orders')->where('warehouse_id', $id)->countAllResults() > 0;

        if ($hasTransactions) {
            return redirect()->to('/warehouses')->with('error', 'Gudang tidak bisa dihapus karena sudah memiliki riwayat mutasi stok fisik atau transaksi.');
        }

        try {
            (new WarehouseModel())->delete($id);
            $this->logActivity('Gudang', 'Hapus', $item['code'], 'Menghapus gudang ' . $item['name']);
            return redirect()->to('/warehouses')->with('success', 'Gudang berhasil dihapus.');
        } catch (\Throwable $e) {
            return redirect()->to('/warehouses')->with('error', 'Gudang tidak bisa dihapus karena masih terikat dengan data lain.');
        }
    }
}
