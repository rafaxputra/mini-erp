<?php
namespace App\Controllers;
use App\Models\UserModel;
class Auth extends BaseController
{
    public function login()
    {
        if (session()->get('user_id')) {
            return redirect()->to('/dashboard');
        }
        return view('auth/login', ['title' => 'Login']);
    }
    public function loginPost()
    {
        $email = strtolower(trim((string) $this->request->getPost('email')));
        $_POST['email'] = $email;
        $_REQUEST['email'] = $email;
        $this->request->setGlobal('post', $_POST);
        $this->request->setGlobal('request', $_REQUEST);

        $rules = ['email' => 'required|valid_email', 'password' => 'required|min_length[6]'];
        $messages = [
            'email' => ['required' => 'Email wajib diisi.', 'valid_email' => 'Format email tidak valid.'],
            'password' => ['required' => 'Password wajib diisi.', 'min_length' => 'Password minimal 6 karakter.'],
        ];
        if (! $this->validate($rules, $messages)) {
            return redirect()->to('/auth/login')->withInput()->with('errors', $this->validator->getErrors());
        }
        $user = (new UserModel())->select('users.*, roles.name AS role_name')->join('roles', 'roles.id = users.role_id')->where('LOWER(email)', $email)->first();
        if (! $user || ! password_verify($this->request->getPost('password'), $user['password_hash'])) {
            $this->logActivity(
                'Autentikasi',
                'Login Gagal',
                $email,
                'Percobaan login gagal: email atau password salah.',
                $user ? (int) $user['id'] : null,
                $user ? $user['name'] : $email,
                $user ? $user['role_name'] : '-'
            );
            return redirect()->to('/auth/login')->withInput()->with('error', 'Email atau password salah.');
        }
        if (! $user['is_active']) {
            $this->logActivity('Autentikasi', 'Login Gagal', $email, 'Percobaan login ditolak: akun tidak aktif.', (int) $user['id'], $user['name'], $user['role_name']);
            return redirect()->to('/auth/login')->withInput()->with('error', 'Akun tidak aktif. Hubungi admin.');
        }
        if (! empty($user['expired_at']) && substr((string) $user['expired_at'], 0, 10) < date('Y-m-d')) {
            $this->logActivity('Autentikasi', 'Login Gagal', $email, 'Percobaan login ditolak: akun telah kedaluwarsa.', (int) $user['id'], $user['name'], $user['role_name']);
            return redirect()->to('/auth/login')->withInput()->with('error', 'Akun Anda sudah kedaluwarsa. Hubungi admin.');
        }
        session()->regenerate(true);
        session()->set(['user_id' => $user['id'], 'user_name' => $user['name'], 'user_email' => $user['email'], 'user_role' => $user['role_name']]);
        $this->logActivity('Autentikasi', 'Login', $user['email'], 'Pengguna berhasil login ke sistem.', (int) $user['id'], $user['name'], $user['role_name']);
        return redirect()->to('/dashboard')->with('success', 'Selamat datang, ' . $user['name'] . '.');
    }
    public function logout()
    {
        if (session()->get('user_id')) {
            $this->logActivity('Autentikasi', 'Logout', (string) session()->get('user_email'), 'Pengguna keluar dari sistem.');
        }
        session()->destroy();
        return redirect()->to('/auth/login')->with('success', 'Anda sudah logout.');
    }
}
