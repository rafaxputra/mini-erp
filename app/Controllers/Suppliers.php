<?php
namespace App\Controllers;
use App\Models\SupplierModel;
class Suppliers extends BaseController
{
    public function index()
    {
        if ($r = $this->requireRole(['admin'], '/dashboard', 'Hanya Admin yang dapat mengakses Master Data Pemasok.')) return $r;
        $db = \Config\Database::connect();
        $q = trim((string) ($this->request->getGet('q') ?? ''));
        $builder = $db->table('suppliers');
        if ($q !== '') {
            $builder->groupStart()
                ->like('code', $q, 'both', null, true)
                ->orLike('name', $q, 'both', null, true)
                ->orLike('phone', $q, 'both', null, true)
                ->orLike('email', $q, 'both', null, true)
            ->groupEnd();
        }
        $total = $builder->countAllResults(false);
        $perPage = $this->resolvePerPage(10);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = (int) ($this->request->getGet('page') ?? 1);
        if ($page < 1) $page = 1;
        if ($page > $lastPage) $page = $lastPage;

        $items = $builder->orderBy('code', 'ASC')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();

        $pager = [
            'page' => $page,
            'lastPage' => $lastPage,
            'total' => $total,
            'perPage' => $perPage,
            'from' => $total ? ($page - 1) * $perPage + 1 : 0,
            'to' => min($total, $page * $perPage),
        ];

        return view('suppliers/index', ['title' => 'Pemasok', 'items' => $items, 'q' => $q, 'pager' => $pager]);
    }
    public function create()
    {
        if ($r = $this->requireRole(['admin'], '/suppliers', 'Hanya Admin yang bisa mengelola supplier.')) return $r;
        return view('suppliers/form', [
            'title' => 'Tambah Pemasok',
            'item' => null,
            'nextCode' => $this->nextMasterCode('suppliers', 'SUP'),
        ]);
    }
    public function store()
    {
        if ($r = $this->requireRole(['admin'], '/suppliers', 'Hanya Admin yang bisa mengelola supplier.')) return $r;
        if ($err = $this->rejectDangerousChars(['name' => 'Nama pemasok', 'phone' => 'Nomor telepon', 'email' => 'Email', 'address' => 'Alamat'])) return $err;

        $name = trim((string) $this->request->getPost('name'));
        $phone = trim((string) $this->request->getPost('phone'));
        $email = trim((string) $this->request->getPost('email'));
        $address = trim((string) $this->request->getPost('address'));
        $_POST['name'] = $name; $_POST['phone'] = $phone; $_POST['email'] = $email; $_POST['address'] = $address;
        $_REQUEST['name'] = $name; $_REQUEST['phone'] = $phone; $_REQUEST['email'] = $email; $_REQUEST['address'] = $address;
        $this->request->setGlobal('post', $_POST);
        $this->request->setGlobal('request', $_REQUEST);

        $rules = ['name' => 'required|min_length[2]|max_length[150]', 'phone' => 'permit_empty|max_length[30]', 'email' => 'permit_empty|valid_email|max_length[150]', 'address' => 'permit_empty|max_length[500]'];
        $messages = [
            'name' => ['required' => 'Nama pemasok wajib diisi.', 'min_length' => 'Nama pemasok minimal 2 karakter.', 'max_length' => 'Nama pemasok maksimal 150 karakter.'],
            'phone' => ['max_length' => 'Nomor telepon maksimal 30 karakter.'],
            'email' => ['valid_email' => 'Format email tidak valid.', 'max_length' => 'Email maksimal 150 karakter.'],
            'address' => ['max_length' => 'Alamat maksimal 500 karakter.'],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }
        $newCode = $this->nextMasterCode('suppliers', 'SUP');
        (new SupplierModel())->insert([
            'code' => $newCode,
            'name' => $name,
            'phone' => $phone,
            'email' => $email,
            'address' => $address,
        ]);
        $this->logActivity('Pemasok', 'Tambah', $newCode, 'Menambah pemasok ' . $name);
        return redirect()->to('/suppliers')->with('success', 'Pemasok berhasil ditambahkan.');
    }
    public function edit($id)
    {
        if ($r = $this->requireRole(['admin'], '/suppliers', 'Hanya Admin yang bisa mengelola supplier.')) return $r;
        $item = (new SupplierModel())->find($id);
        if (! $item) return redirect()->to('/suppliers')->with('error', 'Pemasok tidak ditemukan.');

        $hasTransactions = \Config\Database::connect()->table('purchase_orders')->where('supplier_id', $id)->countAllResults() > 0;

        return view('suppliers/form', [
            'title' => 'Ubah Pemasok',
            'item' => $item,
            'hasTransactions' => $hasTransactions,
        ]);
    }
    public function update($id)
    {
        if ($r = $this->requireRole(['admin'], '/suppliers', 'Hanya Admin yang bisa mengelola supplier.')) return $r;
        $item = (new SupplierModel())->find($id);
        if (! $item) return redirect()->to('/suppliers')->with('error', 'Pemasok tidak ditemukan.');
        if ($err = $this->rejectDangerousChars(['name' => 'Nama pemasok', 'phone' => 'Nomor telepon', 'email' => 'Email', 'address' => 'Alamat'])) return $err;

        $name = trim((string) $this->request->getPost('name'));
        $phone = trim((string) $this->request->getPost('phone'));
        $email = trim((string) $this->request->getPost('email'));
        $address = trim((string) $this->request->getPost('address'));
        $_POST['name'] = $name; $_POST['phone'] = $phone; $_POST['email'] = $email; $_POST['address'] = $address;
        $_REQUEST['name'] = $name; $_REQUEST['phone'] = $phone; $_REQUEST['email'] = $email; $_REQUEST['address'] = $address;
        $this->request->setGlobal('post', $_POST);
        $this->request->setGlobal('request', $_REQUEST);

        $rules = [
            'name' => 'required|min_length[2]|max_length[150]',
            'phone' => 'permit_empty|max_length[30]',
            'email' => 'permit_empty|valid_email|max_length[150]',
            'address' => 'permit_empty|max_length[500]',
        ];
        $messages = [
            'name' => ['required' => 'Nama pemasok wajib diisi.', 'min_length' => 'Nama pemasok minimal 2 karakter.', 'max_length' => 'Nama pemasok maksimal 150 karakter.'],
            'phone' => ['max_length' => 'Nomor telepon maksimal 30 karakter.'],
            'email' => ['valid_email' => 'Format email tidak valid.', 'max_length' => 'Email maksimal 150 karakter.'],
            'address' => ['max_length' => 'Alamat maksimal 500 karakter.'],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $updateData = ['name' => $name, 'phone' => $phone, 'email' => $email, 'address' => $address];
        (new SupplierModel())->update($id, $updateData);
        $diff = $this->buildDiffSummary($item, $updateData, ['name' => 'Nama', 'phone' => 'Telepon', 'email' => 'Email', 'address' => 'Alamat']);
        $this->logActivity('Pemasok', 'Ubah', $item['code'], $diff);
        return redirect()->to('/suppliers')->with('success', 'Pemasok berhasil diubah.');
    }
    public function delete($id)
    {
        if ($r = $this->requireRole(['admin'], '/suppliers', 'Hanya Admin yang bisa mengelola supplier.')) return $r;
        
        $hasTransactions = \Config\Database::connect()->table('purchase_orders')->where('supplier_id', $id)->countAllResults() > 0;
        if ($hasTransactions) {
            return redirect()->to('/suppliers')->with('error', 'Pemasok tidak bisa dihapus karena sudah memiliki riwayat transaksi pesanan pembelian (PO).');
        }

        $sup = (new SupplierModel())->find($id);
        try {
            (new SupplierModel())->delete($id);
            if ($sup) {
                $this->logActivity('Pemasok', 'Hapus', $sup['code'], 'Menghapus pemasok ' . $sup['name']);
            }
            return redirect()->to('/suppliers')->with('success', 'Pemasok berhasil dihapus.');
        } catch (\Throwable $e) {
            return redirect()->to('/suppliers')->with('error', 'Pemasok tidak bisa dihapus karena masih terikat dengan data lain.');
        }
    }
}
