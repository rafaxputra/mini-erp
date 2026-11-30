<?php

namespace App\Controllers;

class AuditLogs extends BaseController
{
    private const ADMIN_MODULES = [
        'Autentikasi',
        'Kategori',
        'Satuan',
        'Produk',
        'Pemasok',
        'Pelanggan',
        'Gudang',
        'Pengguna',
        'Peran',
    ];

    public function index()
    {
        if ($r = $this->requireRole(['admin', 'manajemen'], '/dashboard', 'Hanya Admin dan Manajemen yang dapat melihat Log Aktivitas.')) {
            return $r;
        }

        $isAdminOnlyScope = $this->isAdmin();

        $db = \Config\Database::connect();
        $q = trim((string) ($this->request->getGet('q') ?? ''));
        $module = trim((string) ($this->request->getGet('module') ?? ''));
        $action = trim((string) ($this->request->getGet('action') ?? ''));
        $start = trim((string) ($this->request->getGet('start_date') ?? ''));
        $end = trim((string) ($this->request->getGet('end_date') ?? ''));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) $start = '';
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) $end = '';

        $baseBuilder = $db->table('audit_logs');
        if ($isAdminOnlyScope) {
            $baseBuilder->whereIn('module', self::ADMIN_MODULES);
        }
        if ($q !== '') {
            $baseBuilder->groupStart()
                ->like('user_name', $q, 'both', null, true)
                ->orLike('reference_code', $q, 'both', null, true)
                ->orLike('description', $q, 'both', null, true)
                ->orLike('module', $q, 'both', null, true)
                ->groupEnd();
        }
        if ($action !== '') {
            $baseBuilder->where('action', $action);
        }
        if ($start !== '') {
            $baseBuilder->where('created_at >=', $start . ' 00:00:00');
        }
        if ($end !== '') {
            $baseBuilder->where('created_at <=', $end . ' 23:59:59');
        }

        $countRows = (clone $baseBuilder)
            ->select('module, COUNT(*) AS total')
            ->groupBy('module')
            ->get()
            ->getResultArray();
        $moduleCounts = [];
        $totalAll = 0;
        foreach ($countRows as $cr) {
            $cnt = (int) $cr['total'];
            $moduleCounts[(string) $cr['module']] = $cnt;
            $totalAll += $cnt;
        }

        $builder = clone $baseBuilder;
        if ($module !== '') {
            $builder->where('module', $module);
        }

        $total = (clone $builder)->countAllResults(false);
        $perPage = $this->resolvePerPage(15);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = (int) ($this->request->getGet('page') ?? 1);
        if ($page < 1) $page = 1;
        if ($page > $lastPage) $page = $lastPage;

        $items = $builder->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit($perPage, ($page - 1) * $perPage)
            ->get()
            ->getResultArray();

        if ($isAdminOnlyScope) {
            $modules = array_values(array_intersect(
                array_column($db->query('SELECT DISTINCT module FROM audit_logs ORDER BY module ASC')->getResultArray(), 'module'),
                self::ADMIN_MODULES
            ));
            $placeholders = implode(',', array_fill(0, count(self::ADMIN_MODULES), '?'));
            $actions = array_column(
                $db->query("SELECT DISTINCT action FROM audit_logs WHERE module IN ({$placeholders}) ORDER BY action ASC", self::ADMIN_MODULES)->getResultArray(),
                'action'
            );
        } else {
            $modules = array_column(
                $db->query('SELECT DISTINCT module FROM audit_logs ORDER BY module ASC')->getResultArray(),
                'module'
            );
            $actions = array_column(
                $db->query('SELECT DISTINCT action FROM audit_logs ORDER BY action ASC')->getResultArray(),
                'action'
            );
        }

        return view('audit_logs/index', [
            'title' => 'Log Aktivitas Sistem',
            'items' => $items,
            'modules' => $modules,
            'moduleCounts' => $moduleCounts,
            'totalAll' => $totalAll,
            'actions' => $actions,
            'q' => $q,
            'module' => $module,
            'action' => $action,
            'start_date' => $start,
            'end_date' => $end,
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
}
