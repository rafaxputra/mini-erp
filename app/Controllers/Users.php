<?php
namespace App\Controllers;
use App\Models\UserModel;
use CodeIgniter\Database\BaseConnection;
class Users extends BaseController
{
    public function index()
    {
        if ($r = $this->requireRole(['admin'], '/dashboard', 'Hanya admin yang bisa melihat daftar pengguna.')) return $r;
        return view('users/index', ['title' => 'Daftar Pengguna', 'users' => (new UserModel())->select('users.*, roles.name AS role_name')->join('roles', 'roles.id = users.role_id')->orderBy('users.id', 'ASC')->findAll()]);
    }
    public function create()
    {
        if ($r = $this->requireRole(['admin'], '/dashboard', 'Hanya admin yang bisa mengelola pengguna.')) return $r;
        return view('users/form', ['title' => 'Tambah Pengguna', 'item' => null, 'roles' => $this->roles()]);
    }
    public function store()
    {
        if ($r = $this->requireRole(['admin'], '/dashboard', 'Hanya admin yang bisa mengelola pengguna.')) return $r;
        $email = strtolower(trim((string) $this->request->getPost('email')));
        $_POST['email'] = $email;
        $_REQUEST['email'] = $email;
        $this->request->setGlobal('post', $_POST);
        $this->request->setGlobal('request', $_REQUEST);
        $messages = [
            'name' => ['required' => 'Nama pengguna wajib diisi.', 'min_length' => 'Nama pengguna minimal 2 karakter.', 'max_length' => 'Nama pengguna maksimal 100 karakter.'],
            'email' => ['required' => 'Email wajib diisi.', 'valid_email' => 'Format email tidak valid.', 'max_length' => 'Email maksimal 150 karakter.', 'is_unique' => 'Email {value} sudah dipakai pengguna lain.'],
            'password' => ['required' => 'Password wajib diisi.', 'min_length' => 'Password minimal 6 karakter.', 'max_length' => 'Password maksimal 100 karakter.'],
            'role_id' => ['required' => 'Peran wajib dipilih.', 'integer' => 'Peran tidak valid.', 'is_not_unique' => 'Peran yang dipilih tidak ada.'],
            'expired_at' => ['valid_date' => 'Format tanggal kedaluwarsa tidak valid.'],
        ];
        if (! $this->validate([
            'name' => 'required|min_length[2]|max_length[100]',
            'email' => 'required|valid_email|max_length[150]|is_unique[users.email]',
            'password' => 'required|min_length[6]|max_length[100]',
            'role_id' => 'required|integer|is_not_unique[roles.id]',
            'expired_at' => 'permit_empty|valid_date[Y-m-d]',
        ], $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }
        if ((new UserModel())->where('LOWER(email)', strtolower($email))->first()) {
            return redirect()->back()->withInput()->with('errors', ['email' => 'Email ' . $email . ' sudah dipakai pengguna lain.']);
        }
        $expiredAt = trim((string) ($this->request->getPost('expired_at') ?? ''));
        (new UserModel())->insert([
            'name' => $this->request->getPost('name'),
            'email' => $this->request->getPost('email'),
            'password_hash' => password_hash($this->request->getPost('password'), PASSWORD_DEFAULT),
            'role_id' => (int) $this->request->getPost('role_id'),
            'is_active' => true,
            'expired_at' => $expiredAt !== '' ? $expiredAt : null,
        ]);
        $this->logActivity('Pengguna', 'Tambah', $email, 'Menambah pengguna ' . $this->request->getPost('name'));
        return redirect()->to('/users')->with('success', 'Pengguna berhasil ditambahkan.');
    }
    public function edit($id)
    {
        if ($r = $this->requireRole(['admin'], '/dashboard', 'Hanya admin yang bisa mengelola pengguna.')) return $r;
        $item = (new UserModel())->find($id);
        if (! $item) return redirect()->to('/users')->with('error', 'Pengguna tidak ditemukan.');
        return view('users/form', ['title' => 'Ubah Pengguna', 'item' => $item, 'roles' => $this->roles()]);
    }
    public function update($id)
    {
        if ($r = $this->requireRole(['admin'], '/dashboard', 'Hanya admin yang bisa mengelola pengguna.')) return $r;
        $item = (new UserModel())->find($id);
        if (! $item) return redirect()->to('/users')->with('error', 'Pengguna tidak ditemukan.');
        $email = strtolower(trim((string) $this->request->getPost('email')));
        $_POST['email'] = $email;
        $_REQUEST['email'] = $email;
        $this->request->setGlobal('post', $_POST);
        $this->request->setGlobal('request', $_REQUEST);
        $messages = [
            'name' => ['required' => 'Nama pengguna wajib diisi.', 'min_length' => 'Nama pengguna minimal 2 karakter.', 'max_length' => 'Nama pengguna maksimal 100 karakter.'],
            'email' => ['required' => 'Email wajib diisi.', 'valid_email' => 'Format email tidak valid.', 'max_length' => 'Email maksimal 150 karakter.', 'is_unique' => 'Email {value} sudah dipakai pengguna lain.'],
            'password' => ['required' => 'Password wajib diisi.', 'min_length' => 'Password minimal 6 karakter.', 'max_length' => 'Password maksimal 100 karakter.'],
            'role_id' => ['required' => 'Peran wajib dipilih.', 'integer' => 'Peran tidak valid.', 'is_not_unique' => 'Peran yang dipilih tidak ada.'],
            'expired_at' => ['valid_date' => 'Format tanggal kedaluwarsa tidak valid.'],
        ];
        if (! $this->validate([
            'name' => 'required|min_length[2]|max_length[100]',
            'email' => 'required|valid_email|max_length[150]|is_unique[users.email,id,' . $id . ']',
            'password' => 'permit_empty|min_length[6]|max_length[100]',
            'role_id' => 'required|integer|is_not_unique[roles.id]',
            'expired_at' => 'permit_empty|valid_date[Y-m-d]',
        ], $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }
        if ((new UserModel())->where('LOWER(email)', strtolower($email))->where('id !=', $id)->first()) {
            return redirect()->back()->withInput()->with('errors', ['email' => 'Email ' . $email . ' sudah dipakai pengguna lain.']);
        }
        $expiredAt = trim((string) ($this->request->getPost('expired_at') ?? ''));
        $data = [
            'name' => $this->request->getPost('name'),
            'email' => $this->request->getPost('email'),
            'role_id' => (int) $this->request->getPost('role_id'),
            'is_active' => (bool) $this->request->getPost('is_active'),
            'expired_at' => $expiredAt !== '' ? $expiredAt : null,
        ];
        $password = $this->request->getPost('password');
        if ($password !== '' && $password !== null) {
            $data['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }
        if ((int) $id === (int) session()->get('user_id') && ! $data['is_active']) {
            return redirect()->back()->withInput()->with('error', 'Akun sendiri tidak bisa dinonaktifkan.');
        }
        (new UserModel())->update($id, $data);
        $diff = $this->buildDiffSummary($item, $data, ['name' => 'Nama', 'email' => 'Email', 'role_id' => 'ID Peran', 'expired_at' => 'Tanggal Kedaluwarsa']);
        if ($password !== '' && $password !== null) {
            $diff .= ($diff === 'Tidak ada perubahan nilai.' ? 'Password diperbarui' : '; Password diperbarui');
        }
        $this->logActivity('Pengguna', 'Ubah', $email, $diff);
        return redirect()->to('/users')->with('success', 'Pengguna berhasil diubah.');
    }
    public function toggle($id)
    {
        if ($r = $this->requireRole(['admin'], '/dashboard', 'Hanya admin yang bisa mengelola pengguna.')) return $r;
        if ((int) $id === (int) session()->get('user_id')) {
            return redirect()->to('/users')->with('error', 'Akun sendiri tidak bisa dinonaktifkan.');
        }
        $item = (new UserModel())->find($id);
        if (! $item) return redirect()->to('/users')->with('error', 'Pengguna tidak ditemukan.');
        $newActive = ! (bool) $item['is_active'];
        (new UserModel())->update($id, ['is_active' => $newActive]);
        $this->logActivity('Pengguna', 'Ubah', $item['email'], ($newActive ? 'Mengaktifkan' : 'Menonaktifkan') . ' akun ' . $item['name']);
        return redirect()->to('/users')->with('success', $newActive ? 'Pengguna berhasil diaktifkan.' : 'Pengguna berhasil dinonaktifkan.');
    }
    private function roles(): array
    {
        return \Config\Database::connect()->table('roles')->select('id, name, description')->orderBy('id', 'ASC')->get()->getResultArray();
    }
}
