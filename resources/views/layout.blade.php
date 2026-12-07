<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', __('mail-catcher::mail-catcher.title'))</title>
    {{-- Replaced by the generated envelope icon on load; empty icon stops the app favicon from showing --}}
    <link rel="icon" id="tabIcon" href="data:,">
    <style>
        :root {
            --text: #1f2933;
            --muted: #6b7785;
            --border: #e6e9ee;
            --background: #f4f6f9;
            --surface: #ffffff;
            --hover: #f5f8ff;
            --unreadBackground: #fbfcff;
            --accent: #1d5fd1;
            --danger: #c0392b;
            --success: #1e7e4f;
            --successBackground: #e8f6ee;
            --errorBackground: #fdecea;
            --warning: #b45309;
            --warningBackground: #fff7e6;
            --shadow: 0 1px 2px rgba(16, 24, 40, .06), 0 1px 3px rgba(16, 24, 40, .08);
        }
        * { box-sizing: border-box; }
        body { margin: 0; font: 14px/1.5 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; color: var(--text); background: var(--background); }
        a { color: var(--accent); text-decoration: none; }
        a:hover { text-decoration: underline; }
        .topbar { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; padding: 12px 24px; background: var(--surface); border-bottom: 1px solid var(--border); }
        .topbar .title { font-weight: 600; font-size: 17px; color: var(--text); }
        .topbar .spacer { flex: 1; }
        .badge { padding: 2px 10px; border-radius: 10px; background: var(--warningBackground); color: var(--warning); font-size: 12px; font-weight: 600; }
        .badge.unread { background: #e8f0fd; color: var(--accent); }
        .search { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
        .search label.check { display: flex; align-items: center; gap: 4px; color: var(--muted); white-space: nowrap; cursor: pointer; }
        .search input[type=search] { width: 260px; max-width: 100%; padding: 6px 12px; border: 1px solid var(--border); border-radius: 6px; font: inherit; color: var(--text); background: var(--surface); }
        .search input[type=search]:focus { outline: 2px solid var(--accent); outline-offset: -1px; }
        .container { max-width: 1400px; margin: 0 auto; padding: 24px; }
        .notice { margin: 0 0 16px; color: var(--muted); }
        .flash { margin: 0 0 16px; padding: 10px 16px; border-radius: 8px; }
        .flash.success { background: var(--successBackground); color: var(--success); }
        .flash.error { background: var(--errorBackground); color: var(--danger); }
        .card { background: var(--surface); border: 1px solid var(--border); border-radius: 10px; box-shadow: var(--shadow); overflow: hidden; }
        .toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; padding: 10px 16px; border-bottom: 1px solid var(--border); background: #fafbfc; }
        .toolbar .spacer { flex: 1; }
        .toolbar .count { color: var(--muted); min-width: 90px; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 12px; vertical-align: middle; border-bottom: 1px solid var(--border); white-space: nowrap; }
        tbody tr:last-child td { border-bottom: 0; }
        tr[data-href] { cursor: pointer; }
        tr[data-href]:hover { background: var(--hover); }
        tr.unread { background: var(--unreadBackground); font-weight: 700; }
        td.check { width: 44px; padding: 0; }
        td.check label { display: block; padding: 12px 8px 12px 16px; cursor: pointer; }
        td.check input, .toolbar input[type=checkbox] { width: 16px; height: 16px; margin: 0; vertical-align: middle; cursor: pointer; }
        td.sender { width: 200px; max-width: 200px; overflow: hidden; text-overflow: ellipsis; }
        td.subject { width: 100%; max-width: 0; overflow: hidden; text-overflow: ellipsis; }
        td.recipients { max-width: 240px; overflow: hidden; text-overflow: ellipsis; color: var(--muted); font-weight: 400; }
        td.time { text-align: right; color: var(--muted); font-weight: 400; }
        td.size { text-align: right; color: var(--muted); font-weight: 400; }
        .dot { display: inline-block; width: 8px; height: 8px; margin-right: 8px; border-radius: 50%; background: transparent; }
        tr.unread .dot { background: var(--accent); }
        .pill { display: inline-block; padding: 1px 8px; border-radius: 10px; background: #eef1f5; color: var(--muted); font-size: 12px; font-weight: 400; }
        .muted { color: var(--muted); }
        .empty { padding: 48px 12px; text-align: center; color: var(--muted); white-space: normal; font-weight: 400; }
        .pagination { display: flex; align-items: center; justify-content: space-between; margin-top: 16px; }
        .button { display: inline-block; padding: 6px 12px; border: 1px solid var(--border); border-radius: 6px; background: var(--surface); color: var(--text); cursor: pointer; font: inherit; line-height: 1.4; }
        .button:hover { border-color: var(--accent); text-decoration: none; }
        .button.primary { background: var(--accent); border-color: var(--accent); color: #fff; }
        .button.danger { color: var(--danger); }
        .button.danger:hover { border-color: var(--danger); }
        .button:disabled, .button.disabled { color: #a3acb8; background: #f4f6f9; border-color: var(--border); cursor: default; pointer-events: none; }
        h1 { margin: 0; font-size: 20px; word-break: break-word; }
        .detailHeader { padding: 16px 20px; border-bottom: 1px solid var(--border); }
        .meta { display: grid; grid-template-columns: max-content 1fr; gap: 4px 16px; margin: 0; padding: 16px 20px; }
        .meta dt { color: var(--muted); }
        .meta dd { margin: 0; word-break: break-word; }
        .actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 0 0 16px; }
        .actions form { margin: 0; }
        .attachments { margin: 0 0 16px; padding: 12px 20px; }
        .attachments ul { margin: 8px 0 0; padding-left: 0; list-style: none; }
        .attachments li { display: flex; flex-wrap: nowrap; align-items: center; gap: 8px; min-width: 0; padding: 2px 0; }
        .attachments li a { word-break: break-all; }
        .attachments .pill { flex-shrink: 0; }
        .attachments li::before { content: '•'; color: var(--muted); }
        .attachments .contentType { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--muted); font-size: 12px; }
        .tabs { display: flex; gap: 4px; border-bottom: 1px solid var(--border); }
        .tabs button { padding: 8px 16px; border: 1px solid transparent; border-bottom: 0; border-radius: 6px 6px 0 0; background: none; color: var(--muted); cursor: pointer; font: inherit; margin-bottom: -1px; }
        .tabs button.empty { color: #a3acb8; }
        .tabs button.active { background: var(--surface); border-color: var(--border); color: var(--text); font-weight: 600; }
        .panel { display: none; background: var(--surface); border: 1px solid var(--border); border-top: 0; border-radius: 0 0 10px 10px; padding: 16px; box-shadow: var(--shadow); }
        .panel.active { display: block; }
        .previewWidth { display: flex; flex-wrap: wrap; gap: 6px; margin: 0 0 12px; }
        .previewWidth .button { padding: 2px 10px; font-size: 12px; }
        .previewWidth .button.active { background: var(--accent); border-color: var(--accent); color: #fff; }
        .panel iframe { display: block; margin: 0 auto; width: 100%; height: 75vh; border: 0; background: #fff; }
        .previewStage.narrow { padding: 16px; border-radius: 8px; background: var(--background); overflow-x: auto; }
        /* Ring via box-shadow: a border would shrink the 375/600 px viewport */
        .previewStage.narrow iframe { max-width: none; box-shadow: 0 0 0 1px #cfd6df, 0 2px 8px rgba(16, 24, 40, .12); }
        pre { margin: 0; white-space: pre-wrap; word-break: break-word; font: 12px/1.5 Consolas, Menlo, monospace; }
        @media (max-width: 900px) {
            .container { padding: 12px; }
            .topbar { padding: 12px; }
            td.recipients, td.size { display: none; }
            td.sender { width: 140px; max-width: 140px; }
        }
    </style>
</head>
<body data-icon-badge="@yield('iconBadge')" data-base-title="{{ __('mail-catcher::mail-catcher.title') }}">
    <header class="topbar">
        <a class="title" href="{{ route('mail-catcher.index') }}">{{ __('mail-catcher::mail-catcher.title') }}</a>
        <span class="badge">{{ app()->environment() }}</span>
        @yield('topbar')
    </header>

    <main class="container">
        @yield('content')
    </main>

    <script>
        // Tab icon: envelope with an optional red badge ('' = none, 'dot' = dot only, otherwise the unread count)
        var currentIconBadge = null;
        function setTabIcon(badge) {
            // Polling calls this every tick; redraw only on change
            if (badge === currentIconBadge) return;
            currentIconBadge = badge;

            var svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32">'
                + '<rect x="1" y="7" width="27" height="19" rx="3" fill="#1d5fd1"/>'
                + '<path d="M3 10l11.5 8L26 10" fill="none" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>';

            if (badge === 'dot') {
                svg += '<circle cx="25" cy="8" r="6.5" fill="#e02424" stroke="#fff" stroke-width="1.5"/>';
            } else if (badge !== '') {
                var label = Number(badge) > 9 ? '9+' : badge;
                svg += '<circle cx="23" cy="10" r="9" fill="#e02424" stroke="#fff" stroke-width="1.5"/>'
                    + '<text x="23" y="14" text-anchor="middle" font-family="Arial, sans-serif" font-weight="700" fill="#fff"'
                    + ' font-size="' + (label.length > 1 ? 10 : 12) + '">' + label + '</text>';
            }

            document.querySelector('#tabIcon').href = 'data:image/svg+xml,' + encodeURIComponent(svg + '</svg>');
        }

        setTabIcon(document.body.dataset.iconBadge || '');

        // Tabs on the detail page
        document.querySelectorAll('[data-tab]').forEach(function (button) {
            button.addEventListener('click', function () {
                document.querySelectorAll('[data-tab]').forEach(function (other) {
                    other.classList.toggle('active', other === button);
                });
                document.querySelectorAll('[data-panel]').forEach(function (panel) {
                    panel.classList.toggle('active', panel.dataset.panel === button.dataset.tab);
                });
                if (button.dataset.tab === 'raw') loadRaw();
            });
        });

        // Raw message is loaded on first open of the tab
        var isRawLoaded = false;
        function loadRaw() {
            var pre = document.querySelector('pre[data-raw-url]');
            if (!pre || isRawLoaded) return;
            isRawLoaded = true;
            fetch(pre.dataset.rawUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (response) {
                    if (response.status === 401 || response.status === 419) { window.location.reload(); return null; }
                    if (!response.ok || response.redirected) throw new Error(response.status);
                    return response.text();
                })
                .then(function (text) { if (text !== null) pre.textContent = text; })
                .catch(function () { pre.textContent = pre.dataset.failedText; isRawLoaded = false; });
        }

        // HTML preview width, remembered per browser
        (function () {
            var frame = document.querySelector('#previewFrame');
            var buttons = document.querySelectorAll('[data-preview-width]');
            if (!frame) return;
            var stage = document.querySelector('#previewStage');
            function setWidth(width) {
                frame.style.width = width;
                // Narrow widths get a framed "device" on a grey stage so the preview edge is visible
                if (stage) stage.classList.toggle('narrow', width !== '100%');
                buttons.forEach(function (button) { button.classList.toggle('active', button.dataset.previewWidth === width); });
            }
            var saved = null;
            try { saved = window.localStorage.getItem('mailCatcherPreviewWidth'); } catch (error) {}
            setWidth(['100%', '600px', '375px'].indexOf(saved) !== -1 ? saved : '100%');
            buttons.forEach(function (button) {
                button.addEventListener('click', function () {
                    setWidth(button.dataset.previewWidth);
                    try { window.localStorage.setItem('mailCatcherPreviewWidth', button.dataset.previewWidth); } catch (error) {}
                });
            });
        })();

        // Confirm dialogs on both pages; :count uses checked rows when the list exists
        document.addEventListener('click', function (event) {
            var button = event.target.closest('[data-confirm]');
            if (!button) return;
            var table = document.querySelector('#mails');
            var count = table ? table.querySelectorAll('input[name="ids[]"]:checked').length : 0;
            var total = table ? table.dataset.filteredTotal : '';
            if (!window.confirm(button.dataset.confirm.replace(':count', count).replace(':total', total))) {
                event.preventDefault();
            }
        });
        // List: selection, toolbar state, clickable rows, delete confirm, polling
        (function () {
            var form = document.querySelector('#mailsForm');
            if (!form) return;

            var table = form.querySelector('#mails');
            var selectAll = form.querySelector('#selectAll');
            var counter = form.querySelector('#selectedCount');
            var needsSelection = form.querySelectorAll('[data-needs-selection]');
            var unreadBadge = document.querySelector('#unreadBadge');
            var unreadNumber = document.querySelector('#unreadNumber');

            function checkedIds() {
                return Array.prototype.map.call(table.querySelectorAll('input[name="ids[]"]:checked'), function (box) { return box.value; });
            }

            function refreshToolbar() {
                var total = table.querySelectorAll('input[name="ids[]"]').length;
                var checked = checkedIds().length;
                selectAll.checked = total > 0 && checked === total;
                selectAll.indeterminate = checked > 0 && checked < total;
                counter.textContent = checked > 0 ? counter.dataset.template.replace(':count', checked) : '';
                needsSelection.forEach(function (button) { button.disabled = checked === 0; });
            }

            function setUnread(count) {
                unreadNumber.textContent = count;
                unreadBadge.hidden = !count;
                document.title = (count ? '(' + count + ') ' : '') + document.body.dataset.baseTitle;
                setTabIcon(count ? String(count) : '');
            }

            selectAll.addEventListener('change', function () {
                table.querySelectorAll('input[name="ids[]"]').forEach(function (box) { box.checked = selectAll.checked; });
                refreshToolbar();
            });
            table.addEventListener('change', refreshToolbar);

            // Whole row opens the detail, except the checkbox cell and links
            table.addEventListener('click', function (event) {
                var row = event.target.closest('tr[data-href]');
                if (!row || event.target.closest('td.check, a, input, button, label')) return;
                window.location.href = row.dataset.href;
            });

            refreshToolbar();

            // Poll only in visible tab on the first page; re-render rows when the list changed
            if (table.dataset.pollingEnabled !== '1') return;

            var lastSeenId = Number(table.dataset.lastId) || 0;
            var lastUnread = Number(table.dataset.unreadCount) || 0;
            var lastTotal = Number(table.dataset.totalCount) || 0;
            var isLoading = false;

            setInterval(async function () {
                if (document.visibilityState !== 'visible' || isLoading) return;
                isLoading = true;

                try {
                    var response = await fetch(table.dataset.latestIdUrl, {
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    if (response.status === 401 || response.status === 419) { window.location.reload(); return; }
                    if (!response.ok) return;
                    var data = await response.json();
                    var latestId = data.latestId || 0;

                    if (latestId !== lastSeenId || data.unreadCount !== lastUnread || data.totalCount !== lastTotal) {
                        var rowsResponse = await fetch(table.dataset.rowsUrl + window.location.search, {
                            headers: { 'X-Requested-With': 'XMLHttpRequest' }
                        });
                        if (rowsResponse.status === 401 || rowsResponse.status === 419) { window.location.reload(); return; }

                        if (rowsResponse.ok && !rowsResponse.redirected) {
                            var rowsData = await rowsResponse.json();
                            var selected = checkedIds();
                            table.querySelector('tbody').innerHTML = rowsData.rows;
                            document.querySelector('#mailsPagination').innerHTML = rowsData.pagination;
                            table.dataset.filteredTotal = rowsData.total;
                            selected.forEach(function (id) {
                                var box = table.querySelector('input[name="ids[]"][value="' + id + '"]');
                                if (box) box.checked = true;
                            });
                            refreshToolbar();
                            lastSeenId = latestId;
                            lastUnread = data.unreadCount;
                            lastTotal = data.totalCount;
                        }
                    }

                    setUnread(data.unreadCount);
                } catch (error) {
                    // Ignore, next tick retries
                } finally {
                    isLoading = false;
                }
            }, (Number(table.dataset.pollingInterval) || 5) * 1000);
        })();
    </script>
</body>
</html>
