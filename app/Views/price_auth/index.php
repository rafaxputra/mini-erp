<?= $this->extend('layout/main') ?>
<?= $this->section('content') ?>

<div class="row g-3">
  <div class="col-lg-6">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-transparent py-3 d-flex justify-content-between align-items-center">
        <h3 class="card-title m-0 fw-bold">Kode Otorisasi Perubahan Harga</h3>
        <span class="badge <?= $info['mode'] === 'auto' ? 'bg-azure-lt text-azure' : 'bg-indigo-lt text-indigo' ?> fw-semibold">
          <?= $info['mode'] === 'auto' ? 'Mode: Auto-Regenerate (2FA)' : 'Mode: Manual' ?>
        </span>
      </div>
      <div class="card-body text-center py-4">
        <div class="text-secondary small mb-2">
          Berikan kode ini kepada Staff Sales / Purchasing hanya jika perubahan harga pada PO atau SO disetujui.
        </div>

        <div class="my-3 py-3 px-4 rounded-3 bg-light border d-inline-block">
          <div id="authCodeDisplay" class="font-monospace fw-bold text-primary" style="font-size: 2.5rem; letter-spacing: 0.35rem;">
            <?= esc($info['code']) ?>
          </div>
        </div>

        <div class="mb-3">
          <button type="button" class="btn btn-sm btn-outline-secondary" id="copyCodeBtn">
            Salin Kode
          </button>
        </div>

        <?php if ($info['mode'] === 'auto'): ?>
          <div class="mx-auto mb-3" style="max-width: 320px;">
            <div class="d-flex justify-content-between small text-secondary mb-1">
              <span>Kode berganti otomatis setiap <?= (int) $info['interval'] ?> detik</span>
              <span><strong id="countdownText"><?= (int) $info['remaining_seconds'] ?></strong> dtk</span>
            </div>
            <div class="progress progress-sm">
              <?php $pct = $info['interval'] > 0 ? round(($info['remaining_seconds'] / $info['interval']) * 100) : 100; ?>
              <div id="countdownBar" class="progress-bar bg-azure" style="width: <?= $pct ?>%"></div>
            </div>
          </div>
        <?php else: ?>
          <div class="text-secondary small mb-3">
            Kode tetap berlaku sampai Anda menekan tombol <strong>Regenerate Kode</strong> di bawah.
          </div>
        <?php endif; ?>

        <form action="/price-auth/regenerate" method="post" class="d-inline">
          <button type="submit" class="btn btn-primary">
            <svg xmlns="http://www.w3.org/2000/svg" class="icon me-1" width="20" height="20" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M20 11a8.1 8.1 0 0 0 -15.5 -2m-.5 -4v4h4"/><path d="M4 13a8.1 8.1 0 0 0 15.5 2m.5 4v-4h-4"/></svg>
            <?= $info['mode'] === 'auto' ? 'Regenerate Secret & Kode Sekarang' : 'Regenerate Kode Manual' ?>
          </button>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-transparent py-3">
        <h3 class="card-title m-0 fw-bold">Pengaturan Mode Regenerate</h3>
      </div>
      <div class="card-body">
        <form action="/price-auth/mode" method="post">
          <div class="mb-3">
            <label class="form-label fw-semibold">Pilih Mode Kode Otorisasi</label>
            <div class="form-selectgroup form-selectgroup-boxes d-flex flex-column gap-2">
              <label class="form-selectgroup-item flex-fill">
                <input type="radio" name="mode" value="manual" class="form-selectgroup-input" <?= $info['mode'] === 'manual' ? 'checked' : '' ?>>
                <div class="form-selectgroup-label d-flex align-items-start p-3">
                  <div class="me-3"><span class="form-selectgroup-check"></span></div>
                  <div class="text-start">
                    <div class="fw-bold">Manual Regenerate</div>
                    <div class="text-secondary small">Kode tidak berubah otomatis. Manajer menekan tombol regenerate kapan pun ingin mengganti kode.</div>
                  </div>
                </div>
              </label>
              <label class="form-selectgroup-item flex-fill">
                <input type="radio" name="mode" value="auto" class="form-selectgroup-input" <?= $info['mode'] === 'auto' ? 'checked' : '' ?>>
                <div class="form-selectgroup-label d-flex align-items-start p-3">
                  <div class="me-3"><span class="form-selectgroup-check"></span></div>
                  <div class="text-start">
                    <div class="fw-bold">Auto-Regenerate (Seperti 2FA)</div>
                    <div class="text-secondary small">Sistem otomatis mengganti kode 6 digit secara berkala sesuai interval waktu (TOTP).</div>
                  </div>
                </div>
              </label>
            </div>
          </div>

          <div class="mb-3" id="intervalGroup" style="<?= $info['mode'] === 'auto' ? '' : 'display:none;' ?>">
            <label class="form-label fw-semibold">Interval Pergantian Kode (2FA)</label>
            <select name="totp_interval" class="form-select">
              <?php foreach ($allowedIntervals as $sec): ?>
                <?php $label = $sec >= 60 ? ($sec / 60) . ' Menit (' . $sec . ' detik)' : $sec . ' Detik'; ?>
                <option value="<?= $sec ?>" <?= (int) $info['interval'] === $sec ? 'selected' : '' ?>><?= esc($label) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="form-text">Tersedia masa tenggang 15 detik setelah pergantian agar staff sempat menekan tombol simpan.</div>
          </div>

          <button type="submit" class="btn btn-outline-primary">Simpan Pengaturan Mode</button>
        </form>
      </div>
    </div>
  </div>
</div>

<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>
document.querySelectorAll('input[name="mode"]').forEach(function (radio) {
  radio.addEventListener('change', function () {
    const grp = document.getElementById('intervalGroup');
    if (grp) grp.style.display = this.value === 'auto' ? '' : 'none';
  });
});

document.getElementById('copyCodeBtn')?.addEventListener('click', function () {
  const code = document.getElementById('authCodeDisplay')?.textContent.trim() || '';
  if (!code) return;
  navigator.clipboard?.writeText(code);
  const btn = this;
  const orig = btn.textContent;
  btn.textContent = 'Tersalin!';
  setTimeout(() => { btn.textContent = orig; }, 1500);
});

<?php if ($info['mode'] === 'auto'): ?>
(function () {
  let remaining = <?= (int) $info['remaining_seconds'] ?>;
  const interval = <?= (int) $info['interval'] ?>;
  const codeEl = document.getElementById('authCodeDisplay');
  const cdText = document.getElementById('countdownText');
  const cdBar = document.getElementById('countdownBar');

  async function refreshCode() {
    try {
      const res = await fetch('/price-auth/current', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
      if (!res.ok) return;
      const data = await res.json();
      if (data.code && codeEl) codeEl.textContent = data.code;
      if (typeof data.remaining_seconds === 'number') remaining = data.remaining_seconds;
    } catch (e) {}
  }

  setInterval(function () {
    remaining -= 1;
    if (remaining <= 0) {
      refreshCode();
      remaining = interval;
    }
    if (cdText) cdText.textContent = Math.max(0, remaining);
    if (cdBar && interval > 0) {
      cdBar.style.width = Math.max(0, Math.min(100, Math.round((remaining / interval) * 100))) + '%';
    }
  }, 1000);
})();
<?php endif; ?>
</script>
<?= $this->endSection() ?>
