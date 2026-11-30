<?php

namespace App\Controllers;

use App\Libraries\PriceAuthService;

class PriceAuth extends BaseController
{
    private const DENIED_MSG = 'Hanya Manajer yang berhak mengakses Kode Otorisasi Harga.';

    public function index()
    {
        if ($r = $this->requireRole(['manajemen'], '/dashboard', self::DENIED_MSG)) {
            return $r;
        }

        $svc = new PriceAuthService();
        $info = $svc->getCurrentInfo();

        return view('price_auth/index', [
            'title' => 'Kode Otorisasi Harga',
            'info' => $info,
            'allowedIntervals' => PriceAuthService::ALLOWED_INTERVALS,
        ]);
    }

    public function current()
    {
        if (! $this->hasRole(['manajemen'])) {
            return $this->response->setStatusCode(403)->setJSON(['error' => self::DENIED_MSG]);
        }

        return $this->response->setJSON((new PriceAuthService())->getCurrentInfo());
    }

    public function regenerate()
    {
        if ($r = $this->requireRole(['manajemen'], '/dashboard', self::DENIED_MSG)) {
            return $r;
        }

        $svc = new PriceAuthService();
        $info = $svc->getCurrentInfo();
        if ($info['mode'] === 'auto') {
            $svc->regenerateSecret($this->userId());
            $this->logActivity('Otorisasi Harga', 'Regenerate', '2FA-SECRET', 'Manajer me-regenerate secret kode 2FA otorisasi harga.');
            $msg = 'Secret 2FA berhasil di-regenerate. Kode otorisasi baru telah aktif.';
        } else {
            $svc->regenerateManual($this->userId());
            $this->logActivity('Otorisasi Harga', 'Regenerate', 'MANUAL', 'Manajer me-regenerate kode manual otorisasi harga.');
            $msg = 'Kode manual otorisasi harga berhasil di-regenerate.';
        }

        return redirect()->to('/price-auth')->with('success', $msg);
    }

    public function updateMode()
    {
        if ($r = $this->requireRole(['manajemen'], '/dashboard', self::DENIED_MSG)) {
            return $r;
        }

        $mode = (string) $this->request->getPost('mode');
        $interval = (int) $this->request->getPost('totp_interval');

        $svc = new PriceAuthService();
        $svc->updateConfig($mode, $interval, $this->userId());

        $cleanMode = $mode === 'auto' ? 'Auto-Regenerate (2FA)' : 'Manual';
        $this->logActivity('Otorisasi Harga', 'Ubah Mode', strtoupper($mode === 'auto' ? 'auto' : 'manual'), "Mengubah mode otorisasi harga menjadi {$cleanMode}.");

        return redirect()->to('/price-auth')->with('success', "Mode otorisasi harga berhasil diubah ke {$cleanMode}.");
    }
}
