<?php
$loaderIcon = app_icon_url();
$loaderName = (string) setting('site_name', APP_NAME);
?>
<div id="appLoader" class="app-loader" role="status" aria-live="polite" aria-label="Memuat aplikasi">
    <div class="app-loader-panel">
        <img src="<?= e($loaderIcon) ?>" alt="<?= e($loaderName) ?>" class="app-loader-icon" width="76" height="76">
        <p class="app-loader-name"><?= e($loaderName) ?></p>
        <div class="app-loader-dots" aria-hidden="true"><span></span><span></span><span></span></div>
        <p class="app-loader-text">Menyiapkan panggung...</p>
    </div>
</div>
<script>
(function () {
  var loader = document.getElementById('appLoader');
  if (!loader) return;

  var started = Date.now();
  var hiding = false;
  var hide = function () {
    if (hiding) return;
    hiding = true;

    var wait = Math.max(0, 1500 - (Date.now() - started));
    window.setTimeout(function () {
      document.documentElement.classList.add('app-ready');
      window.setTimeout(function () {
        if (loader.parentNode) loader.parentNode.removeChild(loader);
      }, 450);
    }, wait);
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', hide, { once: true });
  } else {
    hide();
  }

  window.setTimeout(hide, 6000);
})();
</script>
