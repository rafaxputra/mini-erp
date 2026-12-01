<?= $this->extend('layout/main') ?>
<?= $this->section('content') ?>

<?php
$filterActive = ($q ?? '') !== '' || ($module ?? '') !== '' || ($action ?? '') !== '' || ($start_date ?? '') !== '' || ($end_date ?? '') !== '';
$filterQuery = array_filter([
  'q' => $q ?? '',
  'module' => $module ?? '',
  'action' => $action ?? '',
  'start_date' => $start_date ?? '',
  'end_date' => $end_date ?? '',
], static fn ($v) => $v !== '');
$tabBaseParams = array_filter([
  'q' => $q ?? '',
  'action' => $action ?? '',
  'start_date' => $start_date ?? '',
  'end_date' => $end_date ?? '',
], static fn ($v) => $v !== '');
$activeModule = (string) ($module ?? '');
?>

<!-- Module Tabs (Pills) -->
<div class="mb-3">
  <ul class="nav nav-pills flex-wrap gap-1">
    <li class="nav-item">
      <a class="nav-link px-3 py-1 <?= $activeModule === '' ? 'active fw-bold' : 'text-secondary' ?>" href="/audit-logs<?= $tabBaseParams ? '?' . http_build_query($tabBaseParams) : '' ?>">
        Semua
        <span class="badge ms-1 <?= $activeModule === '' ? 'bg-white text-primary' : 'bg-secondary-lt' ?>"><?= esc($totalAll ?? 0) ?></span>
      </a>
    </li>
    <?php foreach ($modules as $m):
      $isActiveTab = ($activeModule === $m);
      $tabHref = '/audit-logs?' . http_build_query(array_merge($tabBaseParams, ['module' => $m]));
      $mCount = $moduleCounts[$m] ?? 0;
    ?>
      <li class="nav-item">
        <a class="nav-link px-3 py-1 <?= $isActiveTab ? 'active fw-bold' : 'text-secondary' ?>" href="<?= esc($tabHref) ?>">
          <?= esc($m) ?>
          <span class="badge ms-1 <?= $isActiveTab ? 'bg-white text-primary' : 'bg-secondary-lt' ?>"><?= esc($mCount) ?></span>
        </a>
      </li>
    <?php endforeach; ?>
  </ul>
</div>

<div class="card mb-3 border-0 shadow-sm">
  <div class="card-body py-3">
    <form action="/audit-logs" method="get" class="row g-2 align-items-end">
      <input type="hidden" name="module" value="<?= esc($activeModule) ?>">
      <div class="col-md-5">
        <label class="form-label small text-secondary mb-1">Cari User / Kode / Keterangan</label>
        <input type="text" name="q" class="form-control form-control-sm" value="<?= esc($q ?? '') ?>" placeholder="Nama user, PRD-001, PO-...">
      </div>
      <div class="col-md-2">
        <label class="form-label small text-secondary mb-1">Aksi</label>
        <select name="action" class="form-select form-select-sm">
          <option value="">Semua Aksi</option>
          <?php foreach ($actions as $a): ?>
            <option value="<?= esc($a) ?>" <?= ($action ?? '') === $a ? 'selected' : '' ?>><?= esc($a) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label small text-secondary mb-1">Dari Tanggal</label>
        <input type="date" name="start_date" class="form-control form-control-sm" value="<?= esc($start_date ?? '') ?>">
      </div>
      <div class="col-md-2">
        <label class="form-label small text-secondary mb-1">Sampai Tanggal</label>
        <input type="date" name="end_date" class="form-control form-control-sm" value="<?= esc($end_date ?? '') ?>">
      </div>
      <div class="col-md-1 d-flex gap-1">
        <button type="submit" class="btn btn-sm btn-primary w-100">Filter</button>
        <?php if ($filterActive): ?>
          <a href="/audit-logs" class="btn btn-sm btn-outline-secondary" title="Reset">Reset</a>
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <?php if (empty($items)): ?>
    <div class="empty">
      <p class="empty-title"><?= $filterActive ? 'Tidak ada log aktivitas yang cocok dengan filter.' : 'Belum ada log aktivitas tercatat' ?></p>
      <p class="empty-subtitle text-secondary">Setiap perubahan data master, transaksi, dan login akan otomatis tercatat di sini.</p>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-vcenter card-table table-hover table-striped">
        <thead>
          <tr>
            <th style="width: 150px;">Waktu</th>
            <th style="width: 175px;">Pengguna</th>
            <th style="width: 150px;">Modul</th>
            <th style="width: 110px;">Aksi</th>
            <th style="width: 150px;">Referensi</th>
            <th>Detail Perubahan / Aktivitas</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($items as $it):
            $act = (string) ($it['action'] ?? '');
            $actBadge = match ($act) {
              'Tambah', 'Setujui', 'Selesaikan', 'Terima' => 'bg-success-lt',
              'Ubah', 'Ubah Harga', 'Revisi' => 'bg-warning-lt',
              'Hapus', 'Tolak', 'Batalkan', 'Login Gagal', 'Otorisasi Gagal' => 'bg-danger-lt',
              'Login', 'Logout' => 'bg-azure-lt',
              default => 'bg-secondary-lt',
            };
          ?>
          <tr>
            <td class="text-secondary small font-monospace text-nowrap"><?= date('d/m/Y H:i:s', strtotime($it['created_at'])) ?></td>
            <td>
              <div class="fw-semibold text-dark"><?= esc($it['user_name']) ?></div>
              <span class="badge bg-secondary-lt" style="font-size: 0.7rem;"><?= esc(ucfirst($it['user_role'])) ?></span>
            </td>
            <td class="fw-medium text-dark text-nowrap"><?= esc($it['module']) ?></td>
            <td><span class="badge <?= $actBadge ?> fw-bold"><?= esc($act) ?></span></td>
            <td>
              <?php if (! empty($it['reference_code'])): ?>
                <code class="text-primary font-monospace fw-bold text-nowrap"><?= esc($it['reference_code']) ?></code>
              <?php else: ?>
                <span class="text-muted">-</span>
              <?php endif; ?>
            </td>
            <td class="text-secondary small" style="white-space: pre-line;"><?= esc($it['description']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?= view('partials/pagination', ['pager' => $pager ?? null, 'query' => $filterQuery, 'label' => 'Log Aktivitas']) ?>
  <?php endif; ?>
</div>

<?= $this->endSection() ?>
