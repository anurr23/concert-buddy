(() => {
  'use strict';

  const $ = (selector, scope = document) => scope.querySelector(selector);
  const $$ = (selector, scope = document) => Array.from(scope.querySelectorAll(selector));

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

  // Flash messages
  $$('[data-dismiss-flash]').forEach((button) => {
    button.addEventListener('click', () => button.closest('.flash-item')?.remove());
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

  $$('[data-sidebar-toggle]').forEach((button) => {
    button.addEventListener('click', () => {
      const isOpen = sidebar && !sidebar.classList.contains('-translate-x-full');
      setSidebar(!isOpen);
    });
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

  $$('[data-modal-open]').forEach((button) => {
    button.addEventListener('click', () => openModal(button.dataset.modalOpen));
  });

  $$('[data-modal-close]').forEach((button) => {
    button.addEventListener('click', () => {
      const modal = button.closest('[data-modal]');
      if (modal) closeModal(modal);
    });
  });

  $$('[data-modal]').forEach((modal) => {
    modal.addEventListener('click', (event) => {
      if (event.target === modal) closeModal(modal);
    });
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      $$('[data-modal]:not(.hidden)').forEach(closeModal);
      closeDropdowns();
      setSidebar(false);
    }
  });

  // Confirm destructive actions
  $$('[data-confirm]').forEach((element) => {
    element.addEventListener('click', (event) => {
      if (!window.confirm(element.dataset.confirm)) {
        event.preventDefault();
        event.stopImmediatePropagation();
      }
    });
  });

  // Quantity steppers
  $$('[data-qty-step]').forEach((button) => {
    button.addEventListener('click', () => {
      const input = document.getElementById(button.dataset.qtyTarget);
      if (!input) return;
      const step = Number(button.dataset.qtyStep) || 1;
      const min = Number(input.min || 1);
      const max = Number(input.max || 99);
      const next = Math.min(max, Math.max(min, Number(input.value || 1) + step));
      input.value = next;
      input.dispatchEvent(new Event('change', { bubbles: true }));
    });
  });

  // Copy to clipboard
  $$('[data-copy]').forEach((button) => {
    button.addEventListener('click', async () => {
      try {
        await navigator.clipboard.writeText(button.dataset.copy);
        const original = button.innerHTML;
        button.innerHTML = '<span class="text-emerald-600">Tersalin!</span>';
        setTimeout(() => { button.innerHTML = original; }, 1600);
      } catch {
        window.prompt('Salin manual:', button.dataset.copy);
      }
    });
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
  $$('[data-auto-submit]').forEach((input) => {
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

    input.addEventListener('change', () => input.form?.submit());
  });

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
  $$('[data-barcode]').forEach((element) => {
    if (!window.JsBarcode) return;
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
    } catch (error) {
      console.warn('Barcode error', error);
    }
  });

  // Countdown for pending payments
  $$('[data-countdown]').forEach((element) => {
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
  $$('textarea[data-auto-grow]').forEach((textarea) => {
    const grow = () => {
      textarea.style.height = 'auto';
      textarea.style.height = `${Math.min(textarea.scrollHeight, 180)}px`;
    };
    textarea.addEventListener('input', grow);
    grow();
  });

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
  if ('IntersectionObserver' in window) {
    const observer = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add('animate-fade-up');
          observer.unobserve(entry.target);
        }
      });
    }, { threshold: 0.08 });

    $$('[data-reveal]').forEach((el) => observer.observe(el));
  }
})();
