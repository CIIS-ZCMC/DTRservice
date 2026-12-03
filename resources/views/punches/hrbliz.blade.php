<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>UMIS to HRBLIZ Selective Log Punch - DTR Service</title>
    <script>
        (function () {
            const theme = localStorage.getItem('dtrTheme') || localStorage.getItem('alertTheme') || localStorage.getItem('deviceTheme');
            if (theme === 'light') {
                document.documentElement.classList.add('light');
                document.documentElement.classList.remove('dark');
            } else {
                document.documentElement.classList.add('dark');
                document.documentElement.classList.remove('light');
            }
        })();
    </script>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script>
        tailwind.config = {
            darkMode: 'class',
        };
    </script>
    <style>
        :root {
            --bg-body: #020617;
            --bg-header: #0f172a;
            --bg-panel: #0f172a;
            --bg-card: #1e293b;
            --bg-subcard: rgba(15, 23, 42, 0.7);
            --bg-input: #1e293b;
            --bg-hover: rgba(51, 65, 85, 0.38);
            --table-head: #0b1120;
            --border-color: #334155;
            --border-subtle: #1e293b;
            --text-primary: #f1f5f9;
            --text-secondary: #94a3b8;
            --text-muted: #64748b;
        }

        html.light {
            --bg-body: #f8fafc;
            --bg-header: #ffffff;
            --bg-panel: #ffffff;
            --bg-card: #ffffff;
            --bg-subcard: #f1f5f9;
            --bg-input: #f8fafc;
            --bg-hover: #f1f5f9;
            --table-head: #f8fafc;
            --border-color: #e2e8f0;
            --border-subtle: #f1f5f9;
            --text-primary: #0f172a;
            --text-secondary: #475569;
            --text-muted: #64748b;
        }

        body {
            background-color: var(--bg-body);
            color: var(--text-primary);
        }

        .surface-panel {
            background-color: var(--bg-panel);
            border-color: var(--border-color);
        }

        .surface-card {
            background-color: var(--bg-card);
            border-color: var(--border-color);
        }

        .surface-subcard {
            background-color: var(--bg-subcard);
            border-color: var(--border-color);
        }

        .surface-input {
            background-color: var(--bg-input);
            border-color: var(--border-color);
            color: var(--text-primary);
        }

        .text-main {
            color: var(--text-primary);
        }

        .text-sub {
            color: var(--text-secondary);
        }

        .text-faint {
            color: var(--text-muted);
        }

        .table-row-hover:hover {
            background-color: var(--bg-hover);
        }

        .custom-scrollbar::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }

        .custom-scrollbar::-webkit-scrollbar-track {
            background: rgba(0, 0, 0, 0.08);
        }

        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: #475569;
            border-radius: 4px;
        }
    </style>
</head>
<body class="min-h-screen flex flex-col font-sans transition-colors duration-150">

    <!-- Top Navigation Header -->
    <header class="border-b sticky top-0 z-40 transition-colors" style="background-color: var(--bg-header); border-color: var(--border-color);">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <a href="/" class="flex items-center gap-2.5 group min-w-0">
                    <div class="w-9 h-9 rounded-lg bg-gradient-to-br from-emerald-500 to-teal-600 flex items-center justify-center text-white font-bold shadow-md shadow-teal-600/30 shrink-0">
                        <i class="fa-solid fa-paper-plane text-base"></i>
                    </div>
                    <div class="truncate">
                        <div class="flex items-center gap-2">
                            <span class="font-bold text-base tracking-tight text-main">DTR<span class="text-teal-500">service</span></span>
                            <span class="text-[10px] uppercase font-bold tracking-wider px-2 py-0.5 rounded bg-emerald-500/15 text-emerald-500 dark:text-emerald-300 border border-emerald-500/30">
                                UMIS → HRBLIZ
                            </span>
                        </div>
                        <p class="text-xs text-sub leading-none truncate">Selective UMIS Attendance Log Punch to HRBLIZ Server</p>
                    </div>
                </a>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                <!-- Live HRBLIZ Server Health Pill -->
                <div id="zkHealthBadge" class="hidden sm:flex items-center gap-2 px-3 py-1.5 rounded-lg border text-xs font-semibold surface-subcard">
                    <span id="zkHealthDot" class="w-2.5 h-2.5 rounded-full bg-amber-400 animate-pulse"></span>
                    <span id="zkHealthText" class="text-sub">Checking HRBLIZ server...</span>
                    <button type="button" id="btnRefreshHealth" class="text-sub hover:text-main ml-0.5 transition-colors cursor-pointer" title="Recheck HRBLIZ Server Connection">
                        <i class="fa-solid fa-arrows-rotate text-xs"></i>
                    </button>
                </div>

                <a href="/devices" class="text-xs font-semibold px-2.5 py-1.5 rounded-lg border surface-subcard text-sub hover:text-main transition-colors flex items-center gap-1.5">
                    <i class="fa-solid fa-server text-indigo-400"></i>
                    <span class="hidden lg:inline">Devices</span>
                </a>
                <a href="/manual-punch" class="text-xs font-semibold px-2.5 py-1.5 rounded-lg border surface-subcard text-sub hover:text-main transition-colors flex items-center gap-1.5">
                    <i class="fa-solid fa-keyboard text-teal-400"></i>
                    <span class="hidden lg:inline">Manual Punch</span>
                </a>
                <a href="/biometrics/hrbliz" class="text-xs font-semibold px-2.5 py-1.5 rounded-lg border surface-subcard text-sub hover:text-main transition-colors flex items-center gap-1.5">
                    <i class="fa-solid fa-users-viewfinder text-emerald-400"></i>
                    <span class="hidden lg:inline">HRBLIZ Merge</span>
                </a>
                <a href="/logs/alert" class="text-xs font-semibold px-2.5 py-1.5 rounded-lg border surface-subcard text-sub hover:text-main transition-colors flex items-center gap-1.5">
                    <i class="fa-solid fa-triangle-exclamation text-amber-400"></i>
                    <span class="hidden xl:inline">Alerts</span>
                </a>

                <button type="button" id="themeToggle" class="w-9 h-9 rounded-lg border surface-subcard flex items-center justify-center text-sub hover:text-main transition-colors cursor-pointer" title="Toggle Dark/Light Mode">
                    <i id="themeIcon" class="fa-solid fa-sun text-sm"></i>
                </button>
            </div>
        </div>
    </header>

    <!-- Main Container -->
    <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

        <!-- Intro / Server Context Banner -->
        <div class="rounded-xl border p-4 sm:p-5 surface-panel flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div class="space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-lg sm:text-xl font-bold tracking-tight text-main flex items-center gap-2">
                        <i class="fa-solid fa-cloud-arrow-up text-emerald-500"></i>
                        Push Selected UMIS Logs to HRBLIZ
                    </h1>
                    <span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-sky-500/15 text-sky-600 dark:text-sky-300 border border-sky-500/30">
                        Push-Only (No Local Duplication)
                    </span>
                </div>
                <p class="text-xs sm:text-sm text-sub">
                    Select one or more UMIS employees, load their attendance logs, review or adjust Check-In (<code class="font-mono text-emerald-500">0</code>) / Check-Out (<code class="font-mono text-rose-500">1</code>) statuses, and punch them directly to
                    <code class="px-1.5 py-0.5 rounded surface-subcard border font-mono text-xs text-teal-600 dark:text-teal-300">{{ $zkHost }}/api/punches</code>.
                </p>
            </div>

            @if (!$zkForwardEnabled)
                <div class="px-3.5 py-2 rounded-lg bg-rose-500/15 border border-rose-500/30 text-rose-500 dark:text-rose-300 text-xs font-semibold flex items-center gap-2 shrink-0">
                    <i class="fa-solid fa-ban"></i>
                    <span>ZK_SERVER_FORWARD_ENABLED is false</span>
                </div>
            @endif
        </div>

        <!-- Global Alert / Result Notification Container -->
        <div id="alertContainer" class="hidden rounded-xl border p-4 transition-all"></div>

        <!-- STEP 1: Filter & User Selection Card -->
        <section class="rounded-xl border p-5 surface-panel space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b pb-3" style="border-color: var(--border-color);">
                <h2 class="text-xs font-bold uppercase tracking-wider text-sub flex items-center gap-2">
                    <span class="w-5 h-5 rounded-full bg-emerald-500/20 text-emerald-500 flex items-center justify-center text-[11px] font-extrabold">1</span>
                    Select Users &amp; Filter UMIS Logs
                </h2>
                <span id="selectedUsersCountLabel" class="text-xs font-semibold text-sub">0 users selected</span>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
                <!-- Multi-Select Employee Search (6 cols) -->
                <div class="lg:col-span-6 space-y-2.5">
                    <label for="employeeSearchInput" class="block text-xs font-semibold text-sub">
                        Search &amp; Add Employees <span class="text-rose-500">*</span>
                        <span class="font-normal text-faint ml-1">(Name, UMIS PIN, or HRBLIZ PIN)</span>
                    </label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-faint">
                            <i class="fa-solid fa-magnifying-glass text-xs"></i>
                        </span>
                        <input
                            type="text"
                            id="employeeSearchInput"
                            autocomplete="off"
                            placeholder="Type employee name, UMIS PIN, or HRBLIZ PIN..."
                            class="w-full pl-9 pr-9 py-2.5 rounded-lg border text-sm surface-input focus:outline-none focus:ring-2 focus:ring-emerald-500 transition-colors"
                        >
                        <button type="button" id="btnClearSearch" class="hidden absolute inset-y-0 right-0 pr-3 flex items-center text-faint hover:text-main cursor-pointer" title="Clear search">
                            <i class="fa-solid fa-xmark text-xs"></i>
                        </button>

                        <!-- Autocomplete Dropdown -->
                        <div id="employeeDropdown" class="hidden absolute z-30 left-0 right-0 mt-1 rounded-lg border shadow-xl max-h-64 overflow-y-auto custom-scrollbar surface-card"></div>
                    </div>

                    <!-- Selected Employee Chips -->
                    <div id="selectedUsersContainer" class="min-h-[44px] p-2.5 rounded-lg border surface-subcard flex flex-wrap items-center gap-2">
                        <span id="selectedUsersPlaceholder" class="text-xs text-faint italic">No employees selected yet. Search above and click to add one or more users.</span>
                    </div>
                    <div class="flex items-center justify-between text-[11px] text-faint">
                        <span>Tip: You can add multiple employees before loading logs.</span>
                        <button type="button" id="btnClearAllUsers" class="hidden text-rose-500 hover:text-rose-400 font-semibold cursor-pointer">
                            <i class="fa-solid fa-trash-can mr-1"></i>Clear All Users
                        </button>
                    </div>
                </div>

                <!-- Date Range & Device Filters (6 cols) -->
                <div class="lg:col-span-6 space-y-4">
                    <!-- Date Range Row -->
                    <div class="space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <label class="text-xs font-semibold text-sub">
                                Date Range <span class="text-rose-500">*</span>
                            </label>
                            <div class="flex items-center gap-1.5 text-[11px]">
                                <button type="button" data-preset="today" class="date-preset-btn px-2 py-0.5 rounded border surface-subcard text-emerald-500 hover:border-emerald-500 font-semibold cursor-pointer">Today</button>
                                <button type="button" data-preset="yesterday" class="date-preset-btn px-2 py-0.5 rounded border surface-subcard text-sub hover:text-main cursor-pointer">Yesterday</button>
                                <button type="button" data-preset="last7" class="date-preset-btn px-2 py-0.5 rounded border surface-subcard text-sub hover:text-main cursor-pointer">Last 7 Days</button>
                                <button type="button" data-preset="month" class="date-preset-btn px-2 py-0.5 rounded border surface-subcard text-sub hover:text-main cursor-pointer">This Month</button>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <span class="block text-[11px] text-faint mb-1">Start Date</span>
                                <input type="date" id="startDateInput" class="w-full px-3 py-2 rounded-lg border text-sm surface-input focus:outline-none focus:ring-2 focus:ring-emerald-500">
                            </div>
                            <div>
                                <span class="block text-[11px] text-faint mb-1">End Date</span>
                                <input type="date" id="endDateInput" class="w-full px-3 py-2 rounded-lg border text-sm surface-input focus:outline-none focus:ring-2 focus:ring-emerald-500">
                            </div>
                        </div>
                    </div>

                    <!-- Device Filter + Source Toggle -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-end">
                        <div class="space-y-1">
                            <label for="deviceFilterSelect" class="block text-xs font-semibold text-sub">
                                Source Device Filter <span class="font-normal text-faint">(Optional)</span>
                            </label>
                            <select id="deviceFilterSelect" class="w-full px-3 py-2 rounded-lg border text-sm surface-input focus:outline-none focus:ring-2 focus:ring-emerald-500">
                                <option value="">All Devices</option>
                                @foreach ($devices as $dev)
                                    @if (!empty($dev->device_name))
                                        <option value="{{ $dev->device_name }}">
                                            {{ $dev->device_name }}@if ($dev->is_hrbliz) [HRBLIZ]@endif @if ($dev->serial_number) ({{ $dev->serial_number }})@endif
                                        </option>
                                    @endif
                                @endforeach
                            </select>
                        </div>

                        <div class="flex flex-col justify-end gap-2">
                            @if ($hasHrblizLogsTable)
                                <label class="inline-flex items-center gap-2 text-xs text-sub cursor-pointer select-none">
                                    <input type="checkbox" id="includeHrblizLogsCheckbox" class="rounded border-slate-600 text-emerald-600 focus:ring-emerald-500 w-4 h-4">
                                    <span>Also include <code class="font-mono text-[11px]">device_logs_hrbliz</code></span>
                                </label>
                            @endif

                            <button
                                type="button"
                                id="btnLoadLogs"
                                class="w-full px-4 py-2.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 active:bg-emerald-700 disabled:opacity-50 disabled:cursor-not-allowed text-white text-sm font-semibold shadow-sm transition-colors flex items-center justify-center gap-2 cursor-pointer"
                            >
                                <i id="loadLogsIcon" class="fa-solid fa-magnifying-glass"></i>
                                <span id="loadLogsText">Load UMIS Logs</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- STEP 2: Review, Configure & Select Logs Section -->
        <section id="logsSection" class="rounded-xl border surface-panel overflow-hidden">
            <!-- Section Header & Counters -->
            <div class="p-4 sm:p-5 border-b space-y-4" style="border-color: var(--border-color);">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <span class="w-5 h-5 rounded-full bg-emerald-500/20 text-emerald-500 flex items-center justify-center text-[11px] font-extrabold">2</span>
                        <h2 class="text-xs font-bold uppercase tracking-wider text-sub">Review, Adjust Status &amp; Select Logs to Punch</h2>
                    </div>

                    <!-- Summary Pills -->
                    <div class="flex flex-wrap items-center gap-2 text-xs font-semibold">
                        <span class="px-2.5 py-1 rounded-lg border surface-subcard text-sub">
                            Loaded: <strong id="statLoaded" class="text-main">0</strong>
                        </span>
                        <span class="px-2.5 py-1 rounded-lg border border-emerald-500/30 bg-emerald-500/10 text-emerald-600 dark:text-emerald-300">
                            Selected: <strong id="statSelected">0</strong>
                        </span>
                        <span class="px-2.5 py-1 rounded-lg border border-sky-500/30 bg-sky-500/10 text-sky-600 dark:text-sky-300">
                            In: <strong id="statIn">0</strong> / Out: <strong id="statOut">0</strong>
                        </span>
                        <span id="statUnmappedBadge" class="hidden px-2.5 py-1 rounded-lg border border-amber-500/40 bg-amber-500/15 text-amber-600 dark:text-amber-300">
                            <i class="fa-solid fa-triangle-exclamation mr-1"></i>
                            Unmapped: <strong id="statUnmapped">0</strong>
                        </span>
                    </div>
                </div>

                <!-- Unmapped Warning Banner (visible when loaded logs contain unmapped users) -->
                <div id="unmappedWarningBanner" class="hidden rounded-lg border border-amber-500/40 bg-amber-500/10 px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                    <div class="flex items-start gap-2.5 text-amber-700 dark:text-amber-200">
                        <i class="fa-solid fa-triangle-exclamation text-amber-500 mt-0.5"></i>
                        <div>
                            <p class="font-semibold">Some loaded logs belong to users without an HRBLIZ Biometric ID mapping.</p>
                            <p class="text-amber-700/80 dark:text-amber-200/80 mt-0.5">
                                They are blocked from selection by default to prevent sending the wrong PIN. Map them in
                                <a href="/biometrics/hrbliz" target="_blank" class="underline font-semibold hover:text-amber-500">HRBLIZ Biometrics Merge</a>,
                                or explicitly opt in below to fall back to their canonical UMIS PIN.
                            </p>
                        </div>
                    </div>
                    <label class="inline-flex items-center gap-2 font-semibold text-amber-700 dark:text-amber-200 shrink-0 cursor-pointer select-none px-3 py-1.5 rounded-lg border border-amber-500/40 bg-amber-500/10">
                        <input type="checkbox" id="allowUnmappedFallbackCheckbox" class="rounded border-amber-500 text-amber-600 focus:ring-amber-500 w-4 h-4">
                        <span>Allow fallback to UMIS PIN</span>
                    </label>
                </div>

                <!-- Push Settings & Table Filter Toolbar -->
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-3 pt-1 items-end">
                    <!-- Device SN Override Dropdown -->
                    <div class="lg:col-span-4 space-y-1">
                        <label for="deviceSnOverrideSelect" class="block text-[11px] font-semibold text-sub">
                            Target <code class="font-mono">device_sn</code> Sent to HRBLIZ Server
                        </label>
                        <select id="deviceSnOverrideSelect" class="w-full px-3 py-2 rounded-lg border text-xs surface-input focus:outline-none focus:ring-2 focus:ring-emerald-500">
                            <option value="">Auto — Original Device SN (fallback: {{ $defaultDeviceSn }})</option>
                            <option value="{{ $defaultDeviceSn }}">Force Default SN ({{ $defaultDeviceSn }})</option>
                            @foreach ($devices as $dev)
                                @if (!empty($dev->serial_number))
                                    <option value="{{ $dev->serial_number }}">
                                        Force {{ $dev->device_name }} — {{ $dev->serial_number }}@if ($dev->is_hrbliz) [HRBLIZ]@endif
                                    </option>
                                @endif
                            @endforeach
                        </select>
                    </div>

                    <!-- Quick Table Search & Filter -->
                    <div class="lg:col-span-5 grid grid-cols-1 sm:grid-cols-3 gap-2">
                        <div class="sm:col-span-1">
                            <label for="tableSearchInput" class="block text-[11px] font-semibold text-sub mb-1">Filter Rows</label>
                            <input type="text" id="tableSearchInput" placeholder="Name, PIN, date..." class="w-full px-2.5 py-2 rounded-lg border text-xs surface-input focus:outline-none focus:ring-2 focus:ring-emerald-500">
                        </div>
                        <div>
                            <label for="tableStatusFilter" class="block text-[11px] font-semibold text-sub mb-1">Status Filter</label>
                            <select id="tableStatusFilter" class="w-full px-2.5 py-2 rounded-lg border text-xs surface-input focus:outline-none focus:ring-2 focus:ring-emerald-500">
                                <option value="all">All Statuses</option>
                                <option value="0">0: Check-In</option>
                                <option value="1">1: Check-Out</option>
                            </select>
                        </div>
                        <div>
                            <label for="tableMappingFilter" class="block text-[11px] font-semibold text-sub mb-1">Mapping Filter</label>
                            <select id="tableMappingFilter" class="w-full px-2.5 py-2 rounded-lg border text-xs surface-input focus:outline-none focus:ring-2 focus:ring-emerald-500">
                                <option value="all">All Users</option>
                                <option value="mapped">Mapped Only</option>
                                <option value="unmapped">Unmapped Only</option>
                            </select>
                        </div>
                    </div>

                    <!-- Primary Punch Action Button -->
                    <div class="lg:col-span-3 flex items-center justify-end gap-2">
                        <button
                            type="button"
                            id="btnOpenConfirmModal"
                            disabled
                            class="w-full px-4 py-2.5 rounded-lg bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 disabled:opacity-45 disabled:cursor-not-allowed text-white text-xs sm:text-sm font-bold shadow-md shadow-emerald-600/20 transition-all flex items-center justify-center gap-2 cursor-pointer"
                        >
                            <i class="fa-solid fa-paper-plane"></i>
                            <span id="btnPunchLabel">Punch Selected to HRBLIZ (0)</span>
                        </button>
                    </div>
                </div>

                <!-- Selection Helper Bar -->
                <div id="selectionHelperBar" class="hidden flex flex-wrap items-center justify-between gap-2 pt-2 border-t text-xs" style="border-color: var(--border-subtle);">
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" id="btnSelectAllEligible" class="px-2.5 py-1 rounded border surface-subcard text-sub hover:text-main font-semibold cursor-pointer">
                            <i class="fa-solid fa-check-double text-emerald-500 mr-1"></i>Select All Eligible
                        </button>
                        <button type="button" id="btnSelectUnpushed" class="px-2.5 py-1 rounded border surface-subcard text-sub hover:text-main font-semibold cursor-pointer">
                            <i class="fa-regular fa-square-check text-sky-500 mr-1"></i>Select Unpushed Only
                        </button>
                        <button type="button" id="btnDeselectAll" class="px-2.5 py-1 rounded border surface-subcard text-sub hover:text-main font-semibold cursor-pointer">
                            <i class="fa-regular fa-square text-faint mr-1"></i>Deselect All
                        </button>
                        <button type="button" id="btnQuickUnlockUnmapped" class="hidden px-2.5 py-1 rounded border border-amber-500/40 bg-amber-500/15 text-amber-600 dark:text-amber-300 hover:bg-amber-500/25 font-semibold cursor-pointer">
                            <i class="fa-solid fa-unlock-keyhole mr-1"></i>Unlock Unmapped (Use UMIS PIN)
                        </button>
                    </div>

                    <div id="truncatedNotice" class="hidden text-amber-500 font-semibold">
                        <i class="fa-solid fa-circle-info mr-1"></i>Results capped at 2,000 rows. Narrow your date range for more.
                    </div>
                </div>
            </div>

            <!-- Logs Table -->
            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="text-[11px] font-bold uppercase tracking-wider text-sub border-b" style="background-color: var(--table-head); border-color: var(--border-color);">
                            <th class="py-3 px-4 w-10 text-center">
                                <input type="checkbox" id="masterCheckbox" class="rounded border-slate-600 text-emerald-600 focus:ring-emerald-500 w-4 h-4 cursor-pointer" title="Toggle all visible eligible rows">
                            </th>
                            <th class="py-3 px-3">Employee &amp; PIN Mapping</th>
                            <th class="py-3 px-3">Date &amp; Time</th>
                            <th class="py-3 px-3">Resolved Status (Click to Override)</th>
                            <th class="py-3 px-3">Source Device &amp; Target SN</th>
                            <th class="py-3 px-4 text-right">State</th>
                        </tr>
                    </thead>
                    <tbody id="logsTableBody" class="divide-y text-xs" style="border-color: var(--border-subtle);">
                        <tr>
                            <td colspan="6" class="py-12 px-4 text-center text-sub">
                                <div class="flex flex-col items-center justify-center gap-2">
                                    <i class="fa-solid fa-inbox text-3xl text-faint"></i>
                                    <p class="font-semibold text-sm text-main">No UMIS logs loaded yet</p>
                                    <p class="text-xs text-sub max-w-md">
                                        Search and add one or more users above, pick a date range, and click <strong>Load UMIS Logs</strong> to inspect and select logs for HRBLIZ.
                                    </p>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Session Push History -->
        <section id="sessionHistorySection" class="hidden rounded-xl border surface-panel overflow-hidden">
            <div class="px-5 py-3.5 border-b flex items-center justify-between" style="border-color: var(--border-color);">
                <h2 class="text-xs font-bold uppercase tracking-wider text-sub flex items-center gap-2">
                    <i class="fa-solid fa-clock-rotate-left text-emerald-500"></i>
                    Session Push History
                </h2>
                <button type="button" id="btnClearHistory" class="text-[11px] font-semibold text-faint hover:text-main cursor-pointer">Clear History</button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="text-[11px] uppercase tracking-wider text-sub border-b" style="background-color: var(--table-head); border-color: var(--border-color);">
                            <th class="py-2.5 px-4">Time</th>
                            <th class="py-2.5 px-3">Target Server</th>
                            <th class="py-2.5 px-3">Sent</th>
                            <th class="py-2.5 px-3">Inserted</th>
                            <th class="py-2.5 px-3">Duplicates Skipped</th>
                            <th class="py-2.5 px-3">Unmapped Skipped</th>
                            <th class="py-2.5 px-4">Result</th>
                        </tr>
                    </thead>
                    <tbody id="sessionHistoryBody" class="divide-y" style="border-color: var(--border-subtle);"></tbody>
                </table>
            </div>
        </section>

    </main>

    <!-- Confirmation Modal -->
    <div id="confirmModal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 backdrop-blur-xs">
        <div class="w-full max-w-lg rounded-2xl border shadow-2xl surface-panel overflow-hidden">
            <div class="px-5 py-4 border-b flex items-center justify-between" style="border-color: var(--border-color);">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-lg bg-emerald-500/20 text-emerald-500 flex items-center justify-center">
                        <i class="fa-solid fa-paper-plane"></i>
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-main">Confirm Punch to HRBLIZ Server</h3>
                        <p class="text-[11px] text-sub">Review summary before transmitting logs</p>
                    </div>
                </div>
                <button type="button" id="btnCloseConfirmModal" class="text-sub hover:text-main p-1 cursor-pointer">
                    <i class="fa-solid fa-xmark text-base"></i>
                </button>
            </div>

            <div class="p-5 space-y-4 text-xs">
                <div class="rounded-lg border p-3 surface-subcard space-y-2">
                    <div class="flex items-center justify-between">
                        <span class="text-sub">Target Server</span>
                        <code class="font-mono font-semibold text-teal-600 dark:text-teal-300">{{ $zkHost }}/api/punches</code>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-sub">Selected Logs</span>
                        <strong id="modalTotalLogs" class="text-main text-sm">0</strong>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-sub">Distinct Employees</span>
                        <strong id="modalUsersCount" class="text-main">0</strong>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-sub">Status Breakdown</span>
                        <span id="modalStatusBreakdown" class="font-semibold text-main">0 Check-In / 0 Check-Out</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-sub">Manual Status Overrides</span>
                        <strong id="modalOverridesCount" class="text-main">0</strong>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-sub">Device SN Mode</span>
                        <strong id="modalSnMode" class="text-main font-mono text-[11px]">Original Device SN</strong>
                    </div>
                </div>

                <!-- Fallback Warning in Modal -->
                <div id="modalFallbackWarning" class="hidden rounded-lg border border-amber-500/40 bg-amber-500/10 p-3 text-amber-700 dark:text-amber-200 flex items-start gap-2">
                    <i class="fa-solid fa-triangle-exclamation text-amber-500 mt-0.5"></i>
                    <div>
                        <p class="font-semibold"><span id="modalFallbackCount">0</span> unmapped log(s) will use canonical UMIS PIN as fallback.</p>
                        <p class="opacity-80 mt-0.5">Verify these employees use the same PIN on HRBLIZ before proceeding.</p>
                    </div>
                </div>

                <div class="rounded-lg border border-sky-500/30 bg-sky-500/10 p-3 text-sky-700 dark:text-sky-200 flex items-start gap-2">
                    <i class="fa-solid fa-circle-info text-sky-500 mt-0.5"></i>
                    <p>Push-only mode: logs are sent straight to the HRBLIZ server without modifying or duplicating local UMIS database tables. Duplicates already on HRBLIZ are safely skipped.</p>
                </div>
            </div>

            <div class="px-5 py-3.5 border-t flex items-center justify-end gap-2.5" style="border-color: var(--border-color); background-color: var(--table-head);">
                <button type="button" id="btnCancelConfirmModal" class="px-4 py-2 rounded-lg border surface-subcard text-xs font-semibold text-sub hover:text-main cursor-pointer">
                    Cancel
                </button>
                <button type="button" id="btnConfirmPush" class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-white text-xs font-bold shadow-sm flex items-center gap-2 cursor-pointer">
                    <i id="confirmPushIcon" class="fa-solid fa-paper-plane"></i>
                    <span id="confirmPushText">Confirm &amp; Punch Now</span>
                </button>
            </div>
        </div>
    </div>

    <script>
        (function () {
            const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const ZK_FORWARD_ENABLED = @json($zkForwardEnabled);
            const DEFAULT_DEVICE_SN = @json($defaultDeviceSn);

            // Application State
            const state = {
                selectedUsers: new Map(), // biometric_id -> { biometric_id, hrbliz_biometric_id, is_mapped, name }
                logs: [],                 // Array of enriched log rows
                selectedKeys: new Set(),  // row_key set
                overrides: new Map(),     // row_key -> 0 | 1
                pushedKeys: new Set(),    // row_key set marked pushed this session
                failedKeys: new Set(),    // row_key set marked failed
                history: [],              // Session push results
                allowUnmappedFallback: false,
                deviceSnOverride: '',
                searchTimer: null,
                isLoading: false,
                isPushing: false,
            };

            // DOM Refs
            const els = {
                themeToggle: document.getElementById('themeToggle'),
                themeIcon: document.getElementById('themeIcon'),
                zkHealthDot: document.getElementById('zkHealthDot'),
                zkHealthText: document.getElementById('zkHealthText'),
                btnRefreshHealth: document.getElementById('btnRefreshHealth'),
                alertContainer: document.getElementById('alertContainer'),

                employeeSearchInput: document.getElementById('employeeSearchInput'),
                btnClearSearch: document.getElementById('btnClearSearch'),
                employeeDropdown: document.getElementById('employeeDropdown'),
                selectedUsersContainer: document.getElementById('selectedUsersContainer'),
                selectedUsersPlaceholder: document.getElementById('selectedUsersPlaceholder'),
                selectedUsersCountLabel: document.getElementById('selectedUsersCountLabel'),
                btnClearAllUsers: document.getElementById('btnClearAllUsers'),

                startDateInput: document.getElementById('startDateInput'),
                endDateInput: document.getElementById('endDateInput'),
                deviceFilterSelect: document.getElementById('deviceFilterSelect'),
                includeHrblizLogsCheckbox: document.getElementById('includeHrblizLogsCheckbox'),
                btnLoadLogs: document.getElementById('btnLoadLogs'),
                loadLogsIcon: document.getElementById('loadLogsIcon'),
                loadLogsText: document.getElementById('loadLogsText'),

                statLoaded: document.getElementById('statLoaded'),
                statSelected: document.getElementById('statSelected'),
                statIn: document.getElementById('statIn'),
                statOut: document.getElementById('statOut'),
                statUnmappedBadge: document.getElementById('statUnmappedBadge'),
                statUnmapped: document.getElementById('statUnmapped'),
                unmappedWarningBanner: document.getElementById('unmappedWarningBanner'),
                allowUnmappedFallbackCheckbox: document.getElementById('allowUnmappedFallbackCheckbox'),
                deviceSnOverrideSelect: document.getElementById('deviceSnOverrideSelect'),
                tableSearchInput: document.getElementById('tableSearchInput'),
                tableStatusFilter: document.getElementById('tableStatusFilter'),
                tableMappingFilter: document.getElementById('tableMappingFilter'),
                btnOpenConfirmModal: document.getElementById('btnOpenConfirmModal'),
                btnPunchLabel: document.getElementById('btnPunchLabel'),
                selectionHelperBar: document.getElementById('selectionHelperBar'),
                btnSelectAllEligible: document.getElementById('btnSelectAllEligible'),
                btnSelectUnpushed: document.getElementById('btnSelectUnpushed'),
                btnDeselectAll: document.getElementById('btnDeselectAll'),
                btnQuickUnlockUnmapped: document.getElementById('btnQuickUnlockUnmapped'),
                truncatedNotice: document.getElementById('truncatedNotice'),

                masterCheckbox: document.getElementById('masterCheckbox'),
                logsTableBody: document.getElementById('logsTableBody'),

                confirmModal: document.getElementById('confirmModal'),
                btnCloseConfirmModal: document.getElementById('btnCloseConfirmModal'),
                btnCancelConfirmModal: document.getElementById('btnCancelConfirmModal'),
                btnConfirmPush: document.getElementById('btnConfirmPush'),
                confirmPushIcon: document.getElementById('confirmPushIcon'),
                confirmPushText: document.getElementById('confirmPushText'),
                modalTotalLogs: document.getElementById('modalTotalLogs'),
                modalUsersCount: document.getElementById('modalUsersCount'),
                modalStatusBreakdown: document.getElementById('modalStatusBreakdown'),
                modalOverridesCount: document.getElementById('modalOverridesCount'),
                modalSnMode: document.getElementById('modalSnMode'),
                modalFallbackWarning: document.getElementById('modalFallbackWarning'),
                modalFallbackCount: document.getElementById('modalFallbackCount'),

                sessionHistorySection: document.getElementById('sessionHistorySection'),
                sessionHistoryBody: document.getElementById('sessionHistoryBody'),
                btnClearHistory: document.getElementById('btnClearHistory'),
            };

            // Utilities
            function escapeHtml(str) {
                return String(str ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            }

            function formatDateInput(date) {
                const y = date.getFullYear();
                const m = String(date.getMonth() + 1).padStart(2, '0');
                const d = String(date.getDate()).padStart(2, '0');
                return `${y}-${m}-${d}`;
            }

            function showAlert(type, title, message, details = '') {
                const styles = {
                    success: 'bg-emerald-500/15 border-emerald-500/40 text-emerald-700 dark:text-emerald-200',
                    warning: 'bg-amber-500/15 border-amber-500/40 text-amber-700 dark:text-amber-200',
                    error: 'bg-rose-500/15 border-rose-500/40 text-rose-700 dark:text-rose-200',
                    info: 'bg-sky-500/15 border-sky-500/40 text-sky-700 dark:text-sky-200',
                };
                const icons = {
                    success: 'fa-circle-check text-emerald-500',
                    warning: 'fa-triangle-exclamation text-amber-500',
                    error: 'fa-circle-xmark text-rose-500',
                    info: 'fa-circle-info text-sky-500',
                };

                els.alertContainer.className = `rounded-xl border p-4 transition-all ${styles[type] || styles.info}`;
                els.alertContainer.innerHTML = `
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-start gap-2.5 text-xs sm:text-sm">
                            <i class="fa-solid ${icons[type] || icons.info} mt-0.5 text-base"></i>
                            <div class="space-y-1">
                                <p class="font-bold">${escapeHtml(title)}</p>
                                <p class="opacity-90">${escapeHtml(message)}</p>
                                ${details ? `<div class="pt-1">${details}</div>` : ''}
                            </div>
                        </div>
                        <button type="button" id="btnDismissAlert" class="opacity-70 hover:opacity-100 cursor-pointer p-1">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>
                `;
                els.alertContainer.classList.remove('hidden');
                document.getElementById('btnDismissAlert')?.addEventListener('click', () => {
                    els.alertContainer.classList.add('hidden');
                });
            }

            function hideAlert() {
                els.alertContainer.classList.add('hidden');
            }

            function formatClassificationSource(source, slot) {
                const labels = {
                    umis_schedule: 'UMIS Schedule',
                    external_schedule: 'External Schedule',
                    default_fallback_schedule: 'Default 8-12 / 1-5',
                    default_schedule_fallback: 'Default 8-12 / 1-5',
                    time_of_day_fallback: 'Time-of-day fallback',
                    explicit_override: 'Explicit',
                    raw_passthrough: 'Raw status',
                };
                const base = labels[source] || (source || 'Auto');
                return slot ? `${base} (${slot})` : base;
            }

            // Theme Toggle
            function syncThemeIcon() {
                const isLight = document.documentElement.classList.contains('light');
                els.themeIcon.className = isLight ? 'fa-solid fa-moon text-sm' : 'fa-solid fa-sun text-sm text-amber-400';
            }

            els.themeToggle.addEventListener('click', () => {
                const isLight = document.documentElement.classList.toggle('light');
                document.documentElement.classList.toggle('dark', !isLight);
                const val = isLight ? 'light' : 'dark';
                localStorage.setItem('dtrTheme', val);
                localStorage.setItem('alertTheme', val);
                localStorage.setItem('deviceTheme', val);
                syncThemeIcon();
            });
            syncThemeIcon();

            // HRBLIZ Server Health Check
            async function checkHealth() {
                els.zkHealthDot.className = 'w-2.5 h-2.5 rounded-full bg-amber-400 animate-pulse';
                els.zkHealthText.textContent = 'Checking HRBLIZ server...';

                try {
                    const res = await fetch('/hrbliz-punch/health', { headers: { 'Accept': 'application/json' } });
                    const json = await res.json();

                    if (!json.forward_enabled) {
                        els.zkHealthDot.className = 'w-2.5 h-2.5 rounded-full bg-rose-500';
                        els.zkHealthText.textContent = 'Forwarding Disabled';
                        return;
                    }

                    if (json.success) {
                        const todayCount = json.data?.today_punches ?? json.data?.today ?? null;
                        const extra = todayCount !== null ? ` • ${todayCount} today` : '';
                        els.zkHealthDot.className = 'w-2.5 h-2.5 rounded-full bg-emerald-500';
                        els.zkHealthText.textContent = `HRBLIZ Online (${json.latency_ms}ms${extra})`;
                    } else {
                        els.zkHealthDot.className = 'w-2.5 h-2.5 rounded-full bg-rose-500';
                        els.zkHealthText.textContent = 'HRBLIZ Offline';
                    }
                } catch (e) {
                    els.zkHealthDot.className = 'w-2.5 h-2.5 rounded-full bg-rose-500';
                    els.zkHealthText.textContent = 'Health Check Failed';
                }
            }
            els.btnRefreshHealth.addEventListener('click', checkHealth);
            checkHealth();

            // Date Presets
            function applyDatePreset(preset) {
                const now = new Date();
                let start = new Date(now);
                let end = new Date(now);

                if (preset === 'yesterday') {
                    start.setDate(now.getDate() - 1);
                    end.setDate(now.getDate() - 1);
                } else if (preset === 'last7') {
                    start.setDate(now.getDate() - 6);
                } else if (preset === 'month') {
                    start = new Date(now.getFullYear(), now.getMonth(), 1);
                }

                els.startDateInput.value = formatDateInput(start);
                els.endDateInput.value = formatDateInput(end);
            }

            document.querySelectorAll('.date-preset-btn').forEach(btn => {
                btn.addEventListener('click', () => applyDatePreset(btn.dataset.preset));
            });
            applyDatePreset('today');

            // Multi-select Employee Search & Chips
            function renderSelectedUsers() {
                const users = Array.from(state.selectedUsers.values());
                els.selectedUsersCountLabel.textContent = `${users.length} user${users.length === 1 ? '' : 's'} selected`;
                els.btnClearAllUsers.classList.toggle('hidden', users.length === 0);

                if (users.length === 0) {
                    els.selectedUsersContainer.innerHTML = `<span class="text-xs text-faint italic">No employees selected yet. Search above and click to add one or more users.</span>`;
                    return;
                }

                els.selectedUsersContainer.innerHTML = users.map(u => {
                    const pinBadge = u.is_mapped
                        ? `<span class="font-mono text-[10px] px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-600 dark:text-emerald-300 border border-emerald-500/30">${escapeHtml(u.biometric_id)} → ${escapeHtml(u.hrbliz_biometric_id)}</span>`
                        : `<span class="font-mono text-[10px] px-1.5 py-0.5 rounded bg-amber-500/15 text-amber-600 dark:text-amber-300 border border-amber-500/40" title="No HRBLIZ mapping found">${escapeHtml(u.biometric_id)} • Unmapped</span>`;

                    return `
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border surface-card text-xs shadow-xs">
                            <span class="font-semibold text-main">${escapeHtml(u.name)}</span>
                            ${pinBadge}
                            <button type="button" data-remove-pin="${escapeHtml(u.biometric_id)}" class="ml-0.5 text-faint hover:text-rose-500 cursor-pointer" title="Remove user">
                                <i class="fa-solid fa-xmark text-[11px]"></i>
                            </button>
                        </span>
                    `;
                }).join('');

                els.selectedUsersContainer.querySelectorAll('[data-remove-pin]').forEach(btn => {
                    btn.addEventListener('click', () => {
                        state.selectedUsers.delete(btn.dataset.removePin);
                        renderSelectedUsers();
                    });
                });
            }

            async function searchEmployees(query) {
                try {
                    const res = await fetch(`/hrbliz-punch/employees?q=${encodeURIComponent(query)}&limit=25`, {
                        headers: { 'Accept': 'application/json' },
                    });
                    const json = await res.json();
                    const items = json.data || [];

                    if (items.length === 0) {
                        els.employeeDropdown.innerHTML = `
                            <div class="p-3 text-xs text-sub text-center">No matching employees found.</div>
                        `;
                        els.employeeDropdown.classList.remove('hidden');
                        return;
                    }

                    els.employeeDropdown.innerHTML = items.map(emp => {
                        const isAdded = state.selectedUsers.has(emp.biometric_id);
                        const mapBadge = emp.is_mapped
                            ? `<span class="font-mono text-[10px] px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-600 dark:text-emerald-300 border border-emerald-500/30">HRBLIZ: ${escapeHtml(emp.hrbliz_biometric_id)}</span>`
                            : `<span class="font-mono text-[10px] px-1.5 py-0.5 rounded bg-amber-500/15 text-amber-600 dark:text-amber-300 border border-amber-500/40">Unmapped</span>`;

                        return `
                            <button
                                type="button"
                                data-emp='${escapeHtml(JSON.stringify(emp))}'
                                class="w-full px-3 py-2 text-left flex items-center justify-between gap-2 border-b last:border-b-0 table-row-hover transition-colors cursor-pointer"
                                style="border-color: var(--border-subtle);"
                            >
                                <div class="min-w-0">
                                    <div class="text-xs font-semibold text-main truncate">${escapeHtml(emp.name)}</div>
                                    <div class="flex flex-wrap items-center gap-1.5 mt-0.5">
                                        <span class="font-mono text-[10px] text-sub">UMIS: ${escapeHtml(emp.biometric_id)}</span>
                                        ${mapBadge}
                                    </div>
                                </div>
                                <span class="text-[11px] font-semibold shrink-0 ${isAdded ? 'text-emerald-500' : 'text-sub'}">
                                    ${isAdded ? '<i class="fa-solid fa-check mr-1"></i>Added' : '<i class="fa-solid fa-plus mr-1"></i>Add'}
                                </span>
                            </button>
                        `;
                    }).join('');

                    els.employeeDropdown.querySelectorAll('[data-emp]').forEach(btn => {
                        btn.addEventListener('click', () => {
                            const emp = JSON.parse(btn.dataset.emp);
                            const wasAdded = !state.selectedUsers.has(emp.biometric_id);
                            if (wasAdded) {
                                state.selectedUsers.set(emp.biometric_id, emp);
                            } else {
                                state.selectedUsers.delete(emp.biometric_id);
                            }
                            renderSelectedUsers();

                            if (wasAdded) {
                                els.employeeSearchInput.value = '';
                                els.btnClearSearch.classList.add('hidden');
                                els.employeeDropdown.classList.add('hidden');
                                state.suppressNextFocusSearch = true;
                                els.employeeSearchInput.focus();
                            } else {
                                searchEmployees(els.employeeSearchInput.value.trim());
                                els.employeeSearchInput.focus();
                            }
                        });
                    });

                    els.employeeDropdown.classList.remove('hidden');
                } catch (e) {
                    els.employeeDropdown.classList.add('hidden');
                }
            }

            els.employeeSearchInput.addEventListener('input', () => {
                const q = els.employeeSearchInput.value.trim();
                els.btnClearSearch.classList.toggle('hidden', q === '');
                clearTimeout(state.searchTimer);
                state.searchTimer = setTimeout(() => searchEmployees(q), 200);
            });

            els.employeeSearchInput.addEventListener('focus', () => {
                if (state.suppressNextFocusSearch) {
                    state.suppressNextFocusSearch = false;
                    return;
                }
                searchEmployees(els.employeeSearchInput.value.trim());
            });

            els.btnClearSearch.addEventListener('click', () => {
                els.employeeSearchInput.value = '';
                els.btnClearSearch.classList.add('hidden');
                els.employeeDropdown.classList.add('hidden');
            });

            document.addEventListener('click', (e) => {
                if (!els.employeeDropdown.contains(e.target) && e.target !== els.employeeSearchInput) {
                    els.employeeDropdown.classList.add('hidden');
                }
            });

            els.btnClearAllUsers.addEventListener('click', () => {
                state.selectedUsers.clear();
                renderSelectedUsers();
            });

            // Row Eligibility & Effective Values
            function isRowEligible(row) {
                return row.is_mapped || state.allowUnmappedFallback;
            }

            function getEffectiveStatus(row) {
                return state.overrides.has(row.row_key)
                    ? state.overrides.get(row.row_key)
                    : row.resolved_status;
            }

            function getEffectiveSn(row) {
                return state.deviceSnOverride !== ''
                    ? state.deviceSnOverride
                    : (row.resolved_device_sn || DEFAULT_DEVICE_SN);
            }

            function getFilteredRows() {
                const q = els.tableSearchInput.value.trim().toLowerCase();
                const statusFilter = els.tableStatusFilter.value;
                const mappingFilter = els.tableMappingFilter.value;

                return state.logs.filter(row => {
                    if (mappingFilter === 'mapped' && !row.is_mapped) return false;
                    if (mappingFilter === 'unmapped' && row.is_mapped) return false;

                    const effStatus = getEffectiveStatus(row);
                    if (statusFilter !== 'all' && String(effStatus) !== statusFilter) return false;

                    if (q !== '') {
                        const haystack = [
                            row.name,
                            row.biometric_id,
                            row.hrbliz_biometric_id || '',
                            row.date_time,
                            row.device_name,
                            getEffectiveSn(row),
                        ].join(' ').toLowerCase();
                        if (!haystack.includes(q)) return false;
                    }

                    return true;
                });
            }

            // Update Stats & Action Button
            function updateStats() {
                let selectedIn = 0;
                let selectedOut = 0;
                let unmappedTotal = 0;

                for (const row of state.logs) {
                    if (!row.is_mapped) unmappedTotal++;
                    if (state.selectedKeys.has(row.row_key) && isRowEligible(row)) {
                        if (getEffectiveStatus(row) === 0) selectedIn++;
                        else selectedOut++;
                    }
                }

                const selectedCount = selectedIn + selectedOut;
                els.statLoaded.textContent = state.logs.length;
                els.statSelected.textContent = selectedCount;
                els.statIn.textContent = selectedIn;
                els.statOut.textContent = selectedOut;

                els.statUnmapped.textContent = unmappedTotal;
                els.statUnmappedBadge.classList.toggle('hidden', unmappedTotal === 0);
                els.unmappedWarningBanner.classList.toggle('hidden', unmappedTotal === 0);
                els.btnQuickUnlockUnmapped.classList.toggle('hidden', unmappedTotal === 0 || state.allowUnmappedFallback);
                els.selectionHelperBar.classList.toggle('hidden', state.logs.length === 0);

                els.btnPunchLabel.textContent = `Punch Selected to HRBLIZ (${selectedCount})`;
                els.btnOpenConfirmModal.disabled = selectedCount === 0 || !ZK_FORWARD_ENABLED || state.isPushing;
            }

            // Render Logs Table
            function renderTable() {
                const rows = getFilteredRows();

                if (state.logs.length === 0) {
                    els.masterCheckbox.checked = false;
                    els.masterCheckbox.indeterminate = false;
                    els.logsTableBody.innerHTML = `
                        <tr>
                            <td colspan="6" class="py-12 px-4 text-center text-sub">
                                <div class="flex flex-col items-center justify-center gap-2">
                                    <i class="fa-solid fa-inbox text-3xl text-faint"></i>
                                    <p class="font-semibold text-sm text-main">No UMIS logs loaded</p>
                                    <p class="text-xs text-sub max-w-md">
                                        Select one or more users, choose a date range, and click <strong>Load UMIS Logs</strong>.
                                    </p>
                                </div>
                            </td>
                        </tr>
                    `;
                    updateStats();
                    return;
                }

                if (rows.length === 0) {
                    els.masterCheckbox.checked = false;
                    els.masterCheckbox.indeterminate = false;
                    els.logsTableBody.innerHTML = `
                        <tr>
                            <td colspan="6" class="py-10 px-4 text-center text-sub">
                                No loaded logs match your current table filter.
                            </td>
                        </tr>
                    `;
                    updateStats();
                    return;
                }

                let visibleEligible = 0;
                let visibleSelected = 0;

                els.logsTableBody.innerHTML = rows.map(row => {
                    const eligible = isRowEligible(row);
                    const checked = eligible && state.selectedKeys.has(row.row_key);
                    if (eligible) {
                        visibleEligible++;
                        if (checked) visibleSelected++;
                    }

                    const effStatus = getEffectiveStatus(row);
                    const isOverridden = state.overrides.has(row.row_key) && effStatus !== row.resolved_status;
                    const effSn = getEffectiveSn(row);
                    const isPushed = state.pushedKeys.has(row.row_key);
                    const isFailed = state.failedKeys.has(row.row_key);

                    const pinDisplay = row.is_mapped
                        ? `<span class="inline-flex items-center gap-1 font-mono text-[11px] px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-600 dark:text-emerald-300 border border-emerald-500/30">
                                <span>UMIS ${escapeHtml(row.biometric_id)}</span>
                                <i class="fa-solid fa-arrow-right text-[9px] opacity-75"></i>
                                <span class="font-bold">HRBLIZ ${escapeHtml(row.hrbliz_biometric_id)}</span>
                           </span>`
                        : (state.allowUnmappedFallback
                            ? `<span class="inline-flex items-center gap-1 font-mono text-[11px] px-1.5 py-0.5 rounded bg-amber-500/15 text-amber-600 dark:text-amber-300 border border-amber-500/40" title="Using canonical UMIS PIN as fallback">
                                    <i class="fa-solid fa-triangle-exclamation text-[10px]"></i>
                                    <span>PIN ${escapeHtml(row.biometric_id)} (Fallback)</span>
                               </span>`
                            : `<span class="inline-flex items-center gap-1 font-mono text-[11px] px-1.5 py-0.5 rounded bg-amber-500/15 text-amber-600 dark:text-amber-300 border border-amber-500/40" title="Map HRBLIZ ID or enable fallback to include">
                                    <i class="fa-solid fa-lock text-[10px]"></i>
                                    <span>UMIS ${escapeHtml(row.biometric_id)} • Unmapped</span>
                               </span>`);

                    const [datePart, timePart] = String(row.date_time || '').split(' ');
                    const sourceBadge = row.source === 'device_logs_hrbliz'
                        ? `<span class="text-[10px] px-1.5 py-0.5 rounded bg-purple-500/15 text-purple-500 dark:text-purple-300 border border-purple-500/30 font-mono">hrbliz_tbl</span>`
                        : `<span class="text-[10px] px-1.5 py-0.5 rounded surface-subcard border text-faint font-mono">device_logs</span>`;

                    const inActive = effStatus === 0
                        ? 'bg-emerald-600 text-white border-emerald-600 shadow-xs'
                        : 'surface-subcard text-sub hover:text-main';
                    const outActive = effStatus === 1
                        ? 'bg-rose-600 text-white border-rose-600 shadow-xs'
                        : 'surface-subcard text-sub hover:text-main';

                    let stateBadge = `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold surface-subcard border text-sub">Ready</span>`;
                    if (isPushed) {
                        stateBadge = `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-500/15 text-emerald-600 dark:text-emerald-300 border border-emerald-500/30"><i class="fa-solid fa-circle-check"></i>Pushed</span>`;
                    } else if (isFailed) {
                        stateBadge = `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-rose-500/15 text-rose-600 dark:text-rose-300 border border-rose-500/30"><i class="fa-solid fa-circle-xmark"></i>Failed</span>`;
                    } else if (!eligible) {
                        stateBadge = `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-500/15 text-amber-600 dark:text-amber-300 border border-amber-500/40"><i class="fa-solid fa-ban"></i>Unmapped</span>`;
                    }

                    const rowHighlight = !eligible
                        ? 'opacity-65'
                        : (checked ? 'bg-emerald-500/5' : '');

                    return `
                        <tr class="table-row-hover transition-colors ${rowHighlight}" data-row-key="${escapeHtml(row.row_key)}">
                            <td class="py-3 px-4 text-center ${eligible ? '' : 'locked-checkbox-cell cursor-pointer'}" ${eligible ? '' : 'title="Locked: Unmapped user. Click for options."'}>
                                <input
                                    type="checkbox"
                                    class="row-checkbox rounded border-slate-600 text-emerald-600 focus:ring-emerald-500 w-4 h-4 ${eligible ? 'cursor-pointer' : 'pointer-events-none opacity-40'}"
                                    data-key="${escapeHtml(row.row_key)}"
                                    ${checked ? 'checked' : ''}
                                    ${eligible ? '' : 'disabled'}
                                >
                            </td>
                            <td class="py-3 px-3">
                                <div class="font-semibold text-main">${escapeHtml(row.name)}</div>
                                <div class="mt-1 flex flex-wrap items-center gap-1.5">${pinDisplay}</div>
                            </td>
                            <td class="py-3 px-3 whitespace-nowrap">
                                <div class="font-mono font-bold text-main text-xs">${escapeHtml(datePart || row.dtr_date)} <span class="text-teal-500">${escapeHtml(timePart || '')}</span></div>
                                <div class="mt-1">${sourceBadge}</div>
                            </td>
                            <td class="py-3 px-3">
                                <div class="flex items-center gap-1.5">
                                    <div class="inline-flex rounded-lg overflow-hidden border" style="border-color: var(--border-color);">
                                        <button type="button" data-status-key="${escapeHtml(row.row_key)}" data-val="0" class="status-toggle-btn px-2.5 py-1 text-[11px] font-bold transition-colors cursor-pointer ${inActive}">
                                            0: In
                                        </button>
                                        <button type="button" data-status-key="${escapeHtml(row.row_key)}" data-val="1" class="status-toggle-btn px-2.5 py-1 text-[11px] font-bold transition-colors cursor-pointer ${outActive}">
                                            1: Out
                                        </button>
                                    </div>
                                    ${isOverridden ? `
                                        <span class="px-1.5 py-0.5 rounded bg-indigo-500/15 text-indigo-500 dark:text-indigo-300 border border-indigo-500/30 text-[10px] font-bold">Edited</span>
                                        <button type="button" data-reset-key="${escapeHtml(row.row_key)}" class="text-[10px] text-sub hover:text-main underline cursor-pointer" title="Revert to auto-classified status">Reset</button>
                                    ` : ''}
                                </div>
                                <div class="text-[11px] text-faint mt-1">
                                    Raw: <code class="font-mono">${escapeHtml(row.raw_status)}</code> • ${escapeHtml(formatClassificationSource(row.classification_source, row.classification_slot))}
                                </div>
                            </td>
                            <td class="py-3 px-3">
                                <div class="font-medium text-main">${escapeHtml(row.device_name)}</div>
                                <div class="mt-0.5 font-mono text-[11px] text-sub">
                                    SN: <span class="${state.deviceSnOverride ? 'text-indigo-500 dark:text-indigo-300 font-semibold' : ''}">${escapeHtml(effSn)}</span>
                                    ${state.deviceSnOverride ? '<span class="text-[10px] ml-1 text-indigo-400">(override)</span>' : ''}
                                </div>
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                ${stateBadge}
                            </td>
                        </tr>
                    `;
                }).join('');

                // Sync Master Checkbox
                els.masterCheckbox.checked = visibleEligible > 0 && visibleSelected === visibleEligible;
                els.masterCheckbox.indeterminate = visibleSelected > 0 && visibleSelected < visibleEligible;
                els.masterCheckbox.classList.toggle('opacity-40', visibleEligible === 0);

                // Bind Row Events
                els.logsTableBody.querySelectorAll('.row-checkbox').forEach(cb => {
                    cb.addEventListener('change', () => {
                        const key = cb.dataset.key;
                        if (cb.checked) state.selectedKeys.add(key);
                        else state.selectedKeys.delete(key);
                        renderTable();
                    });
                });

                els.logsTableBody.querySelectorAll('.locked-checkbox-cell').forEach(cell => {
                    cell.addEventListener('click', () => promptUnlockUnmapped());
                });

                els.logsTableBody.querySelectorAll('.status-toggle-btn').forEach(btn => {
                    btn.addEventListener('click', () => {
                        const key = btn.dataset.statusKey;
                        const val = Number(btn.dataset.val);
                        state.overrides.set(key, val);
                        renderTable();
                    });
                });

                els.logsTableBody.querySelectorAll('[data-reset-key]').forEach(btn => {
                    btn.addEventListener('click', () => {
                        state.overrides.delete(btn.dataset.resetKey);
                        renderTable();
                    });
                });

                updateStats();
            }

            function promptUnlockUnmapped() {
                showAlert(
                    'warning',
                    'Unmapped User Logs Are Locked',
                    'These logs belong to users without an HRBLIZ Biometric ID mapping. Check "Allow fallback to UMIS PIN" (or click "Unlock Unmapped") if you want to select and punch them using their UMIS PIN.'
                );
                els.unmappedWarningBanner.classList.add('ring-2', 'ring-amber-400');
                setTimeout(() => els.unmappedWarningBanner.classList.remove('ring-2', 'ring-amber-400'), 1800);
                els.unmappedWarningBanner.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }

            function setUnmappedFallback(enabled) {
                state.allowUnmappedFallback = Boolean(enabled);
                els.allowUnmappedFallbackCheckbox.checked = state.allowUnmappedFallback;

                if (state.allowUnmappedFallback) {
                    hideAlert();
                    // If nothing was selected yet, auto-select newly unlocked unpushed rows
                    if (state.selectedKeys.size === 0) {
                        for (const row of getFilteredRows()) {
                            if (isRowEligible(row) && !state.pushedKeys.has(row.row_key)) {
                                state.selectedKeys.add(row.row_key);
                            }
                        }
                    }
                } else {
                    for (const row of state.logs) {
                        if (!row.is_mapped) {
                            state.selectedKeys.delete(row.row_key);
                        }
                    }
                }
                renderTable();
            }

            // Master Checkbox & Bulk Selectors
            els.masterCheckbox.addEventListener('change', () => {
                const rows = getFilteredRows();
                const eligibleRows = rows.filter(r => isRowEligible(r));
                if (eligibleRows.length === 0 && rows.length > 0) {
                    els.masterCheckbox.checked = false;
                    promptUnlockUnmapped();
                    return;
                }
                if (els.masterCheckbox.checked) {
                    eligibleRows.forEach(r => state.selectedKeys.add(r.row_key));
                } else {
                    rows.forEach(r => state.selectedKeys.delete(r.row_key));
                }
                renderTable();
            });

            els.btnSelectAllEligible.addEventListener('click', () => {
                const rows = getFilteredRows();
                const eligibleRows = rows.filter(r => isRowEligible(r));
                if (eligibleRows.length === 0 && rows.length > 0) {
                    promptUnlockUnmapped();
                    return;
                }
                eligibleRows.forEach(r => state.selectedKeys.add(r.row_key));
                renderTable();
            });

            els.btnSelectUnpushed.addEventListener('click', () => {
                const rows = getFilteredRows();
                const eligibleRows = rows.filter(r => isRowEligible(r));
                if (eligibleRows.length === 0 && rows.length > 0) {
                    promptUnlockUnmapped();
                    return;
                }
                state.selectedKeys.clear();
                eligibleRows.forEach(r => {
                    if (!state.pushedKeys.has(r.row_key)) {
                        state.selectedKeys.add(r.row_key);
                    }
                });
                renderTable();
            });

            els.btnDeselectAll.addEventListener('click', () => {
                state.selectedKeys.clear();
                renderTable();
            });

            els.btnQuickUnlockUnmapped.addEventListener('click', () => {
                setUnmappedFallback(true);
            });

            // Filter & Option Listeners
            els.allowUnmappedFallbackCheckbox.addEventListener('change', () => {
                setUnmappedFallback(els.allowUnmappedFallbackCheckbox.checked);
            });

            els.deviceSnOverrideSelect.addEventListener('change', () => {
                state.deviceSnOverride = els.deviceSnOverrideSelect.value;
                renderTable();
            });

            els.tableSearchInput.addEventListener('input', renderTable);
            els.tableStatusFilter.addEventListener('change', renderTable);
            els.tableMappingFilter.addEventListener('change', renderTable);

            // Load UMIS Logs from Backend
            async function loadLogs() {
                const biometricIds = Array.from(state.selectedUsers.keys());
                const startDate = els.startDateInput.value;
                const endDate = els.endDateInput.value;

                if (biometricIds.length === 0) {
                    showAlert('warning', 'No Users Selected', 'Please search and select at least one employee before loading UMIS logs.');
                    els.employeeSearchInput.focus();
                    return;
                }

                if (!startDate || !endDate) {
                    showAlert('warning', 'Missing Date Range', 'Please select both a start date and an end date.');
                    return;
                }

                hideAlert();
                state.isLoading = true;
                els.btnLoadLogs.disabled = true;
                els.loadLogsIcon.className = 'fa-solid fa-spinner fa-spin';
                els.loadLogsText.textContent = 'Loading Logs...';

                try {
                    const res = await fetch('/hrbliz-punch/logs', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': CSRF_TOKEN,
                        },
                        body: JSON.stringify({
                            biometric_ids: biometricIds,
                            start_date: startDate,
                            end_date: endDate,
                            device_name: els.deviceFilterSelect.value || null,
                            include_hrbliz_logs: Boolean(els.includeHrblizLogsCheckbox?.checked),
                        }),
                    });

                    const json = await res.json();
                    if (!res.ok || !json.success) {
                        throw new Error(json.message || 'Failed to fetch UMIS logs.');
                    }

                    state.logs = json.data || [];
                    state.selectedKeys.clear();
                    state.overrides.clear();
                    state.failedKeys.clear();

                    // Auto-select all eligible unpushed logs by default
                    for (const row of state.logs) {
                        if (isRowEligible(row) && !state.pushedKeys.has(row.row_key)) {
                            state.selectedKeys.add(row.row_key);
                        }
                    }

                    els.truncatedNotice.classList.toggle('hidden', !json.meta?.truncated);
                    renderTable();

                    if (state.logs.length === 0) {
                        showAlert('info', 'No Logs Found', `No UMIS attendance logs were found for the selected user(s) between ${startDate} and ${endDate}.`);
                    }
                } catch (err) {
                    showAlert('error', 'Error Loading Logs', err.message || 'Unexpected error while loading UMIS logs.');
                } finally {
                    state.isLoading = false;
                    els.btnLoadLogs.disabled = false;
                    els.loadLogsIcon.className = 'fa-solid fa-magnifying-glass';
                    els.loadLogsText.textContent = 'Load UMIS Logs';
                }
            }

            els.btnLoadLogs.addEventListener('click', loadLogs);

            // Confirmation Modal Flow
            function getSelectedEligibleRows() {
                return state.logs.filter(r => state.selectedKeys.has(r.row_key) && isRowEligible(r));
            }

            function openConfirmModal() {
                const rows = getSelectedEligibleRows();
                if (rows.length === 0) return;

                const distinctUsers = new Set(rows.map(r => r.biometric_id));
                let inCount = 0;
                let outCount = 0;
                let overridesCount = 0;
                let fallbackCount = 0;

                for (const r of rows) {
                    const eff = getEffectiveStatus(r);
                    if (eff === 0) inCount++;
                    else outCount++;

                    if (state.overrides.has(r.row_key) && eff !== r.resolved_status) {
                        overridesCount++;
                    }
                    if (!r.is_mapped) {
                        fallbackCount++;
                    }
                }

                els.modalTotalLogs.textContent = rows.length;
                els.modalUsersCount.textContent = distinctUsers.size;
                els.modalStatusBreakdown.textContent = `${inCount} Check-In (0) / ${outCount} Check-Out (1)`;
                els.modalOverridesCount.textContent = overridesCount;
                els.modalSnMode.textContent = state.deviceSnOverride
                    ? `Override: ${state.deviceSnOverride}`
                    : `Original Device SN (fallback: ${DEFAULT_DEVICE_SN})`;

                els.modalFallbackCount.textContent = fallbackCount;
                els.modalFallbackWarning.classList.toggle('hidden', fallbackCount === 0);

                els.confirmModal.classList.remove('hidden');
            }

            function closeConfirmModal() {
                if (state.isPushing) return;
                els.confirmModal.classList.add('hidden');
            }

            els.btnOpenConfirmModal.addEventListener('click', openConfirmModal);
            els.btnCloseConfirmModal.addEventListener('click', closeConfirmModal);
            els.btnCancelConfirmModal.addEventListener('click', closeConfirmModal);
            els.confirmModal.addEventListener('click', (e) => {
                if (e.target === els.confirmModal) closeConfirmModal();
            });

            // Execute Push to HRBLIZ Server
            async function executePush() {
                const rows = getSelectedEligibleRows();
                if (rows.length === 0) {
                    closeConfirmModal();
                    return;
                }

                state.isPushing = true;
                els.btnConfirmPush.disabled = true;
                els.confirmPushIcon.className = 'fa-solid fa-spinner fa-spin';
                els.confirmPushText.textContent = `Pushing ${rows.length} log(s)...`;
                updateStats();

                const payload = {
                    allow_unmapped_fallback: state.allowUnmappedFallback,
                    device_sn_override: state.deviceSnOverride || null,
                    items: rows.map(r => ({
                        row_key: r.row_key,
                        biometric_id: r.biometric_id,
                        date_time: r.date_time,
                        status: getEffectiveStatus(r),
                        device_name: r.device_name,
                        device_sn: r.resolved_device_sn,
                    })),
                };

                try {
                    const res = await fetch('/hrbliz-punch/push', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': CSRF_TOKEN,
                        },
                        body: JSON.stringify(payload),
                    });

                    const json = await res.json();

                    if (res.ok && json.success) {
                        const pushed = json.pushed_keys || [];
                        pushed.forEach(k => {
                            state.pushedKeys.add(k);
                            state.failedKeys.delete(k);
                            state.selectedKeys.delete(k);
                        });

                        const detailsHtml = `
                            <div class="flex flex-wrap gap-2 text-xs font-semibold">
                                <span class="px-2 py-0.5 rounded bg-black/15">Sent: ${json.total_sent}</span>
                                <span class="px-2 py-0.5 rounded bg-emerald-600/20">Inserted: ${json.inserted}</span>
                                <span class="px-2 py-0.5 rounded bg-sky-600/20">Duplicates Skipped: ${json.skipped_duplicates}</span>
                                ${json.skipped_unmapped_count > 0 ? `<span class="px-2 py-0.5 rounded bg-amber-600/20">Unmapped Skipped: ${json.skipped_unmapped_count}</span>` : ''}
                            </div>
                        `;
                        showAlert('success', 'Punch Batch Completed', json.message || 'Logs were pushed to HRBLIZ server.', detailsHtml);
                        addHistoryEntry(json, true);
                        checkHealth();
                    } else {
                        rows.forEach(r => state.failedKeys.add(r.row_key));
                        showAlert('error', 'Push Failed', json.message || 'Failed to push selected logs to HRBLIZ server.');
                        addHistoryEntry(json, false);
                    }
                } catch (err) {
                    rows.forEach(r => state.failedKeys.add(r.row_key));
                    showAlert('error', 'Network / Server Error', err.message || 'Could not reach DTRService push endpoint.');
                } finally {
                    state.isPushing = false;
                    els.btnConfirmPush.disabled = false;
                    els.confirmPushIcon.className = 'fa-solid fa-paper-plane';
                    els.confirmPushText.textContent = 'Confirm & Punch Now';
                    els.confirmModal.classList.add('hidden');
                    renderTable();
                }
            }

            els.btnConfirmPush.addEventListener('click', executePush);

            // Session History
            function addHistoryEntry(json, ok) {
                state.history.unshift({
                    time: new Date().toLocaleTimeString(),
                    host: json.target_host || @json($zkHost),
                    sent: json.total_sent ?? 0,
                    inserted: json.inserted ?? 0,
                    skipped: json.skipped_duplicates ?? 0,
                    unmapped: json.skipped_unmapped_count ?? 0,
                    ok,
                    message: json.message || '',
                });
                renderHistory();
            }

            function renderHistory() {
                els.sessionHistorySection.classList.toggle('hidden', state.history.length === 0);
                els.sessionHistoryBody.innerHTML = state.history.map(h => `
                    <tr class="table-row-hover">
                        <td class="py-2.5 px-4 font-mono text-sub whitespace-nowrap">${escapeHtml(h.time)}</td>
                        <td class="py-2.5 px-3 font-mono text-sub">${escapeHtml(h.host)}</td>
                        <td class="py-2.5 px-3 font-bold text-main">${h.sent}</td>
                        <td class="py-2.5 px-3 font-bold text-emerald-500">${h.inserted}</td>
                        <td class="py-2.5 px-3 text-sky-500 font-semibold">${h.skipped}</td>
                        <td class="py-2.5 px-3 text-amber-500 font-semibold">${h.unmapped}</td>
                        <td class="py-2.5 px-4">
                            ${h.ok
                                ? '<span class="px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-500 font-semibold">Success</span>'
                                : `<span class="px-2 py-0.5 rounded-full bg-rose-500/15 text-rose-500 font-semibold" title="${escapeHtml(h.message)}">Error</span>`
                            }
                        </td>
                    </tr>
                `).join('');
            }

            els.btnClearHistory.addEventListener('click', () => {
                state.history = [];
                renderHistory();
            });
        })();
    </script>
</body>
</html>
