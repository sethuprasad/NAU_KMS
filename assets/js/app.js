/**
 * app.js — global UI behavior shared by every page.
 * Extracted from nau-kms-preview.html (sidebar/topbar/toast logic only;
 * the preview's single-page showPage()/chart-init logic is page-specific
 * and does not apply here since pages are server-rendered separately).
 */

// ── MODULE: Dashboard / Reports & Analytics — Key Usage by Building chart ──
// FEATURE: shared, readability-optimized building-usage bar chart.
// BUG FIX: previously this chart had no axis/tick configuration at all, so
// Chart.js's default auto-fit rotated full building names (e.g. "Science
// & Health Building") to a steep diagonal and shrank the actual bars to a
// thin strip at the top of the card to make room for the oversized
// labels. Fixed by: (1) truncating long labels with the full name always
// available via tooltip, (2) keeping labels horizontal at a smaller,
// consistent font size instead of auto-rotating, (3) giving the chart an
// explicit fixed height (maintainAspectRatio:false) so label height can
// never eat into the bar area, and (4) letting the chart's own inner
// width grow only enough to keep every building's bars comfortably
// spaced — with horizontal scroll on the wrapping container — rather
// than always cramming every building into the fixed card width. The
// outer card/container size is unchanged; only the inner scrollable
// content grows when there are many buildings.
//
// @param canvasId   the <canvas> element's id
// @param wrapId     the fixed-height scroll-wrapper div's id (see
//                    ".chart-scroll-wrap"/".chart-inner" in kms.css)
// @param rows       [{ building, assigned, available }, ...]
// @param existing   a previous Chart.js instance to destroy first, if any
// @returns the new Chart.js instance
function renderBuildingUsageChart(canvasId, wrapId, rows, existing) {
  if (existing) existing.destroy();

  const canvas = document.getElementById(canvasId);
  const inner  = document.getElementById(wrapId);
  if (!canvas) return null;

  // Give each building's pair of bars comfortable, constant breathing
  // room; only widen (and let the outer div scroll horizontally) once
  // there isn't enough card width to fit every building at that spacing —
  // small building counts still fill/fit the card exactly as before.
  const PX_PER_BUILDING = 76;
  if (inner) {
    const wrapWidth   = inner.parentElement.clientWidth;
    const neededWidth = rows.length * PX_PER_BUILDING;
    inner.style.width = Math.max(wrapWidth, neededWidth) + 'px';
  }

  // Abbreviate long building names on the axis itself; the full name is
  // always still shown in the tooltip on hover/tap (see tooltip.callbacks
  // below), so no information is actually lost — just decluttered.
  const shortLabel = (name, maxLen = 14) =>
    !name ? '' : (name.length > maxLen ? name.slice(0, maxLen - 1).trimEnd() + '…' : name);

  return new Chart(canvas, {
    type: 'bar',
    data: {
      labels: rows.map((r) => shortLabel(r.building)),
      datasets: [
        { label: 'Assigned',  data: rows.map((r) => Number(r.assigned)),  backgroundColor: '#003865', borderRadius: 4, maxBarThickness: 20 },
        { label: 'Available', data: rows.map((r) => Number(r.available)), backgroundColor: '#FFC425', borderRadius: 4, maxBarThickness: 20 },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false, // fixed container height (see .chart-inner) — labels can never shrink the plot area again
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } },
        tooltip: {
          callbacks: {
            // Always show the full, un-truncated building name as the tooltip title.
            title: (items) => (items.length ? (rows[items[0].dataIndex]?.building || items[0].label) : ''),
          },
        },
      },
      scales: {
        x: {
          ticks: { font: { size: 10 }, maxRotation: 0, minRotation: 0, autoSkip: false },
          grid: { display: false },
        },
        y: {
          beginAtZero: true,
          ticks: { precision: 0, font: { size: 10 } }, // whole-number ticks only — these are key counts, never fractional
          grid: { color: '#eef2f7' },
        },
      },
    },
  });
}

// Recompute the scrollable chart's inner width when the window resizes
// (e.g. rotating a tablet, or the desktop sidebar collapsing/expanding
// changes the card's available width) — debounced since resize fires
// rapidly. Chart.js's own responsive handling repaints at the new size;
// this just keeps the horizontal-scroll width calculation in sync with it.
let _chartResizeDebounce = null;
function debounceRecalcChartWidths(recalcFn) {
  clearTimeout(_chartResizeDebounce);
  _chartResizeDebounce = setTimeout(recalcFn, 200);
}

// ── SHARED DASHBOARD CARD PAGINATION (Change 2) ─────────────────────────
// Every list-based dashboard card (Due Today, Overdue, Recent Activity,
// Pending Requests, Expiring Access, and any future one) renders through
// this single helper so the "6 records per page, Prev/Next + page dots"
// behavior and styling stays identical everywhere rather than each card
// re-implementing its own pagination.
//
// Usage: renderPaginatedCard('containerId', itemsArray, itemHtmlFn, opts)
//   opts.perPage    (default 6)
//   opts.emptyText  message shown when itemsArray is empty
//   opts.wrapTag    set to 'li' when the container element is a <ul> (e.g.
//                   the Recent Activity feed), so the pagination controls
//                   (and empty-state message) are valid children of it —
//                   a bare <div> is invalid markup inside <ul>.
window._dashPagination = window._dashPagination || {};

function renderPaginatedCard(containerId, items, renderItemFn, opts = {}) {
  const container = document.getElementById(containerId);
  if (!container) return;

  const perPage = opts.perPage || 6;
  const emptyText = opts.emptyText || 'No records found.';
  const store = window._dashPagination;
  store[containerId] = store[containerId] || { page: 0 };
  const state = store[containerId];

  // Stash everything needed to re-render on a page click.
  state.items = items || [];
  state.render = renderItemFn;
  state.opts = opts;

  if (!state.items.length) {
    const empty = `<div class="empty-state"><div class="empty-state-text">${emptyText}</div></div>`;
    container.innerHTML = opts.wrapTag === 'li' ? `<li class="dash-pagination-li">${empty}</li>` : empty;
    return;
  }

  const pages = Math.max(1, Math.ceil(state.items.length / perPage));
  if (state.page >= pages) state.page = pages - 1;
  if (state.page < 0) state.page = 0;

  const start = state.page * perPage;
  const listHtml = state.items.slice(start, start + perPage).map(renderItemFn).join('');

  let controlsHtml = '';
  if (pages > 1) {
    const dots = Array.from({ length: pages }, (_, i) =>
      `<button type="button" class="dash-page-dot${i === state.page ? ' active' : ''}" onclick="_dashGoToPage('${containerId}', ${i})" aria-label="Page ${i + 1}"></button>`
    ).join('');
    const controls = `
      <div class="dash-pagination">
        <button type="button" class="dash-page-arrow" onclick="_dashGoToPage('${containerId}', ${state.page - 1})" ${state.page === 0 ? 'disabled' : ''} aria-label="Previous page"><i class="bi bi-chevron-left"></i></button>
        <div class="dash-page-dots">${dots}</div>
        <button type="button" class="dash-page-arrow" onclick="_dashGoToPage('${containerId}', ${state.page + 1})" ${state.page === pages - 1 ? 'disabled' : ''} aria-label="Next page"><i class="bi bi-chevron-right"></i></button>
      </div>`;
    controlsHtml = opts.wrapTag === 'li' ? `<li class="dash-pagination-li">${controls}</li>` : controls;
  }

  container.innerHTML = listHtml + controlsHtml;
}

function _dashGoToPage(containerId, page) {
  const state = window._dashPagination[containerId];
  if (!state) return;
  state.page = page;
  renderPaginatedCard(containerId, state.items, state.render, state.opts);
}

// ── MOBILE & TABLET RESPONSIVE ENHANCEMENT ──────────────────────────────
// Shared breakpoint constant so JS and any inline checks agree with the
// CSS breakpoint used throughout assets/css/kms.css's responsive section
// (@media (max-width: 1024px)). Below this width the sidebar behaves as
// an off-canvas drawer (hidden by default, slides in over a backdrop)
// instead of the desktop collapse-to-icon-strip behavior.
const KMS_MOBILE_BREAKPOINT = '(max-width: 1024px)';
function isMobileLayout() {
  return window.matchMedia(KMS_MOBILE_BREAKPOINT).matches;
}

// ── Sidebar collapse/expand (desktop) + off-canvas drawer (mobile/tablet) ─
function toggleSidebar() {
  const sidebar  = document.getElementById('sidebar');
  const topbar   = document.getElementById('topbar');
  const main     = document.getElementById('mainContent');
  const backdrop = document.getElementById('sidebarBackdrop');
  if (!sidebar) return;

  // MOBILE & TABLET RESPONSIVE ENHANCEMENT: on tablet/mobile widths, the
  // hamburger button opens/closes an off-canvas drawer (via the
  // .mobile-open class + backdrop) instead of the desktop icon-strip
  // collapse — the two behaviors are mutually exclusive by viewport width
  // so neither interferes with the other.
  if (isMobileLayout()) {
    const isOpen = sidebar.classList.toggle('mobile-open');
    if (backdrop) backdrop.classList.toggle('show', isOpen);
    // Prevent the page behind the drawer from scrolling while it's open.
    document.body.style.overflow = isOpen ? 'hidden' : '';
    return;
  }

  // ── Desktop behavior (unchanged from before this enhancement) ──
  sidebar.classList.toggle('collapsed');
  const collapsed = sidebar.classList.contains('collapsed');
  const width = collapsed ? 'var(--sidebar-collapsed)' : 'var(--sidebar-width)';

  if (topbar) topbar.style.left = width;
  if (main) main.style.marginLeft = width;

  try {
    localStorage.setItem('kms_sidebar_collapsed', collapsed ? '1' : '0');
  } catch (e) {
    // localStorage unavailable (private browsing, etc.) — non-fatal.
  }
}

// MOBILE & TABLET RESPONSIVE ENHANCEMENT: explicit close, used by the
// backdrop click handler, the drawer's own "X" button, and by tapping any
// nav link on mobile (navigating away should close the drawer first).
function closeMobileSidebar() {
  const sidebar  = document.getElementById('sidebar');
  const backdrop = document.getElementById('sidebarBackdrop');
  if (!sidebar) return;
  sidebar.classList.remove('mobile-open');
  if (backdrop) backdrop.classList.remove('show');
  document.body.style.overflow = '';
}

(function initMobileSidebarBehavior() {
  document.addEventListener('DOMContentLoaded', () => {
    // Tapping a nav link on mobile should close the drawer so the newly
    // loaded page isn't hidden behind it. Desktop is unaffected since
    // closeMobileSidebar() only clears mobile-only state.
    document.querySelectorAll('.sidebar-nav .nav-link, .sidebar-nav a').forEach((el) => {
      el.addEventListener('click', () => {
        if (isMobileLayout()) closeMobileSidebar();
      });
    });

    // Resizing across the breakpoint (e.g. rotating a tablet, or a
    // desktop window being resized) should reset to a clean state rather
    // than leaving the drawer stuck open with a stale backdrop.
    window.addEventListener('resize', () => {
      if (!isMobileLayout()) closeMobileSidebar();
    });
  });
})();

(function restoreSidebarState() {
  document.addEventListener('DOMContentLoaded', () => {
    if (isMobileLayout()) return; // mobile/tablet uses the off-canvas drawer, not the icon-strip collapse
    let collapsed = false;
    try {
      collapsed = localStorage.getItem('kms_sidebar_collapsed') === '1';
    } catch (e) { /* ignore */ }
    if (collapsed) {
      const sidebar = document.getElementById('sidebar');
      const topbar  = document.getElementById('topbar');
      const main    = document.getElementById('mainContent');
      if (sidebar) sidebar.classList.add('collapsed');
      if (topbar) topbar.style.left = 'var(--sidebar-collapsed)';
      if (main) main.style.marginLeft = 'var(--sidebar-collapsed)';
    }
  });
})();

// ── Sidebar accordion sub-nav ────────────────────────────────────────────
function toggleSub(id, btn) {
  const sub = document.getElementById(id);
  if (!sub) return;
  const isOpen = sub.classList.contains('open');

  document.querySelectorAll('.nav-sub').forEach((s) => s.classList.remove('open'));
  document.querySelectorAll('[aria-expanded]').forEach((b) => b.setAttribute('aria-expanded', 'false'));

  if (!isOpen) {
    sub.classList.add('open');
    btn.setAttribute('aria-expanded', 'true');
  }
}

// ── Dropdown menus (notifications, user pill) ────────────────────────────
function toggleDrop(id) {
  const menu = document.getElementById(id);
  if (!menu) return;
  const shown = menu.classList.contains('show');
  document.querySelectorAll('.dropdown-menu.show').forEach((m) => m.classList.remove('show'));
  if (!shown) menu.classList.add('show');
}

document.addEventListener('click', (e) => {
  if (!e.target.closest('.dropdown')) {
    document.querySelectorAll('.dropdown-menu.show').forEach((m) => m.classList.remove('show'));
  }
});

// ── Toast notifications ───────────────────────────────────────────────────
function showToast(msg, type = 'info', dur = 3500) {
  const container = document.getElementById('toastContainer');
  if (!container) return;

  const icons = {
    success: 'bi-check-circle-fill',
    info: 'bi-info-circle-fill',
    warning: 'bi-exclamation-triangle-fill',
  };

  const toast = document.createElement('div');
  toast.className = `toast-msg toast-${type}`;
  toast.innerHTML = `<i class="bi ${icons[type] || icons.info}"></i><span></span>`;
  toast.querySelector('span').textContent = msg; // textContent — never innerHTML for user-controlled text

  container.appendChild(toast);
  setTimeout(() => {
    toast.style.opacity = '0';
    toast.style.transition = 'opacity .3s';
    setTimeout(() => toast.remove(), 300);
  }, dur);
}

// ── Active nav-link detection based on current URL ───────────────────────
document.addEventListener('DOMContentLoaded', () => {
  const currentPath = window.location.pathname.split('/').pop();
  document.querySelectorAll('.nav-link[href]').forEach((link) => {
    const linkPath = link.getAttribute('href').split('/').pop();
    if (linkPath && linkPath === currentPath) {
      link.classList.add('active');
    }
  });
});

setInterval(async () => {
  try {
    const res = await fetch('/api/auth/heartbeat.php');
    const data = await res.json();
    if (!data.authenticated) {
      showToast('Your session has expired. Redirecting to login…', 'warning', 4000);
      setTimeout(() => window.location.href = data.redirect, 4000);
    }
  } catch (e) { /* network error — ignore, try again next interval */ }
}, 300000); // 5 minutes

// ── Global search (topbar) ────────────────────────────────────────────────
// Module 04 §2/§3: single input in the topbar, grouped dropdown results,
// keyboard-navigable. §7: no request fires below 2 characters.
let _gsDebounce = null;
let _gsActiveIndex = -1;
let _gsResultLinks = [];

function handleGlobalSearchInput() {
  const input = document.getElementById('globalSearchInput');
  const panel = document.getElementById('globalSearchResults');
  const q = input.value.trim();
  clearTimeout(_gsDebounce);
  _gsActiveIndex = -1;

  if (q.length < 2) {
    panel.style.display = 'none';
    panel.innerHTML = '';
    return;
  }

  _gsDebounce = setTimeout(async () => {
    try {
      const res = await API.get(APP_URL + '/api/search/index.php?q=' + encodeURIComponent(q));
      renderGlobalSearchResults(res.data || {});
    } catch (e) {
      panel.innerHTML = `<div style="padding:14px;color:var(--status-danger);font-size:.82rem;">${gsEsc(e.message)}</div>`;
      panel.style.display = 'block';
    }
  }, 300);
}

function handleGlobalSearchFocus() {
  const input = document.getElementById('globalSearchInput');
  const panel = document.getElementById('globalSearchResults');
  if (input.value.trim().length >= 2 && panel.innerHTML.trim()) {
    panel.style.display = 'block';
  }
}

function handleGlobalSearchKeydown(evt) {
  const panel = document.getElementById('globalSearchResults');
  if (panel.style.display === 'none') return;

  if (evt.key === 'ArrowDown') {
    evt.preventDefault();
    _gsActiveIndex = Math.min(_gsActiveIndex + 1, _gsResultLinks.length - 1);
    gsHighlight();
  } else if (evt.key === 'ArrowUp') {
    evt.preventDefault();
    _gsActiveIndex = Math.max(_gsActiveIndex - 1, 0);
    gsHighlight();
  } else if (evt.key === 'Enter') {
    evt.preventDefault();
    if (_gsActiveIndex >= 0 && _gsResultLinks[_gsActiveIndex]) {
      window.location.href = _gsResultLinks[_gsActiveIndex].href;
    }
  } else if (evt.key === 'Escape') {
    panel.style.display = 'none';
    document.getElementById('globalSearchInput').blur();
  }
}

function gsHighlight() {
  _gsResultLinks.forEach((el, i) => el.classList.toggle('gs-active', i === _gsActiveIndex));
  if (_gsResultLinks[_gsActiveIndex]) {
    _gsResultLinks[_gsActiveIndex].scrollIntoView({ block: 'nearest' });
  }
}

function renderGlobalSearchResults(data) {
  const panel = document.getElementById('globalSearchResults');
  const groups = [
    { key: 'keys', label: 'Keys', icon: 'bi-key-fill', row: (r) => ({
        text: `${r.key_number} — ${r.building_name || ''}${r.room_number ? ' / ' + r.room_number : ''}`,
        href: `${APP_URL}/pages/inventory.php?search=${encodeURIComponent(r.key_number)}`,
      }) },
    { key: 'rooms', label: 'Rooms', icon: 'bi-door-open-fill', row: (r) => ({
        text: `${r.room_number}${r.building_name ? ' — ' + r.building_name : ''}`,
        href: `${APP_URL}/pages/rooms.php?search=${encodeURIComponent(r.room_number)}`,
      }) },
    { key: 'buildings', label: 'Buildings', icon: 'bi-building', row: (r) => ({
        text: r.name,
        href: `${APP_URL}/pages/rooms.php?building_id=${r.id}`,
      }) },
    { key: 'holders', label: 'Key Holders', icon: 'bi-person-badge-fill', row: (r) => ({
        text: `${r.name} (${r.nau_id})`,
        href: `${APP_URL}/pages/holders.php?search=${encodeURIComponent(r.nau_id)}`,
      }) },
    { key: 'assignments', label: 'Assignments', icon: 'bi-arrow-right-circle-fill', row: (r) => ({
        text: `${r.key_number} → ${r.holder_name} (${r.status})`,
        href: `${APP_URL}/pages/assignments.php?search=${encodeURIComponent(r.key_number)}`,
      }) },
  ];

  const nonEmpty = groups.filter((g) => (data[g.key] || []).length);
  if (!nonEmpty.length) {
    panel.innerHTML = '<div style="padding:16px;text-align:center;color:var(--text-muted);font-size:.82rem;">No matches found.</div>';
    panel.style.display = 'block';
    _gsResultLinks = [];
    return;
  }

  let html = '';
  nonEmpty.forEach((g) => {
    html += `<div style="padding:8px 14px 4px;font-size:.68rem;font-weight:700;letter-spacing:.03em;text-transform:uppercase;color:var(--text-muted);">${g.label}</div>`;
    (data[g.key] || []).forEach((r) => {
      const { text, href } = g.row(r);
      html += `<a href="${href}" class="gs-result-row" style="display:block;padding:9px 14px;font-size:.85rem;color:var(--text-primary);text-decoration:none;border-radius:6px;margin:0 6px;">
        <i class="bi ${g.icon}" style="width:16px;color:var(--text-muted);margin-right:8px;"></i>${gsEsc(text)}
      </a>`;
    });
  });
  panel.innerHTML = html;
  panel.style.display = 'block';
  _gsResultLinks = Array.from(panel.querySelectorAll('.gs-result-row'));
  _gsActiveIndex = -1;
}

function gsEsc(s) {
  const d = document.createElement('div');
  d.textContent = s ?? '';
  return d.innerHTML;
}

document.addEventListener('click', (evt) => {
  const wrap = document.querySelector('.topbar-search');
  const panel = document.getElementById('globalSearchResults');
  if (wrap && panel && !wrap.contains(evt.target)) {
    panel.style.display = 'none';
  }
});
