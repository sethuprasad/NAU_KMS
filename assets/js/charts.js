/**
 * charts.js — shared Chart.js helpers for the KMS dashboard and reports
 * pages. Requires Chart.js to already be loaded (partials/head.php loads
 * it globally) before this file runs.
 */
const KMSCharts = {
  /** Destroy any existing chart bound to a canvas and return the element. */
  canvas(id) {
    const el = document.getElementById(id);
    if (!el) return null;
    if (el._chart) { el._chart.destroy(); el._chart = null; }
    return el;
  },

  barByBuilding(id, data, metric = 'all') {
    const el = this.canvas(id);
    if (!el) return;

    const issued    = data.map(r => parseInt(r.issued, 10) || 0);
    const available = data.map(r => parseInt(r.available, 10) || 0);
    const datasets = [];
    if (metric === 'all' || metric === 'issued') {
      datasets.push({ label: 'Issued', data: issued, backgroundColor: '#003865', borderRadius: 4, borderSkipped: false });
    }
    if (metric === 'all' || metric === 'available') {
      datasets.push({ label: 'Available', data: available, backgroundColor: '#FFC425', borderRadius: 4, borderSkipped: false });
    }

    el._chart = new Chart(el, {
      type: 'bar',
      data: { labels: data.map(r => r.building), datasets },
      options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { position: 'bottom', labels: { padding: 14, usePointStyle: true, pointStyleWidth: 8, font: { size: 11 } } } },
        scales: { y: { beginAtZero: true, grid: { color: '#e2e8f0' } }, x: { grid: { display: false } } },
        animation: { duration: 600 }
      }
    });
    return el._chart;
  },

  statusDonut(id, stats, legendId = null) {
    const el = this.canvas(id);
    if (!el) return;
    el._chart = new Chart(el, {
      type: 'doughnut',
      data: {
        labels: ['Available', 'Issued', 'Lost', 'Retired'],
        datasets: [{ data: [stats.total_available, stats.total_issued, stats.total_lost, stats.total_retired],
          backgroundColor: ['#10b981','#3b82f6','#ef4444','#94a3b8'], borderWidth: 0, hoverOffset: 6 }]
      },
      options: { cutout: '72%', plugins: { legend: { display: false } }, animation: { animateScale: true, duration: 800 } }
    });

    if (legendId) {
      const legend = document.getElementById(legendId);
      if (legend) {
        const grand = stats.grand_total || 1;
        const rows = [
          ['Available', stats.total_available, '#10b981', (stats.total_available / grand * 100).toFixed(0) + '%'],
          ['Issued',    stats.total_issued,    '#3b82f6', (stats.total_issued / grand * 100).toFixed(0) + '%'],
          ['Lost',      stats.total_lost,      '#ef4444', ''],
          ['Retired',   stats.total_retired,   '#94a3b8', ''],
        ];
        legend.innerHTML = rows.map(([label, val, color, pct]) => `
          <div class="inv-bar-row">
            <div class="inv-bar-label" style="display:flex;align-items:center;gap:5px;">
              <span style="width:8px;height:8px;border-radius:50%;background:${color};display:inline-block;"></span>${label}
            </div>
            <div class="inv-bar-wrap"><div class="inv-bar-fill" style="background:${color};width:${pct || '2%'};"></div></div>
            <div class="inv-bar-count">${val ?? 0}</div>
          </div>
        `).join('');
      }
    }
    return el._chart;
  },

  monthlyLine(id, data) {
    const el = this.canvas(id);
    if (!el) return;
    el._chart = new Chart(el, {
      type: 'line',
      data: {
        labels: data.map(r => r.label),
        datasets: [
          { label: 'Issuances', data: data.map(r => r.issuances), borderColor: '#003865', backgroundColor: 'rgba(0,56,101,.08)', fill: true, tension: .4, borderWidth: 2, pointRadius: 4 },
          { label: 'Returns',   data: data.map(r => r.returns),   borderColor: '#FFC425', backgroundColor: 'rgba(255,196,37,.08)', fill: true, tension: .4, borderWidth: 2, pointRadius: 4 }
        ]
      },
      options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { position: 'bottom', labels: { padding: 12, usePointStyle: true, font: { size: 11 } } } },
        scales: { y: { beginAtZero: true, grid: { color: '#e2e8f0' } }, x: { grid: { display: false } } },
        animation: { duration: 700 }
      }
    });
    return el._chart;
  },

  deptDonut(id, data) {
    const el = this.canvas(id);
    if (!el) return;
    const colors = ['#003865','#FFC425','#10b981','#3b82f6','#8b5cf6','#f59e0b','#94a3b8','#ef4444'];
    el._chart = new Chart(el, {
      type: 'doughnut',
      data: {
        labels: data.map(r => r.department),
        datasets: [{ data: data.map(r => r.total), backgroundColor: colors, borderWidth: 0, hoverOffset: 6 }]
      },
      options: { cutout: '65%', plugins: { legend: { position: 'bottom', labels: { padding: 10, usePointStyle: true, pointStyleWidth: 8, font: { size: 11 } } } }, animation: { animateScale: true, duration: 800 } }
    });
    return el._chart;
  },

  sparkline(id, data) {
    const el = this.canvas(id);
    if (!el) return;
    el._chart = new Chart(el, {
      type: 'line',
      data: {
        labels: data.map(r => r.day),
        datasets: [{ data: data.map(r => parseInt(r.n, 10) || 0), borderColor: '#003865', backgroundColor: 'rgba(0,56,101,.10)', borderWidth: 2, pointRadius: 2, fill: true, tension: .4 }]
      },
      options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { display: false }, y: { display: false, beginAtZero: true } }, animation: { duration: 500 } }
    });
    return el._chart;
  }
};
