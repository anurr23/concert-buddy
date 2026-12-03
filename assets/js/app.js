(() => {
  'use strict';

  const $ = (selector, scope = document) => scope.querySelector(selector);
  const $$ = (selector, scope = document) => Array.from(scope.querySelectorAll(selector));

  const SIDEBAR_THEME_BASE_KEY = 'cb_sidebar_theme_v1';
  const SIDEBAR_THEME_DEFAULT = { mode: 'gradient', start: '#5B2A8C', end: '#2E1F4A' };
  const sidebarThemeKey = () => `${SIDEBAR_THEME_BASE_KEY}_${Number(window.cbSidebarUserId) || 'guest'}`;
  const sidebarHex = (value) => /^#[0-9A-Fa-f]{6}$/.test(value || '') ? value.toUpperCase() : null;

  const sidebarLuminance = (hex) => {
    const values = (hex.replace('#', '').match(/.{2}/g) || ['00', '00', '00']).map((part) => {
      const value = parseInt(part, 16) / 255;
      return value <= 0.03928 ? value / 12.92 : Math.pow((value + 0.055) / 1.055, 2.4);
    });
    return 0.2126 * values[0] + 0.7152 * values[1] + 0.0722 * values[2];
  };

  const normalizeSidebarTheme = (theme) => {
    if (!theme || !['solid', 'gradient'].includes(theme.mode)) return null;
    const start = sidebarHex(theme.start);
    const end = sidebarHex(theme.end);
    return start && end ? { mode: theme.mode, start, end } : null;
  };

  const readSidebarTheme = () => {
    try {
      return normalizeSidebarTheme(JSON.parse(localStorage.getItem(sidebarThemeKey()) || 'null'));
    } catch (error) {
      return null;
    }
  };

  const sidebarThemeVariables = (theme) => {
    const light = (sidebarLuminance(theme.start) + sidebarLuminance(theme.end)) / 2 > 0.48;
    return {
      '--sidebar-bg': theme.mode === 'solid'
        ? theme.start
        : `linear-gradient(160deg, ${theme.start} 0%, ${theme.end} 100%)`,
      '--sidebar-fg': light ? '#2E1F4A' : '#FFFFFF',
      '--sidebar-link': light ? 'rgba(46,31,74,.68)' : 'rgba(255,255,255,.68)',
      '--sidebar-muted': light ? 'rgba(46,31,74,.50)' : 'rgba(255,255,255,.45)',
      '--sidebar-surface': light ? 'rgba(46,31,74,.06)' : 'rgba(255,255,255,.10)',
      '--sidebar-hover': light ? 'rgba(46,31,74,.08)' : 'rgba(255,255,255,.10)',
      '--sidebar-active': light ? 'rgba(46,31,74,.14)' : 'rgba(255,255,255,.15)',
      '--sidebar-border': light ? 'rgba(46,31,74,.12)' : 'rgba(255,255,255,.10)',
    };
  };

  const applySidebarTheme = (theme, target = document.getElementById('adminSidebar')) => {
    if (!target) return;
    const normalized = normalizeSidebarTheme(theme) || SIDEBAR_THEME_DEFAULT;
    const variables = sidebarThemeVariables(normalized);

    Object.entries(variables).forEach(([name, value]) => target.style.setProperty(name, value));
    target.style.background = 'var(--sidebar-bg)';
    target.style.color = variables['--sidebar-fg'];
  };

  const applyRootSidebarTheme = (theme) => {
    const normalized = normalizeSidebarTheme(theme) || SIDEBAR_THEME_DEFAULT;
    const variables = sidebarThemeVariables(normalized);

    Object.entries(variables).forEach(([name, value]) => document.documentElement.style.setProperty(name, value));
  };

  const saveSidebarTheme = (theme) => {
    const normalized = normalizeSidebarTheme(theme);
    if (!normalized) return null;
    localStorage.setItem(sidebarThemeKey(), JSON.stringify(normalized));
    applyRootSidebarTheme(normalized);
    applySidebarTheme(normalized);
    return normalized;
  };

  const resetSidebarTheme = () => {
    localStorage.removeItem(sidebarThemeKey());
    applyRootSidebarTheme(SIDEBAR_THEME_DEFAULT);
    applySidebarTheme(SIDEBAR_THEME_DEFAULT);
  };

  const storedSidebarTheme = readSidebarTheme();
  if (storedSidebarTheme) applySidebarTheme(storedSidebarTheme);

  window.cbSidebarTheme = {
    key: sidebarThemeKey(),
    defaults: SIDEBAR_THEME_DEFAULT,
    read: readSidebarTheme,
    save: saveSidebarTheme,
    reset: resetSidebarTheme,
    normalize: normalizeSidebarTheme,
    variables: sidebarThemeVariables,
    apply: applySidebarTheme,
  };

  const SIDEBAR_GROUPS_BASE_KEY = 'cb_sidebar_groups_v1';

  const initSidebarGroups = () => {
    const nav = $('[data-sidebar-groups]');
    if (!nav) return;

    const groups = $$('[data-sidebar-group]', nav);
    if (!groups.length) return;

    const storageKey = `${SIDEBAR_GROUPS_BASE_KEY}_${Number(nav.dataset.userId) || 'guest'}`;
    const keys = new Set(groups.map((group) => group.dataset.groupKey).filter(Boolean));
    const manualOpen = new Set();

    try {
      const stored = JSON.parse(localStorage.getItem(storageKey) || '[]');
      if (Array.isArray(stored)) {
        stored.forEach((key) => {
          if (keys.has(key)) manualOpen.add(key);
        });
      }
    } catch (error) {}

    const active = groups.find((group) => group.dataset.active === 'true');
    const activeKey = active?.dataset.groupKey || null;
    const openGroups = new Set(manualOpen);
    if (activeKey) openGroups.add(activeKey);

    const apply = () => {
      groups.forEach((group) => {
        const isOpen = openGroups.has(group.dataset.groupKey);
        group.dataset.open = isOpen ? 'true' : 'false';
        const panel = $('[data-sidebar-group-panel]', group);
        const toggle = $('[data-sidebar-group-toggle]', group);
        if (panel) panel.classList.toggle('hidden', !isOpen);
        if (toggle) toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
      });
    };

    const persist = () => {
      try {
        localStorage.setItem(storageKey, JSON.stringify(Array.from(manualOpen)));
      } catch (error) {}
    };

    apply();

    groups.forEach((group) => {
      const toggle = $('[data-sidebar-group-toggle]', group);
      if (!toggle) return;

      toggle.addEventListener('click', () => {
        const key = group.dataset.groupKey;
        if (!key) return;

        if (openGroups.has(key)) {
          openGroups.delete(key);
          manualOpen.delete(key);
        } else {
          openGroups.add(key);
          manualOpen.add(key);
        }

        apply();
        persist();
      });
    });

    window.cbSidebarGroups = {
      key: storageKey,
      open: (key) => {
        if (!keys.has(key)) return;
        openGroups.add(key);
        manualOpen.add(key);
        apply();
        persist();
      },
      close: (key) => {
        openGroups.delete(key);
        manualOpen.delete(key);
        apply();
        persist();
      },
      toggle: (key) => {
        if (!keys.has(key)) return;
        if (openGroups.has(key)) {
          openGroups.delete(key);
          manualOpen.delete(key);
        } else {
          openGroups.add(key);
          manualOpen.add(key);
        }
        apply();
        persist();
      },
    };
  };

  initSidebarGroups();

  const closeDropdowns = () => {
    $$('[data-dropdown-menu]').forEach((el) => el.classList.add('hidden'));
  };

  document.addEventListener('click', (event) => {
    const dropdownToggle = event.target.closest('[data-dropdown-toggle]');
    if (dropdownToggle) {
      event.preventDefault();
      const target = document.getElementById(dropdownToggle.dataset.dropdownToggle);
      if (target) {
        const willShow = target.classList.contains('hidden');
        closeDropdowns();
        if (willShow) target.classList.remove('hidden');
      }
      return;
    }

    if (!event.target.closest('[data-dropdown]')) {
      closeDropdowns();
    }
  });

  // Flash messages (delegated so AJAX content keeps working)
  document.addEventListener('click', (event) => {
    const dismiss = event.target.closest('[data-dismiss-flash]');
    if (dismiss) dismiss.closest('.flash-item')?.remove();
  });

  // Admin sidebar (mobile drawer)
  const sidebar = document.getElementById('adminSidebar');
  const overlay = document.getElementById('sidebarOverlay');

  const setSidebar = (open) => {
    if (!sidebar) return;
    sidebar.classList.toggle('-translate-x-full', !open);
    overlay?.classList.toggle('hidden', !open);
    document.body.classList.toggle('overflow-hidden', open);
  };

  document.addEventListener('click', (event) => {
    const toggle = event.target.closest('[data-sidebar-toggle]');
    if (!toggle) return;
    const isOpen = sidebar && !sidebar.classList.contains('-translate-x-full');
    setSidebar(!isOpen);
  });

  overlay?.addEventListener('click', () => setSidebar(false));

  // Modals
  const openModal = (id) => {
    const modal = document.getElementById(id);
    if (!modal) return;
    modal.classList.remove('hidden');
    modal.setAttribute('aria-hidden', 'false');
    document.body.classList.add('overflow-hidden');
    const focusable = modal.querySelector('input, select, textarea, button');
    focusable?.focus();
  };

  const closeModal = (modal) => {
    modal.classList.add('hidden');
    modal.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('overflow-hidden');
  };

  document.addEventListener('click', (event) => {
    const opener = event.target.closest('[data-modal-open]');
    if (opener) {
      openModal(opener.dataset.modalOpen);
      return;
    }

    const closer = event.target.closest('[data-modal-close]');
    if (closer) {
      const modal = closer.closest('[data-modal]');
      if (modal) closeModal(modal);
      return;
    }

    if (event.target.matches('[data-modal]')) {
      closeModal(event.target);
    }
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      $$('[data-modal]:not(.hidden)').forEach(closeModal);
      closeDropdowns();
      setSidebar(false);
    }
  });

  // Confirm destructive actions (delegated)
  document.addEventListener('click', (event) => {
    const target = event.target.closest('[data-confirm]');
    if (target && !window.confirm(target.dataset.confirm)) {
      event.preventDefault();
      event.stopImmediatePropagation();
    }
  });

  // Quantity steppers (delegated)
  document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-qty-step]');
    if (!button) return;

    const input = document.getElementById(button.dataset.qtyTarget);
    if (!input) return;

    const step = Number(button.dataset.qtyStep) || 1;
    const min = Number(input.min || 1);
    const max = Number(input.max || 99);
    const next = Math.min(max, Math.max(min, Number(input.value || 1) + step));
    input.value = next;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
  });

  // Copy to clipboard (delegated)
  document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-copy]');
    if (!button) return;

    try {
      await navigator.clipboard.writeText(button.dataset.copy);
      const original = button.innerHTML;
      button.innerHTML = '<span class="text-emerald-600">Tersalin!</span>';
      setTimeout(() => { button.innerHTML = original; }, 1600);
    } catch {
      window.prompt('Salin manual:', button.dataset.copy);
    }
  });

  // Themed select dropdowns (Select2)
  const initSelects = () => {
    if (!window.jQuery || !window.jQuery.fn.select2) return;
    const $ = window.jQuery;
    const validatedSelectForms = new WeakSet();

    $('select.input').each(function () {
      const select = this;

      if ($(select).data('select2')) return;

      const config = {
        width: '100%',
        dropdownCssClass: 'select2-app-dropdown',
        containerCssClass: 'select2-app',
        minimumResultsForSearch: select.options.length > 8 ? 0 : Infinity,
        language: 'id',
      };

      if (select.dataset.placeholder) {
        config.placeholder = select.dataset.placeholder;
      }

      if (select.dataset.allowClear === '1') {
        config.allowClear = true;
      }

      if (select.multiple) {
        config.closeOnSelect = false;
      }

      $(select).select2(config);

      if (select.id) {
        const label = document.querySelector(`label[for="${select.id}"]`);
        if (label) {
          label.addEventListener('click', (event) => {
            event.preventDefault();
            $(select).select2('open');
          });
        }
      }

      if (select.required) {
        select.required = false;
        select.dataset.select2Required = '1';

        if (select.form && !validatedSelectForms.has(select.form)) {
          validatedSelectForms.add(select.form);

          select.form.addEventListener('submit', (event) => {
            const invalid = Array.from(select.form.querySelectorAll('select[data-select2-required="1"]'))
              .find((field) => !field.value);

            if (!invalid) return;

            event.preventDefault();
            $(invalid).next('.select2-container')
              .find('.select2-selection')
              .addClass('select2-invalid');
            $(invalid).select2('open');
          });
        }
      }

      $(select).on('select2:select select2:unselect', () => {
        $(select).next('.select2-container')
          .find('.select2-selection')
          .removeClass('select2-invalid');

        if (typeof select.onchange === 'function') {
          select.onchange.call(select);
        }
      });
    });
  };

  initSelects();

  // Auto-submit filters
  const initAutoSubmit = (scope = document) => {
    $$('[data-auto-submit]', scope).forEach((input) => {
      if (input.dataset.autoSubmitReady === '1') return;
      input.dataset.autoSubmitReady = '1';

      if (input.tagName === 'SELECT' && window.jQuery?.fn.select2) {
        window.jQuery(input).on('select2:select select2:unselect', () => {
          if (!input.form) return;
          if (typeof input.form.requestSubmit === 'function') {
            input.form.requestSubmit();
          } else {
            input.form.submit();
          }
        });
        return;
      }

      input.addEventListener('change', () => {
        if (!input.form) return;
        if (typeof input.form.requestSubmit === 'function') {
          input.form.requestSubmit();
        } else {
          input.form.submit();
        }
      });
    });
  };

  initAutoSubmit();

  // Themed date & datetime pickers
  const initDatePickers = () => {
    if (!window.flatpickr) return;
    const locale = window.flatpickr.l10ns?.id || 'default';

    $$('input[type="date"], input[type="datetime-local"]').forEach((input) => {
      if (input.dataset.datepickerReady === '1') return;

      const withTime = input.type === 'datetime-local';
      const currentValue = input.value;

      if (withTime && currentValue) {
        input.value = currentValue.replace('T', ' ');
      }

      input.type = 'text';
      input.dataset.datepickerReady = '1';

      const picker = window.flatpickr(input, {
        locale,
        enableTime: withTime,
        time_24hr: true,
        dateFormat: withTime ? 'Y-m-d H:i' : 'Y-m-d',
        altInput: true,
        altFormat: withTime ? 'j F Y · H:i' : 'j F Y',
        altInputClass: `${input.className} flatpickr-alt`,
        disableMobile: true,
        monthSelectorType: 'static',
        allowInput: false,
        position: 'auto',
      });

      if (!picker.altInput) return;

      const originalId = input.id;
      const alt = picker.altInput;

      if (originalId) {
        alt.id = `${originalId}-display`;
        const label = document.querySelector(`label[for="${originalId}"]`);
        if (label) label.htmlFor = alt.id;
      }

      if (!alt.placeholder) {
        alt.placeholder = withTime ? 'Pilih tanggal & waktu' : 'Pilih tanggal';
      }

      if (alt.required) {
        input.required = false;
      }
    });
  };

  initDatePickers();

  // Password visibility
  $$('[data-toggle-password]').forEach((button) => {
    button.addEventListener('click', () => {
      const input = document.getElementById(button.dataset.togglePassword);
      if (!input) return;
      input.type = input.type === 'password' ? 'text' : 'password';
      button.setAttribute('aria-label', input.type === 'password' ? 'Tampilkan password' : 'Sembunyikan password');
    });
  });

  // QR codes
  const renderQr = (element) => {
    if (!window.QRCode || element.dataset.qrRendered) return;
    const size = Number(element.dataset.size || 180);
    new window.QRCode(element, {
      text: element.dataset.qr,
      width: size,
      height: size,
      colorDark: element.dataset.dark || '#2E1F4A',
      colorLight: element.dataset.light || '#FFFFFF',
      correctLevel: window.QRCode.CorrectLevel.H,
    });
    element.dataset.qrRendered = '1';
  };

  $$('[data-qr]').forEach(renderQr);

  // Barcodes
  const renderBarcode = (element) => {
    if (!window.JsBarcode || element.dataset.barcodeRendered === '1') return;
    try {
      window.JsBarcode(element, element.dataset.barcode, {
        format: 'CODE128',
        lineColor: '#2E1F4A',
        width: 1.8,
        height: 54,
        displayValue: true,
        fontSize: 13,
        margin: 6,
        font: 'Poppins',
      });
      element.dataset.barcodeRendered = '1';
    } catch (error) {
      console.warn('Barcode error', error);
    }
  };

  $$('[data-barcode]').forEach(renderBarcode);

  // Countdown for pending payments
  const initCountdowns = (scope = document) => {
    $$('[data-countdown]', scope).forEach((element) => {
      if (element.dataset.countdownReady === '1') return;
      element.dataset.countdownReady = '1';

      const target = new Date(element.dataset.countdown.replace(' ', 'T')).getTime();
      const tick = () => {
        const diff = target - Date.now();
        if (diff <= 0) {
          element.textContent = 'Kedaluwarsa';
          if (element.dataset.reload === '1') setTimeout(() => window.location.reload(), 1200);
          return;
        }
        const minutes = Math.floor(diff / 60000);
        const seconds = Math.floor((diff % 60000) / 1000);
        element.textContent = `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
      };
      tick();
      setInterval(tick, 1000);
    });
  };

  initCountdowns();

  // QR scanner
  const reader = document.getElementById('qr-reader');
  if (reader && window.Html5QrcodeScanner) {
    const resultInput = document.getElementById('scan-code');
    const form = document.getElementById('scan-form');
    let busy = false;

    const scanner = new window.Html5QrcodeScanner('qr-reader', {
      fps: 12,
      qrbox: { width: 240, height: 240 },
      rememberLastUsedCamera: true,
      supportedScanTypes: [0],
      aspectRatio: 1,
    }, false);

    scanner.render(
      (decodedText) => {
        if (busy) return;
        busy = true;
        if (resultInput) resultInput.value = decodedText;
        if (form) form.submit();
        setTimeout(() => { busy = false; }, 2500);
      },
      () => {}
    );
  }

  // Auto-grow textareas
  const initAutoGrow = (scope = document) => {
    $$('textarea[data-auto-grow]', scope).forEach((textarea) => {
      if (textarea.dataset.autoGrowReady === '1') return;
      textarea.dataset.autoGrowReady = '1';

      const grow = () => {
        textarea.style.height = 'auto';
        textarea.style.height = `${Math.min(textarea.scrollHeight, 180)}px`;
      };
      textarea.addEventListener('input', grow);
      grow();
    });
  };

  initAutoGrow();

  // Chat scroll
  const chatBox = document.getElementById('chat-box');
  if (chatBox) chatBox.scrollTop = chatBox.scrollHeight;

  // Chart helper
  window.cbChart = (canvasId, config) => {
    const canvas = document.getElementById(canvasId);
    if (!canvas || !window.Chart) return null;
    return new window.Chart(canvas, config);
  };

  window.cbOpenModal = openModal;
  window.cbCloseModal = (id) => {
    const modal = document.getElementById(id);
    if (modal) closeModal(modal);
  };

  // Fade-in observer
  const initReveal = (scope = document) => {
    if (!('IntersectionObserver' in window)) return;

    const observer = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add('animate-fade-up');
          observer.unobserve(entry.target);
        }
      });
    }, { threshold: 0.08 });

    $$('[data-reveal]', scope).forEach((el) => {
      if (el.dataset.revealReady === '1') return;
      el.dataset.revealReady = '1';
      observer.observe(el);
    });
  };

  initReveal();

  // ---------------------------------------------------------------------
  // AJAX page sync
  // ---------------------------------------------------------------------
  const executeInlineScripts = (doc) => {
    doc.querySelectorAll('body script:not([src])').forEach((script) => {
      const type = (script.getAttribute('type') || '').toLowerCase();
      if (type && !['text/javascript', 'application/javascript', 'module'].includes(type)) return;

      try {
        new Function(script.textContent || '')();
      } catch (error) {
        console.error('AJAX inline script failed', error);
      }
    });
  };

  const refreshPageWidgets = () => {
    initSelects();
    initDatePickers();
    initAutoSubmit();
    initCountdowns();
    initAutoGrow();
    initReveal();
    $$('[data-qr]').forEach(renderQr);
    $$('[data-barcode]').forEach(renderBarcode);
  };

  const setAjaxLoading = (loading) => {
    document.body.classList.toggle('ajax-loading', loading);
  };

  const replacePageChrome = (doc) => {
    const nextHeader = doc.querySelector('header');
    const currentHeader = document.querySelector('header');

    if (nextHeader && currentHeader) {
      currentHeader.replaceWith(nextHeader);
    }

    const nextBottom = doc.querySelector('.bottom-nav');
    const currentBottom = document.querySelector('.bottom-nav');

    if (nextBottom && currentBottom) {
      currentBottom.replaceWith(nextBottom);
    } else if (nextBottom && !currentBottom) {
      document.body.appendChild(nextBottom);
    }
  };

  const recreateMain = (doc, url, push = true) => {
    const nextMain = doc.querySelector('main');
    const currentMain = document.querySelector('main');

    if (!nextMain || !currentMain) {
      window.location.assign(url);
      return;
    }

    if (window.jQuery?.fn?.select2) {
      window.jQuery('select.input').each(function () {
        if (window.jQuery(this).data('select2')) {
          window.jQuery(this).select2('destroy');
        }
      });
    }

    $$('input').forEach((input) => {
      if (input._flatpickr) input._flatpickr.destroy();
    });

    if (window.Chart) {
      currentMain.querySelectorAll('canvas').forEach((canvas) => {
        const chart = window.Chart.getChart(canvas);
        if (chart) chart.destroy();
      });
    }

    document.querySelectorAll('.flatpickr-calendar').forEach((calendar) => calendar.remove());

    replacePageChrome(doc);
    currentMain.innerHTML = nextMain.innerHTML;
    document.title = doc.title;

    if (push) {
      window.history.pushState({ cbAjax: true }, '', url);
    }

    closeDropdowns();
    setSidebar(false);
    $$('[data-modal]:not(.hidden)').forEach(closeModal);
    refreshPageWidgets();
    executeInlineScripts(doc);
  };

  const ajaxLoad = async (url, push = true) => {
    setAjaxLoading(true);

    try {
      const response = await fetch(url, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
      });

      const finalUrl = new URL(response.url || url, window.location.href);

      if (!response.ok || finalUrl.pathname !== window.location.pathname) {
        window.location.assign(finalUrl.href);
        return;
      }

      const html = await response.text();
      const doc = new DOMParser().parseFromString(html, 'text/html');
      recreateMain(doc, finalUrl.href, push);
    } catch (error) {
      window.location.assign(url);
    } finally {
      setAjaxLoading(false);
    }
  };

  const submitAjaxForm = async (form, submitter) => {
    const method = (form.getAttribute('method') || 'get').toLowerCase();
    const formData = new FormData(form, submitter || undefined);
    let url = new URL(form.getAttribute('action') || window.location.href, window.location.href).href;
    let body = null;

    if (method === 'get') {
      const target = new URL(url);
      target.search = new URLSearchParams(formData).toString();
      url = target.href;
    } else {
      body = formData;
    }

    setAjaxLoading(true);

    try {
      const response = await fetch(url, {
        method: method === 'post' ? 'POST' : 'GET',
        body,
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        redirect: 'follow',
      });

      const finalUrl = new URL(response.url || url, window.location.href);

      if (!response.ok) {
        window.location.assign(finalUrl.href);
        return true;
      }

      if (finalUrl.pathname !== window.location.pathname) {
        window.location.assign(finalUrl.href);
        return true;
      }

      const html = await response.text();
      const doc = new DOMParser().parseFromString(html, 'text/html');
      recreateMain(doc, finalUrl.href, true);

      return true;
    } catch (error) {
      return false;
    } finally {
      setAjaxLoading(false);
    }
  };

  document.addEventListener('submit', async (event) => {
    const form = event.target;

    if (!(form instanceof HTMLFormElement)) return;
    if (event.defaultPrevented) return;
    if (!form.hasAttribute('data-ajax-filter') && !form.hasAttribute('data-ajax-action')) return;
    if (form.target && form.target !== '_self') return;
    if (form.enctype === 'multipart/form-data') return;

    event.preventDefault();

    const ok = await submitAjaxForm(form, event.submitter);

    if (ok) return;

    const method = (form.getAttribute('method') || 'get').toLowerCase();

    if (method === 'get') {
      const formData = new FormData(form, event.submitter || undefined);
      const target = new URL(form.getAttribute('action') || window.location.href, window.location.href);
      target.search = new URLSearchParams(formData).toString();
      window.location.assign(target.href);
      return;
    }

    window.location.reload();
  });

  window.addEventListener('popstate', () => {
    ajaxLoad(window.location.href, false);
  });

  window.cbRefreshWidgets = refreshPageWidgets;
})();
