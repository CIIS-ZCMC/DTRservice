<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Employees Biometric - DTR Service</title>
    <link rel="preconnect" href="https://cdn.tailwindcss.com" crossorigin>
    <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
    <script>
        (function() {
            const params = new URLSearchParams(window.location.search);
            const isEmbedded = params.get('embed') === '1' || window.self !== window.top;
            if (isEmbedded) {
                document.documentElement.classList.add('embedded');
            }
            const urlTheme = params.get('theme');
            const savedTheme = localStorage.getItem('deviceTheme') || localStorage.getItem('alertTheme');
            const effectiveTheme = urlTheme || savedTheme || (isEmbedded ? 'light' : 'light');
            if (effectiveTheme === 'dark') {
                document.documentElement.classList.add('dark');
                document.documentElement.classList.remove('light');
            } else {
                document.documentElement.classList.add('light');
                document.documentElement.classList.remove('dark');
            }
        })();
    </script>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script>
        tailwind.config = { darkMode: 'class' };
    </script>
    <style>
        :root {
            --bg-body: #f8fafc;
            --bg-header: #ffffff;
            --bg-card: #ffffff;
            --bg-subcard: #f8fafc;
            --bg-input: #ffffff;
            --bg-hover: #f1f5f9;
            --border-color: #e2e8f0;
            --border-subtle: #f1f5f9;
            --text-primary: #0f172a;
            --text-secondary: #475569;
            --text-muted: #64748b;
            --table-head-bg: #f1f5f9;
            --table-head-text: #334155;
            --modal-overlay: rgba(15, 23, 42, 0.55);
            --modal-bg: #ffffff;
        }

        html.dark {
            --bg-body: #020617;
            --bg-header: #0f172a;
            --bg-card: #0f172a;
            --bg-subcard: #1e293b;
            --bg-input: #1e293b;
            --bg-hover: rgba(51, 65, 85, 0.45);
            --border-color: #334155;
            --border-subtle: #1e293b;
            --text-primary: #f1f5f9;
            --text-secondary: #cbd5e1;
            --text-muted: #94a3b8;
            --table-head-bg: #0b1120;
            --table-head-text: #94a3b8;
            --modal-overlay: rgba(2, 6, 23, 0.78);
            --modal-bg: #0f172a;
        }

        body {
            background-color: var(--bg-body);
            color: var(--text-primary);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            transition: background-color 0.15s ease, color 0.15s ease;
        }

        html.embedded .standalone-only {
            display: none !important;
        }

        html.embedded body {
            background-color: #ffffff;
        }

        html.embedded main {
            max-width: 100%;
            padding: 0;
        }

        html.embedded main > .themed-card {
            border: none;
            border-radius: 0;
            box-shadow: none;
        }

        .themed-card {
            background-color: var(--bg-card);
            border: 1px solid var(--border-color);
        }

        .themed-subcard {
            background-color: var(--bg-subcard);
            border: 1px solid var(--border-color);
        }

        .themed-input {
            background-color: var(--bg-input);
            border: 1px solid var(--border-color);
            color: var(--text-primary);
        }

        .themed-input:focus {
            outline: none;
            border-color: #0284c7;
            box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.14);
        }

        .themed-table-head {
            background-color: var(--table-head-bg);
            color: var(--table-head-text);
        }

        .themed-row:hover {
            background-color: var(--bg-hover);
        }

        .themed-border {
            border-color: var(--border-color);
        }

        .themed-text-primary { color: var(--text-primary); }
        .themed-text-secondary { color: var(--text-secondary); }
        .themed-text-muted { color: var(--text-muted); }

        @keyframes biomarker-pulse {
            0%   { r: 36; opacity: 0.9; }
            50%  { r: 48; opacity: 0.35; }
            100% { r: 36; opacity: 0.9; }
        }

        .biomarker-pulse {
            animation: biomarker-pulse 1.5s infinite ease-in-out;
        }

        /* Custom scrollbar */
        ::-webkit-scrollbar { width: 7px; height: 7px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #94a3b8; border-radius: 9999px; }
        html.dark ::-webkit-scrollbar-thumb { background: #475569; }
    </style>
</head>
<body class="min-h-screen antialiased">

    <!-- Standalone Top Navigation Header (hidden when ?embed=1) -->
    <header class="standalone-only sticky top-0 z-30 border-b themed-border shadow-xs" style="background-color: var(--bg-header);">
        <div class="max-w-[1440px] mx-auto px-4 sm:px-6 py-3 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <a href="/" class="w-10 h-10 rounded-xl bg-gradient-to-br from-sky-600 to-blue-700 text-white flex items-center justify-center shadow-sm hover:opacity-95 transition">
                    <i class="fas fa-fingerprint text-lg"></i>
                </a>
                <div>
                    <div class="flex items-center gap-2">
                        <h1 class="text-lg font-bold tracking-tight themed-text-primary">Employees Biometric</h1>
                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-sky-50 text-sky-700 border border-sky-200 dark:bg-sky-950/60 dark:text-sky-300 dark:border-sky-800">
                            ZK / ADMS Native
                        </span>
                    </div>
                    <p class="text-xs themed-text-muted">Manage employee fingerprint templates, device sync, and remote enrollment</p>
                </div>
            </div>

            <div class="flex items-center gap-2 flex-wrap">
                <button id="themeToggleBtn" type="button" class="p-2 rounded-lg themed-subcard themed-text-secondary hover:text-sky-600 transition" title="Toggle Light/Dark Theme">
                    <i id="themeToggleIcon" class="fas fa-moon text-sm"></i>
                </button>
                <button id="fullscreenBtn" type="button" class="p-2 rounded-lg themed-subcard themed-text-secondary hover:text-sky-600 transition" title="Toggle Fullscreen">
                    <i id="fullscreenIcon" class="fas fa-expand text-sm"></i>
                </button>
            </div>
        </div>
    </header>

    <!-- Main Container -->
    <main class="max-w-[1440px] mx-auto px-3 sm:px-6 py-4 sm:py-6">
        <div class="themed-card rounded-2xl shadow-sm overflow-visible">

            <!-- Card Top Header Row (matches UMIS UserBioManagement) -->
            <div class="px-5 py-4 border-b themed-border flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                <div class="flex items-center gap-2.5 flex-wrap">
                    <h2 class="text-base sm:text-lg font-bold themed-text-primary">Employees biometric</h2>
                    <span id="recordCountBadge" class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-sky-50 text-sky-700 border border-sky-200 dark:bg-sky-950/60 dark:text-sky-300 dark:border-sky-800">
                        0 record(s)
                    </span>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    <button id="openRemoteEnrollTopBtn" type="button"
                        class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg text-xs sm:text-sm font-semibold bg-sky-600 hover:bg-sky-700 active:bg-sky-800 text-white shadow-xs transition cursor-pointer">
                        <i class="fas fa-wifi"></i>
                        <span>Remote Device Enrollment</span>
                    </button>

                    <button id="openRegisterModalBtn" type="button"
                        class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg text-xs sm:text-sm font-semibold border border-sky-300 text-sky-700 hover:bg-sky-50 dark:border-sky-700 dark:text-sky-300 dark:hover:bg-sky-950/50 transition cursor-pointer">
                        <span>Register user biometrics</span>
                    </button>

                    <button id="refreshDataBtn" type="button"
                        class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg text-xs sm:text-sm font-semibold bg-sky-600 hover:bg-sky-700 active:bg-sky-800 text-white shadow-xs transition cursor-pointer">
                        <i id="refreshIcon" class="fas fa-sync-alt"></i>
                        <span>Refresh</span>
                    </button>
                </div>
            </div>

            <!-- Search & Filter Toolbar -->
            <div class="px-5 py-4 flex flex-col md:flex-row md:items-end justify-between gap-4">
                <!-- Search Input -->
                <div class="w-full md:max-w-sm">
                    <label for="searchInput" class="block text-xs font-bold themed-text-primary mb-1.5">Search</label>
                    <div class="relative">
                        <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-xs themed-text-muted"></i>
                        <input id="searchInput" type="text"
                            placeholder="Try searching for names, positions, etc."
                            class="w-full pl-9 pr-8 py-2 rounded-lg text-sm themed-input transition" />
                        <button id="clearSearchBtn" type="button" class="hidden absolute right-2.5 top-1/2 -translate-y-1/2 text-xs themed-text-muted hover:text-rose-500">
                            <i class="fas fa-times-circle"></i>
                        </button>
                    </div>
                </div>

                <!-- Right Filters: Filter By Date + Date & Time Updated + Advance Options -->
                <div class="flex flex-wrap items-center gap-3">
                    <div class="flex items-center gap-2">
                        <label for="filterDateInput" class="text-xs font-medium themed-text-muted whitespace-nowrap">Date Registered:</label>
                        <div class="relative flex items-center">
                            <input id="filterDateInput" type="date"
                                class="px-3 py-1.5 rounded-lg text-sm themed-input transition" />
                            <button id="clearDateBtn" type="button" class="hidden ml-1.5 text-xs text-rose-500 hover:text-rose-600 font-semibold" title="Clear date registered filter">
                                <i class="fas fa-times-circle"></i>
                            </button>
                        </div>
                    </div>

                    <div class="flex items-center gap-2">
                        <label for="filterUpdatedDateInput" class="text-xs font-medium themed-text-muted whitespace-nowrap">Date &amp; Time Updated:</label>
                        <div class="relative flex items-center gap-1.5">
                            <input id="filterUpdatedDateInput" type="date"
                                aria-label="Filter by date updated"
                                class="px-3 py-1.5 rounded-lg text-sm themed-input transition" />
                            <input id="filterUpdatedTimeInput" type="time"
                                aria-label="Filter by time updated (from)"
                                title="Optional: filter records updated at or after this time"
                                class="px-2.5 py-1.5 rounded-lg text-sm themed-input transition" />
                            <button id="clearUpdatedDateBtn" type="button" class="hidden ml-0.5 text-xs text-rose-500 hover:text-rose-600 font-semibold" title="Clear date and time updated filter">
                                <i class="fas fa-times-circle"></i>
                            </button>
                        </div>
                    </div>

                    <div class="flex items-center gap-2">
                        <label for="sortBySelect" class="text-xs font-medium themed-text-muted whitespace-nowrap">Arrange By:</label>
                        <select id="sortBySelect"
                            aria-label="Arrange records by time"
                            class="px-3 py-1.5 rounded-lg text-sm themed-input transition cursor-pointer">
                            <option value="default">Default (Name A–Z)</option>
                            <option value="updated_desc">Updated: Latest first</option>
                            <option value="updated_asc">Updated: Oldest first</option>
                            <option value="registered_desc">Registered: Latest first</option>
                            <option value="registered_asc">Registered: Oldest first</option>
                        </select>
                    </div>

                    <div class="relative flex items-center gap-2">
                        <span id="withSelectedLabel" class="text-xs font-medium themed-text-muted whitespace-nowrap">with Selected:</span>
                        <button id="advanceOptionsBtn" type="button" disabled
                            class="inline-flex items-center justify-center gap-2 px-3.5 py-2 rounded-lg text-xs font-bold bg-slate-200 text-slate-400 dark:bg-slate-800 dark:text-slate-500 cursor-not-allowed transition min-w-[155px]">
                            <span id="advanceOptionsText">Advance options</span>
                            <i id="advanceOptionsIcon" class="fas fa-cog"></i>
                        </button>
                        <button id="clearSelectionBtn" type="button"
                            title="Clear all selected employees"
                            class="hidden inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-semibold border border-rose-200 text-rose-600 bg-rose-50 hover:bg-rose-100 dark:border-rose-800 dark:text-rose-300 dark:bg-rose-950/40 dark:hover:bg-rose-950/70 disabled:opacity-50 disabled:cursor-not-allowed transition cursor-pointer whitespace-nowrap">
                            <i class="fas fa-times"></i>
                            <span>Clear</span>
                        </button>

                        <!-- Advance Options Dropdown Menu -->
                        <div id="advanceOptionsMenu" class="hidden absolute right-0 top-full mt-1.5 w-64 rounded-xl themed-card shadow-xl z-40 py-1.5 text-sm">
                            <!-- Registering Devices -->
                            <div class="px-3 py-1.5 flex items-center gap-2">
                                <div class="h-px flex-1 bg-orange-200 dark:bg-orange-900/60"></div>
                                <span class="text-[10px] font-bold tracking-wider text-orange-500">REGISTERING DEVICES</span>
                                <div class="h-px flex-1 bg-orange-200 dark:bg-orange-900/60"></div>
                            </div>
                            <button type="button" data-bulk-action="push-registering"
                                class="w-full px-3.5 py-2 text-left text-xs font-medium themed-text-primary hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center gap-2.5 transition">
                                <i class="fas fa-upload w-4 text-center text-slate-500"></i>
                                <span>Push selected users</span>
                            </button>
                            <button type="button" data-bulk-action="pull-registering"
                                class="w-full px-3.5 py-2 text-left text-xs font-medium themed-text-primary hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center gap-2.5 transition">
                                <i class="fas fa-download w-4 text-center text-slate-500"></i>
                                <span>Pull selected users</span>
                            </button>

                            <!-- Operating Devices -->
                            <div class="px-3 py-1.5 mt-1 flex items-center gap-2">
                                <div class="h-px flex-1 bg-sky-200 dark:bg-sky-900/60"></div>
                                <span class="text-[10px] font-bold tracking-wider text-sky-600 dark:text-sky-400">OPERATING DEVICES</span>
                                <div class="h-px flex-1 bg-sky-200 dark:bg-sky-900/60"></div>
                            </div>
                            <button type="button" data-bulk-action="push-operating"
                                class="w-full px-3.5 py-2 text-left text-xs font-medium themed-text-primary hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center gap-2.5 transition">
                                <i class="fas fa-upload w-4 text-center text-slate-500"></i>
                                <span>Push selected users</span>
                            </button>
                            <button type="button" data-bulk-action="set-admin"
                                class="w-full px-3.5 py-2 text-left text-xs font-medium themed-text-primary hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center gap-2.5 transition">
                                <i class="fas fa-user-shield w-4 text-center text-indigo-500"></i>
                                <span>Set Super Admin</span>
                            </button>
                            <button type="button" data-bulk-action="unset-admin"
                                class="w-full px-3.5 py-2 text-left text-xs font-medium themed-text-primary hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center gap-2.5 transition">
                                <i class="fas fa-user-slash w-4 text-center text-amber-500"></i>
                                <span>Unset as Super Admin</span>
                            </button>
                            <button type="button" data-bulk-action="remove-users"
                                class="w-full px-3.5 py-2 text-left text-xs font-medium text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/40 flex items-center gap-2.5 transition">
                                <i class="fas fa-user-minus w-4 text-center"></i>
                                <span>Remove selected users</span>
                            </button>

                            <!-- Command Runner -->
                            <div class="px-3 py-1.5 mt-1 flex items-center gap-2">
                                <div class="h-px flex-1 bg-indigo-200 dark:bg-indigo-900/60"></div>
                                <span class="text-[10px] font-bold tracking-wider text-indigo-600 dark:text-indigo-400">COMMAND RUNNER</span>
                                <div class="h-px flex-1 bg-indigo-200 dark:bg-indigo-900/60"></div>
                            </div>
                            <button type="button" data-bulk-action="open-command-runner"
                                class="w-full px-3.5 py-2 text-left text-xs font-medium themed-text-primary hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center gap-2.5 transition">
                                <i class="fas fa-terminal w-4 text-center text-indigo-500"></i>
                                <span>Open in Command Runner</span>
                            </button>
                            <button type="button" data-bulk-action="open-command-runner-check"
                                class="w-full px-3.5 py-2 text-left text-xs font-medium themed-text-primary hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center gap-2.5 transition">
                                <i class="fas fa-stethoscope w-4 text-center text-blue-500"></i>
                                <span>Check Live Fingers &amp; Auto-Fix</span>
                            </button>

                            <!-- Single-Selection Biometric Actions -->
                            <div id="singleSelectionMenuSection" class="hidden">
                                <div class="px-3 py-1.5 mt-1 flex items-center gap-2">
                                    <div class="h-px flex-1 bg-emerald-200 dark:bg-emerald-900/60"></div>
                                    <span class="text-[10px] font-bold tracking-wider text-emerald-600 dark:text-emerald-400">BIOMETRIC ACTIONS</span>
                                    <div class="h-px flex-1 bg-emerald-200 dark:bg-emerald-900/60"></div>
                                </div>
                                <button type="button" data-bulk-action="single-remote-enroll"
                                    class="w-full px-3.5 py-2 text-left text-xs font-medium themed-text-primary hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center gap-2.5 transition">
                                    <i class="fas fa-wifi w-4 text-center text-emerald-600"></i>
                                    <span>Remote Enroll Finger on Device</span>
                                </button>
                                <button type="button" data-bulk-action="single-view-fingers"
                                    class="w-full px-3.5 py-2 text-left text-xs font-medium themed-text-primary hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center gap-2.5 transition">
                                    <i class="fas fa-fingerprint w-4 text-center text-sky-600"></i>
                                    <span>View registered fingers</span>
                                </button>
                                <button type="button" data-bulk-action="single-edit-hrbliz"
                                    class="w-full px-3.5 py-2 text-left text-xs font-medium themed-text-primary hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center gap-2.5 transition">
                                    <i class="fas fa-id-card w-4 text-center text-amber-600"></i>
                                    <span>Add / Modify HRBLIZ ID</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Bulk Selection Banner (visible when 1+ employees are selected) -->
            <div id="selectionBanner" class="hidden px-5 py-2.5 border-t themed-border bg-sky-50/80 dark:bg-sky-950/40 flex flex-wrap items-center justify-between gap-2 text-xs">
                <div class="flex flex-wrap items-center gap-2">
                    <i class="fas fa-check-square text-sky-600 dark:text-sky-400"></i>
                    <span id="selectionBannerText" class="themed-text-primary"></span>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button id="selectAllFilteredBtn" type="button"
                        class="hidden px-2.5 py-1 rounded-md font-semibold text-sky-700 dark:text-sky-300 bg-white dark:bg-slate-900 border border-sky-300 dark:border-sky-700 hover:bg-sky-100 dark:hover:bg-sky-900/50 transition cursor-pointer">
                    </button>
                    <button id="selectAllEmployeesBtn" type="button"
                        class="hidden px-2.5 py-1 rounded-md font-semibold text-indigo-700 dark:text-indigo-300 bg-white dark:bg-slate-900 border border-indigo-300 dark:border-indigo-700 hover:bg-indigo-50 dark:hover:bg-indigo-900/40 transition cursor-pointer">
                    </button>
                    <button id="bannerClearSelectionBtn" type="button"
                        class="px-2.5 py-1 rounded-md font-semibold text-rose-600 dark:text-rose-300 hover:bg-rose-100 dark:hover:bg-rose-950/60 disabled:opacity-50 disabled:cursor-not-allowed transition cursor-pointer">
                        <i class="fas fa-times mr-1"></i>Clear selection
                    </button>
                </div>
            </div>

            <!-- Header Checkbox Selection Scope Menu -->
            <div id="selectAllMenu" class="hidden fixed w-60 rounded-xl themed-card shadow-xl z-50 py-1.5 text-xs">
                <button type="button" data-select-scope="page"
                    class="w-full px-3.5 py-2 text-left font-medium themed-text-primary hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-between gap-2 transition cursor-pointer">
                    <span class="flex items-center gap-2">
                        <i class="far fa-file-alt w-3.5 text-center text-slate-500"></i>
                        <span>Select this page</span>
                    </span>
                    <span id="selectMenuPageCount" class="text-[11px] font-semibold themed-text-muted">0</span>
                </button>
                <button type="button" data-select-scope="filtered"
                    class="w-full px-3.5 py-2 text-left font-medium themed-text-primary hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-between gap-2 transition cursor-pointer">
                    <span class="flex items-center gap-2">
                        <i class="fas fa-filter w-3.5 text-center text-sky-600"></i>
                        <span>Select all within filter</span>
                    </span>
                    <span id="selectMenuFilteredCount" class="text-[11px] font-semibold text-sky-600 dark:text-sky-400">0</span>
                </button>
                <button type="button" data-select-scope="all"
                    class="w-full px-3.5 py-2 text-left font-medium themed-text-primary hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-between gap-2 transition cursor-pointer">
                    <span class="flex items-center gap-2">
                        <i class="fas fa-users w-3.5 text-center text-indigo-600"></i>
                        <span>Select all employees</span>
                    </span>
                    <span id="selectMenuAllCount" class="text-[11px] font-semibold text-indigo-600 dark:text-indigo-400">0</span>
                </button>
                <div class="my-1 border-t themed-border"></div>
                <button type="button" data-select-scope="clear" id="selectMenuClearBtn"
                    class="w-full px-3.5 py-2 text-left font-medium text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/40 disabled:opacity-40 disabled:cursor-not-allowed flex items-center gap-2 transition cursor-pointer">
                    <i class="fas fa-times-circle w-3.5 text-center"></i>
                    <span>Clear selection</span>
                </button>
            </div>

            <!-- Data Table -->
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="themed-table-head border-y themed-border text-xs font-semibold">
                            <th class="py-3 pl-5 pr-2 w-14">
                                <div class="inline-flex items-center gap-1">
                                    <input id="selectAllCheckbox" type="checkbox"
                                        title="Select/deselect rows on this page"
                                        class="w-4 h-4 rounded border-slate-300 text-sky-600 focus:ring-sky-500 cursor-pointer" />
                                    <button id="selectAllMenuBtn" type="button"
                                        aria-label="Selection options"
                                        aria-haspopup="true"
                                        aria-expanded="false"
                                        title="Selection options (this page, within filter, all employees, clear)"
                                        class="w-5 h-5 rounded flex items-center justify-center themed-text-muted hover:text-sky-600 hover:bg-slate-200/70 dark:hover:bg-slate-700/70 transition cursor-pointer">
                                        <i class="fas fa-caret-down text-[11px]"></i>
                                    </button>
                                </div>
                            </th>
                            <th class="py-3 px-3">Employee name</th>
                            <th class="py-3 px-3 w-36">Biometric ID</th>
                            <th class="py-3 px-3 min-w-[210px]">Registered Fingers</th>
                            <th class="py-3 px-3">Area</th>
                            <th class="py-3 px-3 w-44">
                                <button type="button" id="sortRegisteredHeaderBtn" data-sort-col="registered"
                                    class="inline-flex items-center gap-1.5 font-semibold hover:text-sky-600 dark:hover:text-sky-400 transition cursor-pointer"
                                    title="Click to arrange by date and time registered">
                                    <span>Date and time registered</span>
                                    <i id="sortRegisteredIcon" class="fas fa-sort text-[10px] opacity-60"></i>
                                </button>
                            </th>
                            <th class="py-3 px-3 w-44">
                                <button type="button" id="sortUpdatedHeaderBtn" data-sort-col="updated"
                                    class="inline-flex items-center gap-1.5 font-semibold hover:text-sky-600 dark:hover:text-sky-400 transition cursor-pointer"
                                    title="Click to arrange by date and time updated">
                                    <span>Date and time updated</span>
                                    <i id="sortUpdatedIcon" class="fas fa-sort text-[10px] opacity-60"></i>
                                </button>
                            </th>
                            <th class="py-3 pl-3 pr-5 w-28 text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="biometricsTableBody" class="divide-y themed-border text-sm">
                        <tr>
                            <td colspan="8" class="py-14 text-center themed-text-muted">
                                <i class="fas fa-circle-notch fa-spin text-sky-500 text-xl mb-2"></i>
                                <div class="text-xs font-medium">Loading employee biometric directory...</div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination Footer -->
            <div class="px-5 py-3.5 border-t themed-border flex flex-wrap items-center justify-center gap-4 text-xs themed-text-secondary">
                <span id="paginationRangeText">0–0 of 0</span>

                <div class="flex items-center gap-1">
                    <button id="prevPageBtn" type="button"
                        class="w-8 h-8 rounded-lg border themed-border flex items-center justify-center hover:bg-slate-100 dark:hover:bg-slate-800 disabled:opacity-40 disabled:cursor-not-allowed transition">
                        <i class="fas fa-chevron-left text-[10px]"></i>
                    </button>
                    <div id="pageNumbersContainer" class="flex items-center gap-1"></div>
                    <button id="nextPageBtn" type="button"
                        class="w-8 h-8 rounded-lg border themed-border flex items-center justify-center hover:bg-slate-100 dark:hover:bg-slate-800 disabled:opacity-40 disabled:cursor-not-allowed transition">
                        <i class="fas fa-chevron-right text-[10px]"></i>
                    </button>
                </div>

                <div class="flex items-center gap-2">
                    <label for="rowsPerPageSelect" class="themed-text-muted">Rows per page:</label>
                    <select id="rowsPerPageSelect" class="px-2 py-1 rounded-lg themed-input text-xs font-medium cursor-pointer">
                        <option value="10" selected>10</option>
                        <option value="25">25</option>
                        <option value="50">50</option>
                        <option value="100">100</option>
                    </select>
                </div>
            </div>
        </div>
    </main>

    <!-- ===================================================================== -->
    <!-- MODAL 1: REGISTER USER BIOMETRICS (2-Step Wizard, No PIN Required)    -->
    <!-- ===================================================================== -->
    <div id="registerModal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4" style="background-color: var(--modal-overlay);">
        <div class="w-full max-w-xl rounded-2xl shadow-2xl overflow-hidden border themed-border flex flex-col max-h-[90vh]" style="background-color: var(--modal-bg);">
            <!-- Header -->
            <div class="px-6 py-4 border-b themed-border flex items-center justify-between themed-subcard">
                <div class="flex items-center gap-3">
                    <div class="w-11 h-11 rounded-xl bg-sky-100 dark:bg-sky-950/70 text-sky-600 dark:text-sky-400 flex items-center justify-center">
                        <i class="fas fa-user-plus text-lg"></i>
                    </div>
                    <div>
                        <h3 class="text-base font-bold themed-text-primary">Register User Biometrics</h3>
                        <p class="text-xs themed-text-muted">Provision employee profile to biometric terminal & start remote enrollment</p>
                    </div>
                </div>
                <button type="button" data-close-modal="registerModal" class="w-8 h-8 rounded-lg flex items-center justify-center themed-text-muted hover:bg-slate-200/60 dark:hover:bg-slate-700/60 transition">
                    <i class="fas fa-times"></i>
                </button>
            </div>

            <!-- Stepper Bar -->
            <div class="px-6 py-3 border-b themed-border flex items-center gap-3 text-xs font-semibold">
                <div id="regStep1Pill" class="flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-sky-600 text-white">
                    <span>1</span><span>Select Employee & Terminal</span>
                </div>
                <i class="fas fa-chevron-right text-[10px] themed-text-muted"></i>
                <div id="regStep2Pill" class="flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                    <span>2</span><span>Review & Provision</span>
                </div>
            </div>

            <!-- Body -->
            <div class="p-6 overflow-y-auto space-y-4">
                <div id="registerErrorAlert" class="hidden p-3 rounded-xl bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300 text-xs font-medium flex items-center gap-2">
                    <i class="fas fa-exclamation-circle"></i>
                    <span id="registerErrorText"></span>
                </div>

                <!-- Step 1 Content -->
                <div id="regStep1Content" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold themed-text-primary mb-1.5">
                            Search Unregistered Employee <span class="text-rose-500">*</span>
                        </label>
                        <div class="relative">
                            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-xs themed-text-muted"></i>
                            <input id="regEmployeeSearch" type="text" autocomplete="off"
                                placeholder="Type employee name or Biometric ID..."
                                class="w-full pl-9 pr-3 py-2.5 rounded-xl text-sm themed-input" />
                        </div>
                        <div id="regEmployeeDropdown" class="mt-1.5 max-h-52 overflow-y-auto rounded-xl border themed-border divide-y themed-border themed-card"></div>
                    </div>

                    <div id="regSelectedEmployeePreview" class="hidden p-3.5 rounded-xl bg-sky-50/70 dark:bg-sky-950/40 border border-sky-200 dark:border-sky-800 flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-9 h-9 rounded-full bg-sky-600 text-white font-bold text-xs flex items-center justify-center shrink-0" id="regSelectedInitials"></div>
                            <div class="min-w-0">
                                <div class="text-sm font-bold themed-text-primary truncate" id="regSelectedName"></div>
                                <div class="text-xs themed-text-muted truncate" id="regSelectedMeta"></div>
                            </div>
                        </div>
                        <span class="px-2 py-0.5 rounded-md text-xs font-bold bg-white dark:bg-slate-900 border border-sky-200 dark:border-sky-700 text-sky-700 dark:text-sky-300 shrink-0" id="regSelectedBioId"></span>
                    </div>

                    <div>
                        <label for="regDeviceSelect" class="block text-xs font-bold themed-text-primary mb-1.5">
                            Target Registration Terminal <span class="text-rose-500">*</span>
                        </label>
                        <select id="regDeviceSelect" class="w-full px-3 py-2.5 rounded-xl text-sm themed-input cursor-pointer"></select>
                        <p class="text-[11px] themed-text-muted mt-1">
                            <i class="fas fa-info-circle mr-1"></i>
                            Profile will be provisioned with 24/7 access (`Grp=1, TZ=1`) and immediately open Remote Fingerprint Enrollment.
                        </p>
                    </div>

                    <div>
                        <label for="regHrblizIdInput" class="block text-xs font-bold themed-text-primary mb-1.5">
                            HRBLIZ Biometric ID <span class="font-normal themed-text-muted">(Optional)</span>
                        </label>
                        <input id="regHrblizIdInput" type="number" min="1" placeholder="e.g. 4017 (leave blank if none)"
                            class="w-full px-3 py-2 rounded-xl text-sm themed-input" />
                    </div>
                </div>

                <!-- Step 2 Content (Review & Confirm — No PIN) -->
                <div id="regStep2Content" class="hidden space-y-4">
                    <div class="p-4 rounded-xl themed-subcard space-y-3">
                        <div class="text-xs font-bold uppercase tracking-wider text-sky-600 dark:text-sky-400">Provisioning Summary</div>
                        <div class="grid grid-cols-2 gap-3 text-xs">
                            <div>
                                <div class="themed-text-muted">Employee Name</div>
                                <div class="font-bold themed-text-primary mt-0.5" id="regConfirmName">—</div>
                            </div>
                            <div>
                                <div class="themed-text-muted">Biometric ID (PIN)</div>
                                <div class="font-bold themed-text-primary mt-0.5" id="regConfirmBioId">—</div>
                            </div>
                            <div>
                                <div class="themed-text-muted">HRBLIZ Biometric ID</div>
                                <div class="font-bold text-amber-600 dark:text-amber-400 mt-0.5" id="regConfirmHrblizId">—</div>
                            </div>
                            <div>
                                <div class="themed-text-muted">Position</div>
                                <div class="font-semibold themed-text-secondary mt-0.5" id="regConfirmPosition">—</div>
                            </div>
                            <div>
                                <div class="themed-text-muted">Area</div>
                                <div class="font-semibold themed-text-secondary mt-0.5" id="regConfirmArea">—</div>
                            </div>
                            <div class="col-span-2 pt-2 border-t themed-border">
                                <div class="themed-text-muted">Target Registration Terminal</div>
                                <div class="font-bold text-sky-600 dark:text-sky-400 mt-0.5 flex items-center gap-1.5">
                                    <i class="fas fa-server"></i>
                                    <span id="regConfirmDevice">—</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="p-3.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-xs text-emerald-800 dark:text-emerald-300 flex items-start gap-2.5">
                        <i class="fas fa-check-circle mt-0.5 text-emerald-600"></i>
                        <span>Clicking <strong>Confirm & Provision</strong> creates the biometric record, pushes the user account to the selected terminal via ADMS + SOAP, and launches the Remote Finger Enrollment screen.</span>
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div class="px-6 py-4 border-t themed-border flex items-center justify-between gap-2 themed-subcard">
                <button id="regBackBtn" type="button" class="hidden px-4 py-2 rounded-lg text-xs font-semibold border themed-border themed-text-secondary hover:bg-slate-200/50 dark:hover:bg-slate-700/50 transition">
                    <i class="fas fa-arrow-left mr-1.5"></i> Back
                </button>
                <div class="flex items-center gap-2 ml-auto">
                    <button type="button" data-close-modal="registerModal" class="px-4 py-2 rounded-lg text-xs font-semibold border themed-border themed-text-secondary hover:bg-slate-200/50 dark:hover:bg-slate-700/50 transition">
                        Cancel
                    </button>
                    <button id="regNextBtn" type="button" class="px-4 py-2 rounded-lg text-xs font-bold bg-sky-600 hover:bg-sky-700 text-white transition">
                        Next Step <i class="fas fa-arrow-right ml-1.5"></i>
                    </button>
                    <button id="regSubmitBtn" type="button" class="hidden px-4 py-2 rounded-lg text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white transition flex items-center gap-2">
                        <i id="regSubmitIcon" class="fas fa-check-circle"></i>
                        <span id="regSubmitLabel">Confirm & Provision</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- MODAL 2: REMOTE BIOMETRIC DEVICE ENROLLMENT                           -->
    <!-- ===================================================================== -->
    <div id="remoteEnrollModal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4" style="background-color: var(--modal-overlay);">
        <div class="w-full max-w-5xl rounded-2xl shadow-2xl overflow-hidden border themed-border flex flex-col max-h-[92vh]" style="background-color: var(--modal-bg);">
            <!-- Header -->
            <div class="px-6 py-4 border-b themed-border flex items-center justify-between themed-subcard">
                <div class="flex items-center gap-3">
                    <div class="w-11 h-11 rounded-xl bg-emerald-100 dark:bg-emerald-950/70 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                        <i class="fas fa-wifi text-lg"></i>
                    </div>
                    <div>
                        <h3 class="text-base font-bold themed-text-primary">Remote Biometric Device Enrollment</h3>
                        <p class="text-xs themed-text-muted">Trigger live fingerprint capture on a ZKTeco terminal & sync template into database</p>
                    </div>
                </div>
                <button type="button" data-close-modal="remoteEnrollModal" class="w-8 h-8 rounded-lg flex items-center justify-center themed-text-muted hover:bg-slate-200/60 dark:hover:bg-slate-700/60 transition">
                    <i class="fas fa-times"></i>
                </button>
            </div>

            <!-- Body -->
            <div class="p-6 overflow-y-auto grid grid-cols-1 lg:grid-cols-12 gap-6">
                <!-- Left Controls (6 cols) -->
                <div class="lg:col-span-6 space-y-4">
                    <!-- Employee Picker -->
                    <div>
                        <label class="block text-xs font-bold themed-text-primary mb-1.5">Target Employee</label>
                        <div class="relative">
                            <i class="fas fa-user absolute left-3 top-1/2 -translate-y-1/2 text-xs themed-text-muted"></i>
                            <input id="enrollEmpSearch" type="text" autocomplete="off"
                                placeholder="Search employee by name or Biometric ID..."
                                class="w-full pl-9 pr-8 py-2 rounded-xl text-sm themed-input" />
                            <button id="enrollClearEmpBtn" type="button" class="hidden absolute right-2.5 top-1/2 -translate-y-1/2 text-xs themed-text-muted hover:text-rose-500">
                                <i class="fas fa-times-circle"></i>
                            </button>
                        </div>
                        <div id="enrollEmpDropdown" class="hidden mt-1 max-h-44 overflow-y-auto rounded-xl border themed-border divide-y themed-border themed-card shadow-lg"></div>

                        <div id="enrollSelectedEmpCard" class="hidden mt-2 p-3 rounded-xl bg-sky-50/70 dark:bg-sky-950/40 border border-sky-200 dark:border-sky-800 flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <div class="text-sm font-bold themed-text-primary truncate" id="enrollSelectedEmpName"></div>
                                <div class="text-xs themed-text-muted truncate" id="enrollSelectedEmpMeta"></div>
                            </div>
                            <div class="text-right shrink-0">
                                <span class="px-2 py-0.5 rounded text-xs font-bold bg-white dark:bg-slate-900 border border-sky-200 dark:border-sky-700 text-sky-700 dark:text-sky-300" id="enrollSelectedEmpBioId"></span>
                                <div class="text-[11px] font-semibold text-emerald-600 dark:text-emerald-400 mt-0.5" id="enrollSelectedEmpCount"></div>
                            </div>
                        </div>
                    </div>

                    <!-- Device Selector -->
                    <div>
                        <label for="enrollDeviceSelect" class="block text-xs font-bold themed-text-primary mb-1.5">Target Registration Terminal</label>
                        <select id="enrollDeviceSelect" class="w-full px-3 py-2.5 rounded-xl text-sm themed-input cursor-pointer"></select>
                    </div>

                    <!-- Selected Finger Summary -->
                    <div class="p-4 rounded-xl themed-subcard space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold uppercase tracking-wider themed-text-muted">Selected Finger Slot</span>
                            <span id="enrollFingerStatusPill" class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-200 text-slate-700">Unregistered</span>
                        </div>
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-sky-600 text-white font-extrabold text-sm flex items-center justify-center" id="enrollFingerIdBadge">#6</div>
                            <div>
                                <div class="text-sm font-bold themed-text-primary" id="enrollFingerNameLabel">Right Index</div>
                                <div class="text-xs themed-text-muted" id="enrollFingerHandLabel">Right Hand · Index</div>
                            </div>
                        </div>
                    </div>

                    <!-- Live Status Banner -->
                    <div id="enrollStatusBox" class="hidden p-4 rounded-xl border text-xs space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2 font-bold" id="enrollStatusTitle"></div>
                            <span id="enrollCountdownBadge" class="hidden px-2 py-0.5 rounded-full font-mono font-bold bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-300">90s</span>
                        </div>
                        <p id="enrollStatusMessage" class="leading-relaxed"></p>
                        <div id="enrollProgressTrack" class="hidden w-full h-1.5 rounded-full bg-slate-200 dark:bg-slate-700 overflow-hidden">
                            <div id="enrollProgressBar" class="h-full bg-emerald-500 transition-all duration-1000" style="width: 100%"></div>
                        </div>
                    </div>

                    <!-- Action Buttons -->
                    <div class="flex flex-wrap items-center gap-2.5 pt-1">
                        <button id="startRemoteEnrollBtn" type="button"
                            class="flex-1 min-w-[200px] px-4 py-2.5 rounded-xl text-xs sm:text-sm font-bold bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm transition flex items-center justify-center gap-2 cursor-pointer">
                            <i id="startRemoteEnrollIcon" class="fas fa-bolt"></i>
                            <span id="startRemoteEnrollLabel">Start Remote Enrollment</span>
                        </button>

                        <button id="pullCapturedFingerBtn" type="button"
                            class="hidden flex-1 min-w-[200px] px-4 py-2.5 rounded-xl text-xs sm:text-sm font-bold bg-sky-600 hover:bg-sky-700 text-white shadow-sm transition flex items-center justify-center gap-2 cursor-pointer">
                            <i id="pullCapturedIcon" class="fas fa-cloud-download-alt"></i>
                            <span id="pullCapturedLabel">Pull & Save Template</span>
                        </button>

                        <button id="resetEnrollBtn" type="button"
                            class="hidden px-3.5 py-2.5 rounded-xl text-xs font-semibold border themed-border themed-text-secondary hover:bg-slate-100 dark:hover:bg-slate-800 transition">
                            <i class="fas fa-redo mr-1"></i> Reset
                        </button>
                    </div>
                </div>

                <!-- Right Interactive 10-Finger Hand Visualizer (6 cols) -->
                <div class="lg:col-span-6 flex flex-col items-center">
                    <div class="w-full flex items-center justify-between mb-3">
                        <div class="inline-flex rounded-xl p-1 themed-subcard">
                            <button type="button" data-enroll-hand="left"
                                class="enroll-hand-tab px-3.5 py-1.5 rounded-lg text-xs font-bold transition">
                                Left Hand (0–4)
                            </button>
                            <button type="button" data-enroll-hand="right"
                                class="enroll-hand-tab px-3.5 py-1.5 rounded-lg text-xs font-bold transition">
                                Right Hand (5–9)
                            </button>
                        </div>
                        <div class="flex items-center gap-2.5 text-[11px] themed-text-muted">
                            <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-emerald-600 inline-block"></span> Enrolled</span>
                            <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-sky-600 inline-block"></span> Selected</span>
                            <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-slate-500 inline-block"></span> Empty</span>
                        </div>
                    </div>

                    <div id="enrollHandSvgHost" class="w-full max-w-[310px]"></div>

                    <!-- Quick 0-9 Finger Chips -->
                    <div id="enrollFingerChips" class="mt-4 w-full grid grid-cols-5 gap-1.5"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- MODAL 3: VIEW BIOMETRIC TEMPLATES & REGISTERED FINGERS                -->
    <!-- ===================================================================== -->
    <div id="viewTemplatesModal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4" style="background-color: var(--modal-overlay);">
        <div class="w-full max-w-5xl rounded-2xl shadow-2xl overflow-hidden border themed-border flex flex-col max-h-[92vh]" style="background-color: var(--modal-bg);">
            <!-- Header -->
            <div class="px-6 py-4 border-b themed-border flex items-center justify-between gap-3 themed-subcard">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-11 h-11 rounded-xl bg-sky-100 dark:bg-sky-950/70 text-sky-600 dark:text-sky-400 flex items-center justify-center shrink-0">
                        <i class="fas fa-fingerprint text-xl"></i>
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h3 class="text-base font-bold themed-text-primary truncate" id="viewEmpName">Employee Biometrics</h3>
                            <span id="viewEmpAdminBadge" class="hidden inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-indigo-100 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300">
                                <i class="fas fa-user-shield text-[10px]"></i> Device Administrator
                            </span>
                        </div>
                        <p class="text-xs themed-text-muted truncate" id="viewEmpMeta">Biometric ID · Position · Area</p>
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <button id="viewLaunchEnrollBtn" type="button"
                        class="px-3 py-1.5 rounded-lg text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white transition flex items-center gap-1.5">
                        <i class="fas fa-wifi"></i> Remote Enroll Finger
                    </button>
                    <button type="button" data-close-modal="viewTemplatesModal" class="w-8 h-8 rounded-lg flex items-center justify-center themed-text-muted hover:bg-slate-200/60 dark:hover:bg-slate-700/60 transition">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </div>

            <!-- Body -->
            <div class="p-6 overflow-y-auto grid grid-cols-1 lg:grid-cols-12 gap-6">
                <!-- Left: Interactive Hand Visualizer (5 cols) -->
                <div class="lg:col-span-5 flex flex-col items-center">
                    <div class="w-full flex items-center justify-between mb-3">
                        <div class="inline-flex rounded-xl p-1 themed-subcard">
                            <button type="button" data-view-hand="left"
                                class="view-hand-tab px-3 py-1.5 rounded-lg text-xs font-bold transition">
                                Left Hand (0–4)
                            </button>
                            <button type="button" data-view-hand="right"
                                class="view-hand-tab px-3 py-1.5 rounded-lg text-xs font-bold transition">
                                Right Hand (5–9)
                            </button>
                        </div>
                        <span id="viewTotalFingersBadge" class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-800">
                            0 / 10
                        </span>
                    </div>

                    <div id="viewHandSvgHost" class="w-full max-w-[300px]"></div>

                    <div id="viewFingerChips" class="mt-4 w-full grid grid-cols-5 gap-1.5"></div>
                </div>

                <!-- Right: Finger Template Inspector (7 cols) -->
                <div class="lg:col-span-7 space-y-4">
                    <div id="viewLoadingBanner" class="hidden p-3 rounded-xl bg-sky-50 dark:bg-sky-950/40 border border-sky-200 dark:border-sky-800 text-xs text-sky-700 dark:text-sky-300 flex items-center gap-2">
                        <i class="fas fa-circle-notch fa-spin"></i>
                        <span>Loading full biometric template payload...</span>
                    </div>

                    <!-- Selected Finger Card -->
                    <div id="viewFingerDetailCard" class="p-4 rounded-xl themed-subcard space-y-3"></div>

                    <!-- Registered Fingers List -->
                    <div>
                        <div class="text-xs font-bold uppercase tracking-wider themed-text-muted mb-2">All Registered Fingers</div>
                        <div id="viewRegisteredList" class="space-y-2 max-h-60 overflow-y-auto pr-1"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- MODAL 4: ADD / MODIFY HRBLIZ BIOMETRIC ID                             -->
    <!-- ===================================================================== -->
    <div id="hrblizIdModal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4" style="background-color: var(--modal-overlay);">
        <div class="w-full max-w-md rounded-2xl shadow-2xl overflow-hidden border themed-border flex flex-col" style="background-color: var(--modal-bg);">
            <!-- Header -->
            <div class="px-6 py-4 border-b themed-border flex items-center justify-between themed-subcard">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-amber-100 dark:bg-amber-950/70 text-amber-600 dark:text-amber-400 flex items-center justify-center">
                        <i class="fas fa-id-card text-lg"></i>
                    </div>
                    <div>
                        <h3 class="text-base font-bold themed-text-primary">HRBLIZ Biometric ID</h3>
                        <p class="text-xs themed-text-muted">Add, modify, or clear mapped HRBLIZ ID</p>
                    </div>
                </div>
                <button type="button" data-close-modal="hrblizIdModal" class="w-8 h-8 rounded-lg flex items-center justify-center themed-text-muted hover:bg-slate-200/60 dark:hover:bg-slate-700/60 transition">
                    <i class="fas fa-times"></i>
                </button>
            </div>

            <!-- Body -->
            <form id="hrblizIdForm" class="p-6 space-y-4">
                <div id="hrblizErrorAlert" class="hidden p-3 rounded-xl bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300 text-xs font-medium flex items-center gap-2">
                    <i class="fas fa-exclamation-circle"></i>
                    <span id="hrblizErrorText"></span>
                </div>

                <div class="p-3.5 rounded-xl themed-subcard space-y-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-sm font-bold themed-text-primary truncate" id="hrblizEmpName">—</span>
                        <span class="px-2 py-0.5 rounded text-xs font-mono font-bold bg-sky-50 text-sky-700 border border-sky-200 dark:bg-sky-950 dark:text-sky-300 dark:border-sky-800 shrink-0" id="hrblizEmpBioId">PIN #—</span>
                    </div>
                    <div class="text-xs themed-text-muted truncate" id="hrblizEmpMeta">—</div>
                </div>

                <div>
                    <label for="hrblizIdInput" class="block text-xs font-bold themed-text-primary mb-1.5">
                        HRBLIZ Biometric ID (`hrbliz_biometric_id`)
                    </label>
                    <input id="hrblizIdInput" type="number" min="1" step="1"
                        placeholder="Enter numeric HRBLIZ Biometric ID (e.g. 4017)"
                        class="w-full px-3.5 py-2.5 rounded-xl text-sm font-mono themed-input" />
                    <p class="text-[11px] themed-text-muted mt-1.5">
                        Leave blank or click <strong>Clear ID</strong> to remove the HRBLIZ mapping for this employee.
                    </p>
                </div>

                <div class="pt-2 flex items-center justify-between gap-2">
                    <button id="clearHrblizIdBtn" type="button"
                        class="px-3 py-2 rounded-lg text-xs font-semibold text-rose-600 dark:text-rose-400 border border-rose-200 dark:border-rose-800 hover:bg-rose-50 dark:hover:bg-rose-950/50 transition cursor-pointer">
                        <i class="fas fa-eraser mr-1"></i> Clear ID
                    </button>
                    <div class="flex items-center gap-2">
                        <button type="button" data-close-modal="hrblizIdModal"
                            class="px-4 py-2 rounded-lg text-xs font-semibold border themed-border themed-text-secondary hover:bg-slate-200/50 dark:hover:bg-slate-700/50 transition">
                            Cancel
                        </button>
                        <button id="saveHrblizIdBtn" type="submit"
                            class="px-4 py-2 rounded-lg text-xs font-bold bg-amber-600 hover:bg-amber-700 text-white shadow-xs transition flex items-center gap-2 cursor-pointer">
                            <i id="saveHrblizIdIcon" class="fas fa-save"></i>
                            <span id="saveHrblizIdLabel">Save HRBLIZ ID</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Toast Notification Container -->
    <div id="toastContainer" class="fixed bottom-5 right-5 z-[60] flex flex-col gap-2 max-w-sm w-full pointer-events-none"></div>

    <script>
    (function () {
        'use strict';

        // =========================================================================
        // CONSTANTS: ZKTeco 0-9 Finger Mapping & Calibrated Dorsal Hand Coordinates
        // =========================================================================
        const FINGER_MAPPING = {
            0: { id: 0, name: 'Left Little',  hand: 'Left Hand',  role: 'Pinky',  shortName: 'L. Little' },
            1: { id: 1, name: 'Left Ring',    hand: 'Left Hand',  role: 'Ring',   shortName: 'L. Ring' },
            2: { id: 2, name: 'Left Middle',  hand: 'Left Hand',  role: 'Middle', shortName: 'L. Middle' },
            3: { id: 3, name: 'Left Index',   hand: 'Left Hand',  role: 'Index',  shortName: 'L. Index' },
            4: { id: 4, name: 'Left Thumb',   hand: 'Left Hand',  role: 'Thumb',  shortName: 'L. Thumb' },
            5: { id: 5, name: 'Right Thumb',  hand: 'Right Hand', role: 'Thumb',  shortName: 'R. Thumb' },
            6: { id: 6, name: 'Right Index',  hand: 'Right Hand', role: 'Index',  shortName: 'R. Index' },
            7: { id: 7, name: 'Right Middle', hand: 'Right Hand', role: 'Middle', shortName: 'R. Middle' },
            8: { id: 8, name: 'Right Ring',   hand: 'Right Hand', role: 'Ring',   shortName: 'R. Ring' },
            9: { id: 9, name: 'Right Little', hand: 'Right Hand', role: 'Pinky',  shortName: 'R. Little' },
        };

        const FINGER_MARKERS = {
            left: {
                0: { cx: 160, cy: 330 },
                1: { cx: 335, cy: 190 },
                2: { cx: 500, cy: 135 },
                3: { cx: 665, cy: 190 },
                4: { cx: 780, cy: 440 },
            },
            right: {
                5: { cx: 130, cy: 440 },
                6: { cx: 335, cy: 190 },
                7: { cx: 500, cy: 135 },
                8: { cx: 665, cy: 190 },
                9: { cx: 740, cy: 330 },
            },
        };

        const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        // =========================================================================
        // APPLICATION STATE
        // =========================================================================
        const state = {
            allEmployees: [],
            biometrics: [],
            devices: [],
            registeringDevices: [],
            bioLookupMap: new Map(),
            registeredEmployees: [],
            unregisteredEmployees: [],
            filteredRows: [],
            selectedRowIds: new Set(),
            search: '',
            filterDate: '',
            filterUpdatedDate: '',
            filterUpdatedTime: '',
            sortBy: 'default',
            page: 1,
            rowsPerPage: 10,
            isLoading: true,
            isPerformingBulk: false,

            // Register Modal
            regStep: 1,
            regSelectedEmployee: null,
            regSearch: '',
            regSubmitting: false,

            // Remote Enrollment Modal
            enrollEmployee: null,
            enrollDevice: localStorage.getItem('deviceName') || '',
            enrollHand: 'right',
            enrollFingerId: 6,
            enrollStatus: 'idle', // idle | sending | waiting_scan | pulling | success | error
            enrollCountdown: 90,
            enrollTimer: null,

            // View Templates Modal
            viewEmployee: null,
            viewBioRecord: null,
            viewTemplates: [],
            viewHand: 'right',
            viewSelectedFingerId: 6,
            viewShowRawTemplate: false,
            viewConfirmDeleteFid: null,
            viewDeleting: false,

            // Embed / portal lifecycle tracking
            hasNotifiedReady: false,
            portalVisible: true,
            lastFetchedAt: 0,
            searchDebounceTimer: null,

            // HRBLIZ Biometric ID Modal
            hrblizEmployee: null,
            hrblizSubmitting: false,
        };

        // =========================================================================
        // HELPERS
        // =========================================================================
        function escapeHtml(str) {
            if (str === null || str === undefined) return '';
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function getFingerInfo(fid) {
            const num = parseInt(fid, 10);
            if (!isNaN(num) && FINGER_MAPPING[num]) {
                return FINGER_MAPPING[num];
            }
            return { id: num, name: `Finger #${fid}`, hand: 'Unknown Hand', role: 'Finger', shortName: `F#${fid}` };
        }

        function getTemplateFingerId(tmpl) {
            if (!tmpl || typeof tmpl !== 'object') return null;
            const raw = tmpl.Finger_ID ?? tmpl.FingerID ?? tmpl.finger_id ?? tmpl.fingerId ?? tmpl.FID ?? tmpl.id;
            const parsed = parseInt(raw, 10);
            return isNaN(parsed) ? null : parsed;
        }

        function parseBiometricTemplates(raw) {
            if (!raw || raw === 'NOT_YET_REGISTERED') return [];
            if (Array.isArray(raw)) return raw;
            if (typeof raw === 'string') {
                try {
                    let parsed = JSON.parse(raw);
                    if (typeof parsed === 'string') parsed = JSON.parse(parsed);
                    return Array.isArray(parsed) ? parsed : [];
                } catch {
                    return [];
                }
            }
            return [];
        }

        function formatDateDisplay(isoStr) {
            if (!isoStr) return { formatted: '—', timeFormatted: '', day: '', time: '', timestamp: null };
            const normalized = typeof isoStr === 'string' && /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}/.test(isoStr)
                ? isoStr.replace(' ', 'T')
                : isoStr;
            const d = new Date(normalized);
            if (isNaN(d.getTime())) return { formatted: '—', timeFormatted: '', day: '', time: '', timestamp: null };
            const mm = String(d.getMonth() + 1).padStart(2, '0');
            const dd = String(d.getDate()).padStart(2, '0');
            const yyyy = d.getFullYear();
            const hh24 = String(d.getHours()).padStart(2, '0');
            const min = String(d.getMinutes()).padStart(2, '0');
            const hours12 = d.getHours() % 12 || 12;
            const ampm = d.getHours() >= 12 ? 'PM' : 'AM';
            return {
                formatted: `${mm}/${dd}/${yyyy}`,
                timeFormatted: `${String(hours12).padStart(2, '0')}:${min} ${ampm}`,
                day: `${yyyy}-${mm}-${dd}`,
                time: `${hh24}:${min}`,
                timestamp: d.getTime(),
            };
        }

        function showToast(message, type = 'success') {
            const container = document.getElementById('toastContainer');
            const colors = {
                success: 'bg-emerald-600 text-white border-emerald-500',
                error: 'bg-rose-600 text-white border-rose-500',
                warning: 'bg-amber-500 text-white border-amber-400',
                info: 'bg-sky-600 text-white border-sky-500',
            };
            const icons = {
                success: 'fa-check-circle',
                error: 'fa-exclamation-circle',
                warning: 'fa-exclamation-triangle',
                info: 'fa-info-circle',
            };
            const el = document.createElement('div');
            el.className = `pointer-events-auto px-4 py-3 rounded-xl border shadow-lg text-xs font-semibold flex items-start gap-2.5 transition-all duration-200 ${colors[type] || colors.info}`;
            el.innerHTML = `<i class="fas ${icons[type] || icons.info} mt-0.5 text-sm"></i><span class="flex-1 leading-relaxed">${escapeHtml(message)}</span>`;
            container.appendChild(el);
            setTimeout(() => {
                el.style.opacity = '0';
                el.style.transform = 'translateY(8px)';
                setTimeout(() => el.remove(), 220);
            }, 4200);
        }

        async function apiRequest(url, options = {}) {
            const headers = {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': CSRF_TOKEN,
                ...(options.headers || {}),
            };
            if (options.body && !(options.body instanceof FormData)) {
                headers['Content-Type'] = 'application/json';
            }
            const res = await fetch(url, { ...options, headers });
            const json = await res.json().catch(() => ({}));
            if (!res.ok) {
                throw new Error(json.message || `Request failed (${res.status})`);
            }
            return json;
        }

        // Notify parent iframe (EmbeddedDtrFrame in UMIS)
        function notifyParentStats() {
            if (window.self === window.top) return;
            try {
                const stats = {
                    total: state.allEmployees.length,
                    enrolled: state.registeredEmployees.length,
                    unregistered: state.unregisteredEmployees.length,
                };
                if (!state.hasNotifiedReady) {
                    state.hasNotifiedReady = true;
                    window.parent.postMessage({
                        type: 'dtr:ready',
                        page: 'biometrics',
                        stats,
                    }, '*');
                } else {
                    window.parent.postMessage({
                        type: 'dtr:stats',
                        page: 'biometrics',
                        stats,
                    }, '*');
                }
            } catch {
                // Ignore cross-origin postMessage restrictions
            }
        }

        // =========================================================================
        // INTERACTIVE 10-FINGER HAND PHOTO SVG BUILDER
        // =========================================================================
        function buildHandSvg(side, registeredFingerIds, selectedFingerId, prefix) {
            const isLeft = side === 'left';
            const fingers = isLeft ? [0, 1, 2, 3, 4] : [5, 6, 7, 8, 9];
            const markers = FINGER_MARKERS[side];
            const imgSrc = isLeft ? '/images/hands/left_hand.jpg' : '/images/hands/right_hand.jpg';

            const markersMarkup = fingers.map((fid) => {
                const m = markers[fid];
                const isReg = registeredFingerIds.includes(fid);
                const isSel = selectedFingerId === fid;
                const fillId = isSel ? `grad-sel-${prefix}` : (isReg ? `grad-reg-${prefix}` : `grad-unreg-${prefix}`);
                const info = getFingerInfo(fid);
                const pulseRing = isSel
                    ? `<circle cx="${m.cx}" cy="${m.cy}" r="36" fill="none" stroke="#0284c7" stroke-width="6" class="biomarker-pulse" />`
                    : '';
                const checkOrNum = isReg && !isSel ? '✓' : String(fid);

                return `
                    <g class="finger-marker cursor-pointer" data-finger-id="${fid}" role="button" tabindex="0">
                        <title>#${fid} ${escapeHtml(info.name)} (${isReg ? 'Registered' : 'Not registered'})</title>
                        ${pulseRing}
                        <circle cx="${m.cx}" cy="${m.cy}" r="${isSel ? 38 : 32}"
                            fill="url(#${fillId})"
                            stroke="${isSel ? '#ffffff' : 'rgba(255,255,255,0.88)'}"
                            stroke-width="${isSel ? 6 : 4}"
                            filter="url(#shadow-${prefix})" />
                        <text x="${m.cx}" y="${m.cy + 10}" text-anchor="middle"
                            fill="#ffffff" font-size="${isSel ? 30 : 26}" font-weight="800"
                            style="pointer-events:none; user-select:none;">${checkOrNum}</text>
                    </g>
                `;
            }).join('');

            return `
                <svg viewBox="0 0 900 1200" class="w-full h-auto block rounded-2xl shadow-md border themed-border bg-slate-100 dark:bg-slate-900">
                    <defs>
                        <radialGradient id="grad-reg-${prefix}" cx="35%" cy="30%" r="70%">
                            <stop offset="0%" stop-color="#bbf7d0" />
                            <stop offset="60%" stop-color="#16a34a" />
                            <stop offset="100%" stop-color="#14532d" />
                        </radialGradient>
                        <radialGradient id="grad-sel-${prefix}" cx="35%" cy="30%" r="70%">
                            <stop offset="0%" stop-color="#bae6fd" />
                            <stop offset="60%" stop-color="#0284c7" />
                            <stop offset="100%" stop-color="#075985" />
                        </radialGradient>
                        <radialGradient id="grad-unreg-${prefix}" cx="35%" cy="30%" r="70%">
                            <stop offset="0%" stop-color="#cbd5e1" />
                            <stop offset="60%" stop-color="#64748b" />
                            <stop offset="100%" stop-color="#334155" />
                        </radialGradient>
                        <filter id="shadow-${prefix}" x="-30%" y="-30%" width="160%" height="160%">
                            <feDropShadow dx="0" dy="2" stdDeviation="5" flood-color="rgba(0,0,0,0.45)" />
                        </filter>
                        <clipPath id="clip-hand-${prefix}">
                            <rect x="0" y="0" width="900" height="1200" rx="24" ry="24" />
                        </clipPath>
                    </defs>
                    <image href="${imgSrc}" x="0" y="0" width="900" height="1200"
                        preserveAspectRatio="xMidYMid slice" clip-path="url(#clip-hand-${prefix})" />
                    <rect x="0" y="0" width="900" height="1200" rx="24" ry="24"
                        fill="none" stroke="rgba(0,0,0,0.12)" stroke-width="14" />
                    ${markersMarkup}
                </svg>
            `;
        }

        // =========================================================================
        // DATA LOADING & INDEXING (matches UMIS DeviceManagement + UserBioManagement)
        // =========================================================================
        function rebuildIndexes() {
            const map = new Map();
            for (const record of state.biometrics) {
                const key = String(record.biometric_id);
                const templates = parseBiometricTemplates(record.biometric);
                const fingerShortLabels = templates
                    .map((tmpl) => {
                        const fid = getTemplateFingerId(tmpl);
                        const info = getFingerInfo(fid);
                        return `#${fid} ${info.shortName}`;
                    })
                    .join(', ');
                const dateMeta = formatDateDisplay(record.created_at);
                const updatedMeta = formatDateDisplay(record.updated_at);

                map.set(key, {
                    record,
                    templates,
                    fingerShortLabels,
                    hrblizId: record.hrbliz_biometric_id ?? null,
                    isAdmin: Number(record.privilege) === 1 || Number(record.privilege) === 14,
                    createdFormatted: dateMeta.formatted,
                    createdTimeFormatted: dateMeta.timeFormatted,
                    createdDay: dateMeta.day,
                    createdTimestamp: dateMeta.timestamp,
                    updatedFormatted: updatedMeta.formatted,
                    updatedTimeFormatted: updatedMeta.timeFormatted,
                    updatedDay: updatedMeta.day,
                    updatedTime: updatedMeta.time,
                    updatedTimestamp: updatedMeta.timestamp,
                });
            }
            state.bioLookupMap = map;

            const registered = [];
            const unregistered = [];
            for (const emp of state.allEmployees) {
                if (emp.biometric_id != null && map.has(String(emp.biometric_id))) {
                    registered.push(emp);
                } else if (emp.biometric_id != null) {
                    unregistered.push(emp);
                }
            }
            state.registeredEmployees = registered;
            state.unregisteredEmployees = unregistered;

            applyFiltersAndRender();
            notifyParentStats();
        }

        async function loadAllData(showToastOnDone = false, forceFresh = false) {
            state.isLoading = true;
            const icon = document.getElementById('refreshIcon');
            icon?.classList.add('fa-spin');

            try {
                const dataUrl = forceFresh ? '/biometrics/data?fresh=1' : '/biometrics/data';
                const res = await apiRequest(dataUrl);
                state.allEmployees = Array.isArray(res.employees) ? res.employees : [];
                state.biometrics = Array.isArray(res.biometrics) ? res.biometrics : [];
                state.devices = Array.isArray(res.devices) ? res.devices : [];
                state.registeringDevices = Array.isArray(res.registering_devices) ? res.registering_devices : [];
                state.lastFetchedAt = Date.now();

                rebuildIndexes();

                if (showToastOnDone) {
                    showToast('Biometric directory refreshed.', 'info');
                }
            } catch (err) {
                showToast(err.message || 'Failed to load biometric data.', 'error');
                document.getElementById('biometricsTableBody').innerHTML = `
                    <tr>
                        <td colspan="8" class="py-12 text-center text-rose-500 text-xs font-semibold">
                            <i class="fas fa-exclamation-triangle text-lg mb-2 block"></i>
                            ${escapeHtml(err.message)}
                        </td>
                    </tr>`;
                notifyParentStats();
            } finally {
                state.isLoading = false;
                icon?.classList.remove('fa-spin');
            }
        }

        // =========================================================================
        // TABLE FILTERING, SELECTION & RENDERING
        // =========================================================================
        function syncSortHeaderIcons() {
            const regIcon = document.getElementById('sortRegisteredIcon');
            const updIcon = document.getElementById('sortUpdatedIcon');
            if (regIcon) {
                regIcon.className = state.sortBy === 'registered_desc'
                    ? 'fas fa-sort-down text-[11px] text-sky-600 dark:text-sky-400'
                    : state.sortBy === 'registered_asc'
                        ? 'fas fa-sort-up text-[11px] text-sky-600 dark:text-sky-400'
                        : 'fas fa-sort text-[10px] opacity-60';
            }
            if (updIcon) {
                updIcon.className = state.sortBy === 'updated_desc'
                    ? 'fas fa-sort-down text-[11px] text-sky-600 dark:text-sky-400'
                    : state.sortBy === 'updated_asc'
                        ? 'fas fa-sort-up text-[11px] text-sky-600 dark:text-sky-400'
                        : 'fas fa-sort text-[10px] opacity-60';
            }
        }

        function applyFiltersAndRender() {
            const q = state.search.trim().toLowerCase();
            const fDate = state.filterDate;
            const fUpdatedDate = state.filterUpdatedDate;
            const fUpdatedTime = state.filterUpdatedTime;

            state.filteredRows = state.registeredEmployees.filter((emp) => {
                const entry = state.bioLookupMap.get(String(emp.biometric_id));
                if (fDate) {
                    if (!entry || entry.createdDay !== fDate) return false;
                }
                if (fUpdatedDate) {
                    if (!entry || entry.updatedDay !== fUpdatedDate) return false;
                }
                if (fUpdatedTime) {
                    if (!entry || !entry.updatedTime || entry.updatedTime < fUpdatedTime) return false;
                }
                if (!q) return true;
                return (
                    (emp.name && emp.name.toLowerCase().includes(q)) ||
                    (emp.biometric_id != null && String(emp.biometric_id).toLowerCase().includes(q)) ||
                    (entry?.hrblizId != null && String(entry.hrblizId).toLowerCase().includes(q)) ||
                    (emp.job_position && emp.job_position.toLowerCase().includes(q)) ||
                    (emp.area && emp.area.toLowerCase().includes(q))
                );
            });

            if (state.sortBy !== 'default') {
                const isUpdated = state.sortBy.startsWith('updated_');
                const isAsc = state.sortBy.endsWith('_asc');
                const tsKey = isUpdated ? 'updatedTimestamp' : 'createdTimestamp';

                state.filteredRows.sort((a, b) => {
                    const entryA = state.bioLookupMap.get(String(a.biometric_id));
                    const entryB = state.bioLookupMap.get(String(b.biometric_id));
                    const tsA = entryA?.[tsKey] ?? null;
                    const tsB = entryB?.[tsKey] ?? null;

                    if (tsA === null && tsB === null) {
                        return (a.name || '').localeCompare(b.name || '');
                    }
                    if (tsA === null) return 1;
                    if (tsB === null) return -1;
                    if (tsA !== tsB) {
                        return isAsc ? tsA - tsB : tsB - tsA;
                    }
                    return (a.name || '').localeCompare(b.name || '');
                });
            }

            syncSortHeaderIcons();

            const totalPages = Math.max(1, Math.ceil(state.filteredRows.length / state.rowsPerPage));
            if (state.page > totalPages) state.page = totalPages;

            // Prune selected IDs that are no longer in registeredEmployees
            const validIds = new Set(state.registeredEmployees.map((e) => String(e.id)));
            for (const id of Array.from(state.selectedRowIds)) {
                if (!validIds.has(id)) state.selectedRowIds.delete(id);
            }

            renderTable();
            updateSelectionUI();
        }

        function renderTable() {
            const tbody = document.getElementById('biometricsTableBody');
            const total = state.filteredRows.length;
            document.getElementById('recordCountBadge').textContent = `${total} record(s)`;

            if (total === 0) {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="8" class="py-14 text-center themed-text-muted">
                            <i class="fas fa-fingerprint text-2xl opacity-30 mb-2 block"></i>
                            <div class="text-xs font-medium">No employee biometric records found.</div>
                        </td>
                    </tr>`;
                const selectAll = document.getElementById('selectAllCheckbox');
                selectAll.checked = false;
                selectAll.indeterminate = false;
                renderPagination(0, 0, 0, 1);
                return;
            }

            const startIdx = (state.page - 1) * state.rowsPerPage;
            const endIdx = Math.min(startIdx + state.rowsPerPage, total);
            const pageRows = state.filteredRows.slice(startIdx, endIdx);

            tbody.innerHTML = pageRows.map((emp) => {
                const entry = state.bioLookupMap.get(String(emp.biometric_id));
                const templates = entry?.templates || [];
                const hasBio = templates.length > 0;
                const isSelected = state.selectedRowIds.has(String(emp.id));

                const adminBadge = entry?.isAdmin
                    ? `<div class="mt-1 flex items-center gap-1.5 text-[11px] font-semibold text-indigo-700 dark:text-indigo-400">
                           <span class="h-px w-6 bg-slate-200 dark:bg-slate-700"></span>
                           <i class="fas fa-user-shield text-[10px]"></i>
                           <span>Device Administrator</span>
                           <span class="h-px w-6 bg-slate-200 dark:bg-slate-700"></span>
                       </div>`
                    : '';

                const fingersCell = hasBio
                    ? `<button type="button" data-action="view-templates" data-emp-id="${escapeHtml(emp.id)}"
                           class="text-left group cursor-pointer focus:outline-none" title="Click to view registered finger templates">
                           <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-800 border border-emerald-300 group-hover:bg-emerald-100 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-700 transition">
                               <i class="fas fa-fingerprint text-teal-700 dark:text-teal-300"></i>
                               <span>${templates.length} ${templates.length === 1 ? 'Finger' : 'Fingers'} Registered</span>
                           </span>
                           <div class="text-[10px] themed-text-muted mt-0.5 max-w-[220px] truncate" title="${escapeHtml(entry.fingerShortLabels)}">
                               ${escapeHtml(entry.fingerShortLabels)}
                           </div>
                       </button>`
                    : `<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300">
                           Not yet registered
                       </span>`;

                return `
                    <tr class="themed-row transition ${isSelected ? 'bg-sky-50/60 dark:bg-sky-950/30' : ''}">
                        <td class="py-3 pl-5 pr-2 align-middle">
                            <input type="checkbox" data-row-checkbox="${escapeHtml(emp.id)}" ${isSelected ? 'checked' : ''}
                                class="w-4 h-4 rounded border-slate-300 text-sky-600 focus:ring-sky-500 cursor-pointer" />
                        </td>
                        <td class="py-3 px-3 align-middle">
                            <div class="font-medium themed-text-primary leading-snug">${escapeHtml(emp.name)}</div>
                            <div class="text-[11px] themed-text-muted flex items-center gap-1 mt-0.5">
                                <i class="far fa-user text-[10px]"></i>
                                <span>${escapeHtml(emp.job_position || '—')}</span>
                            </div>
                            ${adminBadge}
                        </td>
                        <td class="py-3 px-3 align-middle">
                            <div class="font-mono text-xs font-semibold themed-text-primary">${escapeHtml(emp.biometric_id)}</div>
                            <button type="button" data-action="edit-hrbliz" data-emp-id="${escapeHtml(emp.id)}"
                                title="Click to add or modify HRBLIZ Biometric ID"
                                class="mt-1 inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-semibold transition cursor-pointer ${
                                    entry?.hrblizId != null
                                        ? 'bg-amber-50 text-amber-800 border border-amber-300 hover:bg-amber-100 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-700'
                                        : 'bg-slate-100 text-slate-500 border border-dashed border-slate-300 hover:border-amber-400 hover:text-amber-700 dark:bg-slate-800/70 dark:text-slate-400 dark:border-slate-600'
                                }">
                                <i class="fas ${entry?.hrblizId != null ? 'fa-id-card' : 'fa-plus'} text-[9px]"></i>
                                <span>${entry?.hrblizId != null ? `HRBLIZ: ${escapeHtml(entry.hrblizId)}` : 'Set HRBLIZ ID'}</span>
                            </button>
                        </td>
                        <td class="py-3 px-3 align-middle">
                            ${fingersCell}
                        </td>
                        <td class="py-3 px-3 align-middle text-xs themed-text-secondary">
                            ${escapeHtml(emp.area || '—')}
                        </td>
                        <td class="py-3 px-3 align-middle text-xs themed-text-secondary">
                            <div>${escapeHtml(entry?.createdFormatted || '—')}</div>
                            ${entry?.createdTimeFormatted ? `<div class="text-[11px] themed-text-muted mt-0.5">${escapeHtml(entry.createdTimeFormatted)}</div>` : ''}
                        </td>
                        <td class="py-3 px-3 align-middle text-xs themed-text-secondary">
                            <div>${escapeHtml(entry?.updatedFormatted || '—')}</div>
                            ${entry?.updatedTimeFormatted ? `<div class="text-[11px] themed-text-muted mt-0.5">${escapeHtml(entry.updatedTimeFormatted)}</div>` : ''}
                        </td>
                        <td class="py-3 pl-3 pr-5 align-middle">
                            <div class="flex items-center justify-center gap-1.5">
                                <button type="button" data-action="view-templates" data-emp-id="${escapeHtml(emp.id)}"
                                    title="View Registered Fingers & Templates"
                                    class="w-8 h-8 rounded-full flex items-center justify-center bg-sky-50 text-sky-600 border border-sky-200 hover:bg-sky-100 dark:bg-sky-950/50 dark:text-sky-400 dark:border-sky-800 transition cursor-pointer">
                                    <i class="fas fa-fingerprint text-xs"></i>
                                </button>
                                <button type="button" data-action="remote-enroll" data-emp-id="${escapeHtml(emp.id)}"
                                    title="Remote Enroll Finger on Device"
                                    class="w-8 h-8 rounded-full flex items-center justify-center bg-emerald-50 text-emerald-600 border border-emerald-200 hover:bg-emerald-100 dark:bg-emerald-950/50 dark:text-emerald-400 dark:border-emerald-800 transition cursor-pointer">
                                    <i class="fas fa-wifi text-xs"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                `;
            }).join('');

            const selectAll = document.getElementById('selectAllCheckbox');
            const allOnPageSelected = pageRows.length > 0 && pageRows.every((r) => state.selectedRowIds.has(String(r.id)));
            const someOnPageSelected = pageRows.some((r) => state.selectedRowIds.has(String(r.id)));
            selectAll.checked = allOnPageSelected;
            selectAll.indeterminate = !allOnPageSelected && someOnPageSelected;

            const totalPages = Math.max(1, Math.ceil(total / state.rowsPerPage));
            renderPagination(startIdx + 1, endIdx, total, totalPages);
        }

        function renderPagination(from, to, total, totalPages) {
            document.getElementById('paginationRangeText').textContent = `${from}–${to} of ${total}`;
            document.getElementById('prevPageBtn').disabled = state.page <= 1;
            document.getElementById('nextPageBtn').disabled = state.page >= totalPages;

            const container = document.getElementById('pageNumbersContainer');
            const pages = [];
            const maxVisible = 5;
            let start = Math.max(1, state.page - 2);
            let end = Math.min(totalPages, start + maxVisible - 1);
            if (end - start < maxVisible - 1) start = Math.max(1, end - maxVisible + 1);

            for (let p = start; p <= end; p++) {
                pages.push(p);
            }

            container.innerHTML = pages.map((p) => {
                const active = p === state.page;
                return `<button type="button" data-page-num="${p}"
                    class="w-8 h-8 rounded-lg text-xs font-bold border transition cursor-pointer ${
                        active
                            ? 'bg-sky-50 border-sky-400 text-sky-700 dark:bg-sky-950 dark:border-sky-600 dark:text-sky-300'
                            : 'themed-border themed-text-secondary hover:bg-slate-100 dark:hover:bg-slate-800'
                    }">${p}</button>`;
            }).join('');
        }

        function getCurrentPageRows() {
            const startIdx = (state.page - 1) * state.rowsPerPage;
            return state.filteredRows.slice(startIdx, startIdx + state.rowsPerPage);
        }

        function hasActiveFilters() {
            return Boolean(
                state.search.trim() ||
                state.filterDate ||
                state.filterUpdatedDate ||
                state.filterUpdatedTime
            );
        }

        function selectCurrentPage() {
            getCurrentPageRows().forEach((r) => state.selectedRowIds.add(String(r.id)));
            renderTable();
            updateSelectionUI();
        }

        function selectAllFiltered() {
            state.selectedRowIds = new Set(state.filteredRows.map((r) => String(r.id)));
            renderTable();
            updateSelectionUI();
        }

        function selectAllEmployees() {
            state.selectedRowIds = new Set(state.registeredEmployees.map((r) => String(r.id)));
            renderTable();
            updateSelectionUI();
        }

        function clearSelection() {
            state.selectedRowIds.clear();
            document.getElementById('advanceOptionsMenu')?.classList.add('hidden');
            document.getElementById('selectAllMenu')?.classList.add('hidden');
            document.getElementById('selectAllMenuBtn')?.setAttribute('aria-expanded', 'false');
            renderTable();
            updateSelectionUI();
        }

        function updateSelectionUI() {
            const count = state.selectedRowIds.size;
            const btn = document.getElementById('advanceOptionsBtn');
            const text = document.getElementById('advanceOptionsText');
            const icon = document.getElementById('advanceOptionsIcon');
            const singleSection = document.getElementById('singleSelectionMenuSection');
            const label = document.getElementById('withSelectedLabel');
            const clearBtn = document.getElementById('clearSelectionBtn');
            const banner = document.getElementById('selectionBanner');
            const bannerText = document.getElementById('selectionBannerText');
            const selectFilteredBtn = document.getElementById('selectAllFilteredBtn');
            const selectAllEmpBtn = document.getElementById('selectAllEmployeesBtn');
            const bannerClearBtn = document.getElementById('bannerClearSelectionBtn');

            if (state.isPerformingBulk) {
                btn.disabled = true;
                text.textContent = 'Performing Actions';
                icon.className = 'fas fa-circle-notch fa-spin';
                btn.className = 'inline-flex items-center justify-center gap-2 px-3.5 py-2 rounded-lg text-xs font-bold bg-sky-600 text-white opacity-80 cursor-wait transition min-w-[155px]';
            } else if (count === 0) {
                btn.disabled = true;
                text.textContent = 'Advance options';
                icon.className = 'fas fa-cog';
                btn.className = 'inline-flex items-center justify-center gap-2 px-3.5 py-2 rounded-lg text-xs font-bold bg-slate-200 text-slate-400 dark:bg-slate-800 dark:text-slate-500 cursor-not-allowed transition min-w-[155px]';
                label.className = 'text-xs font-medium themed-text-muted whitespace-nowrap';
            } else {
                btn.disabled = false;
                text.textContent = `Advance options (${count})`;
                icon.className = 'fas fa-cog';
                btn.className = 'inline-flex items-center justify-center gap-2 px-3.5 py-2 rounded-lg text-xs font-bold bg-sky-600 hover:bg-sky-700 text-white shadow-xs cursor-pointer transition min-w-[155px]';
                label.className = 'text-xs font-bold text-sky-700 dark:text-sky-400 whitespace-nowrap';
            }

            if (clearBtn) {
                clearBtn.classList.toggle('hidden', count === 0);
                clearBtn.disabled = state.isPerformingBulk;
            }
            if (bannerClearBtn) {
                bannerClearBtn.disabled = state.isPerformingBulk;
            }

            if (count === 1) {
                singleSection.classList.remove('hidden');
            } else {
                singleSection.classList.add('hidden');
            }

            // Update header dropdown scope counts
            const pageRows = getCurrentPageRows();
            const totalFiltered = state.filteredRows.length;
            const totalRegistered = state.registeredEmployees.length;
            const pageCountEl = document.getElementById('selectMenuPageCount');
            const filteredCountEl = document.getElementById('selectMenuFilteredCount');
            const allCountEl = document.getElementById('selectMenuAllCount');
            const menuClearBtn = document.getElementById('selectMenuClearBtn');
            if (pageCountEl) pageCountEl.textContent = String(pageRows.length);
            if (filteredCountEl) filteredCountEl.textContent = String(totalFiltered);
            if (allCountEl) allCountEl.textContent = String(totalRegistered);
            if (menuClearBtn) menuClearBtn.disabled = count === 0 || state.isPerformingBulk;

            // Update bulk selection banner
            if (banner) {
                if (count === 0) {
                    banner.classList.add('hidden');
                } else {
                    const filteredActive = hasActiveFilters() || totalFiltered !== totalRegistered;
                    const allFilteredSelected = totalFiltered > 0 && state.filteredRows.every((r) => state.selectedRowIds.has(String(r.id)));
                    const allRegisteredSelected = totalRegistered > 0 && count === totalRegistered;

                    if (allRegisteredSelected) {
                        bannerText.innerHTML = `All <strong>${totalRegistered}</strong> employees are selected.`;
                    } else if (filteredActive && allFilteredSelected && count === totalFiltered) {
                        bannerText.innerHTML = `All <strong>${totalFiltered}</strong> employee(s) within the current filter are selected.`;
                    } else {
                        bannerText.innerHTML = `<strong>${count}</strong> employee(s) selected.`;
                    }

                    if (filteredActive && totalFiltered > 0 && !allFilteredSelected) {
                        selectFilteredBtn.textContent = `Select all ${totalFiltered} within filter`;
                        selectFilteredBtn.classList.remove('hidden');
                        selectFilteredBtn.disabled = state.isPerformingBulk;
                    } else {
                        selectFilteredBtn.classList.add('hidden');
                    }

                    if (totalRegistered > 0 && !allRegisteredSelected) {
                        selectAllEmpBtn.textContent = `Select all ${totalRegistered} employees`;
                        selectAllEmpBtn.classList.remove('hidden');
                        selectAllEmpBtn.disabled = state.isPerformingBulk;
                    } else {
                        selectAllEmpBtn.classList.add('hidden');
                    }

                    banner.classList.remove('hidden');
                }
            }
        }

        function getSelectedBiometricIds() {
            const ids = [];
            for (const rowId of state.selectedRowIds) {
                const emp = state.registeredEmployees.find((e) => String(e.id) === String(rowId));
                if (emp && emp.biometric_id != null) {
                    ids.push(emp.biometric_id);
                }
            }
            return ids;
        }

        function getSelectedBiometricUsers() {
            const users = [];
            const seenPins = new Set();
            for (const rowId of state.selectedRowIds) {
                const emp = state.registeredEmployees.find((e) => String(e.id) === String(rowId));
                if (!emp || emp.biometric_id == null) continue;
                const pinStr = String(emp.biometric_id).trim();
                if (!pinStr || !/^\d+$/.test(pinStr) || seenPins.has(pinStr)) continue;
                seenPins.add(pinStr);
                users.push({
                    pin: pinStr,
                    name: emp.name || `Employee #${pinStr}`,
                    hrblizPin: emp.hrbliz_biometric_id ? String(emp.hrbliz_biometric_id) : null,
                });
            }
            return users;
        }

        function openSelectedInCommandRunner(preferredCommand = null) {
            const selectedUsers = getSelectedBiometricUsers();
            if (selectedUsers.length === 0) {
                showToast('Please select at least one employee with a valid Biometric ID.', 'warning');
                return;
            }

            const presetKey = `dtr_cmd_runner_preset_${Date.now()}_${Math.random().toString(36).slice(2, 8)}`;
            try {
                // Clean up stale presets older than 10 minutes
                const cutoff = Date.now() - 10 * 60 * 1000;
                for (let i = localStorage.length - 1; i >= 0; i--) {
                    const k = localStorage.key(i);
                    if (k && k.startsWith('dtr_cmd_runner_preset_')) {
                        try {
                            const parsed = JSON.parse(localStorage.getItem(k) || '{}');
                            if (!parsed.createdAt || parsed.createdAt < cutoff) {
                                localStorage.removeItem(k);
                            }
                        } catch (_) {
                            localStorage.removeItem(k);
                        }
                    }
                }
                localStorage.setItem(presetKey, JSON.stringify({
                    users: selectedUsers,
                    command: preferredCommand,
                    createdAt: Date.now(),
                }));
            } catch (err) {
                console.warn('Could not store Command Runner preset in localStorage:', err);
            }

            const params = new URLSearchParams();
            params.set('open_command_runner', '1');
            params.set('preset', presetKey);
            if (preferredCommand) {
                params.set('command', preferredCommand);
            }
            // Also include PINs in URL when list is compact so the link works standalone
            if (selectedUsers.length <= 50) {
                params.set('pins', selectedUsers.map((u) => u.pin).join(','));
            }

            const targetUrl = `/devices?${params.toString()}`;
            const opened = window.open(targetUrl, '_blank');
            if (!opened) {
                window.location.href = targetUrl;
            } else {
                showToast(
                    `Opened Command Runner in a new tab with ${selectedUsers.length} selected user${selectedUsers.length === 1 ? '' : 's'}.`,
                    'info'
                );
            }
        }

        async function runBulkAction(action) {
            document.getElementById('advanceOptionsMenu').classList.add('hidden');

            if (action === 'open-command-runner') {
                openSelectedInCommandRunner();
                return;
            }
            if (action === 'open-command-runner-check') {
                openSelectedInCommandRunner('biometrics:check-device');
                return;
            }

            if (action === 'single-remote-enroll' || action === 'single-view-fingers' || action === 'single-edit-hrbliz') {
                const [firstId] = Array.from(state.selectedRowIds);
                const emp = state.registeredEmployees.find((e) => String(e.id) === String(firstId));
                if (!emp) return;
                if (action === 'single-remote-enroll') openRemoteEnrollModal(emp);
                else if (action === 'single-view-fingers') openViewTemplatesModal(emp);
                else openHrblizIdModal(emp);
                return;
            }

            const biometricIDs = getSelectedBiometricIds();
            if (biometricIDs.length === 0) return;

            const endpointMap = {
                'push-registering': { url: '/biometrics/push-registering', body: { biometricIDs } },
                'pull-registering': { url: '/biometrics/pull-registering', body: { biometricIDs } },
                'push-operating':   { url: '/biometrics/push-operating',   body: { biometricIDs } },
                'set-admin':        { url: '/biometrics/set-super-admin',  body: { biometricIDs, unset: 0 } },
                'unset-admin':      { url: '/biometrics/set-super-admin',  body: { biometricIDs, unset: 1 } },
                'remove-users':     { url: '/biometrics/remove-users',     body: { biometricIDs } },
            };

            const cfg = endpointMap[action];
            if (!cfg) return;

            if (action === 'remove-users') {
                const ok = window.confirm(`Remove ${biometricIDs.length} selected user(s) from all operating devices?`);
                if (!ok) return;
            }

            state.isPerformingBulk = true;
            updateSelectionUI();

            try {
                const res = await apiRequest(cfg.url, {
                    method: 'POST',
                    body: JSON.stringify(cfg.body),
                });
                showToast(res.message || 'Action completed successfully.', 'success');
                await loadAllData(false);
            } catch (err) {
                showToast(err.message || 'Bulk action failed.', 'error');
            } finally {
                state.isPerformingBulk = false;
                updateSelectionUI();
            }
        }

        // =========================================================================
        // MODAL 1: REGISTER USER BIOMETRICS
        // =========================================================================
        function populateDeviceSelect(selectEl, preferredName = '') {
            const source = state.registeringDevices.length > 0 ? state.registeringDevices : state.devices;
            if (source.length === 0) {
                selectEl.innerHTML = '<option value="">No biometric terminals found</option>';
                return;
            }
            const saved = preferredName || localStorage.getItem('deviceName') || source[0].device_name;
            selectEl.innerHTML = source.map((d) => {
                const label = `${d.device_name}${d.ip_address ? ` (${d.ip_address})` : ''}${d.is_registration ? ' ★ Registration' : ''}`;
                const selected = d.device_name === saved ? 'selected' : '';
                return `<option value="${escapeHtml(d.device_name)}" ${selected}>${escapeHtml(label)}</option>`;
            }).join('');
        }

        function openRegisterModal() {
            state.regStep = 1;
            state.regSelectedEmployee = null;
            state.regSearch = '';
            document.getElementById('regEmployeeSearch').value = '';
            document.getElementById('regHrblizIdInput').value = '';
            document.getElementById('registerErrorAlert').classList.add('hidden');
            populateDeviceSelect(document.getElementById('regDeviceSelect'));
            renderRegisterModalState();
            document.getElementById('registerModal').classList.remove('hidden');
        }

        function renderRegisterEmployeeList() {
            const host = document.getElementById('regEmployeeDropdown');
            const q = state.regSearch.trim().toLowerCase();
            const matches = state.unregisteredEmployees.filter((emp) => {
                if (!q) return true;
                return (
                    (emp.name && emp.name.toLowerCase().includes(q)) ||
                    String(emp.biometric_id).toLowerCase().includes(q) ||
                    (emp.area && emp.area.toLowerCase().includes(q))
                );
            }).slice(0, 60);

            if (matches.length === 0) {
                host.innerHTML = `<div class="p-3 text-xs themed-text-muted text-center">No unregistered employees found.</div>`;
                return;
            }

            host.innerHTML = matches.map((emp) => {
                const active = state.regSelectedEmployee && String(state.regSelectedEmployee.id) === String(emp.id);
                return `
                    <button type="button" data-reg-pick-id="${escapeHtml(emp.id)}"
                        class="w-full px-3.5 py-2.5 text-left flex items-center justify-between gap-2 hover:bg-sky-50 dark:hover:bg-sky-950/40 transition cursor-pointer ${active ? 'bg-sky-50 dark:bg-sky-950/50' : ''}">
                        <div class="min-w-0">
                            <div class="text-xs font-bold themed-text-primary truncate">${escapeHtml(emp.name)}</div>
                            <div class="text-[11px] themed-text-muted truncate">${escapeHtml(emp.job_position || '—')} · ${escapeHtml(emp.area || '—')}</div>
                        </div>
                        <span class="px-2 py-0.5 rounded text-[11px] font-mono font-bold bg-slate-100 dark:bg-slate-800 themed-text-secondary shrink-0">
                            ID: ${escapeHtml(emp.biometric_id)}
                        </span>
                    </button>`;
            }).join('');
        }

        function renderRegisterModalState() {
            const isStep1 = state.regStep === 1;
            document.getElementById('regStep1Content').classList.toggle('hidden', !isStep1);
            document.getElementById('regStep2Content').classList.toggle('hidden', isStep1);
            document.getElementById('regBackBtn').classList.toggle('hidden', isStep1);
            document.getElementById('regNextBtn').classList.toggle('hidden', !isStep1);
            document.getElementById('regSubmitBtn').classList.toggle('hidden', isStep1);

            document.getElementById('regStep1Pill').className = isStep1
                ? 'flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-sky-600 text-white'
                : 'flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300';
            document.getElementById('regStep2Pill').className = !isStep1
                ? 'flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-sky-600 text-white'
                : 'flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400';

            const preview = document.getElementById('regSelectedEmployeePreview');
            if (state.regSelectedEmployee) {
                const emp = state.regSelectedEmployee;
                preview.classList.remove('hidden');
                document.getElementById('regSelectedInitials').textContent = (emp.name || 'E').slice(0, 2).toUpperCase();
                document.getElementById('regSelectedName').textContent = emp.name;
                document.getElementById('regSelectedMeta').textContent = `${emp.job_position || '—'} · ${emp.area || '—'}`;
                document.getElementById('regSelectedBioId').textContent = `PIN #${emp.biometric_id}`;
            } else {
                preview.classList.add('hidden');
            }

            if (isStep1) {
                renderRegisterEmployeeList();
            } else if (state.regSelectedEmployee) {
                const emp = state.regSelectedEmployee;
                document.getElementById('regConfirmName').textContent = emp.name;
                document.getElementById('regConfirmBioId').textContent = emp.biometric_id;
                const hrblizVal = document.getElementById('regHrblizIdInput').value.trim();
                document.getElementById('regConfirmHrblizId').textContent = hrblizVal || 'Not set';
                document.getElementById('regConfirmPosition').textContent = emp.job_position || '—';
                document.getElementById('regConfirmArea').textContent = emp.area || '—';
                document.getElementById('regConfirmDevice').textContent = document.getElementById('regDeviceSelect').value || 'Default Registration Terminal';
            }
        }

        async function submitRegisterUser() {
            if (!state.regSelectedEmployee || state.regSubmitting) return;
            const deviceName = document.getElementById('regDeviceSelect').value;
            if (deviceName) localStorage.setItem('deviceName', deviceName);

            state.regSubmitting = true;
            document.getElementById('regSubmitIcon').className = 'fas fa-circle-notch fa-spin';
            document.getElementById('regSubmitLabel').textContent = 'Provisioning...';
            document.getElementById('registerErrorAlert').classList.add('hidden');

            try {
                const emp = state.regSelectedEmployee;
                const rawHrbliz = document.getElementById('regHrblizIdInput').value.trim();
                const payload = {
                    biometric_id: emp.biometric_id,
                    name: emp.name,
                    deviceName,
                };
                if (rawHrbliz !== '') {
                    payload.hrbliz_biometric_id = parseInt(rawHrbliz, 10);
                }
                await apiRequest('/biometrics/register', {
                    method: 'POST',
                    body: JSON.stringify(payload),
                });

                closeModal('registerModal');
                showToast(`User account for ${emp.name} created on ${deviceName || 'terminal'}. Proceeding to remote finger enrollment.`, 'success');
                await loadAllData(false);
                openRemoteEnrollModal(emp, deviceName);
            } catch (err) {
                document.getElementById('registerErrorText').textContent = err.message || 'Failed to register user.';
                document.getElementById('registerErrorAlert').classList.remove('hidden');
            } finally {
                state.regSubmitting = false;
                document.getElementById('regSubmitIcon').className = 'fas fa-check-circle';
                document.getElementById('regSubmitLabel').textContent = 'Confirm & Provision';
            }
        }

        // =========================================================================
        // MODAL 2: REMOTE BIOMETRIC DEVICE ENROLLMENT
        // =========================================================================
        function clearEnrollTimer() {
            if (state.enrollTimer) {
                clearInterval(state.enrollTimer);
                state.enrollTimer = null;
            }
        }

        function getEnrollRegisteredFingerIds() {
            if (!state.enrollEmployee) return [];
            const entry = state.bioLookupMap.get(String(state.enrollEmployee.biometric_id));
            if (!entry) return [];
            return entry.templates.map((t) => getTemplateFingerId(t)).filter((id) => id !== null);
        }

        function openRemoteEnrollModal(employee = null, preferredDevice = '') {
            clearEnrollTimer();
            state.enrollEmployee = employee;
            state.enrollStatus = 'idle';
            state.enrollCountdown = 90;
            state.enrollFingerId = 6;
            state.enrollHand = 'right';

            populateDeviceSelect(document.getElementById('enrollDeviceSelect'), preferredDevice);
            state.enrollDevice = document.getElementById('enrollDeviceSelect').value;

            const searchInput = document.getElementById('enrollEmpSearch');
            searchInput.value = employee ? employee.name : '';
            document.getElementById('enrollEmpDropdown').classList.add('hidden');

            renderRemoteEnrollUI();
            document.getElementById('remoteEnrollModal').classList.remove('hidden');
        }

        function renderRemoteEnrollUI() {
            const regFids = getEnrollRegisteredFingerIds();
            const emp = state.enrollEmployee;

            const empCard = document.getElementById('enrollSelectedEmpCard');
            const clearBtn = document.getElementById('enrollClearEmpBtn');
            if (emp) {
                empCard.classList.remove('hidden');
                clearBtn.classList.remove('hidden');
                document.getElementById('enrollSelectedEmpName').textContent = emp.name;
                document.getElementById('enrollSelectedEmpMeta').textContent = `${emp.job_position || '—'} · ${emp.area || '—'}`;
                document.getElementById('enrollSelectedEmpBioId').textContent = `PIN #${emp.biometric_id}`;
                document.getElementById('enrollSelectedEmpCount').textContent = `${regFids.length} / 10 fingers registered`;
            } else {
                empCard.classList.add('hidden');
                clearBtn.classList.add('hidden');
            }

            // Finger summary
            const fInfo = getFingerInfo(state.enrollFingerId);
            const isReg = regFids.includes(state.enrollFingerId);
            document.getElementById('enrollFingerIdBadge').textContent = `#${state.enrollFingerId}`;
            document.getElementById('enrollFingerNameLabel').textContent = fInfo.name;
            document.getElementById('enrollFingerHandLabel').textContent = `${fInfo.hand} · ${fInfo.role}`;
            const pill = document.getElementById('enrollFingerStatusPill');
            if (isReg) {
                pill.textContent = 'Already Registered (Will Overwrite)';
                pill.className = 'px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300';
            } else {
                pill.textContent = 'Unregistered';
                pill.className = 'px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-300';
            }

            // Hand tabs
            document.querySelectorAll('.enroll-hand-tab').forEach((btn) => {
                const active = btn.dataset.enrollHand === state.enrollHand;
                btn.className = `enroll-hand-tab px-3.5 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer ${
                    active ? 'bg-white dark:bg-slate-900 text-sky-600 dark:text-sky-400 shadow-xs' : 'themed-text-muted hover:text-sky-600'
                }`;
            });

            // Hand SVG
            const svgHost = document.getElementById('enrollHandSvgHost');
            svgHost.innerHTML = buildHandSvg(state.enrollHand, regFids, state.enrollFingerId, 'enroll');
            svgHost.querySelectorAll('.finger-marker').forEach((el) => {
                el.addEventListener('click', () => selectEnrollFinger(parseInt(el.dataset.fingerId, 10)));
            });

            // Quick 0-9 Finger Chips
            const chipsHost = document.getElementById('enrollFingerChips');
            chipsHost.innerHTML = Object.values(FINGER_MAPPING).map((f) => {
                const selected = f.id === state.enrollFingerId;
                const registered = regFids.includes(f.id);
                let cls = 'themed-subcard themed-text-secondary hover:border-sky-400';
                if (selected) cls = 'bg-sky-600 text-white border-sky-600';
                else if (registered) cls = 'bg-emerald-50 text-emerald-800 border-emerald-300 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-700';

                return `<button type="button" data-enroll-chip="${f.id}"
                    class="px-1.5 py-1.5 rounded-lg border text-[10px] font-bold text-center transition cursor-pointer ${cls}">
                    #${f.id} ${f.shortName}
                </button>`;
            }).join('');

            // Status & Action Buttons
            const statusBox = document.getElementById('enrollStatusBox');
            const startBtn = document.getElementById('startRemoteEnrollBtn');
            const pullBtn = document.getElementById('pullCapturedFingerBtn');
            const resetBtn = document.getElementById('resetEnrollBtn');
            const cdBadge = document.getElementById('enrollCountdownBadge');
            const progTrack = document.getElementById('enrollProgressTrack');

            if (state.enrollStatus === 'idle') {
                statusBox.classList.add('hidden');
                startBtn.classList.remove('hidden');
                startBtn.disabled = false;
                document.getElementById('startRemoteEnrollIcon').className = 'fas fa-bolt';
                document.getElementById('startRemoteEnrollLabel').textContent = 'Start Remote Enrollment';
                pullBtn.classList.add('hidden');
                resetBtn.classList.add('hidden');
            } else if (state.enrollStatus === 'sending') {
                statusBox.className = 'p-4 rounded-xl border bg-sky-50 dark:bg-sky-950/40 border-sky-200 dark:border-sky-800 text-sky-800 dark:text-sky-200 text-xs space-y-2';
                document.getElementById('enrollStatusTitle').innerHTML = '<i class="fas fa-circle-notch fa-spin"></i> Sending Enrollment Command...';
                cdBadge.classList.add('hidden');
                progTrack.classList.add('hidden');
                startBtn.disabled = true;
                pullBtn.classList.add('hidden');
                resetBtn.classList.add('hidden');
            } else if (state.enrollStatus === 'waiting_scan') {
                statusBox.className = 'p-4 rounded-xl border bg-amber-50 dark:bg-amber-950/40 border-amber-300 dark:border-amber-800 text-amber-900 dark:text-amber-200 text-xs space-y-2.5';
                document.getElementById('enrollStatusTitle').innerHTML = '<i class="fas fa-hand-pointer"></i> Waiting for 3 Finger Scans on Device';
                cdBadge.classList.remove('hidden');
                cdBadge.textContent = `${state.enrollCountdown}s`;
                progTrack.classList.remove('hidden');
                document.getElementById('enrollProgressBar').style.width = `${Math.max(0, (state.enrollCountdown / 90) * 100)}%`;
                startBtn.classList.add('hidden');
                pullBtn.classList.remove('hidden');
                pullBtn.disabled = false;
                document.getElementById('pullCapturedIcon').className = 'fas fa-cloud-download-alt';
                document.getElementById('pullCapturedLabel').textContent = 'Pull & Save Template';
                resetBtn.classList.remove('hidden');
            } else if (state.enrollStatus === 'pulling') {
                statusBox.className = 'p-4 rounded-xl border bg-sky-50 dark:bg-sky-950/40 border-sky-200 dark:border-sky-800 text-sky-800 dark:text-sky-200 text-xs space-y-2';
                document.getElementById('enrollStatusTitle').innerHTML = '<i class="fas fa-circle-notch fa-spin"></i> Pulling Captured Template...';
                cdBadge.classList.add('hidden');
                progTrack.classList.add('hidden');
                pullBtn.disabled = true;
                document.getElementById('pullCapturedIcon').className = 'fas fa-circle-notch fa-spin';
                document.getElementById('pullCapturedLabel').textContent = 'Pulling...';
            } else if (state.enrollStatus === 'success') {
                statusBox.className = 'p-4 rounded-xl border bg-emerald-50 dark:bg-emerald-950/40 border-emerald-300 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200 text-xs space-y-2';
                document.getElementById('enrollStatusTitle').innerHTML = '<i class="fas fa-check-circle"></i> Finger Successfully Enrolled & Synced!';
                cdBadge.classList.add('hidden');
                progTrack.classList.add('hidden');
                startBtn.classList.remove('hidden');
                startBtn.disabled = false;
                document.getElementById('startRemoteEnrollIcon').className = 'fas fa-bolt';
                document.getElementById('startRemoteEnrollLabel').textContent = 'Enroll Another Finger';
                pullBtn.classList.add('hidden');
                resetBtn.classList.add('hidden');
            } else if (state.enrollStatus === 'error') {
                statusBox.className = 'p-4 rounded-xl border bg-rose-50 dark:bg-rose-950/40 border-rose-300 dark:border-rose-800 text-rose-800 dark:text-rose-200 text-xs space-y-2';
                document.getElementById('enrollStatusTitle').innerHTML = '<i class="fas fa-exclamation-triangle"></i> Enrollment Error';
                cdBadge.classList.add('hidden');
                progTrack.classList.add('hidden');
                startBtn.classList.remove('hidden');
                startBtn.disabled = false;
                pullBtn.classList.add('hidden');
                resetBtn.classList.remove('hidden');
            }
        }

        function selectEnrollFinger(fid) {
            state.enrollFingerId = fid;
            state.enrollHand = fid <= 4 ? 'left' : 'right';
            renderRemoteEnrollUI();
        }

        async function handleStartRemoteEnrollment() {
            if (!state.enrollEmployee) {
                showToast('Please select an employee first.', 'error');
                return;
            }
            const deviceName = document.getElementById('enrollDeviceSelect').value;
            if (!deviceName) {
                showToast('Please select a target registration terminal.', 'error');
                return;
            }
            localStorage.setItem('deviceName', deviceName);
            state.enrollDevice = deviceName;

            state.enrollStatus = 'sending';
            document.getElementById('enrollStatusMessage').textContent = `Sending enrollment command to ${deviceName}...`;
            renderRemoteEnrollUI();

            try {
                const res = await apiRequest('/biometrics/start-enrollment', {
                    method: 'POST',
                    body: JSON.stringify({
                        biometric_id: state.enrollEmployee.biometric_id,
                        finger_id: state.enrollFingerId,
                        deviceName,
                        name: state.enrollEmployee.name,
                    }),
                });

                const fInfo = getFingerInfo(state.enrollFingerId);
                state.enrollStatus = 'waiting_scan';
                state.enrollCountdown = 90;
                document.getElementById('enrollStatusMessage').textContent =
                    `Command received by ${deviceName}! Instruct ${state.enrollEmployee.name} to place their ${fInfo.name} on the sensor 3 times, then click "Pull & Save Template".`;
                showToast(res.message || `Remote enrollment active on ${deviceName}!`, 'success');
                renderRemoteEnrollUI();

                clearEnrollTimer();
                state.enrollTimer = setInterval(() => {
                    state.enrollCountdown -= 1;
                    if (state.enrollCountdown <= 0) {
                        clearEnrollTimer();
                        state.enrollStatus = 'idle';
                        showToast('Remote enrollment session timed out (90s).', 'warning');
                    }
                    renderRemoteEnrollUI();
                }, 1000);
            } catch (err) {
                state.enrollStatus = 'error';
                document.getElementById('enrollStatusMessage').textContent = err.message || 'Failed to start remote enrollment.';
                showToast(err.message || 'Device communication error.', 'error');
                renderRemoteEnrollUI();
            }
        }

        async function handlePullCapturedFinger() {
            if (!state.enrollEmployee || !state.enrollDevice) return;
            clearEnrollTimer();
            state.enrollStatus = 'pulling';
            document.getElementById('enrollStatusMessage').textContent = `Pulling captured template from ${state.enrollDevice} and saving to database...`;
            renderRemoteEnrollUI();

            try {
                const res = await apiRequest('/biometrics/pull-registering', {
                    method: 'POST',
                    body: JSON.stringify({
                        biometricIDs: [state.enrollEmployee.biometric_id],
                        deviceName: state.enrollDevice,
                        finger_id: state.enrollFingerId,
                    }),
                });

                const fetched = res?.stats?.successful_fetches ?? 0;
                if (fetched > 0) {
                    state.enrollStatus = 'success';
                    document.getElementById('enrollStatusMessage').textContent =
                        `Finger #${state.enrollFingerId} for ${state.enrollEmployee.name} successfully saved and synchronized!`;
                    showToast(`Finger #${state.enrollFingerId} for ${state.enrollEmployee.name} successfully registered and synchronized!`, 'success');
                    await loadAllData(false);
                } else {
                    state.enrollStatus = 'waiting_scan';
                    document.getElementById('enrollStatusMessage').textContent =
                        res.message || 'Template not found on device yet. Ensure the employee completed all 3 scans and click Pull again.';
                    showToast('Template not found on device yet. Please retry after 3 scans.', 'warning');
                }
                renderRemoteEnrollUI();
            } catch (err) {
                state.enrollStatus = 'waiting_scan';
                document.getElementById('enrollStatusMessage').textContent = err.message || 'Could not pull template from device.';
                showToast(err.message || 'Pull failed.', 'error');
                renderRemoteEnrollUI();
            }
        }

        // =========================================================================
        // MODAL 3: VIEW BIOMETRIC TEMPLATES
        // =========================================================================
        async function openViewTemplatesModal(employee) {
            state.viewEmployee = employee;
            state.viewShowRawTemplate = false;
            state.viewConfirmDeleteFid = null;
            state.viewDeleting = false;

            const cachedEntry = state.bioLookupMap.get(String(employee.biometric_id));
            state.viewBioRecord = cachedEntry?.record || null;
            state.viewTemplates = cachedEntry?.templates || [];

            const firstFid = state.viewTemplates.length > 0 ? getTemplateFingerId(state.viewTemplates[0]) : 6;
            state.viewSelectedFingerId = firstFid !== null ? firstFid : 6;
            state.viewHand = state.viewSelectedFingerId <= 4 ? 'left' : 'right';

            document.getElementById('viewEmpName').textContent = employee.name || 'Employee';
            document.getElementById('viewEmpMeta').textContent =
                `Biometric ID: ${employee.biometric_id} · ${employee.job_position || '—'} · ${employee.area || '—'}`;
            document.getElementById('viewEmpAdminBadge').classList.toggle('hidden', !cachedEntry?.isAdmin);

            renderViewTemplatesUI();
            document.getElementById('viewTemplatesModal').classList.remove('hidden');

            // Fetch full record (including Base64 template strings) on-demand
            document.getElementById('viewLoadingBanner').classList.remove('hidden');
            try {
                const res = await apiRequest(`/biometrics/record/${encodeURIComponent(employee.biometric_id)}`);
                if (res.data) {
                    state.viewBioRecord = res.data;
                    state.viewTemplates = parseBiometricTemplates(res.data.biometric);
                    renderViewTemplatesUI();
                }
            } catch (err) {
                showToast(err.message || 'Could not load full template details.', 'warning');
            } finally {
                document.getElementById('viewLoadingBanner').classList.add('hidden');
            }
        }

        function renderViewTemplatesUI() {
            const tmplMap = {};
            state.viewTemplates.forEach((t) => {
                const fid = getTemplateFingerId(t);
                if (fid !== null) tmplMap[fid] = t;
            });
            const regFids = Object.keys(tmplMap).map((k) => parseInt(k, 10));

            document.getElementById('viewTotalFingersBadge').textContent = `${regFids.length} / 10 Registered`;

            // Hand tabs
            document.querySelectorAll('.view-hand-tab').forEach((btn) => {
                const active = btn.dataset.viewHand === state.viewHand;
                btn.className = `view-hand-tab px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer ${
                    active ? 'bg-white dark:bg-slate-900 text-sky-600 dark:text-sky-400 shadow-xs' : 'themed-text-muted hover:text-sky-600'
                }`;
            });

            // Hand SVG
            const svgHost = document.getElementById('viewHandSvgHost');
            svgHost.innerHTML = buildHandSvg(state.viewHand, regFids, state.viewSelectedFingerId, 'view');
            svgHost.querySelectorAll('.finger-marker').forEach((el) => {
                el.addEventListener('click', () => {
                    const fid = parseInt(el.dataset.fingerId, 10);
                    state.viewSelectedFingerId = fid;
                    state.viewHand = fid <= 4 ? 'left' : 'right';
                    state.viewConfirmDeleteFid = null;
                    renderViewTemplatesUI();
                });
            });

            // Finger chips
            const chipsHost = document.getElementById('viewFingerChips');
            chipsHost.innerHTML = Object.values(FINGER_MAPPING).map((f) => {
                const selected = f.id === state.viewSelectedFingerId;
                const registered = regFids.includes(f.id);
                let cls = 'themed-subcard themed-text-secondary hover:border-sky-400';
                if (selected) cls = 'bg-sky-600 text-white border-sky-600';
                else if (registered) cls = 'bg-emerald-50 text-emerald-800 border-emerald-300 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-700';

                return `<button type="button" data-view-chip="${f.id}"
                    class="px-1.5 py-1.5 rounded-lg border text-[10px] font-bold text-center transition cursor-pointer ${cls}">
                    #${f.id} ${f.shortName}
                </button>`;
            }).join('');

            // Selected Finger Detail Card
            const selInfo = getFingerInfo(state.viewSelectedFingerId);
            const selTmpl = tmplMap[state.viewSelectedFingerId] || null;
            const detailCard = document.getElementById('viewFingerDetailCard');

            if (selTmpl) {
                const rawStr = selTmpl.Template || selTmpl.TMP || '';
                const size = selTmpl.Size || rawStr.length || '—';
                const valid = String(selTmpl.Valid ?? '1') === '1' ? 'Valid' : 'Invalid';
                const confirming = state.viewConfirmDeleteFid === state.viewSelectedFingerId;

                detailCard.innerHTML = `
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-emerald-600 text-white font-extrabold text-sm flex items-center justify-center">#${selInfo.id}</div>
                            <div>
                                <div class="text-sm font-bold themed-text-primary">${escapeHtml(selInfo.name)}</div>
                                <div class="text-xs themed-text-muted">${escapeHtml(selInfo.hand)} · ${escapeHtml(selInfo.role)}</div>
                            </div>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
                            <i class="fas fa-check-circle mr-1"></i> Registered
                        </span>
                    </div>

                    <div class="grid grid-cols-3 gap-2 pt-2 text-xs">
                        <div class="p-2.5 rounded-lg themed-card">
                            <div class="text-[10px] themed-text-muted">Finger ID</div>
                            <div class="font-bold themed-text-primary mt-0.5">#${selInfo.id}</div>
                        </div>
                        <div class="p-2.5 rounded-lg themed-card">
                            <div class="text-[10px] themed-text-muted">Template Size</div>
                            <div class="font-bold themed-text-primary mt-0.5">${escapeHtml(size)} bytes</div>
                        </div>
                        <div class="p-2.5 rounded-lg themed-card">
                            <div class="text-[10px] themed-text-muted">Status</div>
                            <div class="font-bold text-emerald-600 dark:text-emerald-400 mt-0.5">${escapeHtml(valid)}</div>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        <button id="toggleRawTemplateBtn" type="button"
                            class="px-3 py-1.5 rounded-lg text-xs font-semibold border themed-border themed-text-secondary hover:bg-slate-200/50 dark:hover:bg-slate-700/50 transition cursor-pointer">
                            <i class="fas fa-code mr-1"></i> ${state.viewShowRawTemplate ? 'Hide' : 'Inspect'} Raw Template
                        </button>
                        ${rawStr ? `
                            <button id="copyRawTemplateBtn" type="button"
                                class="px-3 py-1.5 rounded-lg text-xs font-semibold border border-sky-300 text-sky-700 dark:border-sky-700 dark:text-sky-300 hover:bg-sky-50 dark:hover:bg-sky-950/50 transition cursor-pointer">
                                <i class="far fa-copy mr-1"></i> Copy Base64
                            </button>` : ''}
                        <button id="deleteFingerTriggerBtn" type="button"
                            class="ml-auto px-3 py-1.5 rounded-lg text-xs font-bold bg-rose-50 text-rose-700 border border-rose-200 hover:bg-rose-100 dark:bg-rose-950/50 dark:text-rose-300 dark:border-rose-800 transition cursor-pointer">
                            <i class="fas fa-trash-alt mr-1"></i> Delete Finger
                        </button>
                    </div>

                    ${confirming ? `
                        <div class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/60 border border-rose-300 dark:border-rose-800 text-xs flex flex-wrap items-center justify-between gap-2">
                            <span class="text-rose-800 dark:text-rose-200 font-semibold">
                                Delete <strong>#${selInfo.id} ${escapeHtml(selInfo.name)}</strong> from DB & all devices?
                            </span>
                            <div class="flex items-center gap-2">
                                <button id="cancelDeleteFingerBtn" type="button" class="px-2.5 py-1 rounded-lg border themed-border themed-text-secondary font-semibold">Cancel</button>
                                <button id="confirmDeleteFingerBtn" type="button" ${state.viewDeleting ? 'disabled' : ''}
                                    class="px-3 py-1 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-bold cursor-pointer">
                                    ${state.viewDeleting ? '<i class="fas fa-circle-notch fa-spin mr-1"></i> Deleting...' : 'Yes, Delete'}
                                </button>
                            </div>
                        </div>` : ''}

                    ${state.viewShowRawTemplate ? `
                        <pre class="p-3 rounded-xl bg-slate-950 text-emerald-300 text-[10px] font-mono overflow-x-auto max-h-36 break-all whitespace-pre-wrap">${escapeHtml(rawStr || JSON.stringify(selTmpl, null, 2))}</pre>
                    ` : ''}
                `;

                document.getElementById('toggleRawTemplateBtn')?.addEventListener('click', () => {
                    state.viewShowRawTemplate = !state.viewShowRawTemplate;
                    renderViewTemplatesUI();
                });
                document.getElementById('copyRawTemplateBtn')?.addEventListener('click', async () => {
                    try {
                        await navigator.clipboard.writeText(rawStr);
                        showToast('Template copied to clipboard.', 'success');
                    } catch {
                        showToast('Unable to access clipboard.', 'error');
                    }
                });
                document.getElementById('deleteFingerTriggerBtn')?.addEventListener('click', () => {
                    state.viewConfirmDeleteFid = selInfo.id;
                    renderViewTemplatesUI();
                });
                document.getElementById('cancelDeleteFingerBtn')?.addEventListener('click', () => {
                    state.viewConfirmDeleteFid = null;
                    renderViewTemplatesUI();
                });
                document.getElementById('confirmDeleteFingerBtn')?.addEventListener('click', () => {
                    handleDeleteSingleFinger(selInfo.id);
                });
            } else {
                detailCard.innerHTML = `
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-slate-200 dark:bg-slate-800 themed-text-muted font-extrabold text-sm flex items-center justify-center">#${selInfo.id}</div>
                            <div>
                                <div class="text-sm font-bold themed-text-primary">${escapeHtml(selInfo.name)}</div>
                                <div class="text-xs themed-text-muted">${escapeHtml(selInfo.hand)} · Not yet registered</div>
                            </div>
                        </div>
                        <button id="enrollThisEmptyFingerBtn" type="button"
                            class="px-3 py-1.5 rounded-lg text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white transition cursor-pointer">
                            <i class="fas fa-wifi mr-1"></i> Enroll This Finger
                        </button>
                    </div>
                `;
                document.getElementById('enrollThisEmptyFingerBtn')?.addEventListener('click', () => {
                    const emp = state.viewEmployee;
                    const fid = selInfo.id;
                    closeModal('viewTemplatesModal');
                    openRemoteEnrollModal(emp);
                    selectEnrollFinger(fid);
                });
            }

            // Registered list
            const listHost = document.getElementById('viewRegisteredList');
            if (regFids.length === 0) {
                listHost.innerHTML = `<div class="p-4 rounded-xl themed-subcard text-xs themed-text-muted text-center">No fingerprint templates registered for this employee yet.</div>`;
            } else {
                listHost.innerHTML = regFids.sort((a, b) => a - b).map((fid) => {
                    const f = getFingerInfo(fid);
                    const t = tmplMap[fid];
                    const active = fid === state.viewSelectedFingerId;
                    return `
                        <button type="button" data-view-list-fid="${fid}"
                            class="w-full px-3.5 py-2.5 rounded-xl border text-left flex items-center justify-between gap-2 transition cursor-pointer ${
                                active
                                    ? 'bg-sky-50 border-sky-300 dark:bg-sky-950/50 dark:border-sky-700'
                                    : 'themed-card themed-border hover:bg-slate-50 dark:hover:bg-slate-800/60'
                            }">
                            <div class="flex items-center gap-2.5">
                                <span class="w-7 h-7 rounded-lg bg-emerald-100 dark:bg-emerald-950 text-emerald-700 dark:text-emerald-300 font-bold text-xs flex items-center justify-center">#${fid}</span>
                                <div>
                                    <div class="text-xs font-bold themed-text-primary">${escapeHtml(f.name)}</div>
                                    <div class="text-[10px] themed-text-muted">${escapeHtml(f.hand)} · Size: ${escapeHtml(t.Size || '—')} bytes</div>
                                </div>
                            </div>
                            <i class="fas fa-chevron-right text-[10px] themed-text-muted"></i>
                        </button>`;
                }).join('');
            }
        }

        async function handleDeleteSingleFinger(fingerId) {
            if (!state.viewEmployee || state.viewDeleting) return;
            state.viewDeleting = true;
            renderViewTemplatesUI();

            try {
                const res = await apiRequest('/biometrics/delete-finger', {
                    method: 'POST',
                    body: JSON.stringify({
                        biometric_id: state.viewEmployee.biometric_id,
                        finger_id: fingerId,
                    }),
                });
                state.viewTemplates = state.viewTemplates.filter((t) => getTemplateFingerId(t) !== fingerId);
                state.viewConfirmDeleteFid = null;
                showToast(res.message || `Finger #${fingerId} deleted.`, 'success');
                renderViewTemplatesUI();
                await loadAllData(false);
            } catch (err) {
                showToast(err.message || 'Failed to delete finger template.', 'error');
            } finally {
                state.viewDeleting = false;
                renderViewTemplatesUI();
            }
        }

        // =========================================================================
        // MODAL 4: ADD / MODIFY HRBLIZ BIOMETRIC ID
        // =========================================================================
        function openHrblizIdModal(employee) {
            state.hrblizEmployee = employee;
            state.hrblizSubmitting = false;

            const entry = state.bioLookupMap.get(String(employee.biometric_id));
            const currentHrbliz = entry?.hrblizId ?? null;

            document.getElementById('hrblizEmpName').textContent = employee.name || 'Employee';
            document.getElementById('hrblizEmpBioId').textContent = `PIN #${employee.biometric_id}`;
            document.getElementById('hrblizEmpMeta').textContent = `${employee.job_position || '—'} · ${employee.area || '—'}`;
            document.getElementById('hrblizIdInput').value = currentHrbliz !== null ? String(currentHrbliz) : '';
            document.getElementById('hrblizErrorAlert').classList.add('hidden');
            document.getElementById('clearHrblizIdBtn').classList.toggle('hidden', currentHrbliz === null);

            document.getElementById('hrblizIdModal').classList.remove('hidden');
            setTimeout(() => document.getElementById('hrblizIdInput').focus(), 60);
        }

        async function saveHrblizBiometricId(hrblizValue) {
            if (!state.hrblizEmployee || state.hrblizSubmitting) return;

            state.hrblizSubmitting = true;
            document.getElementById('hrblizErrorAlert').classList.add('hidden');
            document.getElementById('saveHrblizIdBtn').disabled = true;
            document.getElementById('saveHrblizIdIcon').className = 'fas fa-circle-notch fa-spin';
            document.getElementById('saveHrblizIdLabel').textContent = 'Saving...';

            try {
                const res = await apiRequest('/biometrics/hrbliz/update', {
                    method: 'POST',
                    body: JSON.stringify({
                        biometric_id: state.hrblizEmployee.biometric_id,
                        hrbliz_biometric_id: hrblizValue,
                    }),
                });

                closeModal('hrblizIdModal');
                showToast(res.message || 'HRBLIZ Biometric ID updated successfully.', 'success');
                await loadAllData(false);
            } catch (err) {
                document.getElementById('hrblizErrorText').textContent = err.message || 'Failed to update HRBLIZ Biometric ID.';
                document.getElementById('hrblizErrorAlert').classList.remove('hidden');
            } finally {
                state.hrblizSubmitting = false;
                document.getElementById('saveHrblizIdBtn').disabled = false;
                document.getElementById('saveHrblizIdIcon').className = 'fas fa-save';
                document.getElementById('saveHrblizIdLabel').textContent = 'Save HRBLIZ ID';
            }
        }

        // =========================================================================
        // MODAL CLOSE HELPER
        // =========================================================================
        function closeModal(modalId) {
            if (modalId === 'remoteEnrollModal') clearEnrollTimer();
            document.getElementById(modalId)?.classList.add('hidden');
        }

        // =========================================================================
        // EVENT WIRING
        // =========================================================================
        function bindEvents() {
            // Theme toggle
            const syncThemeIcon = () => {
                const isDark = document.documentElement.classList.contains('dark');
                const icon = document.getElementById('themeToggleIcon');
                if (icon) icon.className = isDark ? 'fas fa-sun text-amber-400 text-sm' : 'fas fa-moon text-sm';
            };
            syncThemeIcon();

            document.getElementById('themeToggleBtn')?.addEventListener('click', () => {
                const isDark = document.documentElement.classList.toggle('dark');
                document.documentElement.classList.toggle('light', !isDark);
                localStorage.setItem('deviceTheme', isDark ? 'dark' : 'light');
                syncThemeIcon();
            });

            document.getElementById('fullscreenBtn')?.addEventListener('click', () => {
                if (!document.fullscreenElement) {
                    document.documentElement.requestFullscreen?.();
                } else {
                    document.exitFullscreen?.();
                }
            });

            // Top buttons
            document.getElementById('openRemoteEnrollTopBtn').addEventListener('click', () => openRemoteEnrollModal(null));
            document.getElementById('openRegisterModalBtn').addEventListener('click', () => openRegisterModal());
            document.getElementById('refreshDataBtn').addEventListener('click', () => loadAllData(true, true));

            // Search & Date filter (debounced for large employee lists)
            const searchInput = document.getElementById('searchInput');
            const clearSearchBtn = document.getElementById('clearSearchBtn');
            searchInput.addEventListener('input', (e) => {
                state.search = e.target.value;
                state.page = 1;
                clearSearchBtn.classList.toggle('hidden', !state.search);
                if (state.searchDebounceTimer) clearTimeout(state.searchDebounceTimer);
                state.searchDebounceTimer = setTimeout(() => {
                    applyFiltersAndRender();
                }, 150);
            });
            clearSearchBtn.addEventListener('click', () => {
                if (state.searchDebounceTimer) clearTimeout(state.searchDebounceTimer);
                searchInput.value = '';
                state.search = '';
                state.page = 1;
                clearSearchBtn.classList.add('hidden');
                applyFiltersAndRender();
            });

            const filterDateInput = document.getElementById('filterDateInput');
            const clearDateBtn = document.getElementById('clearDateBtn');
            filterDateInput.addEventListener('change', (e) => {
                state.filterDate = e.target.value;
                state.page = 1;
                clearDateBtn.classList.toggle('hidden', !state.filterDate);
                applyFiltersAndRender();
            });
            clearDateBtn.addEventListener('click', () => {
                filterDateInput.value = '';
                state.filterDate = '';
                state.page = 1;
                clearDateBtn.classList.add('hidden');
                applyFiltersAndRender();
            });

            const filterUpdatedDateInput = document.getElementById('filterUpdatedDateInput');
            const filterUpdatedTimeInput = document.getElementById('filterUpdatedTimeInput');
            const clearUpdatedDateBtn = document.getElementById('clearUpdatedDateBtn');
            const syncUpdatedClearBtn = () => {
                clearUpdatedDateBtn.classList.toggle('hidden', !state.filterUpdatedDate && !state.filterUpdatedTime);
            };
            filterUpdatedDateInput.addEventListener('change', (e) => {
                state.filterUpdatedDate = e.target.value;
                state.page = 1;
                syncUpdatedClearBtn();
                applyFiltersAndRender();
            });
            filterUpdatedTimeInput.addEventListener('change', (e) => {
                state.filterUpdatedTime = e.target.value;
                state.page = 1;
                syncUpdatedClearBtn();
                applyFiltersAndRender();
            });
            clearUpdatedDateBtn.addEventListener('click', () => {
                filterUpdatedDateInput.value = '';
                filterUpdatedTimeInput.value = '';
                state.filterUpdatedDate = '';
                state.filterUpdatedTime = '';
                state.page = 1;
                syncUpdatedClearBtn();
                applyFiltersAndRender();
            });

            const sortBySelect = document.getElementById('sortBySelect');
            const setSortBy = (value) => {
                state.sortBy = value;
                if (sortBySelect) sortBySelect.value = value;
                state.page = 1;
                applyFiltersAndRender();
            };
            sortBySelect?.addEventListener('change', (e) => {
                setSortBy(e.target.value);
            });
            document.getElementById('sortRegisteredHeaderBtn')?.addEventListener('click', () => {
                setSortBy(state.sortBy === 'registered_desc' ? 'registered_asc' : 'registered_desc');
            });
            document.getElementById('sortUpdatedHeaderBtn')?.addEventListener('click', () => {
                setSortBy(state.sortBy === 'updated_desc' ? 'updated_asc' : 'updated_desc');
            });

            // Advance Options & Selection Scope menus
            const advBtn = document.getElementById('advanceOptionsBtn');
            const advMenu = document.getElementById('advanceOptionsMenu');
            const selectAllMenuBtn = document.getElementById('selectAllMenuBtn');
            const selectAllMenu = document.getElementById('selectAllMenu');

            const closeSelectAllMenu = () => {
                selectAllMenu?.classList.add('hidden');
                selectAllMenuBtn?.setAttribute('aria-expanded', 'false');
            };

            advBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                closeSelectAllMenu();
                if (!advBtn.disabled) advMenu.classList.toggle('hidden');
            });

            selectAllMenuBtn?.addEventListener('click', (e) => {
                e.stopPropagation();
                advMenu.classList.add('hidden');
                const isHidden = selectAllMenu.classList.contains('hidden');
                if (isHidden) {
                    updateSelectionUI();
                    const rect = selectAllMenuBtn.getBoundingClientRect();
                    selectAllMenu.style.top = `${rect.bottom + 6}px`;
                    selectAllMenu.style.left = `${Math.max(8, rect.left - 18)}px`;
                    selectAllMenu.classList.remove('hidden');
                    selectAllMenuBtn.setAttribute('aria-expanded', 'true');
                } else {
                    closeSelectAllMenu();
                }
            });

            selectAllMenu?.querySelectorAll('[data-select-scope]').forEach((item) => {
                item.addEventListener('click', () => {
                    const scope = item.dataset.selectScope;
                    closeSelectAllMenu();
                    if (scope === 'page') selectCurrentPage();
                    else if (scope === 'filtered') selectAllFiltered();
                    else if (scope === 'all') selectAllEmployees();
                    else if (scope === 'clear') clearSelection();
                });
            });

            document.addEventListener('click', (e) => {
                if (!advMenu.contains(e.target) && e.target !== advBtn) {
                    advMenu.classList.add('hidden');
                }
                if (selectAllMenu && !selectAllMenu.contains(e.target) && !selectAllMenuBtn.contains(e.target)) {
                    closeSelectAllMenu();
                }
            });
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') {
                    advMenu.classList.add('hidden');
                    closeSelectAllMenu();
                }
            });
            window.addEventListener('scroll', closeSelectAllMenu, true);

            advMenu.querySelectorAll('[data-bulk-action]').forEach((item) => {
                item.addEventListener('click', () => runBulkAction(item.dataset.bulkAction));
            });

            // Selection banner & toolbar clear/select-all buttons
            document.getElementById('clearSelectionBtn')?.addEventListener('click', clearSelection);
            document.getElementById('bannerClearSelectionBtn')?.addEventListener('click', clearSelection);
            document.getElementById('selectAllFilteredBtn')?.addEventListener('click', selectAllFiltered);
            document.getElementById('selectAllEmployeesBtn')?.addEventListener('click', selectAllEmployees);

            // Table delegation (checkboxes & action buttons)
            document.getElementById('selectAllCheckbox').addEventListener('change', (e) => {
                const pageRows = getCurrentPageRows();
                if (e.target.checked) {
                    pageRows.forEach((r) => state.selectedRowIds.add(String(r.id)));
                } else {
                    const allRegisteredSelected =
                        state.registeredEmployees.length > 0 &&
                        state.selectedRowIds.size === state.registeredEmployees.length;
                    const allFilteredSelected =
                        state.filteredRows.length > 0 &&
                        state.filteredRows.every((r) => state.selectedRowIds.has(String(r.id)));

                    if (allRegisteredSelected) {
                        state.selectedRowIds.clear();
                    } else if (allFilteredSelected) {
                        state.filteredRows.forEach((r) => state.selectedRowIds.delete(String(r.id)));
                    } else {
                        pageRows.forEach((r) => state.selectedRowIds.delete(String(r.id)));
                    }
                }
                renderTable();
                updateSelectionUI();
            });

            document.getElementById('biometricsTableBody').addEventListener('click', (e) => {
                const cb = e.target.closest('[data-row-checkbox]');
                if (cb) {
                    const id = String(cb.dataset.rowCheckbox);
                    if (cb.checked) state.selectedRowIds.add(id);
                    else state.selectedRowIds.delete(id);
                    renderTable();
                    updateSelectionUI();
                    return;
                }

                const actionBtn = e.target.closest('[data-action]');
                if (actionBtn) {
                    const empId = String(actionBtn.dataset.empId);
                    const emp = state.registeredEmployees.find((x) => String(x.id) === empId);
                    if (!emp) return;
                    if (actionBtn.dataset.action === 'view-templates') openViewTemplatesModal(emp);
                    if (actionBtn.dataset.action === 'remote-enroll') openRemoteEnrollModal(emp);
                    if (actionBtn.dataset.action === 'edit-hrbliz') openHrblizIdModal(emp);
                }
            });

            // Pagination
            document.getElementById('prevPageBtn').addEventListener('click', () => {
                if (state.page > 1) { state.page -= 1; renderTable(); }
            });
            document.getElementById('nextPageBtn').addEventListener('click', () => {
                const totalPages = Math.max(1, Math.ceil(state.filteredRows.length / state.rowsPerPage));
                if (state.page < totalPages) { state.page += 1; renderTable(); }
            });
            document.getElementById('pageNumbersContainer').addEventListener('click', (e) => {
                const btn = e.target.closest('[data-page-num]');
                if (btn) {
                    state.page = parseInt(btn.dataset.pageNum, 10);
                    renderTable();
                }
            });
            document.getElementById('rowsPerPageSelect').addEventListener('change', (e) => {
                state.rowsPerPage = parseInt(e.target.value, 10) || 10;
                state.page = 1;
                renderTable();
            });

            // Modal close buttons & backdrop clicks
            document.querySelectorAll('[data-close-modal]').forEach((btn) => {
                btn.addEventListener('click', () => closeModal(btn.dataset.closeModal));
            });
            ['registerModal', 'remoteEnrollModal', 'viewTemplatesModal', 'hrblizIdModal'].forEach((id) => {
                document.getElementById(id).addEventListener('click', (e) => {
                    if (e.target.id === id) closeModal(id);
                });
            });

            // HRBLIZ Biometric ID Modal events
            document.getElementById('hrblizIdForm').addEventListener('submit', (e) => {
                e.preventDefault();
                const raw = document.getElementById('hrblizIdInput').value.trim();
                const parsed = raw === '' ? null : parseInt(raw, 10);
                if (raw !== '' && (isNaN(parsed) || parsed < 1)) {
                    document.getElementById('hrblizErrorText').textContent = 'Please enter a valid positive numeric HRBLIZ Biometric ID.';
                    document.getElementById('hrblizErrorAlert').classList.remove('hidden');
                    return;
                }
                saveHrblizBiometricId(parsed);
            });
            document.getElementById('clearHrblizIdBtn').addEventListener('click', () => {
                saveHrblizBiometricId(null);
            });

            // Register Modal events
            document.getElementById('regEmployeeSearch').addEventListener('input', (e) => {
                state.regSearch = e.target.value;
                renderRegisterEmployeeList();
            });
            document.getElementById('regEmployeeDropdown').addEventListener('click', (e) => {
                const btn = e.target.closest('[data-reg-pick-id]');
                if (!btn) return;
                const picked = state.unregisteredEmployees.find((x) => String(x.id) === String(btn.dataset.regPickId));
                if (picked) {
                    state.regSelectedEmployee = picked;
                    document.getElementById('registerErrorAlert').classList.add('hidden');
                    renderRegisterModalState();
                }
            });
            document.getElementById('regNextBtn').addEventListener('click', () => {
                if (!state.regSelectedEmployee) {
                    document.getElementById('registerErrorText').textContent = 'Please select an employee to continue.';
                    document.getElementById('registerErrorAlert').classList.remove('hidden');
                    return;
                }
                if (!document.getElementById('regDeviceSelect').value) {
                    document.getElementById('registerErrorText').textContent = 'Please select a target registration terminal.';
                    document.getElementById('registerErrorAlert').classList.remove('hidden');
                    return;
                }
                document.getElementById('registerErrorAlert').classList.add('hidden');
                state.regStep = 2;
                renderRegisterModalState();
            });
            document.getElementById('regBackBtn').addEventListener('click', () => {
                state.regStep = 1;
                document.getElementById('registerErrorAlert').classList.add('hidden');
                renderRegisterModalState();
            });
            document.getElementById('regSubmitBtn').addEventListener('click', submitRegisterUser);

            // Remote Enrollment Modal events
            const enrollSearch = document.getElementById('enrollEmpSearch');
            const enrollDropdown = document.getElementById('enrollEmpDropdown');
            const renderEnrollEmpMatches = () => {
                const q = enrollSearch.value.trim().toLowerCase();
                const matches = state.allEmployees.filter((emp) => {
                    if (emp.biometric_id == null) return false;
                    if (!q) return true;
                    return (
                        (emp.name && emp.name.toLowerCase().includes(q)) ||
                        String(emp.biometric_id).toLowerCase().includes(q)
                    );
                }).slice(0, 40);

                if (matches.length === 0) {
                    enrollDropdown.innerHTML = `<div class="p-3 text-xs themed-text-muted text-center">No matching employees found.</div>`;
                } else {
                    enrollDropdown.innerHTML = matches.map((emp) => `
                        <button type="button" data-enroll-pick-id="${escapeHtml(emp.id)}"
                            class="w-full px-3 py-2 text-left flex items-center justify-between gap-2 hover:bg-sky-50 dark:hover:bg-sky-950/40 transition cursor-pointer">
                            <div class="min-w-0">
                                <div class="text-xs font-bold themed-text-primary truncate">${escapeHtml(emp.name)}</div>
                                <div class="text-[10px] themed-text-muted truncate">${escapeHtml(emp.job_position || '—')} · ${escapeHtml(emp.area || '—')}</div>
                            </div>
                            <span class="px-2 py-0.5 rounded text-[10px] font-mono font-bold bg-slate-100 dark:bg-slate-800 themed-text-secondary shrink-0">
                                #${escapeHtml(emp.biometric_id)}
                            </span>
                        </button>`).join('');
                }
                enrollDropdown.classList.remove('hidden');
            };

            enrollSearch.addEventListener('focus', renderEnrollEmpMatches);
            enrollSearch.addEventListener('input', renderEnrollEmpMatches);
            enrollDropdown.addEventListener('click', (e) => {
                const btn = e.target.closest('[data-enroll-pick-id]');
                if (!btn) return;
                const picked = state.allEmployees.find((x) => String(x.id) === String(btn.dataset.enrollPickId));
                if (picked) {
                    state.enrollEmployee = picked;
                    enrollSearch.value = picked.name;
                    enrollDropdown.classList.add('hidden');
                    renderRemoteEnrollUI();
                }
            });
            document.getElementById('enrollClearEmpBtn').addEventListener('click', () => {
                state.enrollEmployee = null;
                enrollSearch.value = '';
                renderRemoteEnrollUI();
            });
            document.getElementById('enrollDeviceSelect').addEventListener('change', (e) => {
                state.enrollDevice = e.target.value;
                localStorage.setItem('deviceName', state.enrollDevice);
            });
            document.querySelectorAll('.enroll-hand-tab').forEach((btn) => {
                btn.addEventListener('click', () => {
                    state.enrollHand = btn.dataset.enrollHand;
                    renderRemoteEnrollUI();
                });
            });
            document.getElementById('enrollFingerChips').addEventListener('click', (e) => {
                const btn = e.target.closest('[data-enroll-chip]');
                if (btn) selectEnrollFinger(parseInt(btn.dataset.enrollChip, 10));
            });
            document.getElementById('startRemoteEnrollBtn').addEventListener('click', handleStartRemoteEnrollment);
            document.getElementById('pullCapturedFingerBtn').addEventListener('click', handlePullCapturedFinger);
            document.getElementById('resetEnrollBtn').addEventListener('click', () => {
                clearEnrollTimer();
                state.enrollStatus = 'idle';
                state.enrollCountdown = 90;
                renderRemoteEnrollUI();
            });

            // View Templates Modal events
            document.querySelectorAll('.view-hand-tab').forEach((btn) => {
                btn.addEventListener('click', () => {
                    state.viewHand = btn.dataset.viewHand;
                    renderViewTemplatesUI();
                });
            });
            document.getElementById('viewFingerChips').addEventListener('click', (e) => {
                const btn = e.target.closest('[data-view-chip]');
                if (btn) {
                    const fid = parseInt(btn.dataset.viewChip, 10);
                    state.viewSelectedFingerId = fid;
                    state.viewHand = fid <= 4 ? 'left' : 'right';
                    state.viewConfirmDeleteFid = null;
                    renderViewTemplatesUI();
                }
            });
            document.getElementById('viewRegisteredList').addEventListener('click', (e) => {
                const btn = e.target.closest('[data-view-list-fid]');
                if (btn) {
                    const fid = parseInt(btn.dataset.viewListFid, 10);
                    state.viewSelectedFingerId = fid;
                    state.viewHand = fid <= 4 ? 'left' : 'right';
                    state.viewConfirmDeleteFid = null;
                    renderViewTemplatesUI();
                }
            });
            document.getElementById('viewLaunchEnrollBtn').addEventListener('click', () => {
                const emp = state.viewEmployee;
                closeModal('viewTemplatesModal');
                openRemoteEnrollModal(emp);
            });
        }

        // Portal iframe bridge: handle soft refresh & tab visibility from UMIS
        const STALE_REFRESH_MS = 60000;
        window.addEventListener('message', (event) => {
            const msg = event.data;
            if (!msg || typeof msg !== 'object') return;
            if (msg.type === 'portal:refresh') {
                loadAllData(false, true);
            } else if (msg.type === 'portal:visibility') {
                state.portalVisible = Boolean(msg.visible);
                if (
                    state.portalVisible &&
                    !document.hidden &&
                    !state.isLoading &&
                    state.lastFetchedAt > 0 &&
                    Date.now() - state.lastFetchedAt > STALE_REFRESH_MS
                ) {
                    loadAllData(false, false);
                }
            }
        });

        // Boot
        document.addEventListener('DOMContentLoaded', () => {
            bindEvents();
            loadAllData(false, false);
        });
    })();
    </script>
</body>
</html>
