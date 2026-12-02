<?= $this->extend('layout/main') ?>
<?= $this->section('content') ?>
<div class="card erp-login-split">
  <div class="row g-0">
    <!-- Left Corporate Slate Panel -->
    <div class="col-lg-5 d-none d-lg-flex flex-column justify-content-between p-5 erp-login-slate">
      <div>
        <img src="<?= base_url('img/logo.png') ?>" width="56" height="56" alt="PT Nusantara Distribusi" class="rounded bg-white p-1 mb-4">
        <div class="fw-bold fs-2 text-white lh-sm mb-2">PT Nusantara Distribusi</div>
        <div class="text-secondary small">Sistem Manajemen Distribusi &amp; Persediaan</div>
      </div>

      <div class="text-secondary small">
        &copy; <?= date('Y') ?> PT Nusantara Distribusi
      </div>
    </div>

    <!-- Right Clean Form Panel -->
    <div class="col-lg-7 bg-white">
      <div class="card-body p-4 p-lg-5">
        <div class="d-flex d-lg-none align-items-center gap-2 mb-4">
          <img src="<?= base_url('img/logo.png') ?>" width="36" height="36" alt="PT Nusantara Distribusi">
          <div>
            <div class="fw-bold text-dark lh-1">PT Nusantara Distribusi</div>
            <div class="small text-secondary">Mini ERP</div>
          </div>
        </div>

        <h2 class="h2 fw-bold mb-1">Masuk ke Mini ERP</h2>
        <p class="text-secondary small mb-4">Masukkan email dan password akun perusahaan Anda.</p>

        <?php if (session()->getFlashdata('error')): ?>
          <div class="alert alert-danger alert-dismissible mb-3" role="alert">
            <div class="d-flex align-items-center">
              <svg xmlns="http://www.w3.org/2000/svg" class="icon alert-icon me-2" width="20" height="20" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><circle cx="12" cy="12" r="9"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
              <div><?= esc(session()->getFlashdata('error')) ?></div>
            </div>
            <a class="btn-close" data-bs-dismiss="alert" aria-label="close"></a>
          </div>
        <?php endif; ?>

        <?php if (session()->getFlashdata('info')): ?>
          <div class="alert alert-info alert-dismissible mb-3" role="alert">
            <div class="d-flex align-items-center">
              <svg xmlns="http://www.w3.org/2000/svg" class="icon alert-icon me-2" width="20" height="20" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><circle cx="12" cy="12" r="9"/><line x1="12" y1="8" x2="12.01" y2="8"/><polyline points="11 12 12 12 12 16 13 16"/></svg>
              <div><?= esc(session()->getFlashdata('info')) ?></div>
            </div>
            <a class="btn-close" data-bs-dismiss="alert" aria-label="close"></a>
          </div>
        <?php endif; ?>

        <?php if (session()->getFlashdata('success')): ?>
          <div class="alert alert-success alert-dismissible mb-3" role="alert">
            <div class="d-flex align-items-center">
              <svg xmlns="http://www.w3.org/2000/svg" class="icon alert-icon me-2" width="20" height="20" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M5 12l5 5l10 -10"/></svg>
              <div><?= esc(session()->getFlashdata('success')) ?></div>
            </div>
            <a class="btn-close" data-bs-dismiss="alert" aria-label="close"></a>
          </div>
        <?php endif; ?>

        <?php $loginErrors = session()->getFlashdata('errors'); ?>
        <?php if (! empty($loginErrors)): ?>
          <div class="alert alert-warning alert-dismissible mb-3" role="alert">
            <div class="d-flex align-items-start">
              <svg xmlns="http://www.w3.org/2000/svg" class="icon alert-icon me-2 mt-1" width="20" height="20" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M12 9v4"/><path d="M12 17h.01"/><path d="M5 19h14a2 2 0 0 0 1.84 -2.75l-7.1 -12.25a2 2 0 0 0 -3.5 0l-7.1 12.25a2 2 0 0 0 1.75 2.75"/></svg>
              <div>
                <ul class="mb-0 ps-2">
                  <?php foreach ((array) $loginErrors as $err): ?>
                    <li><?= esc($err) ?></li>
                  <?php endforeach; ?>
                </ul>
              </div>
            </div>
            <a class="btn-close" data-bs-dismiss="alert" aria-label="close"></a>
          </div>
        <?php endif; ?>

        <form action="/auth/login" method="post" id="loginForm">
          <?= csrf_field() ?>
          <div class="mb-3">
            <label class="form-label fw-semibold">Email</label>
            <input type="email" name="email" id="loginEmail" class="form-control" placeholder="nama@nusantara.test" value="<?= esc(old('email')) ?>" required autofocus>
          </div>
          <div class="mb-4">
            <label class="form-label fw-semibold">Password</label>
            <div class="input-group input-group-flat">
              <input type="password" name="password" id="loginPassword" class="form-control" placeholder="Minimal 6 karakter" required minlength="6">
              <span class="input-group-text">
                <a href="#" class="link-secondary" id="togglePassword" title="Tampilkan password" tabindex="-1">
                  <svg xmlns="http://www.w3.org/2000/svg" class="icon m-0" width="18" height="18" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M10 12a2 2 0 1 0 4 0a2 2 0 0 0 -4 0"/><path d="M21 12c-2.4 4 -5.4 6 -9 6c-3.6 0 -6.6 -2 -9 -6c2.4 -4 5.4 -6 9 -6c3.6 0 6.6 2 9 6"/></svg>
                </a>
              </span>
            </div>
          </div>
          <button type="submit" class="btn btn-primary w-100">Masuk</button>
        </form>

        <div class="hr-text text-secondary my-4">Akun Demo</div>
        <div class="d-flex flex-wrap gap-1 justify-content-center">
          <button type="button" class="btn btn-sm btn-outline-secondary demo-login-btn" data-email="admin@nusantara.test" data-pass="admin123">Admin</button>
          <button type="button" class="btn btn-sm btn-outline-secondary demo-login-btn" data-email="purchasing@nusantara.test" data-pass="purchasing123">Purchasing</button>
          <button type="button" class="btn btn-sm btn-outline-secondary demo-login-btn" data-email="gudang@nusantara.test" data-pass="gudang123">Gudang</button>
          <button type="button" class="btn btn-sm btn-outline-secondary demo-login-btn" data-email="sales@nusantara.test" data-pass="sales123">Sales</button>
          <button type="button" class="btn btn-sm btn-outline-secondary demo-login-btn" data-email="manajemen@nusantara.test" data-pass="manajemen123">Manajemen</button>
        </div>
      </div>
    </div>
  </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const emailInput = document.getElementById('loginEmail');
  const passInput = document.getElementById('loginPassword');
  const toggleBtn = document.getElementById('togglePassword');

  document.querySelectorAll('.demo-login-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (emailInput && passInput) {
        emailInput.value = this.dataset.email;
        passInput.value = this.dataset.pass;
        emailInput.focus();
      }
    });
  });

  if (toggleBtn && passInput) {
    toggleBtn.addEventListener('click', function (e) {
      e.preventDefault();
      const isPassword = passInput.type === 'password';
      passInput.type = isPassword ? 'text' : 'password';
      this.classList.toggle('text-primary', isPassword);
    });
  }
});
</script>
<?= $this->endSection() ?>
