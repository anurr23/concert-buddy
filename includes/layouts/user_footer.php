<?php
$user = current_user();
$active = $active ?? '';
?>
    </main>

    <footer class="hidden border-t border-line/70 bg-white/60 lg:block">
        <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-6 py-6 text-xs text-muted">
            <p>© <?= date('Y') ?> Concert Buddy. Live the moment.</p>
            <div class="flex items-center gap-5">
                <a class="hover:text-brand-700" href="<?= e(url('user/search.php')) ?>">Jelajahi</a>
                <a class="hover:text-brand-700" href="<?= e(url('user/communities.php')) ?>">Komunitas</a>
                <a class="hover:text-brand-700" href="<?= e(url('user/profile.php')) ?>">Akun</a>
            </div>
        </div>
    </footer>
</div>

<?php if ($user): ?>
    <nav class="bottom-nav" aria-label="Navigasi utama">
        <div class="mx-auto flex max-w-lg">
            <a href="<?= e(url('user/home.php')) ?>" class="bottom-nav-item <?= $active === 'home' ? 'bottom-nav-item-active' : '' ?>">
                <?= icon('home', 'h-5 w-5') ?><span>Home</span>
            </a>
            <a href="<?= e(url('user/search.php')) ?>" class="bottom-nav-item <?= $active === 'search' ? 'bottom-nav-item-active' : '' ?>">
                <?= icon('search', 'h-5 w-5') ?><span>Cari</span>
            </a>
            <a href="<?= e(url('user/tickets.php')) ?>" class="bottom-nav-item <?= $active === 'tickets' ? 'bottom-nav-item-active' : '' ?>">
                <?= icon('ticket', 'h-5 w-5') ?><span>Tiket</span>
            </a>
            <a href="<?= e(url('user/communities.php')) ?>" class="bottom-nav-item <?= $active === 'communities' ? 'bottom-nav-item-active' : '' ?>">
                <?= icon('globe', 'h-5 w-5') ?><span>Komunitas</span>
            </a>
            <a href="<?= e(url('user/profile.php')) ?>" class="bottom-nav-item <?= $active === 'profile' ? 'bottom-nav-item-active' : '' ?>">
                <?= icon('user', 'h-5 w-5') ?><span>Profil</span>
            </a>
        </div>
    </nav>
<?php endif; ?>

<script src="<?= e(asset('vendor/jquery.min.js')) ?>"></script>
<script src="<?= e(asset('vendor/select2.min.js')) ?>"></script>
<script src="<?= e(asset('vendor/select2.id.js')) ?>"></script>
<script src="<?= e(asset('vendor/qrcode.min.js')) ?>"></script>
<script src="<?= e(asset('vendor/JsBarcode.all.min.js')) ?>"></script>
<script src="<?= e(asset('vendor/flatpickr.min.js')) ?>"></script>
<script src="<?= e(asset('vendor/flatpickr.id.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<?= $extraScripts ?? '' ?>
</body>
</html>
