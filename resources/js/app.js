import './bootstrap';

const Dashboard = {
    charts: {},
    refreshInterval: null,
    logInterval: null,
    currentTab: 'logs',
    lastLogId: 0,

    init() {
        this.updateClock();
        setInterval(() => this.updateClock(), 1000);
        this.initCharts(window.__metrics || {});
        this.fetchLogs();
        this.renderFailedJobs(window.__metrics?.queue?.recent_failed || []);
        this.startAutoRefresh();

        document.getElementById('log-search')?.addEventListener('input',
            this.debounce(() => this.fetchLogs(), 400)
        );
    },

    updateClock() {
        const el = document.getElementById('clock');
        if (el) el.textContent = new Date().toLocaleTimeString();
    },

    startAutoRefresh() {
        this.refreshInterval = setInterval(() => this.refresh(), 5000);
        this.logInterval = setInterval(() => this.fetchLogs(), 3000);
    },

    async refresh() {
        try {
            const res = await fetch('/api/metrics');
            const data = await res.json();
            this.updateKPIs(data);
            this.updateCharts(data);
            this.updateDBPanel(data.database || {});
            this.renderFailedJobs(data.queue?.recent_failed || []);
        } catch (e) { console.error('Metrics fetch failed:', e); }
    },

    updateKPIs(data) {
        this.animateValue('kpi-pending', data.queue?.pending ?? 0);
        this.animateValue('kpi-failed', data.queue?.failed ?? 0);
        this.animateValue('kpi-errors', data.errors?.errors_24h ?? 0);
        const lat = document.getElementById('kpi-latency');
        if (lat) lat.textContent = data.database?.latency_ms ?? 0;

        const dbStatusEl = document.getElementById('kpi-db-status');
        if (dbStatusEl && data.database) {
            const s = data.database.status;
            const dotClass = s === 'healthy' ? 'bg-emerald-400' : s === 'warning' ? 'bg-amber-400' : 'bg-rose-400';
            dbStatusEl.innerHTML = `<span class="status-badge status-${s}"><span class="w-2 h-2 rounded-full ${dotClass}"></span>${s.charAt(0).toUpperCase() + s.slice(1)}</span>`;
        }
    },

    animateValue(id, newVal) {
        const el = document.getElementById(id);
        if (!el) return;
        const current = parseInt(el.textContent) || 0;
        if (current === newVal) return;
        const steps = 20;
        const inc = (newVal - current) / steps;
        let step = 0;
        const timer = setInterval(() => {
            step++;
            el.textContent = Math.round(current + inc * step);
            if (step >= steps) { clearInterval(timer); el.textContent = newVal; }
        }, 30);
    },

    initCharts(metrics) {
        const chartOpts = {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                x: { grid: { color: 'rgba(255,255,255,0.04)' }, ticks: { color: '#64748b', font: { size: 10 } } },
                y: { grid: { color: 'rgba(255,255,255,0.04)' }, ticks: { color: '#64748b', font: { size: 10 } }, beginAtZero: true }
            }
        };

        // Error trend chart
        const errData = metrics.errors?.by_hour || [];
        const errCtx = document.getElementById('chart-errors')?.getContext('2d');
        if (errCtx) {
            this.charts.errors = new Chart(errCtx, {
                type: 'line',
                data: {
                    labels: errData.map(d => d.hour),
                    datasets: [{
                        label: 'Errors',
                        data: errData.map(d => d.count),
                        borderColor: '#f43f5e',
                        backgroundColor: 'rgba(244,63,94,0.1)',
                        borderWidth: 2, fill: true, tension: 0.4,
                        pointRadius: 0, pointHoverRadius: 4
                    }]
                },
                options: chartOpts
            });
        }

        // Level distribution chart
        const levelData = metrics.errors?.by_level || {};
        const levelCtx = document.getElementById('chart-levels')?.getContext('2d');
        if (levelCtx) {
            const levelColors = {
                debug: '#6b7280', info: '#3b82f6', notice: '#06b6d4',
                warning: '#f59e0b', error: '#f87171', critical: '#f43f5e',
                alert: '#e11d48', emergency: '#be123c'
            };
            const labels = Object.keys(levelData);
            this.charts.levels = new Chart(levelCtx, {
                type: 'doughnut',
                data: {
                    labels: labels.map(l => l.charAt(0).toUpperCase() + l.slice(1)),
                    datasets: [{
                        data: Object.values(levelData),
                        backgroundColor: labels.map(l => levelColors[l] || '#6b7280'),
                        borderWidth: 0, hoverOffset: 8
                    }]
                },
                options: {
                    responsive: true, maintainAspectRatio: false,
                    cutout: '65%',
                    plugins: {
                        legend: { position: 'right', labels: { color: '#94a3b8', font: { size: 11 }, padding: 12, usePointStyle: true, pointStyle: 'circle' } }
                    }
                }
            });
        }
    },

    updateCharts(data) {
        if (this.charts.errors && data.errors?.by_hour) {
            const d = data.errors.by_hour;
            this.charts.errors.data.labels = d.map(x => x.hour);
            this.charts.errors.data.datasets[0].data = d.map(x => x.count);
            this.charts.errors.update('none');
        }
        if (this.charts.levels && data.errors?.by_level) {
            const levelColors = { debug:'#6b7280', info:'#3b82f6', notice:'#06b6d4', warning:'#f59e0b', error:'#f87171', critical:'#f43f5e', alert:'#e11d48', emergency:'#be123c' };
            const labels = Object.keys(data.errors.by_level);
            this.charts.levels.data.labels = labels.map(l => l.charAt(0).toUpperCase() + l.slice(1));
            this.charts.levels.data.datasets[0].data = Object.values(data.errors.by_level);
            this.charts.levels.data.datasets[0].backgroundColor = labels.map(l => levelColors[l] || '#6b7280');
            this.charts.levels.update('none');
        }
    },

    updateDBPanel(db) {
        const c = document.getElementById('db-connection');
        const l = document.getElementById('db-latency');
        const s = document.getElementById('db-size');
        if (c) c.textContent = db.connection || '-';
        if (l) l.textContent = db.latency_ms || 0;
        if (s) s.textContent = db.size_formatted || 'N/A';

        const tbody = document.getElementById('db-tables');
        if (tbody && db.tables) {
            tbody.innerHTML = db.tables.map(t =>
                `<tr class="border-b border-white/3"><td class="py-2 px-3 font-mono text-xs text-indigo-300">${t.name}</td><td class="py-2 px-3 text-right text-slate-400">${t.rows.toLocaleString()}</td></tr>`
            ).join('');
        }
    },

    async fetchLogs() {
        const level = document.getElementById('log-level-filter')?.value || 'all';
        const search = document.getElementById('log-search')?.value || '';
        let url = `/api/logs?per_page=100&level=${level}`;
        if (search) url += `&search=${encodeURIComponent(search)}`;

        try {
            const res = await fetch(url);
            const data = await res.json();
            this.renderLogs(data.data || []);
        } catch (e) { console.error('Logs fetch failed:', e); }
    },

    renderLogs(logs) {
        const tbody = document.getElementById('log-tbody');
        const empty = document.getElementById('log-empty');
        if (!tbody) return;

        if (logs.length === 0) {
            tbody.innerHTML = '';
            if (empty) empty.classList.remove('hidden');
            return;
        }
        if (empty) empty.classList.add('hidden');

        tbody.innerHTML = logs.map(log => {
            const time = new Date(log.logged_at).toLocaleTimeString();
            const msg = log.message.length > 120 ? log.message.substring(0, 120) + '…' : log.message;
            return `<tr class="log-row" onclick="Dashboard.showLogDetail(${log.id})">
                <td class="py-2 px-3 text-xs text-slate-500 whitespace-nowrap">${time}</td>
                <td class="py-2 px-3"><span class="log-badge log-${log.level}">${log.level}</span></td>
                <td class="py-2 px-3 text-xs text-slate-400">${log.channel || '-'}</td>
                <td class="py-2 px-3 text-xs text-slate-300 font-mono">${this.escapeHtml(msg)}</td>
            </tr>`;
        }).join('');
    },

    renderFailedJobs(jobs) {
        const list = document.getElementById('failed-jobs-list');
        const empty = document.getElementById('failed-empty');
        if (!list) return;

        if (jobs.length === 0) {
            list.innerHTML = '';
            if (empty) empty.classList.remove('hidden');
            return;
        }
        if (empty) empty.classList.add('hidden');

        list.innerHTML = jobs.map(job => `
            <div class="p-4 rounded-xl mb-3" style="background:rgba(244,63,94,0.05);border:1px solid rgba(244,63,94,0.1)">
                <div class="flex items-center justify-between mb-2">
                    <div>
                        <span class="text-sm font-semibold text-white">${this.escapeHtml(job.job_name)}</span>
                        <span class="text-xs text-slate-500 ml-2">Queue: ${job.queue}</span>
                    </div>
                    <div class="flex gap-2">
                        <button onclick="Dashboard.retryJob('${job.uuid}')" class="btn-action text-xs text-amber-400">↻ Retry</button>
                        <button onclick="Dashboard.deleteJob('${job.uuid}')" class="btn-action text-xs text-rose-400">✕ Delete</button>
                    </div>
                </div>
                <p class="text-xs text-slate-500 mb-1">${job.failed_at}</p>
                <pre class="text-xs text-rose-300/70 whitespace-pre-wrap font-mono mt-2 p-3 rounded-lg" style="background:rgba(0,0,0,0.3);max-height:100px;overflow:auto">${this.escapeHtml(job.exception || '')}</pre>
            </div>
        `).join('');
    },

    async showLogDetail(id) {
        try {
            const res = await fetch(`/api/logs/${id}`);
            const log = await res.json();
            const body = document.getElementById('log-modal-body');
            if (body) {
                body.innerHTML = `
                    <div class="space-y-4">
                        <div class="flex gap-3 items-center">
                            <span class="log-badge log-${log.level}">${log.level}</span>
                            <span class="text-xs text-slate-500">${log.channel}</span>
                            <span class="text-xs text-slate-500">${new Date(log.logged_at).toLocaleString()}</span>
                        </div>
                        <div><label class="text-xs text-slate-500 block mb-1">Message</label><p class="text-sm text-white font-mono">${this.escapeHtml(log.message)}</p></div>
                        <div><label class="text-xs text-slate-500 block mb-1">Context</label><pre class="text-xs text-slate-300 font-mono p-3 rounded-lg" style="background:rgba(0,0,0,0.3);max-height:200px;overflow:auto">${JSON.stringify(log.context, null, 2)}</pre></div>
                        <div><label class="text-xs text-slate-500 block mb-1">Extra</label><pre class="text-xs text-slate-300 font-mono p-3 rounded-lg" style="background:rgba(0,0,0,0.3);max-height:200px;overflow:auto">${JSON.stringify(log.extra, null, 2)}</pre></div>
                    </div>`;
            }
            document.getElementById('log-modal')?.classList.add('show');
        } catch (e) { console.error(e); }
    },

    closeModal() {
        document.getElementById('log-modal')?.classList.remove('show');
    },

    switchTab(tab) {
        this.currentTab = tab;
        ['logs', 'db', 'failed'].forEach(t => {
            document.getElementById(`panel-${t}`)?.classList.toggle('hidden', t !== tab);
            document.getElementById(`tab-${t}`)?.classList.toggle('active', t === tab);
        });
    },

    filterLogs() { this.fetchLogs(); },

    async clearLogs() {
        if (!confirm('Clear log entries older than 7 days?')) return;
        try {
            const res = await fetch('/api/logs', { method: 'DELETE', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content } });
            const data = await res.json();
            this.showToast(data.message, 'success');
            this.fetchLogs();
        } catch (e) { this.showToast('Failed to clear logs', 'error'); }
    },

    async seedLogs() {
        try {
            const res = await fetch('/api/seed-logs', { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content } });
            const data = await res.json();
            this.showToast(data.message, 'success');
            this.fetchLogs();
            this.refresh();
        } catch (e) { this.showToast('Failed to seed logs', 'error'); }
    },

    async retryJob(uuid) {
        try {
            const res = await fetch(`/api/jobs/${uuid}/retry`, { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content } });
            const data = await res.json();
            this.showToast(data.message || 'Retrying...', 'success');
            this.refresh();
        } catch (e) { this.showToast('Retry failed', 'error'); }
    },

    async deleteJob(uuid) {
        if (!confirm('Delete this failed job?')) return;
        try {
            const res = await fetch(`/api/jobs/${uuid}`, { method: 'DELETE', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content } });
            const data = await res.json();
            this.showToast(data.message || 'Deleted', 'success');
            this.refresh();
        } catch (e) { this.showToast('Delete failed', 'error'); }
    },

    showToast(msg, type = 'success') {
        const el = document.getElementById('toast');
        if (!el) return;
        el.textContent = msg;
        el.className = `toast toast-${type} show`;
        setTimeout(() => el.classList.remove('show'), 3000);
    },

    escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    },

    debounce(fn, ms) {
        let timer;
        return (...args) => { clearTimeout(timer); timer = setTimeout(() => fn(...args), ms); };
    }
};

window.Dashboard = Dashboard;
document.addEventListener('DOMContentLoaded', () => Dashboard.init());
