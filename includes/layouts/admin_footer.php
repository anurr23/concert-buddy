    </main>

    <footer class="px-4 pb-6 text-center text-[11px] text-muted sm:px-6 lg:px-8">
        Concert Buddy v<?= APP_VERSION ?> · <?= date('Y') ?> · Semua transaksi tercatat otomatis.
    </footer>
</div>

<script src="<?= e(asset('vendor/chart.umd.min.js')) ?>"></script>
<script src="<?= e(asset('vendor/qrcode.min.js')) ?>"></script>
<script src="<?= e(asset('vendor/JsBarcode.all.min.js')) ?>"></script>
<script src="<?= e(asset('vendor/html5-qrcode.min.js')) ?>"></script>
<script src="<?= e(asset('vendor/jquery.min.js')) ?>"></script>
<script src="<?= e(asset('vendor/select2.min.js')) ?>"></script>
<script src="<?= e(asset('vendor/select2.id.js')) ?>"></script>
<script src="<?= e(asset('vendor/flatpickr.min.js')) ?>"></script>
<script src="<?= e(asset('vendor/flatpickr.id.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<?= $extraScripts ?? '' ?>
</body>
</html>
