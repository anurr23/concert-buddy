<?php

require_once dirname(__DIR__) . '/config/config.php';
require_login();

if (!is_staff()) {
    abort(403, 'Halaman ini hanya untuk staf.');
}

$user = current_user();
$prefs = sidebar_default_preferences();
$theme = sidebar_theme($prefs);

$presets = [
    ['name' => 'Midnight', 'style' => 'gradient', 'start' => '#5B2A8C', 'end' => '#2E1F4A'],
    ['name' => 'Neon', 'style' => 'gradient', 'start' => '#9B51D0', 'end' => '#E45BAF'],
    ['name' => 'Violet Pink', 'style' => 'gradient', 'start' => '#713BB0', 'end' => '#DC5576'],
    ['name' => 'Deep Ocean', 'style' => 'gradient', 'start' => '#1E3A5F', 'end' => '#0F172A'],
    ['name' => 'Emerald', 'style' => 'gradient', 'start' => '#166534', 'end' => '#052E16'],
    ['name' => 'Solid Violet', 'style' => 'solid', 'start' => '#713BB0', 'end' => '#713BB0'],
    ['name' => 'Solid Pink', 'style' => 'solid', 'start' => '#DC5576', 'end' => '#DC5576'],
    ['name' => 'Solid Ink', 'style' => 'solid', 'start' => '#2E1F4A', 'end' => '#2E1F4A'],
    ['name' => 'Soft Lavender', 'style' => 'gradient', 'start' => '#F6EEFC', 'end' => '#EADCF6'],
];

$pageTitle = 'Tampilan Sidebar';
$pageSubtitle = 'Atur warna sidebar khusus untuk akun kamu.';
$active = 'admin/appearance';
require APP_ROOT . '/includes/layouts/admin_header.php';
?>
<div class="mb-5">
    <p class="section-eyebrow">Tampilan</p>
    <h2 class="text-xl font-bold sm:text-2xl">Tampilan sidebar</h2>
    <p class="mt-0.5 text-xs text-muted">Disimpan di localStorage browser ini. Tidak masuk database.</p>
</div>

<div class="grid gap-4 xl:grid-cols-[1fr_360px] xl:items-start">
    <form class="card card-pad" data-sidebar-form>
        <div>
            <h3 class="text-sm font-bold">Warna sidebar</h3>
            <p class="mt-1 text-xs text-muted">Pilih solid atau gradasi. Warna teks menyesuaikan otomatis.</p>
        </div>

        <div class="mt-4 grid gap-3 sm:grid-cols-2">
            <?php foreach (['solid' => ['Solid', 'Satu warna penuh'], 'gradient' => ['Gradasi', 'Dua warna bertransisi']] as $key => $label): ?>
                <label class="flex cursor-pointer items-start gap-3 rounded-2xl border border-line p-4 transition hover:border-brand-300 has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50/50">
                    <input type="radio" name="sidebar_style" value="<?= e($key) ?>" class="mt-0.5 h-4 w-4 border-brand-300 text-brand-700 focus:ring-brand-500" <?= $prefs['style'] === $key ? 'checked' : '' ?>>
                    <span>
                        <span class="block text-sm font-bold"><?= e($label[0]) ?></span>
                        <span class="mt-0.5 block text-[11px] text-muted"><?= e($label[1]) ?></span>
                    </span>
                </label>
            <?php endforeach; ?>
        </div>

        <div class="mt-5 grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label" for="sidebar_color_start">Warna utama</label>
                <div class="flex items-center gap-3 rounded-xl border border-line bg-white p-2">
                    <input id="sidebar_color_start" type="color" name="sidebar_color_start" value="<?= e($prefs['start']) ?>" class="h-10 w-14 cursor-pointer rounded-lg border-0 bg-transparent p-0">
                    <input type="text" value="<?= e($prefs['start']) ?>" class="input border-0 py-1.5 font-mono text-xs uppercase shadow-none" data-color-text="sidebar_color_start" maxlength="7" aria-label="Kode warna utama">
                </div>
            </div>
            <div>
                <label class="label" for="sidebar_color_end">Warna kedua / akhir</label>
                <div class="flex items-center gap-3 rounded-xl border border-line bg-white p-2">
                    <input id="sidebar_color_end" type="color" name="sidebar_color_end" value="<?= e($prefs['end']) ?>" class="h-10 w-14 cursor-pointer rounded-lg border-0 bg-transparent p-0">
                    <input type="text" value="<?= e($prefs['end']) ?>" class="input border-0 py-1.5 font-mono text-xs uppercase shadow-none" data-color-text="sidebar_color_end" maxlength="7" aria-label="Kode warna akhir">
                </div>
            </div>
        </div>
        <p class="hint">Kode hex 6 digit, contoh <span class="font-mono">#5B2A8C</span>. Gunakan warna gelap untuk hasil paling nyaman.</p>

        <div class="mt-5">
            <p class="label">Preset cepat</p>
            <div class="mt-2 flex flex-wrap gap-2">
                <?php foreach ($presets as $preset): ?>
                    <button type="button" class="group flex items-center gap-2 rounded-xl border border-line bg-white px-2.5 py-2 text-left transition hover:border-brand-300 hover:bg-brand-50/50" data-preset data-style="<?= e($preset['style']) ?>" data-start="<?= e($preset['start']) ?>" data-end="<?= e($preset['end']) ?>">
                        <span class="h-7 w-7 rounded-lg ring-1 ring-black/5" style="background:<?= $preset['style'] === 'solid' ? e($preset['start']) : 'linear-gradient(135deg,' . e($preset['start']) . ',' . e($preset['end']) . ')' ?>"></span>
                        <span class="text-[11px] font-semibold"><?= e($preset['name']) ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="mt-5 flex flex-wrap items-center gap-2">
            <button type="button" class="btn-primary" data-sidebar-save><?= icon('save', 'h-4 w-4') ?> Simpan tampilan</button>
            <button type="button" class="btn-outline" data-sidebar-reset><?= icon('refresh', 'h-4 w-4') ?> Reset default</button>
            <a href="<?= e(url('admin/dashboard.php')) ?>" class="btn-ghost">Batal</a>
            <p class="basis-full text-[11px] font-semibold text-muted" data-sidebar-status aria-live="polite"></p>
        </div>
    </form>

    <aside class="card overflow-hidden xl:sticky xl:top-24">
        <div class="border-b border-line/70 bg-brand-50/50 px-4 py-3">
            <p class="text-sm font-bold">Preview</p>
            <p class="text-[11px] text-muted">Perubahan langsung terlihat</p>
        </div>
        <div class="p-4">
            <div class="sidebar-shell overflow-hidden rounded-2xl p-3 shadow-lift" style="<?= e($theme['style']) ?>" data-sidebar-preview>
                <div class="flex items-center gap-2.5 rounded-xl px-2 py-2">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-white/10 text-white ring-1 ring-white/20"><?= icon('music', 'h-4 w-4', 2) ?></span>
                    <span class="leading-tight">
                        <span class="block text-xs font-bold">Concert Buddy</span>
                        <span class="block text-[9px] uppercase tracking-[0.16em] text-white/50"><?= e(role_label($role)) ?> Panel</span>
                    </span>
                </div>
                <div class="mt-3 space-y-1">
                    <span class="sidebar-label block px-2 pt-1">Utama</span>
                    <span class="sidebar-link sidebar-link-active"><span class="h-4 w-4 rounded bg-white/20"></span> Dashboard</span>
                    <span class="sidebar-link"><span class="h-4 w-4 rounded bg-white/10"></span> Event & Jadwal</span>
                    <span class="sidebar-link"><span class="h-4 w-4 rounded bg-white/10"></span> Laporan</span>
                </div>
                <div class="mt-3 flex items-center gap-2 rounded-xl bg-white/10 p-2">
                    <?= avatar($user, 'h-7 w-7') ?>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-[10px] font-semibold text-white"><?= e($user['name']) ?></span>
                        <span class="block truncate text-[9px] text-white/50"><?= e($user['email']) ?></span>
                    </span>
                </div>
            </div>
        </div>
    </aside>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
(function () {
  const preview = document.querySelector('[data-sidebar-preview]');
  const styleInputs = document.querySelectorAll('input[name="sidebar_style"]');
  const start = document.getElementById('sidebar_color_start');
  const end = document.getElementById('sidebar_color_end');
  const status = document.querySelector('[data-sidebar-status]');
  const saveButton = document.querySelector('[data-sidebar-save]');
  const resetButton = document.querySelector('[data-sidebar-reset]');
  const api = window.cbSidebarTheme;

  if (!preview || !start || !end || !api) return;

  const currentTheme = () => ({
    mode: document.querySelector('input[name="sidebar_style"]:checked')?.value || 'gradient',
    start: start.value.toUpperCase(),
    end: end.value.toUpperCase(),
  });

  const syncText = (input) => {
    const text = document.querySelector(`[data-color-text="${input.id}"]`);
    if (text) text.value = input.value.toUpperCase();
  };

  const apply = (theme = currentTheme()) => {
    const normalized = api.normalize(theme);
    if (!normalized) return;
    api.apply(normalized, preview);
    api.apply(normalized);
  };

  const setControls = (theme) => {
    const normalized = api.normalize(theme) || api.defaults;
    start.value = normalized.start;
    end.value = normalized.end;
    styleInputs.forEach((input) => input.checked = input.value === normalized.mode);
    syncText(start);
    syncText(end);
  };

  const initial = api.read() || api.defaults;
  setControls(initial);
  apply(initial);

  start.addEventListener('input', () => { syncText(start); apply(); });
  end.addEventListener('input', () => { syncText(end); apply(); });
  styleInputs.forEach((input) => input.addEventListener('change', () => apply()));

  document.querySelectorAll('[data-preset]').forEach((button) => {
    button.addEventListener('click', () => {
      start.value = button.dataset.start;
      end.value = button.dataset.end;
      styleInputs.forEach((input) => input.checked = input.value === button.dataset.style);
      syncText(start);
      syncText(end);
      apply();
    });
  });

  document.querySelectorAll('[data-color-text]').forEach((input) => {
    input.addEventListener('input', () => {
      const color = document.getElementById(input.dataset.colorText);
      if (color && /^#[0-9A-Fa-f]{6}$/.test(input.value)) {
        color.value = input.value;
        apply();
      }
    });
  });

  saveButton?.addEventListener('click', () => {
    const saved = api.save(currentTheme());
    if (!saved) {
      if (status) status.textContent = 'Warna tidak valid. Gunakan format hex 6 digit.';
      return;
    }

    apply(saved);
    if (status) status.textContent = 'Tampilan disimpan di localStorage browser ini.';
  });

  resetButton?.addEventListener('click', () => {
    api.reset();
    setControls(api.defaults);
    apply(api.defaults);
    if (status) status.textContent = 'Tampilan dikembalikan ke default.';
  });
})();
</script>
HTML;
require APP_ROOT . '/includes/layouts/admin_footer.php';
?>
