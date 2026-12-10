<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Dashboard - BDES')</title>
    <link rel="icon" type="image/png" href="{{ asset('images/bdes-logo.png') }}">
    <script>window.BDES_HAS_OLD_INPUT = @json($errors->any() || session()->hasOldInput());</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    @include('partials.layout-scripts')
    <style>
        html {
            font-size: clamp(11px, 0.98vw, 16px);
            -webkit-text-size-adjust: 100%;
            text-size-adjust: 100%;
        }
        body {
            font-size: 0.875rem !important;
            line-height: 1.5;
        }
        main,
        main p,
        main span,
        main td,
        main th,
        main label,
        main input,
        main select,
        main textarea,
        main button,
        main a,
        aside nav a,
        aside nav button,
        aside nav span,
        .text-xs,
        .text-sm,
        .text-\[10px\],
        .text-\[11px\],
        .text-\[12px\],
        .text-\[13px\],
        .text-\[14px\],
        .text-\[15px\] {
            font-size: 0.875rem !important;
            line-height: 1.45 !important;
        }
        main h1, .text-3xl, .text-2xl {
            font-size: 1.5rem !important;
            line-height: 2rem !important;
        }
        main h2, .text-xl {
            font-size: 1.25rem !important;
            line-height: 1.75rem !important;
        }
        main h3, .text-lg, .text-base {
            font-size: 1.05rem !important;
            line-height: 1.5rem !important;
        }
        main table th,
        main table td {
            padding-left: 0.75rem !important;
            padding-right: 0.75rem !important;
        }
        main .text-gray-400,
        main .text-gray-500,
        main .text-gray-600,
        main .text-gray-700,
        main .text-gray-800,
        main .text-gray-900,
        main .text-\[\#6B7280\],
        main .text-\[\#1F2937\],
        main .text-slate-400,
        main .text-slate-500,
        main .text-slate-600,
        main .text-slate-700,
        [data-modal-name] .text-gray-400,
        [data-modal-name] .text-gray-500,
        [data-modal-name] .text-gray-600,
        [data-modal-name] .text-gray-700,
        [data-modal-name] .text-gray-800,
        [data-modal-name] .text-gray-900 {
            color: #000000 !important;
        }
        .text-red-500,
        .text-red-600,
        .text-rose-500,
        .text-rose-600,
        .required-asterisk,
        label span.text-red-500,
        label span.text-red-600 {
            color: #DC2626 !important;
        }
    </style>
</head>
{{-- Sidebar starts collapsed below the `lg` breakpoint so the mobile overlay is not painted on load. --}}
<body 
    class="bg-[#FAFAF9] text-[#1F2937] antialiased" 
    x-data="adminLayout"
    :class="{'cursor-col-resize select-none': isResizing}"
>
    <div class="flex h-screen overflow-hidden">
        {{-- Sidebar --}}
        @include('partials.sidebar')

        {{-- Main Content --}}
        <div class="flex-1 flex flex-col overflow-hidden min-w-0">
            {{-- Top Navigation Bar --}}
            @include('partials.navbar')


            {{-- Page Content --}}
            <main class="flex-1 overflow-y-auto overflow-x-hidden">
                <div class="px-3 sm:px-6 lg:px-8 py-4 sm:py-6 lg:py-8 w-full max-w-full min-w-0">
                    <x-flash-messages />

                    @yield('content')
                </div>
            </main>
        </div>
    </div>

    {{-- Global Delete Confirmation Security Modal --}}
    <x-delete-confirm-modal />

    @include('partials.searchable-select-scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const singleOnlyNames = new Set(['sort_by', 'sort_dir', 'date_filter', 'timeframe']);
            const urlParams = new URLSearchParams(window.location.search);

            document.querySelectorAll('form[method="GET"], form[method="get"]').forEach(function (form) {
                let debounceTimer = null;

                // Enhance filter <select> elements into multi-select checklist dropdowns
                form.querySelectorAll('select').forEach(function (select) {
                    const fieldName = select.getAttribute('name');
                    if (!fieldName || singleOnlyNames.has(fieldName) || select.hasAttribute('data-single-filter')) {
                        if (!select.getAttribute('onchange')) {
                            select.addEventListener('change', function () {
                                form.submit();
                            });
                        }
                        return;
                    }

                    const options = Array.from(select.options).filter(function (opt) {
                        return opt.value !== '' && opt.value !== 'all';
                    });
                    if (options.length === 0) return;

                    const defaultOption = Array.from(select.options).find(function (opt) {
                        return opt.value === '' || opt.value === 'all';
                    });
                    const defaultLabel = defaultOption ? defaultOption.textContent.trim() : 'All';

                    // Collect active values from URL (?key=v or ?key[]=v) or selected <option>
                    const selectedSet = new Set();
                    urlParams.getAll(fieldName).forEach(function (v) { if (v && v !== 'all') selectedSet.add(v); });
                    urlParams.getAll(fieldName + '[]').forEach(function (v) { if (v && v !== 'all') selectedSet.add(v); });
                    if (selectedSet.size === 0) {
                        Array.from(select.selectedOptions).forEach(function (opt) {
                            if (opt.value !== '' && opt.value !== 'all') selectedSet.add(opt.value);
                        });
                    }

                    // Remove native name/onchange so hidden inputs control submission
                    select.removeAttribute('name');
                    select.removeAttribute('onchange');
                    select.classList.add('hidden');

                    const wrapper = document.createElement('div');
                    wrapper.className = 'relative inline-block w-full sm:w-auto';
                    select.parentNode.insertBefore(wrapper, select);
                    wrapper.appendChild(select);

                    const hiddenBox = document.createElement('div');
                    wrapper.appendChild(hiddenBox);

                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'w-full sm:w-auto flex items-center justify-between gap-2 px-3.5 py-2 border rounded-xl text-sm font-medium transition-colors whitespace-nowrap bg-white border-gray-300 text-gray-700 hover:bg-gray-50';
                    wrapper.appendChild(btn);

                    const panel = document.createElement('div');
                    panel.className = 'hidden absolute left-0 sm:right-0 sm:left-auto mt-2 w-60 max-h-64 overflow-y-auto bg-white rounded-xl shadow-lg border border-gray-200 z-50 py-1.5';
                    wrapper.appendChild(panel);

                    const headerRow = document.createElement('div');
                    headerRow.className = 'px-3 py-1.5 border-b border-gray-100 flex items-center justify-between text-[11px] font-bold uppercase tracking-wider text-gray-400';
                    headerRow.innerHTML = '<span>Select Multiple</span>';
                    const clearBtn = document.createElement('button');
                    clearBtn.type = 'button';
                    clearBtn.className = 'text-blue-600 hover:underline font-semibold normal-case';
                    clearBtn.textContent = 'Clear';
                    headerRow.appendChild(clearBtn);
                    panel.appendChild(headerRow);

                    const checkboxes = [];
                    options.forEach(function (opt) {
                        const label = document.createElement('label');
                        label.className = 'flex items-center gap-2.5 px-3 py-2 text-sm text-gray-700 hover:bg-blue-50/60 cursor-pointer select-none';
                        const cb = document.createElement('input');
                        cb.type = 'checkbox';
                        cb.value = opt.value;
                        cb.checked = selectedSet.has(opt.value);
                        cb.className = 'w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500';
                        const span = document.createElement('span');
                        span.className = 'truncate';
                        span.textContent = opt.textContent.trim();
                        label.appendChild(cb);
                        label.appendChild(span);
                        panel.appendChild(label);
                        checkboxes.push({ cb: cb, label: opt.textContent.trim() });
                    });

                    function syncHiddenAndLabel() {
                        hiddenBox.innerHTML = '';
                        const checked = checkboxes.filter(function (item) { return item.cb.checked; });
                        checked.forEach(function (item) {
                            const inp = document.createElement('input');
                            inp.type = 'hidden';
                            inp.name = fieldName + '[]';
                            inp.value = item.cb.value;
                            hiddenBox.appendChild(inp);
                        });

                        let text = defaultLabel;
                        if (checked.length === 1) {
                            text = checked[0].label;
                        } else if (checked.length > 1) {
                            text = defaultLabel + ' (' + checked.length + ')';
                        }

                        btn.innerHTML = '<span class="truncate max-w-[160px]"></span><i class="fas fa-chevron-down text-xs shrink-0"></i>';
                        btn.querySelector('span').textContent = text;
                        if (checked.length > 0) {
                            btn.className = 'w-full sm:w-auto flex items-center justify-between gap-2 px-3.5 py-2 border rounded-xl text-sm font-semibold transition-colors whitespace-nowrap bg-blue-50 border-blue-300 text-blue-700';
                        } else {
                            btn.className = 'w-full sm:w-auto flex items-center justify-between gap-2 px-3.5 py-2 border rounded-xl text-sm font-medium transition-colors whitespace-nowrap bg-white border-gray-300 text-gray-700 hover:bg-gray-50';
                        }
                    }

                    syncHiddenAndLabel();
                    let initialSnapshot = checkboxes.map(function (i) { return i.cb.checked; }).join(',');

                    btn.addEventListener('click', function (e) {
                        e.stopPropagation();
                        const isHidden = panel.classList.contains('hidden');
                        document.querySelectorAll('.bdes-checklist-panel-open').forEach(function (p) {
                            if (p !== panel) p.classList.add('hidden');
                        });
                        if (isHidden) {
                            panel.classList.remove('hidden');
                            panel.classList.add('bdes-checklist-panel-open');
                        } else {
                            closeAndSubmitIfChanged();
                        }
                    });

                    checkboxes.forEach(function (item) {
                        item.cb.addEventListener('change', syncHiddenAndLabel);
                    });

                    clearBtn.addEventListener('click', function (e) {
                        e.stopPropagation();
                        checkboxes.forEach(function (item) { item.cb.checked = false; });
                        syncHiddenAndLabel();
                        form.submit();
                    });

                    function closeAndSubmitIfChanged() {
                        if (panel.classList.contains('hidden')) return;
                        panel.classList.add('hidden');
                        panel.classList.remove('bdes-checklist-panel-open');
                        const nowSnapshot = checkboxes.map(function (i) { return i.cb.checked; }).join(',');
                        if (nowSnapshot !== initialSnapshot) {
                            initialSnapshot = nowSnapshot;
                            form.submit();
                        }
                    }

                    document.addEventListener('click', function (e) {
                        if (!wrapper.contains(e.target)) {
                            closeAndSubmitIfChanged();
                        }
                    });

                    document.addEventListener('keydown', function (e) {
                        if (e.key === 'Escape') {
                            closeAndSubmitIfChanged();
                        }
                    });
                });

                form.querySelectorAll('input[type="date"], input[type="radio"]').forEach(function (el) {
                    if (!el.getAttribute('onchange')) {
                        el.addEventListener('change', function () {
                            form.submit();
                        });
                    }
                });
                form.querySelectorAll('input[type="text"], input[type="search"], input[type="number"]').forEach(function (el) {
                    el.addEventListener('input', function () {
                        clearTimeout(debounceTimer);
                        debounceTimer = setTimeout(function () {
                            form.submit();
                        }, 3000);
                    });
                });
            });
        });
    </script>
    @stack('scripts')
</body>
</html>
