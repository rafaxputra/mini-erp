<?php
namespace App\Controllers;
use App\Models\CustomerModel;
class Customers extends BaseController
{
    public function index()
    {
        if ($r = $this->requireRole(['admin'], '/dashboard', 'Hanya Admin yang dapat mengakses Master Data Pelanggan.')) return $r;
        $db = \Config\Database::connect();
        $q = trim((string) ($this->request->getGet('q') ?? ''));
        $builder = $db->table('customers');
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

        return view('customers/index', ['title' => 'Pelanggan', 'items' => $items, 'q' => $q, 'pager' => $pager]);
    }
    public function create()
    {
        if ($r = $this->requireRole(['admin'], '/customers', 'Hanya Admin yang bisa mengelola customer.')) return $r;
        return view('customers/form', [
            'title' => 'Tambah Pelanggan',
            'item' => null,
            'nextCode' => $this->nextMasterCode('customers', 'CUS'),
        ]);
    }
    public function store()
    {
        if ($r = $this->requireRole(['admin'], '/customers', 'Hanya Admin yang bisa mengelola customer.')) return $r;
        if ($err = $this->rejectDangerousChars(['name' => 'Nama pelanggan', 'phone' => 'Nomor telepon', 'email' => 'Email', 'address' => 'Alamat'])) return $err;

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
            'name' => ['required' => 'Nama pelanggan wajib diisi.', 'min_length' => 'Nama pelanggan minimal 2 karakter.', 'max_length' => 'Nama pelanggan maksimal 150 karakter.'],
            'phone' => ['max_length' => 'Nomor telepon maksimal 30 karakter.'],
            'email' => ['valid_email' => 'Format email tidak valid.', 'max_length' => 'Email maksimal 150 karakter.'],
            'address' => ['max_length' => 'Alamat maksimal 500 karakter.'],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }
        $newCode = $this->nextMasterCode('customers', 'CUS');
        (new CustomerModel())->insert([
            'code' => $newCode,
            'name' => $name,
            'phone' => $phone,
            'email' => $email,
            'address' => $address,
        ]);
        $this->logActivity('Pelanggan', 'Tambah', $newCode, 'Menambah pelanggan ' . $name);
        return redirect()->to('/customers')->with('success', 'Pelanggan berhasil ditambahkan.');
    }
    public function edit($id)
    {
        if ($r = $this->requireRole(['admin'], '/customers', 'Hanya Admin yang bisa mengelola customer.')) return $r;
        $item = (new CustomerModel())->find($id);
        if (! $item) return redirect()->to('/customers')->with('error', 'Pelanggan tidak ditemukan.');

        $hasTransactions = \Config\Database::connect()->table('sales_orders')->where('customer_id', $id)->countAllResults() > 0;

        return view('customers/form', [
            'title' => 'Ubah Pelanggan',
            'item' => $item,
            'hasTransactions' => $hasTransactions,
        ]);
    }
    public function update($id)
    {
        if ($r = $this->requireRole(['admin'], '/customers', 'Hanya Admin yang bisa mengelola customer.')) return $r;
        $item = (new CustomerModel())->find($id);
        if (! $item) return redirect()->to('/customers')->with('error', 'Pelanggan tidak ditemukan.');
        if ($err = $this->rejectDangerousChars(['name' => 'Nama pelanggan', 'phone' => 'Nomor telepon', 'email' => 'Email', 'address' => 'Alamat'])) return $err;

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
            'name' => ['required' => 'Nama pelanggan wajib diisi.', 'min_length' => 'Nama pelanggan minimal 2 karakter.', 'max_length' => 'Nama pelanggan maksimal 150 karakter.'],
            'phone' => ['max_length' => 'Nomor telepon maksimal 30 karakter.'],
            'email' => ['valid_email' => 'Format email tidak valid.', 'max_length' => 'Email maksimal 150 karakter.'],
            'address' => ['max_length' => 'Alamat maksimal 500 karakter.'],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $updateData = ['name' => $name, 'phone' => $phone, 'email' => $email, 'address' => $address];
        (new CustomerModel())->update($id, $updateData);
        $diff = $this->buildDiffSummary($item, $updateData, ['name' => 'Nama', 'phone' => 'Telepon', 'email' => 'Email', 'address' => 'Alamat']);
        $this->logActivity('Pelanggan', 'Ubah', $item['code'], $diff);
        return redirect()->to('/customers')->with('success', 'Pelanggan berhasil diubah.');
    }
    public function delete($id)
    {
        if ($r = $this->requireRole(['admin'], '/customers', 'Hanya Admin yang bisa mengelola customer.')) return $r;
        
        $hasTransactions = \Config\Database::connect()->table('sales_orders')->where('customer_id', $id)->countAllResults() > 0;
        if ($hasTransactions) {
            return redirect()->to('/customers')->with('error', 'Pelanggan tidak bisa dihapus karena sudah memiliki riwayat transaksi pesanan penjualan (SO).');
        }

        $cust = (new CustomerModel())->find($id);
        try {
            (new CustomerModel())->delete($id);
            if ($cust) {
                $this->logActivity('Pelanggan', 'Hapus', $cust['code'], 'Menghapus pelanggan ' . $cust['name']);
            }
            return redirect()->to('/customers')->with('success', 'Pelanggan berhasil dihapus.');
        } catch (\Throwable $e) {
            return redirect()->to('/customers')->with('error', 'Pelanggan tidak bisa dihapus karena masih terikat dengan data lain.');
        }
    }
}
