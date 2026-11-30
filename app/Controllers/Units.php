<?php
namespace App\Controllers;

use App\Models\UnitModel;

class Units extends BaseController
{
    public function index()
    {
        if ($r = $this->requireRole(['admin'], '/dashboard', 'Hanya Admin yang dapat mengakses Master Data Satuan.')) return $r;
        return view('units/index', [
            'title' => 'Satuan Produk',
            'items' => (new UnitModel())->orderBy('id', 'ASC')->findAll(),
            'isAdmin' => in_array(session()->get('user_role'), ['admin'], true),
        ]);
    }

    public function create()
    {
        if ($r = $this->requireRole(['admin'], '/dashboard', 'Hanya admin yang bisa menambah satuan.')) return $r;
        return view('units/form', ['title' => 'Tambah Satuan', 'item' => null]);
    }

    public function store()
    {
        if ($r = $this->requireRole(['admin'], '/dashboard', 'Hanya admin yang bisa menambah satuan.')) return $r;
        $code = strtolower(preg_replace('/\s+/', '', trim((string) $this->request->getPost('code'))) ?? '');
        $_POST['code'] = $code;
        $_REQUEST['code'] = $code;
        $this->request->setGlobal('post', $_POST);
        $this->request->setGlobal('request', $_REQUEST);

        $messages = [
            'code' => [
                'required' => 'Kode satuan wajib diisi.',
                'alpha_dash' => 'Kode satuan hanya boleh huruf, angka, tanda hubung, dan garis bawah.',
                'max_length' => 'Kode satuan maksimal 20 karakter.',
                'is_unique' => 'Kode satuan {value} sudah digunakan.',
            ],
            'name' => [
                'required' => 'Nama satuan wajib diisi.',
                'min_length' => 'Nama satuan minimal 2 karakter.',
                'max_length' => 'Nama satuan maksimal 100 karakter.',
            ],
        ];

        if (! $this->validate([
            'code' => 'required|alpha_dash|max_length[20]|is_unique[units.code]',
            'name' => 'required|min_length[2]|max_length[100]',
            'description' => 'permit_empty|max_length[255]',
        ], $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }
        if ((new UnitModel())->where('LOWER(code)', strtolower($code))->first()) {
            return redirect()->back()->withInput()->with('errors', ['code' => 'Kode satuan ' . $code . ' sudah digunakan.']);
        }

        $unitCode = strtolower(trim((string) $this->request->getPost('code')));
        $unitName = trim((string) $this->request->getPost('name'));
        $desc = trim((string) $this->request->getPost('description'));
        if ($this->hasDuplicateDescription('units', $desc)) {
            return redirect()->back()->withInput()->with('errors', ['description' => 'Deskripsi satuan ini sudah digunakan.']);
        }
        (new UnitModel())->insert([
            'code' => $unitCode,
            'name' => $unitName,
            'description' => $desc,
        ]);
        $this->logActivity('Satuan', 'Tambah', $unitCode, 'Menambah satuan ' . $unitName);

        return redirect()->to('/units')->with('success', 'Satuan baru berhasil ditambahkan.');
    }

    public function edit($id)
    {
        if ($r = $this->requireRole(['admin'], '/dashboard', 'Hanya admin yang bisa mengubah satuan.')) return $r;
        $item = (new UnitModel())->find($id);
        if (! $item) return redirect()->to('/units')->with('error', 'Satuan tidak ditemukan.');
        return view('units/form', ['title' => 'Ubah Satuan', 'item' => $item]);
    }

    public function update($id)
    {
        if ($r = $this->requireRole(['admin'], '/dashboard', 'Hanya admin yang bisa mengubah satuan.')) return $r;
        $code = strtolower(preg_replace('/\s+/', '', trim((string) $this->request->getPost('code'))) ?? '');
        $_POST['code'] = $code;
        $_REQUEST['code'] = $code;
        $this->request->setGlobal('post', $_POST);
        $this->request->setGlobal('request', $_REQUEST);

        $messages = [
            'code' => [
                'required' => 'Kode satuan wajib diisi.',
                'alpha_dash' => 'Kode satuan hanya boleh huruf, angka, tanda hubung, dan garis bawah.',
                'max_length' => 'Kode satuan maksimal 20 karakter.',
                'is_unique' => 'Kode satuan {value} sudah digunakan.',
            ],
            'name' => [
                'required' => 'Nama satuan wajib diisi.',
                'min_length' => 'Nama satuan minimal 2 karakter.',
                'max_length' => 'Nama satuan maksimal 100 karakter.',
            ],
        ];

        if (! $this->validate([
            'code' => 'required|alpha_dash|max_length[20]|is_unique[units.code,id,' . $id . ']',
            'name' => 'required|min_length[2]|max_length[100]',
            'description' => 'permit_empty|max_length[255]',
        ], $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }
        if ((new UnitModel())->where('LOWER(code)', strtolower($code))->where('id !=', $id)->first()) {
            return redirect()->back()->withInput()->with('errors', ['code' => 'Kode satuan ' . $code . ' sudah digunakan.']);
        }

        $oldUnit = (new UnitModel())->find($id);
        $code = strtolower(trim((string) $this->request->getPost('code')));
        $desc = trim((string) $this->request->getPost('description'));
        if ($this->hasDuplicateDescription('units', $desc, (int) $id)) {
            return redirect()->back()->withInput()->with('errors', ['description' => 'Deskripsi satuan ini sudah digunakan.']);
        }
        $updateData = [
            'code' => $code,
            'name' => trim((string) $this->request->getPost('name')),
            'description' => $desc,
        ];
        (new UnitModel())->update($id, $updateData);

        // Sinkronisasi teks unit di tabel products yang terhubung
        \Config\Database::connect()->table('products')->where('unit_id', $id)->update(['unit' => $code]);
        if ($oldUnit) {
            $diff = $this->buildDiffSummary($oldUnit, $updateData, ['code' => 'Kode', 'name' => 'Nama', 'description' => 'Deskripsi']);
            $this->logActivity('Satuan', 'Ubah', $code, $diff);
        }

        return redirect()->to('/units')->with('success', 'Satuan berhasil diperbarui.');
    }

    public function delete($id)
    {
        if ($r = $this->requireRole(['admin'], '/dashboard', 'Hanya admin yang bisa menghapus satuan.')) return $r;

        $hasProducts = \Config\Database::connect()->table('products')->where('unit_id', $id)->countAllResults() > 0;
        if ($hasProducts) {
            return redirect()->to('/units')->with('error', 'Satuan tidak bisa dihapus karena masih digunakan oleh produk di katalog.');
        }

        $unit = (new UnitModel())->find($id);
        try {
            (new UnitModel())->delete($id);
            if ($unit) {
                $this->logActivity('Satuan', 'Hapus', $unit['code'], 'Menghapus satuan ' . $unit['name']);
            }
            return redirect()->to('/units')->with('success', 'Satuan berhasil dihapus.');
        } catch (\Throwable $e) {
            return redirect()->to('/units')->with('error', 'Satuan tidak bisa dihapus karena masih terikat data lain.');
        }
    }
}
