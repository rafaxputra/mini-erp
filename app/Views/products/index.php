<?= $this->extend('layout/main') ?>
<?= $this->section('content') ?>
<?php
  $userRole = (string) session()->get('user_role');
  $canManage = in_array($userRole, ['admin'], true);
  $canSeeBuyPrice = in_array($userRole, ['admin', 'manajemen', 'purchasing'], true);
  $canSeeSellPrice = in_array($userRole, ['admin', 'manajemen', 'sales'], true);
  $canSeeMargin = ($userRole === 'manajemen');
?>

<div class="card border-0 shadow-sm">
  <div class="card-header bg-transparent py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
    <form action="/products" method="get" class="d-flex align-items-center gap-1" style="max-width: 350px; width: 100%;">
      <div class="input-icon flex-grow-1">
        <span class="input-icon-addon">
          <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="24" height="24" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M10 10m-7 0a7 7 0 1 0 14 0a7 7 0 1 0 -14 0"/><path d="M21 21l-6 -6"/></svg>
        </span>
        <input type="text" name="q" class="form-control form-control-sm" placeholder="Cari nama, kode, kategori..." aria-label="Cari produk" value="<?= esc($q ?? '') ?>">
      </div>
      <?php if (! empty($q)): ?>
        <a href="/products" class="btn btn-sm btn-outline-secondary" title="Reset filter pencarian">Reset</a>
      <?php endif; ?>
    </form>
    <?php if (in_array(session()->get('user_role'), ['admin'], true)): ?>
      <a class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1" href="/products/create">
        <svg xmlns="http://www.w3.org/2000/svg" class="icon icon-sm" width="20" height="20" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M12 5l0 14"/><path d="M5 12l14 0"/></svg>
        Tambah Produk
      </a>
    <?php endif; ?>
  </div>

  <?php if (empty($items)): ?>
    <div class="empty">
      <div class="empty-icon">
        <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="48" height="48" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M12 3l8 4.5l0 9l-8 4.5l-8 -4.5l0 -9l8 -4.5"/><path d="M12 12l8 -4.5"/><path d="M12 12l0 9"/><path d="M12 12l-8 -4.5"/></svg>
      </div>
      <p class="empty-title">Belum ada produk</p>
      <p class="empty-subtitle text-secondary">Klik tombol Tambah Produk untuk mendaftarkan barang baru.</p>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-vcenter card-table table-hover table-striped">
        <thead>
          <tr>
            <th style="width: 110px;">Kode</th>
            <th>Nama Produk</th>
            <th>Kategori</th>
            <th style="width: 80px;">Satuan</th>
            <?php if ($canSeeBuyPrice): ?>
              <th class="text-end" style="width: 130px;">Harga Beli</th>
            <?php endif; ?>
            <?php if ($canSeeSellPrice): ?>
              <th class="text-end" style="width: 130px;">Harga Jual</th>
            <?php endif; ?>
            <th class="text-center" style="width: 90px;">Stok</th>
            <th class="text-center" style="width: 85px;">Stok Min</th>
            <th class="text-center" style="width: 85px;">Stok Maks</th>
            <?php if ($canManage): ?>
              <th class="text-end" style="width: 150px;">Aksi</th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($items as $it): ?>
        <tr>
          <td><code class="text-dark font-monospace fw-bold"><?= esc($it['code']) ?></code></td>
          <td class="fw-semibold text-dark"><?= esc($it['name']) ?></td>
          <td><span class="badge bg-secondary-lt"><?= esc($it['category_name']) ?></span></td>
          <td class="text-muted small"><?= esc($it['unit']) ?></td>
          <?php if ($canSeeBuyPrice): ?>
            <td class="text-end text-muted tabular-nums">Rp <?= number_format((float) $it['purchase_price'], 0, ',', '.') ?></td>
          <?php endif; ?>
          <?php if ($canSeeSellPrice): ?>
            <td class="text-end tabular-nums">
              <div class="fw-semibold text-dark">Rp <?= number_format((float) $it['selling_price'], 0, ',', '.') ?></div>
              <?php if ($canSeeMargin): ?>
                <?php $buyP = (float) $it['purchase_price']; $sellP = (float) $it['selling_price']; if ($buyP > 0 && $sellP > 0): $marginPct = round((($sellP - $buyP) / $buyP) * 100, 1); ?>
                  <span class="badge <?= $marginPct >= 15 ? 'bg-success-lt' : 'bg-warning-lt' ?> mt-1" style="font-size:0.68rem;">Margin <?= number_format($marginPct, 1, ',', '.') ?>%</span>
                <?php endif; ?>
              <?php endif; ?>
            </td>
          <?php endif; ?>
          <td class="text-center">
            <?php if ((int) $it['stock_qty'] <= (int) $it['min_stock']): ?>
              <span class="badge bg-danger-lt fw-bold" title="Stok menipis atau di bawah batas minimum!"><?= esc($it['stock_qty']) ?></span>
            <?php else: ?>
              <span class="badge bg-success-lt fw-bold"><?= esc($it['stock_qty']) ?></span>
            <?php endif; ?>
          </td>
          <td class="text-center font-monospace small">
            <span class="text-danger fw-semibold" title="Batas Stok Minimum"><?= esc($it['min_stock']) ?></span>
          </td>
          <td class="text-center font-monospace small">
            <span class="text-primary fw-semibold" title="Batas Stok Maksimum"><?= (int) ($it['max_stock'] ?? 0) > 0 ? esc($it['max_stock']) : '&infin;' ?></span>
          </td>
          <?php if ($canManage): ?>
          <td class="text-end">
            <div class="d-inline-flex align-items-center gap-1">
              <a class="btn btn-sm btn-outline-warning" href="/products/edit/<?= esc($it['id']) ?>" title="Ubah data">
                <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="16" height="16" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M4 20h4l10.5 -10.5a2.828 2.828 0 1 0 -4 -4l-10.5 10.5v4"/></svg>
                Ubah
              </a>
              <form action="/products/delete/<?= esc($it['id']) ?>" method="post" class="d-inline" data-confirm="Apakah Anda yakin ingin menghapus produk <strong>'<?= esc($it['name']) ?>'</strong>?" data-confirm-title="Hapus Produk" data-confirm-btn="Ya, Hapus">
                <button class="btn btn-sm btn-outline-danger" type="submit" title="Hapus produk">
                  <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="16" height="16" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M4 7l16 0"/><path d="M10 11l0 6"/><path d="M14 11l0 6"/><path d="M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2 -2l1 -12"/><path d="M9 7v-3a1 1 0 0 1 1 -1h4a1 1 0 0 1 1 1v3"/></svg>
                  Hapus
                </button>
              </form>
            </div>
          </td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?= view('partials/pagination', ['pager' => $pager ?? null, 'query' => ['q' => $q ?? ''], 'label' => 'Produk']) ?>
  <?php endif; ?>
</div>

<?= $this->endSection() ?>
