<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>System Monitor — {{ config('app.name') }}</title>
    <meta name="description" content="Real-time system monitoring dashboard with queue jobs, database health, and error tracking.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4/dist/chart.umd.min.js"></script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen" data-metrics="{{ json_encode($metrics, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) }}">
    <!-- Top Bar -->
    <header class="sticky top-0 z-50 border-b border-white/5" style="background:rgba(10,14,26,0.85);backdrop-filter:blur(16px)">
        <div class="max-w-screen-2xl mx-auto px-6 py-4 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-indigo-500 to-purple-600 flex items-center justify-center">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                </div>
                <div>
                    <h1 class="text-lg font-bold text-white tracking-tight">System Monitor</h1>
                    <p class="text-xs text-slate-500">{{ config('app.name') }} · {{ config('app.env') }}</p>
                </div>
            </div>
            <div class="flex items-center gap-4">
                <div class="flex items-center gap-2 text-xs text-slate-500">
                    <div class="pulse-dot" id="live-dot"></div>
                    <span id="refresh-label">Live</span>
                </div>
                <span class="text-xs text-slate-600" id="clock"></span>
                <button onclick="Dashboard.refresh()" class="btn-action" id="refresh-btn">↻ Refresh</button>
                <button onclick="Dashboard.seedLogs()" class="btn-action btn-primary" id="seed-btn">+ Seed Logs</button>
            </div>
        </div>
    </header>

    <main class="max-w-screen-2xl mx-auto px-6 py-6 space-y-6">
        <!-- KPI Cards -->
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4" id="kpi-section">
            <div class="glass-card kpi-card blue p-5 fade-in-up">
                <div class="flex items-center justify-between mb-3">
                    <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Pending Jobs</span>
                    <span class="text-indigo-400">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                    </span>
                </div>
                <div class="kpi-value text-white" id="kpi-pending">{{ $metrics['queue']['pending'] ?? 0 }}</div>
                <p class="text-xs text-slate-500 mt-2">In queue awaiting processing</p>
            </div>
            <div class="glass-card kpi-card rose p-5 fade-in-up">
                <div class="flex items-center justify-between mb-3">
                    <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Failed Jobs</span>
                    <span class="text-rose-400">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </span>
                </div>
                <div class="kpi-value text-white" id="kpi-failed">{{ $metrics['queue']['failed'] ?? 0 }}</div>
                <p class="text-xs text-slate-500 mt-2">Total failed queue jobs</p>
            </div>
            <div class="glass-card kpi-card amber p-5 fade-in-up">
                <div class="flex items-center justify-between mb-3">
                    <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Errors (24h)</span>
                    <span class="text-amber-400">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                    </span>
                </div>
                <div class="kpi-value text-white" id="kpi-errors">{{ $metrics['errors']['errors_24h'] ?? 0 }}</div>
                <p class="text-xs text-slate-500 mt-2">Application errors logged</p>
            </div>
            <div class="glass-card kpi-card emerald p-5 fade-in-up">
                <div class="flex items-center justify-between mb-3">
                    <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">DB Health</span>
                    <span class="text-emerald-400">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4"/></svg>
                    </span>
                </div>
                <div id="kpi-db-status">
                    @php $dbStatus = $metrics['database']['status'] ?? 'healthy'; @endphp
                    <span class="status-badge status-{{ $dbStatus }}">
                        <span class="w-2 h-2 rounded-full {{ $dbStatus === 'healthy' ? 'bg-emerald-400' : ($dbStatus === 'warning' ? 'bg-amber-400' : 'bg-rose-400') }}"></span>
                        {{ ucfirst($dbStatus) }}
                    </span>
                </div>
                <p class="text-xs text-slate-500 mt-2"><span id="kpi-latency">{{ $metrics['database']['latency_ms'] ?? 0 }}</span>ms latency</p>
            </div>
            <div class="glass-card kpi-card cyan p-5 fade-in-up">
                <div class="flex items-center justify-between mb-3">
                    <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">System</span>
                    <span class="text-cyan-400">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                    </span>
                </div>
                <div class="text-sm font-semibold text-white">PHP {{ $metrics['system']['php_version'] ?? '' }}</div>
                <p class="text-xs text-slate-500 mt-1">Laravel {{ $metrics['system']['laravel_version'] ?? '' }}</p>
                <p class="text-xs text-slate-500">Mem: {{ $metrics['system']['memory_usage'] ?? 'N/A' }}</p>
            </div>
        </section>

        <!-- Charts Row -->
        <section class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <div class="glass-card p-5 lg:col-span-2 fade-in-up">
                <h2 class="text-sm font-semibold text-slate-300 mb-4">Error Trend — Last 24 Hours</h2>
                <div style="height:220px"><canvas id="chart-errors"></canvas></div>
            </div>
            <div class="glass-card p-5 fade-in-up">
                <h2 class="text-sm font-semibold text-slate-300 mb-4">Log Level Distribution</h2>
                <div style="height:220px"><canvas id="chart-levels"></canvas></div>
            </div>
        </section>

        <!-- Tabs: Logs / DB Health / Failed Jobs -->
        <section class="glass-card fade-in-up">
            <div class="flex items-center gap-1 px-5 pt-4 pb-2 border-b border-white/5">
                <button class="tab-btn active" onclick="Dashboard.switchTab('logs')" id="tab-logs">📜 Live Logs</button>
                <button class="tab-btn" onclick="Dashboard.switchTab('db')" id="tab-db">🗄️ Database</button>
                <button class="tab-btn" onclick="Dashboard.switchTab('failed')" id="tab-failed">❌ Failed Jobs</button>
            </div>

            <!-- Logs Panel -->
            <div id="panel-logs" class="p-5">
                <div class="flex flex-wrap items-center gap-3 mb-4">
                    <div class="relative flex-1 min-w-[200px]">
                        <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        <input type="text" id="log-search" class="search-input" placeholder="Search logs...">
                    </div>
                    <select id="log-level-filter" class="filter-select" onchange="Dashboard.filterLogs()">
                        <option value="all">All Levels</option>
                        <option value="debug">Debug</option>
                        <option value="info">Info</option>
                        <option value="notice">Notice</option>
                        <option value="warning">Warning</option>
                        <option value="error">Error</option>
                        <option value="critical">Critical</option>
                        <option value="emergency">Emergency</option>
                    </select>
                    <button onclick="Dashboard.clearLogs()" class="btn-action text-rose-400">🗑 Clear Old</button>
                </div>
                <div class="overflow-x-auto custom-scroll" style="max-height:400px;overflow-y:auto" id="log-container">
                    <table class="w-full text-sm" id="log-table">
                        <thead class="sticky top-0" style="background:var(--bg-secondary)">
                            <tr class="text-left text-xs text-slate-500 uppercase tracking-wider">
                                <th class="py-2 px-3 w-24">Time</th>
                                <th class="py-2 px-3 w-20">Level</th>
                                <th class="py-2 px-3 w-20">Channel</th>
                                <th class="py-2 px-3">Message</th>
                            </tr>
                        </thead>
                        <tbody id="log-tbody"></tbody>
                    </table>
                    <div id="log-empty" class="text-center py-12 text-slate-600 hidden">
                        <p class="text-lg mb-1">No log entries yet</p>
                        <p class="text-xs">Click "Seed Logs" to generate sample data</p>
                    </div>
                </div>
            </div>

            <!-- DB Panel -->
            <div id="panel-db" class="p-5 hidden">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
                    <div class="p-4 rounded-xl" style="background:rgba(255,255,255,0.03)">
                        <span class="text-xs text-slate-500 uppercase">Connection</span>
                        <p class="text-lg font-semibold text-white mt-1" id="db-connection">{{ $metrics['database']['connection'] ?? '-' }}</p>
                    </div>
                    <div class="p-4 rounded-xl" style="background:rgba(255,255,255,0.03)">
                        <span class="text-xs text-slate-500 uppercase">Latency</span>
                        <p class="text-lg font-semibold text-white mt-1"><span id="db-latency">{{ $metrics['database']['latency_ms'] ?? 0 }}</span> ms</p>
                    </div>
                    <div class="p-4 rounded-xl" style="background:rgba(255,255,255,0.03)">
                        <span class="text-xs text-slate-500 uppercase">Database Size</span>
                        <p class="text-lg font-semibold text-white mt-1" id="db-size">{{ $metrics['database']['size_formatted'] ?? 'N/A' }}</p>
                    </div>
                </div>
                <h3 class="text-sm font-semibold text-slate-300 mb-3">Tables</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-xs text-slate-500 uppercase tracking-wider border-b border-white/5">
                                <th class="py-2 px-3">Table Name</th>
                                <th class="py-2 px-3 text-right">Rows</th>
                            </tr>
                        </thead>
                        <tbody id="db-tables">
                            @foreach(($metrics['database']['tables'] ?? []) as $table)
                            <tr class="border-b border-white/3">
                                <td class="py-2 px-3 font-mono text-xs text-indigo-300">{{ $table['name'] }}</td>
                                <td class="py-2 px-3 text-right text-slate-400">{{ number_format($table['rows']) }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Failed Jobs Panel -->
            <div id="panel-failed" class="p-5 hidden">
                <div id="failed-jobs-list"></div>
                <div id="failed-empty" class="text-center py-12 text-slate-600">
                    <p class="text-lg mb-1">No failed jobs</p>
                    <p class="text-xs">All queue jobs are running smoothly</p>
                </div>
            </div>
        </section>

        <!-- System Info Footer -->
        <section class="glass-card p-5 fade-in-up">
            <h2 class="text-sm font-semibold text-slate-300 mb-4">System Information</h2>
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4 text-xs">
                <div><span class="text-slate-500 block">Environment</span><span class="text-white font-medium">{{ $metrics['system']['environment'] ?? '-' }}</span></div>
                <div><span class="text-slate-500 block">Debug Mode</span><span class="text-white font-medium">{{ ($metrics['system']['debug_mode'] ?? false) ? 'ON' : 'OFF' }}</span></div>
                <div><span class="text-slate-500 block">Cache Driver</span><span class="text-white font-medium">{{ $metrics['system']['cache_driver'] ?? '-' }}</span></div>
                <div><span class="text-slate-500 block">Queue Driver</span><span class="text-white font-medium">{{ $metrics['system']['queue_driver'] ?? '-' }}</span></div>
                <div><span class="text-slate-500 block">Disk Free</span><span class="text-white font-medium">{{ $metrics['system']['disk_free'] ?? '-' }}</span></div>
                <div><span class="text-slate-500 block">Peak Memory</span><span class="text-white font-medium">{{ $metrics['system']['memory_peak'] ?? '-' }}</span></div>
            </div>
        </section>
    </main>

    <!-- Log Detail Modal -->
    <div class="modal-overlay" id="log-modal">
        <div class="modal-content custom-scroll">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-semibold">Log Details</h3>
                <button onclick="Dashboard.closeModal()" class="text-slate-400 hover:text-white text-xl">&times;</button>
            </div>
            <div id="log-modal-body"></div>
        </div>
    </div>

    <!-- Toast -->
    <div class="toast toast-success" id="toast"></div>

    <script>
    // Pass initial metrics to JS
    window.__metrics = JSON.parse(document.body.getAttribute('data-metrics'));
    document.body.removeAttribute('data-metrics');
    </script>
</body>
</html>
