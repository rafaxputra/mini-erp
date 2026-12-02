<?php
namespace App\Filters;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $userId = (int) session()->get('user_id');
        if (! $userId) {
            if ($request->isAJAX()) {
                return service('response')->setStatusCode(401)->setJSON(['error' => 'Sesi telah berakhir. Silakan login kembali.']);
            }
            return redirect()->to('/auth/login')->with('info', 'Silakan masuk terlebih dahulu untuk mengakses sistem.');
        }

        $user = \Config\Database::connect()->table('users u')
            ->select('u.is_active, u.expired_at, r.name AS role_name')
            ->join('roles r', 'r.id = u.role_id', 'left')
            ->where('u.id', $userId)
            ->get()
            ->getRowArray();

        if (! $user || ! $user['is_active']) {
            session()->destroy();
            if ($request->isAJAX()) {
                return service('response')->setStatusCode(401)->setJSON(['error' => 'Akun dinonaktifkan atau tidak ditemukan.']);
            }
            return redirect()->to('/auth/login')->with('error', 'Akun Anda tidak aktif. Hubungi admin.');
        }

        if (! empty($user['expired_at']) && substr((string) $user['expired_at'], 0, 10) < date('Y-m-d')) {
            session()->destroy();
            if ($request->isAJAX()) {
                return service('response')->setStatusCode(401)->setJSON(['error' => 'Akun Anda sudah kedaluwarsa.']);
            }
            return redirect()->to('/auth/login')->with('error', 'Akun Anda sudah kedaluwarsa. Hubungi admin.');
        }

        if (! empty($user['role_name']) && session()->get('user_role') !== $user['role_name']) {
            session()->set('user_role', $user['role_name']);
        }

        return null;
    }
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
