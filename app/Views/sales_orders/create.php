<?= $this->extend('layout/main') ?>
<?= $this->section('content') ?>

<?php if (empty($customers) || empty($products)): ?>
  <div class="alert alert-warning mb-3">
    <div class="d-flex">
      <div>
        <svg xmlns="http://www.w3.org/2000/svg" class="icon alert-icon" width="24" height="24" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M12 9v4"/><path d="M12 17h.01"/><path d="M5 19h14a2 2 0 0 0 1.84 -2.75l-7.1 -12.25a2 2 0 0 0 -3.5 0l-7.1 12.25a2 2 0 0 0 1.75 2.75"/></svg>
      </div>
      <div>
        <div class="fw-bold">Data Master Belum Lengkap</div>
        <div class="text-secondary small">
          <?php if (empty($customers)): ?>
            Anda belum mendaftarkan data Pelanggan. Silakan buat pelanggan di menu <a href="/customers/create">Tambah Pelanggan</a> terlebih dahulu.<br>
          <?php endif; ?>
          <?php if (empty($products)): ?>
            Anda belum memiliki produk terdaftar. Silakan buat produk di menu <a href="/products/create">Tambah Produk</a> terlebih dahulu.
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>

<form action="/sales-orders/store" method="post" id="soForm">
  <!-- Kartu Informasi Pesanan -->
  <div class="card mb-3 border-0 shadow-sm">
    <div class="card-header bg-transparent py-3">
      <h3 class="card-title m-0 fw-bold">Informasi Pesanan Jual</h3>
    </div>
    <div class="card-body">
      <div class="row g-3">
        <div class="col-md-6">
          <label class="form-label required">Pelanggan</label>
          <select name="customer_id" class="form-select js-searchable" required autofocus>
            <option value="">-- Ketik / Pilih Pelanggan --</option>
            <?php foreach ($customers as $c): ?>
              <option value="<?= esc($c['id']) ?>" <?= (string) old('customer_id') === (string) $c['id'] ? 'selected' : '' ?>><?= esc($c['code']) ?> - <?= esc($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="form-text">Pelanggan yang membeli barang pada pesanan ini.</div>
        </div>
        <div class="col-md-3">
          <label class="form-label required">Tanggal Pesanan</label>
          <input type="date" name="order_date" class="form-control" value="<?= esc(old('order_date', date('Y-m-d'))) ?>" required>
        </div>
        <div class="col-md-3">
          <label class="form-label required">Gudang Pengirim</label>
          <select name="warehouse_id" id="warehouseSelect" class="form-select" required>
            <?php foreach ($warehouses as $w): ?>
              <option value="<?= esc($w['id']) ?>" <?= old('warehouse_id') ? ((string) old('warehouse_id') === (string) $w['id'] ? 'selected' : '') : ($w['is_default'] ? 'selected' : '') ?>><?= esc($w['name']) ?> (<?= esc($w['code']) ?>)</option>
            <?php endforeach; ?>
          </select>
          <div class="form-text">Gudang asal barang saat dikirim. Stok produk akan disesuaikan otomatis dengan gudang ini.</div>
        </div>
        <div class="col-12">
          <label class="form-label">Catatan Tambahan</label>
          <textarea name="notes" class="form-control" rows="2" placeholder="Contoh: Pesanan pelanggan rutin, kirim secepatnya"><?= esc(old('notes')) ?></textarea>
        </div>
      </div>
    </div>
  </div>

  <!-- Kartu Daftar Item Produk -->
  <div class="card mb-3 border-0 shadow-sm">
    <div class="card-header bg-transparent py-3 d-flex justify-content-between align-items-center">
      <h3 class="card-title m-0 fw-bold">Daftar Produk yang Dijual</h3>
      <button type="button" class="btn btn-sm btn-outline-primary" id="addRowBtn">
        <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="24" height="24" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M12 5l0 14"/><path d="M5 12l14 0"/></svg>
        Tambah Baris Produk
      </button>
    </div>
    <div class="table-responsive">
      <table class="table table-vcenter table-bordered mb-0">
        <thead class="table-light">
          <tr>
            <th>Pilih Produk</th>
            <th class="text-center" style="width: 120px;">Stok Gudang</th>
            <th class="text-center" style="width: 120px;">Stok Total</th>
            <th class="text-center" style="width: 140px;">Jumlah</th>
            <th style="width: 210px;">Harga Satuan Jual</th>
            <th class="text-end" style="width: 170px;">Subtotal</th>
            <th style="width: 60px;" class="text-center">Aksi</th>
          </tr>
        </thead>
        <tbody id="detailRows">
          <?php
            $oldProdIds = (array) old('product_id', []);
            $oldQtys = (array) old('qty', []);
            $oldPrices = (array) old('unit_price', []);
            $soRowsLoop = [];
            if (! empty($oldProdIds)) {
              foreach ($oldProdIds as $idx => $pid) {
                $rawP = str_replace('.', '', (string) ($oldPrices[$idx] ?? ''));
                $soRowsLoop[] = [
                  'product_id' => (int) $pid,
                  'qty' => max(1, (int) ($oldQtys[$idx] ?? 1)),
                  'unit_price' => $rawP !== '' ? (float) $rawP : 0,
                ];
              }
            } else {
              $soRowsLoop[] = ['product_id' => 0, 'qty' => 1, 'unit_price' => 0];
            }
            foreach ($soRowsLoop as $rItem):
          ?>
          <tr>
            <td>
              <select name="product_id[]" class="form-select product-select js-searchable" required>
                <option value="">-- Ketik / Pilih Produk --</option>
                <?php foreach ($products as $p): ?>
                  <option value="<?= esc($p['id']) ?>" data-price="<?= (int) $p['selling_price'] ?>" <?= $rItem['product_id'] === (int) $p['id'] ? 'selected' : '' ?>><?= esc($p['code']) ?> - <?= esc($p['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </td>
            <td>
              <input type="text" class="form-control text-center readonly-stat-box wh-stock-box" value="-" readonly tabindex="-1" title="Stok tersedia di gudang terpilih">
            </td>
            <td>
              <input type="text" class="form-control text-center readonly-stat-box total-stock-box" value="-" readonly tabindex="-1" title="Total stok di seluruh gudang">
            </td>
            <td><input type="number" name="qty[]" class="form-control qty text-center" min="1" value="<?= esc($rItem['qty']) ?>" style="min-width: 80px; font-weight: 600; font-size: 0.95rem;" required></td>
            <td>
              <div class="input-group">
                <span class="input-group-text">Rp</span>
                <input type="text" inputmode="numeric" name="unit_price[]" class="form-control price font-monospace js-rupiah" placeholder="0" value="<?= $rItem['unit_price'] > 0 ? number_format($rItem['unit_price'], 0, ',', '.') : '' ?>" required>
              </div>
            </td>
            <td class="subtotal text-end font-monospace">Rp 0</td>
            <td class="text-center">
              <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this);" title="Hapus baris">
                <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="16" height="16" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M4 7l16 0"/><path d="M10 11l0 6"/><path d="M14 11l0 6"/><path d="M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2 -2l1 -12"/><path d="M9 7v-3a1 1 0 0 1 1 -1h4a1 1 0 0 1 1 1v3"/></svg>
              </button>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="card-footer bg-transparent d-flex justify-content-end align-items-center gap-2">
      <span class="text-secondary">Total Nilai Pesanan:</span>
      <strong class="fs-4 text-primary font-monospace" id="totalAmount">Rp 0</strong>
    </div>
  </div>

  <div id="priceOverrideAuthBox" class="alert alert-warning border-warning mb-3" style="display:none;">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
      <div>
        <div class="fw-bold">Otorisasi Manajer Diperlukan</div>
        <div class="small">Anda mengubah harga satuan jual dari harga master produk. Minta dan masukkan kode otorisasi dari Manajer untuk menyimpan SO ini.</div>
      </div>
      <div style="min-width: 240px;">
        <input type="password" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" name="manager_auth_code" id="managerAuthCodeInput" class="form-control font-monospace text-center" placeholder="6 digit angka dari Manajer" autocomplete="off">
      </div>
    </div>
  </div>

  <div class="erp-sticky-action-bar">
    <div class="d-flex align-items-center gap-3">
      <span class="text-secondary small fw-semibold">Total Nilai Pesanan:</span>
      <span class="fw-bold fs-3 text-primary tabular-nums" id="stickyTotalAmount">Rp 0</span>
    </div>
    <div class="d-flex align-items-center gap-2 ms-auto">
      <a class="btn btn-outline-secondary" href="/sales-orders">Batal</a>
      <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-1 px-4">
        <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="20" height="20" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M6 4h8l4 4v10a2 2 0 0 1 -2 2h-10a2 2 0 0 1 -2 -2v-12a2 2 0 0 1 2 -2"/><path d="M12 14m-2 0a2 2 0 1 0 4 0a2 2 0 1 0 -4 0"/><path d="M14 4l0 4l-6 0l0 -4"/></svg>
        Simpan Pesanan Jual
      </button>
    </div>
  </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const src = document.getElementById('totalAmount');
  const dst = document.getElementById('stickyTotalAmount');
  if (src && dst && typeof MutationObserver !== 'undefined') {
    new MutationObserver(function () { dst.textContent = src.textContent; }).observe(src, { childList: true, characterData: true, subtree: true });
  }
});
</script>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>
const products = <?= json_encode(array_map(function ($p) { return ['id' => (int) $p['id'], 'code' => $p['code'], 'name' => $p['name'], 'price' => (int) $p['selling_price'], 'stock' => (int) $p['stock_qty']]; }, $products)) ?>;
const warehouseStocks = <?= json_encode($warehouseStocks ?? []) ?>;

function getWarehouseStock(whId, prodId) {
  if (warehouseStocks[whId] && warehouseStocks[whId][prodId] !== undefined) {
    return parseInt(warehouseStocks[whId][prodId]) || 0;
  }
  return 0;
}

function getSelectedWarehouseInfo() {
  const whSelect = document.getElementById('warehouseSelect');
  const whId = parseInt(whSelect.value) || 0;
  const opt = whSelect.options[whSelect.selectedIndex];
  const whName = opt ? opt.text.split('(')[0].trim() : 'Gudang Terpilih';
  return { id: whId, name: whName };
}

function buildProductOptionText(p, wh) {
  return `${p.code} - ${p.name}`;
}

function updateRowProductInfo(row) {
  const sel = row.querySelector('.product-select');
  const whBox = row.querySelector('.wh-stock-box');
  const totalBox = row.querySelector('.total-stock-box');
  if (!sel || !whBox || !totalBox) return;

  whBox.classList.remove('is-stock-ok', 'is-stock-empty');
  if (!sel.value) {
    whBox.value = '-';
    totalBox.value = '-';
    return;
  }
  const wh = getSelectedWarehouseInfo();
  const pid = parseInt(sel.value);
  const prod = products.find(p => p.id === pid);
  if (!prod) {
    whBox.value = '-';
    totalBox.value = '-';
    return;
  }
  const whStock = getWarehouseStock(wh.id, pid);
  whBox.value = whStock.toLocaleString('id-ID');
  whBox.classList.add(whStock > 0 ? 'is-stock-ok' : 'is-stock-empty');
  totalBox.value = (parseInt(prod.stock, 10) || 0).toLocaleString('id-ID');
}

function checkQtyStockWarning(row) {
  const sel = row.querySelector('.product-select');
  const qtyInput = row.querySelector('.qty');
  if (!sel || !qtyInput || !sel.value) return;
  const wh = getSelectedWarehouseInfo();
  const pid = parseInt(sel.value);
  const whStock = getWarehouseStock(wh.id, pid);
  const qty = parseFloat(qtyInput.value) || 0;

  let warnEl = row.querySelector('.stock-warning');
  if (!warnEl) {
    warnEl = document.createElement('div');
    warnEl.className = 'stock-warning text-danger small mt-1';
    qtyInput.parentNode.appendChild(warnEl);
  }

  if (qty > whStock) {
    const shortage = qty - Math.max(0, whStock);
    const whSelect = document.getElementById('warehouseSelect');
    const enoughAlts = [];
    const partialAlts = [];
    if (whSelect) {
      Array.from(whSelect.options).forEach(function (opt) {
        const otherId = parseInt(opt.value) || 0;
        if (!otherId || otherId === wh.id) return;
        const otherStock = getWarehouseStock(otherId, pid);
        const otherName = opt.text.split('(')[0].trim();
        if (otherStock >= qty) {
          enoughAlts.push(`${otherName} (${otherStock})`);
        } else if (otherStock > 0) {
          partialAlts.push(`${otherName} (${otherStock})`);
        }
      });
    }
    warnEl.className = 'stock-warning text-warning small mt-1 fw-semibold';
    if (enoughAlts.length > 0) {
      warnEl.textContent = `Stok di ${wh.name} hanya ${whStock}, tetapi cukup di ${enoughAlts.join(', ')}. Pertimbangkan ganti Gudang Pengirim, atau lanjut simpan untuk minta pengadaan ${shortage} unit.`;
    } else if (partialAlts.length > 0) {
      warnEl.textContent = `Stok di ${wh.name} hanya ${whStock} (gudang lain: ${partialAlts.join(', ')}). Kekurangan ${shortage} unit akan dikirim ke Purchasing.`;
    } else {
      warnEl.textContent = `Stok di ${wh.name} hanya ${whStock}. Kekurangan ${shortage} unit akan otomatis dikirim ke Purchasing.`;
    }
    qtyInput.classList.remove('is-invalid');
  } else {
    warnEl.textContent = '';
    qtyInput.classList.remove('is-invalid');
  }
}

function syncAllProductStockLabels() {
  const wh = getSelectedWarehouseInfo();
  document.querySelectorAll('#detailRows .product-select').forEach(function (sel) {
    const curVal = sel.value;
    Array.from(sel.options).forEach(function (opt) {
      if (!opt.value) return;
      const pid = parseInt(opt.value);
      const prod = products.find(p => p.id === pid);
      if (!prod) return;
      const whStock = getWarehouseStock(wh.id, pid);
      opt.text = buildProductOptionText(prod, wh);
      opt.setAttribute('data-stock', whStock);
    });

    const row = sel.closest('tr');
    if (row) {
      updateRowProductInfo(row);
      checkQtyStockWarning(row);
    }
  });
}

function formatRupiahInput(el) {
  let val = (el.value || '').toString().trim();
  if (val.indexOf('.') !== -1 && val.indexOf(',') === -1) {
    const parts = val.split('.');
    if (parts.length === 2 && (parts[1] === '00' || parts[1] === '0')) {
      val = parts[0];
    }
  }
  const digits = val.replace(/\D/g, '');
  el.value = digits ? digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.') : '';
}
function priceValue(el) {
  return parseFloat((el.value || '').replace(/\./g, '')) || 0;
}
function recalc() {
  let total = 0;
  document.querySelectorAll('#detailRows tr').forEach(function (row) {
    const qty = parseFloat(row.querySelector('.qty').value) || 0;
    const price = priceValue(row.querySelector('.price'));
    const sub = qty * price;
    row.querySelector('.subtotal').textContent = 'Rp ' + sub.toLocaleString('id-ID');
    total += sub;
    checkQtyStockWarning(row);
  });
  document.getElementById('totalAmount').textContent = 'Rp ' + total.toLocaleString('id-ID');
  checkPriceOverrides();
}

function checkPriceOverrides() {
  let changed = false;
  document.querySelectorAll('#detailRows tr').forEach(function (row) {
    const sel = row.querySelector('.product-select');
    const priceInput = row.querySelector('.price');
    const opt = sel ? Array.from(sel.options).find(o => o.value === sel.value) : null;
    if (!opt || !opt.value) {
      priceInput?.classList.remove('border-warning');
      return;
    }
    const masterPrice = parseInt(opt.getAttribute('data-price') || '0', 10) || 0;
    const currentPrice = Math.round(priceValue(priceInput));
    if (currentPrice !== masterPrice) {
      changed = true;
      priceInput.classList.add('border-warning');
    } else {
      priceInput.classList.remove('border-warning');
    }
  });
  const box = document.getElementById('priceOverrideAuthBox');
  const inp = document.getElementById('managerAuthCodeInput');
  if (box && inp) {
    box.style.display = changed ? '' : 'none';
    inp.required = changed;
    if (!changed) inp.value = '';
  }
  return changed;
}
function bindPrice(input) {
  input.addEventListener('input', function () { formatRupiahInput(input); recalc(); });
}
function updateProductDropdowns() {
  const selects = document.querySelectorAll('#detailRows .product-select');
  const selectedValues = [];

  selects.forEach(function (sel) {
    if (sel.value) {
      selectedValues.push(sel.value);
    }
  });

  selects.forEach(function (sel) {
    const currentVal = sel.value;
    Array.from(sel.options).forEach(function (opt) {
      if (!opt.value) {
        opt.disabled = false;
        opt.hidden = false;
        return;
      }

      if (selectedValues.includes(opt.value) && opt.value !== currentVal) {
        opt.disabled = true;
        opt.hidden = true;
      } else {
        opt.disabled = false;
        opt.hidden = false;
      }
    });
    if (sel.tomselect) {
      sel.tomselect.sync();
      Object.keys(sel.tomselect.options).forEach(function (k) {
        const shouldDisable = k !== '' && k !== currentVal && selectedValues.includes(k);
        sel.tomselect.options[k].disabled = shouldDisable;
      });
      sel.tomselect.refreshOptions(false);
    }
  });

  const addBtn = document.getElementById('addRowBtn');
  if (addBtn) {
    const totalCatalogProducts = products.length;
    if (selects.length >= totalCatalogProducts) {
      addBtn.disabled = true;
      addBtn.title = 'Seluruh produk katalog sudah dipilih';
    } else {
      addBtn.disabled = false;
      addBtn.title = '';
    }
  }
}

function removeRow(btn) {
  const tbody = document.getElementById('detailRows');
  if (tbody.querySelectorAll('tr').length > 1) {
    btn.closest('tr').remove();
    updateProductDropdowns();
    recalc();
  } else {
    alert('Pesanan harus memiliki minimal 1 produk.');
  }
}

function addRow() {
  const tbody = document.getElementById('detailRows');
  const row = document.createElement('tr');
  const wh = getSelectedWarehouseInfo();
  let opts = '<option value="">-- Pilih Produk --</option>';
  products.forEach(function (p) {
    const whStock = getWarehouseStock(wh.id, p.id);
    const label = buildProductOptionText(p, wh);
    opts += '<option value="' + p.id + '" data-price="' + Math.round(p.price) + '" data-stock="' + whStock + '">' + label + '</option>';
  });
  row.innerHTML = '<td><select name="product_id[]" class="form-select product-select js-searchable" required>' + opts + '</select></td>'
    + '<td><input type="text" class="form-control text-center readonly-stat-box wh-stock-box" value="-" readonly tabindex="-1" title="Stok tersedia di gudang terpilih"></td>'
    + '<td><input type="text" class="form-control text-center readonly-stat-box total-stock-box" value="-" readonly tabindex="-1" title="Total stok di seluruh gudang"></td>'
    + '<td><input type="number" name="qty[]" class="form-control qty text-center" min="1" value="1" style="min-width: 80px; font-weight: 600; font-size: 0.95rem;" required></td>'
    + '<td><div class="input-group"><span class="input-group-text">Rp</span><input type="text" inputmode="numeric" name="unit_price[]" class="form-control price font-monospace js-rupiah" placeholder="0" required></div></td>'
    + '<td class="subtotal text-end font-monospace">Rp 0</td>'
    + '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this);" title="Hapus baris"><svg xmlns="http://www.w3.org/2000/svg" class="icon" width="16" height="16" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M4 7l16 0"/><path d="M10 11l0 6"/><path d="M14 11l0 6"/><path d="M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2 -2l1 -12"/><path d="M9 7v-3a1 1 0 0 1 1 -1h4a1 1 0 0 1 1 1v3"/></svg></button></td>';
  tbody.appendChild(row);
  const newSelect = row.querySelector('.product-select');
  if (typeof window.initSearchableSelect === 'function') {
    window.initSearchableSelect(newSelect);
  }
  row.querySelector('.product-select').addEventListener('change', function () {
    const sel = this;
    const opt = Array.from(sel.options).find(o => o.value === sel.value);
    const priceEl = row.querySelector('.price');
    const rawPrice = opt ? (opt.getAttribute('data-price') || '0') : '0';
    priceEl.value = parseInt(rawPrice, 10) || 0;
    formatRupiahInput(priceEl);
    updateRowProductInfo(row);
    updateProductDropdowns();
    recalc();
  });
  row.querySelectorAll('.qty').forEach(function (el) { el.addEventListener('input', recalc); });
  bindPrice(row.querySelector('.price'));
  updateProductDropdowns();
  recalc();
  if (newSelect && newSelect.tomselect) {
    newSelect.tomselect.focus();
  }
}

document.addEventListener('keydown', function (e) {
  if (e.altKey && (e.key === 't' || e.key === 'T')) {
    e.preventDefault();
    const btn = document.getElementById('addRowBtn');
    if (btn && !btn.disabled) btn.click();
  } else if ((e.ctrlKey || e.metaKey) && (e.key === 's' || e.key === 'S')) {
    e.preventDefault();
    const form = document.querySelector('form[action="/sales-orders/store"]');
    if (form) form.requestSubmit();
  }
});

document.getElementById('warehouseSelect').addEventListener('change', function () {
  syncAllProductStockLabels();
  updateProductDropdowns();
  recalc();
});

document.getElementById('addRowBtn').addEventListener('click', addRow);
document.querySelectorAll('#detailRows .qty').forEach(function (el) { el.addEventListener('input', recalc); });
document.querySelectorAll('#detailRows .price').forEach(function (el) { bindPrice(el); });
document.querySelectorAll('#detailRows .product-select').forEach(function (sel) {
  sel.addEventListener('change', function () {
    const row = this.closest('tr');
    const opt = Array.from(this.options).find(o => o.value === this.value);
    const priceEl = row.querySelector('.price');
    const rawPrice = opt ? (opt.getAttribute('data-price') || '0') : '0';
    priceEl.value = parseInt(rawPrice, 10) || 0;
    formatRupiahInput(priceEl);
    updateRowProductInfo(row);
    updateProductDropdowns();
    recalc();
  });
});
syncAllProductStockLabels();
updateProductDropdowns();
recalc();

document.getElementById('soForm')?.addEventListener('submit', function (e) {
  if (checkPriceOverrides()) {
    const authInp = document.getElementById('managerAuthCodeInput');
    if (!authInp || !authInp.value.trim()) {
      e.preventDefault();
      alert('Harga produk diubah dari harga master. Masukkan kode otorisasi dari Manajer terlebih dahulu.');
      authInp?.focus();
      return false;
    }
  }
});
</script>
<?= $this->endSection() ?>
