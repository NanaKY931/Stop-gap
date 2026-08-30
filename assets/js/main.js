// ============================================================
// Stop-gap — Main JavaScript
// ============================================================

(function() {
  'use strict';

  // ----------------------------------------------------------
  // Toast Notification System
  // ----------------------------------------------------------
  window.showToast = function(message, type = 'info', duration = 4000) {
    const container = document.getElementById('toast-container');
    if (!container) return;

    const icons = {
      success: 'fa-circle-check',
      error:   'fa-circle-exclamation',
      warning: 'fa-triangle-exclamation',
      info:    'fa-circle-info',
    };

    const colors = {
      success: 'var(--clr-success)',
      error:   'var(--clr-danger)',
      warning: 'var(--clr-warning)',
      info:    'var(--clr-info)',
    };

    const toast = document.createElement('div');
    toast.className = `toast toast-${type}`;
    toast.innerHTML = `
      <i class="fa-solid ${icons[type] || icons.info}" style="color:${colors[type]};font-size:18px;flex-shrink:0"></i>
      <span style="flex:1">${message}</span>
      <i class="fa-solid fa-xmark" style="cursor:pointer;color:var(--txt-muted);margin-left:8px" onclick="this.parentElement.remove()"></i>
    `;

    container.appendChild(toast);

    setTimeout(() => {
      toast.style.animation = 'fadeOut 0.3s ease forwards';
      setTimeout(() => toast.remove(), 300);
    }, duration);
  };

  // ----------------------------------------------------------
  // Modal System
  // ----------------------------------------------------------
  window.openModal = function(id) {
    const el = document.getElementById(id);
    if (el) { el.classList.add('open'); document.body.style.overflow = 'hidden'; }
  };

  window.closeModal = function(id) {
    const el = document.getElementById(id);
    if (el) { el.classList.remove('open'); document.body.style.overflow = ''; }
  };

  // Close modal on overlay click
  document.addEventListener('click', function(e) {
    if (e.target.classList.contains('modal-overlay')) {
      e.target.classList.remove('open');
      document.body.style.overflow = '';
    }
  });

  // Close modal on Escape
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      document.querySelectorAll('.modal-overlay.open').forEach(m => {
        m.classList.remove('open');
        document.body.style.overflow = '';
      });
    }
  });

  // ----------------------------------------------------------
  // Alert auto-close
  // ----------------------------------------------------------
  document.querySelectorAll('.alert-close').forEach(btn => {
    btn.addEventListener('click', () => btn.closest('.alert').remove());
  });

  // Auto-dismiss alerts after 5s
  document.querySelectorAll('.alert:not(.alert-permanent)').forEach(alert => {
    setTimeout(() => {
      alert.style.transition = 'opacity 0.4s ease';
      alert.style.opacity = '0';
      setTimeout(() => alert.remove(), 400);
    }, 5000);
  });

  // ----------------------------------------------------------
  // Tab System
  // ----------------------------------------------------------
  document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', function() {
      const tabGroup = this.dataset.tabGroup || this.closest('[data-tab-group]')?.dataset.tabGroup;
      const target = this.dataset.tab;

      // Deactivate all tabs in group
      const allBtns = tabGroup
        ? document.querySelectorAll(`[data-tab-group="${tabGroup}"] .tab-btn`)
        : this.closest('.tabs')?.querySelectorAll('.tab-btn');

      allBtns?.forEach(b => b.classList.remove('active'));
      this.classList.add('active');

      // Show target content
      document.querySelectorAll('.tab-content').forEach(c => {
        c.classList.toggle('active', c.id === target);
      });
    });
  });

  // ----------------------------------------------------------
  // Sidebar toggle (mobile)
  // ----------------------------------------------------------
  const sidebarToggle = document.getElementById('sidebar-toggle');
  const sidebar = document.getElementById('sidebar');

  const sidebarClose = document.getElementById('sidebar-close');

  if (sidebarToggle && sidebar) {
    sidebarToggle.addEventListener('click', () => sidebar.classList.add('open'));
  }
  if (sidebarClose && sidebar) {
    sidebarClose.addEventListener('click', () => sidebar.classList.remove('open'));
  }

  // ----------------------------------------------------------
  // Theme Toggle
  // ----------------------------------------------------------
  const themeToggleBtn = document.getElementById('theme-toggle-btn');
  if (themeToggleBtn) {
    themeToggleBtn.addEventListener('click', () => {
      const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
      if (isDark) {
        document.documentElement.removeAttribute('data-theme');
        localStorage.setItem('theme', 'light');
      } else {
        document.documentElement.setAttribute('data-theme', 'dark');
        localStorage.setItem('theme', 'dark');
      }
    });
  }

  // ----------------------------------------------------------
  // Global Search (quick-jump)
  // ----------------------------------------------------------
  const globalSearch = document.getElementById('global-search');
  if (globalSearch) {
    let searchTimeout;
    globalSearch.addEventListener('keydown', function(e) {
      if (e.key === 'Enter') {
        const q = encodeURIComponent(this.value.trim());
        if (q) window.location.href = BASE_URL + '/modules/patients/list.php?search=' + q;
      }
    });
    globalSearch.addEventListener('input', function() {
      clearTimeout(searchTimeout);
      // Could power a live dropdown — placeholder for future enhancement
    });
  }

  // ----------------------------------------------------------
  // Confirm-delete pattern
  // ----------------------------------------------------------
  document.querySelectorAll('[data-confirm]').forEach(el => {
    el.addEventListener('click', function(e) {
      if (!confirm(this.dataset.confirm || 'Are you sure?')) e.preventDefault();
    });
  });

  // ----------------------------------------------------------
  // Auto-resize textareas
  // ----------------------------------------------------------
  document.querySelectorAll('textarea.form-control').forEach(ta => {
    ta.addEventListener('input', function() {
      this.style.height = 'auto';
      this.style.height = this.scrollHeight + 'px';
    });
  });

  // ----------------------------------------------------------
  // Flash messages from URL params
  // ----------------------------------------------------------
  const urlParams = new URLSearchParams(window.location.search);
  if (urlParams.get('success')) showToast(decodeURIComponent(urlParams.get('success')), 'success');
  if (urlParams.get('error'))   showToast(decodeURIComponent(urlParams.get('error')), 'error');
  if (urlParams.get('new') === '1') showToast('Patient registered successfully!', 'success');

})();

// Expose BASE_URL for JS usage (injected via PHP inline script in header)
if (typeof BASE_URL === 'undefined') window.BASE_URL = '';

// ============================================================
// Command Palette
// ============================================================
(function() {
  const overlay = document.getElementById('cp-overlay');
  const input = document.getElementById('cp-input');
  const resultsDiv = document.getElementById('cp-results');
  if (!overlay || !input || !resultsDiv) return;

  let debounceTimer;
  let activeIndex = -1;
  let currentItems = [];

  // Toggle on Ctrl+K or Cmd+K
  document.addEventListener('keydown', (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
      e.preventDefault();
      togglePalette();
    }
  });

  // Close on Escape
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && overlay.classList.contains('open')) {
      closePalette();
    }
  });

  // Close on overlay click
  overlay.addEventListener('click', (e) => {
    if (e.target === overlay) closePalette();
  });

  function togglePalette() {
    if (overlay.classList.contains('open')) {
      closePalette();
    } else {
      overlay.classList.add('open');
      input.value = '';
      resultsDiv.innerHTML = '';
      setTimeout(() => input.focus(), 100);
    }
  }

  function closePalette() {
    overlay.classList.remove('open');
    input.blur();
  }

  input.addEventListener('input', (e) => {
    clearTimeout(debounceTimer);
    const q = e.target.value.trim();
    
    if (q.length < 2) {
      resultsDiv.innerHTML = '';
      currentItems = [];
      return;
    }

    debounceTimer = setTimeout(() => {
      fetch(`${window.BASE_URL}/api/search.php?q=${encodeURIComponent(q)}`)
        .then(res => res.json())
        .then(data => {
          activeIndex = -1;
          currentItems = data;
          renderResults(data);
        })
        .catch(err => console.error(err));
    }, 300);
  });

  function renderResults(data) {
    if (!data.length) {
      resultsDiv.innerHTML = '<div class="cp-empty">No results found</div>';
      return;
    }
    let html = '';
    data.forEach((item, index) => {
      html += `
        <a href="${item.url}" class="cp-item" data-index="${index}">
          <div class="cp-item-icon"><i class="fa-solid ${item.icon}"></i></div>
          <div class="cp-item-text">
            <div class="cp-item-title">${item.title}</div>
            <div class="cp-item-desc">${item.desc}</div>
          </div>
          <div class="cp-item-type">${item.type}</div>
        </a>
      `;
    });
    resultsDiv.innerHTML = html;
  }

  // Keyboard navigation
  input.addEventListener('keydown', (e) => {
    const items = resultsDiv.querySelectorAll('.cp-item');
    if (!items.length) return;

    if (e.key === 'ArrowDown') {
      e.preventDefault();
      activeIndex = Math.min(activeIndex + 1, items.length - 1);
      updateActiveItem(items);
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      activeIndex = Math.max(activeIndex - 1, 0);
      updateActiveItem(items);
    } else if (e.key === 'Enter') {
      e.preventDefault();
      if (activeIndex >= 0 && activeIndex < items.length) {
        window.location.href = currentItems[activeIndex].url;
      }
    }
  });

  function updateActiveItem(items) {
    items.forEach((el, i) => {
      if (i === activeIndex) {
        el.classList.add('active');
        el.scrollIntoView({ block: 'nearest' });
      } else {
        el.classList.remove('active');
      }
    });
  }
})();
