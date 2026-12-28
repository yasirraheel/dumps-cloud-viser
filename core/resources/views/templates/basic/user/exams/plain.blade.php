@extends('Template::layouts.frontend')

@section('content')
    @php
        $plainPayload = $questions->values()->map(function ($q, $idx) {
            $type = $q->question_type ?: 'single_choice';
            $correctIds = collect($q->answer_data['correct_option_ids'] ?? [])->map(fn ($id) => (int) $id)->all();
            if (empty($correctIds) && $q->result_option_id) {
                $correctIds = [(int) $q->result_option_id];
            }
            $options = $q->options->values()->map(function ($opt) use ($correctIds) {
                return [
                    'id'      => (int) $opt->id,
                    'text'    => (string) $opt->title,
                    'correct' => in_array((int) $opt->id, $correctIds, true),
                ];
            })->all();

            return [
                'num'          => $idx + 1,
                'type'         => $type,
                'title'        => (string) $q->title,
                'exhibit'      => $q->exhibit_image ? asset($q->exhibit_image) : null,
                'cli'          => $q->cli_snippet ? (string) $q->cli_snippet : null,
                'options'      => $options,
                'answer_data'  => $type === 'drag_drop' ? ($q->answer_data ?? []) : null,
                'explanation'  => (string) ($q->explanation ?? ''),
            ];
        })->all();
    @endphp

    <section class="exam-section exam-take-page exam-flow plain-scroll-section mb-4">
        <div class="container">
            <div class="plain-sticky-search mb-3">
                <div class="d-flex align-items-center justify-content-center gap-2 flex-wrap">
                    <div class="exam-filter-search" style="max-width: 560px; width: 100%;">
                        <input id="plainSearchInput" class="exam-filter-search-input" type="search" placeholder="@lang('Search questions, options, or keywords...')">
                        <button type="button" id="plainPasteBtn" class="exam-filter-search-btn plain-paste-btn" title="@lang('Paste & Search')" aria-label="@lang('Paste & Search')">@lang('Paste')</button>
                        <button type="button" id="plainSearchBtn" class="exam-filter-search-btn" aria-label="@lang('Search')">
                            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none">
                                <path d="M11 19C15.4183 19 19 15.4183 19 11C19 6.58172 15.4183 3 11 3C6.58172 3 3 6.58172 3 11C3 15.4183 6.58172 19 11 19Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                <path d="M20.9992 21.0002L16.6992 16.7002" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </button>
                    </div>
                    <div id="plainSearchCount" class="plain-search-count d-none" aria-live="polite"></div>
                </div>
            </div>

            <div id="plainQuestionsRoot" class="d-flex flex-column gap-3"></div>
            <div id="plainScrollSentinel" class="text-center py-3" style="color: hsl(var(--body-color));"></div>
        </div>
    </section>

    <style>
        .exam-take-page.plain-scroll-section {
            margin-top: 0 !important;
            padding-top: 8px !important;
        }
        .plain-sticky-search {
            position: sticky;
            top: var(--header-h, 76px);
            z-index: 997;
            padding: 14px 0 8px;
            background: hsl(var(--black) / 0.92);
            -webkit-backdrop-filter: blur(8px);
            backdrop-filter: blur(8px);
        }
        .exam-take-page .exam-flow-header.plain-flow-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: nowrap;
            gap: 10px;
            padding: 6px 12px;
            margin-bottom: 10px;
            border: 1px solid hsl(var(--border-color));
            border-radius: 10px;
        }
        .plain-heading {
            flex: 1 1 auto;
            min-width: 0;
        }
        .plain-heading h2 {
            font-size: 1.05rem !important;
            line-height: 1.3 !important;
            margin: 0 !important;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .plain-tools {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-shrink: 0;
            margin: 0 !important;
        }
        .plain-ctrl {
            width: 200px !important;
            height: 34px !important;
            padding: 0 12px !important;
            line-height: 34px !important;
            font-size: 0.86rem !important;
            background-color: hsl(var(--section-bg)) !important;
            color: hsl(var(--white)) !important;
            border: 1px solid hsl(var(--border-color)) !important;
        }
        .plain-ctrl:focus {
            background-color: hsl(var(--section-bg)) !important;
            border-color: hsl(var(--base)) !important;
            color: hsl(var(--white)) !important;
            box-shadow: none !important;
        }
        .plain-dropdown-menu {
            background-color: hsl(var(--section-bg));
            border: 1px solid hsl(var(--border-color));
            min-width: 190px;
        }
        .plain-dropdown-menu .dropdown-item {
            color: hsl(var(--white));
            font-size: 0.88rem;
            padding: 8px 14px;
        }
        .plain-dropdown-menu .dropdown-item:hover,
        .plain-dropdown-menu .dropdown-item:focus {
            background-color: hsl(var(--base) / 0.14);
            color: hsl(var(--base));
        }
        .plain-dropdown-menu .dropdown-item.active {
            background-color: hsl(var(--base));
            color: hsl(var(--black));
            font-weight: 700;
        }
        .plain-dropdown-menu .dropdown-divider {
            border-color: hsl(var(--border-color));
        }
        @media (max-width: 767px) {
            .exam-take-page .exam-flow-header.plain-flow-header {
                flex-wrap: wrap;
            }
            .plain-tools {
                width: 100%;
                flex-wrap: wrap;
            }
            .plain-ctrl {
                flex: 1 1 140px;
            }
        }
        .plain-opt-item {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 12px 16px;
            border-radius: 10px;
            border: 1px solid hsl(var(--white) / 0.12);
            background: hsl(var(--white) / 0.03);
            cursor: pointer;
            transition: border-color .15s ease, background .15s ease;
        }
        .plain-opt-item:hover {
            border-color: hsl(var(--base) / 0.6);
        }
        .plain-opt-item.is-selected {
            border-color: hsl(var(--base));
            background: hsl(var(--base) / 0.12);
        }
        .plain-opt-item.is-correct {
            border-color: #198754;
            background: rgba(25, 135, 84, 0.16);
        }
        .plain-opt-item.is-wrong {
            border-color: #dc3545;
            background: rgba(220, 53, 69, 0.16);
        }
        .plain-opt-badge {
            min-width: 28px;
            height: 28px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 0.85rem;
            background: hsl(var(--white) / 0.08);
            color: hsl(var(--heading-color));
            flex-shrink: 0;
        }
        .plain-opt-item.is-correct .plain-opt-badge {
            background: #198754;
            color: #fff;
        }
        .plain-opt-item.is-wrong .plain-opt-badge {
            background: #dc3545;
            color: #fff;
        }
        mark.plain-search-hl {
            background: hsl(var(--base) / 0.35);
            color: inherit;
            padding: 1px 4px;
            border-radius: 4px;
            font-weight: 700;
        }
        .plain-paste-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            align-self: stretch;
            min-width: 84px;
            padding: 0 18px;
            font-size: 0.95rem;
            font-weight: 700;
            letter-spacing: 0.02em;
            color: hsl(var(--base));
            background: hsl(var(--base) / 0.16);
            border-left: 1px solid hsl(var(--border-color));
            border-right: 1px solid hsl(var(--border-color));
            white-space: nowrap;
            transition: background-color 0.15s ease, color 0.15s ease;
        }
        .plain-paste-btn:hover,
        .plain-paste-btn:focus-visible {
            background: hsl(var(--base));
            color: hsl(var(--black));
        }
        .plain-search-count {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 0.85rem;
            font-weight: 700;
            border: 1px solid hsl(var(--base) / 0.45);
            background: hsl(var(--base) / 0.12);
            color: hsl(var(--base));
            white-space: nowrap;
        }
        .plain-search-count.is-multi {
            border-color: hsl(var(--warning, 38 92% 50%) / 0.55);
            background: hsl(var(--warning, 38 92% 50%) / 0.14);
            color: hsl(var(--warning, 38 92% 50%));
        }
        .plain-search-count.is-empty {
            border-color: hsl(var(--danger, 0 84% 60%) / 0.45);
            background: hsl(var(--danger, 0 84% 60%) / 0.12);
            color: hsl(var(--danger, 0 84% 60%));
        }
        .plain-dd-chip {
            padding: 8px 12px;
            border-radius: 8px;
            border: 1px solid hsl(var(--white) / 0.15);
            background: hsl(var(--white) / 0.04);
            cursor: pointer;
            font-size: 0.92rem;
        }
        .plain-dd-chip.is-selected {
            border-color: hsl(var(--base));
            background: hsl(var(--base) / 0.15);
        }
        .plain-dd-chip.is-placed {
            opacity: 0.45;
            text-decoration: line-through;
        }
        .plain-dd-target {
            padding: 10px 14px;
            border-radius: 10px;
            border: 1px dashed hsl(var(--white) / 0.2);
            background: hsl(var(--white) / 0.02);
            cursor: pointer;
        }
        .plain-dd-target.is-correct {
            border-style: solid;
            border-color: #198754;
            background: rgba(25, 135, 84, 0.12);
        }
        .plain-dd-target.is-wrong {
            border-style: solid;
            border-color: #dc3545;
            background: rgba(220, 53, 69, 0.12);
        }
    </style>

    @push('script')
    <script>
        (function () {
            const DATA = @json($plainPayload);
            const root = document.getElementById('plainQuestionsRoot');
            const sentinel = document.getElementById('plainScrollSentinel');
            const CHUNK = 20;

            let studyMode = true;
            let filterType = 'all';
            let searchTerm = '';
            let renderedCount = 0;
            let filtered = DATA.slice();

            const mcqSel = {};
            const mcqChecked = {};
            const ddState = {};

            DATA.forEach(q => {
                if (q.type === 'drag_drop') {
                    const items = (q.answer_data?.items || []).slice();
                    for (let i = items.length - 1; i > 0; i--) {
                        const j = Math.floor(Math.random() * (i + 1));
                        [items[i], items[j]] = [items[j], items[i]];
                    }
                    ddState[q.num] = { pool: items, placements: {}, selected: null, checked: false };
                }
            });

            function esc(s) {
                return String(s || '')
                    .replace(/&/g, '&amp;').replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
            }

            function tokenize(s) {
                return String(s || '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim().split(/\s+/).filter(Boolean);
            }

            function editDistMax2(a, b) {
                const la = a.length, lb = b.length;
                if (Math.abs(la - lb) > 2) return 99;
                const dp = Array.from({ length: la + 1 }, (_, i) => i);
                for (let j = 1; j <= lb; j++) {
                    let prev = dp[0];
                    dp[0] = j;
                    let rowMin = dp[0];
                    for (let i = 1; i <= la; i++) {
                        const cur = dp[i];
                        const cost = a[i - 1] === b[j - 1] ? 0 : 1;
                        dp[i] = Math.min(dp[i] + 1, dp[i - 1] + 1, prev + cost);
                        if (dp[i] < rowMin) rowMin = dp[i];
                        prev = cur;
                    }
                    if (rowMin > 2) return 99;
                }
                return dp[la];
            }

            DATA.forEach(q => {
                const blob = [
                    q.title,
                    q.cli || '',
                    ...(q.options || []).map(o => o.text),
                    ...((q.answer_data?.items) || []),
                    ...((q.answer_data?.targets) || []),
                    q.explanation || ''
                ].join(' ').toLowerCase();
                q._blob = blob;
                q._words = tokenize(blob);
                q._wordSet = new Set(q._words);
            });

            let activeTokens = [];

            function scoreQuestion(q, query) {
                if (!query) return 1;
                if (q._blob.includes(query)) return 1000;
                const qTokens = tokenize(query);
                if (!qTokens.length) return 0;
                if (qTokens.length === 1) {
                    const t = qTokens[0];
                    if (q._wordSet.has(t)) return 500;
                    if (t.length >= 4 && q._words.some(w => w.includes(t) || editDistMax2(t, w) <= 1)) return 300;
                    return 0;
                }
                let matchedWeight = 0;
                let exactOrPrefixCount = 0;
                for (const t of qTokens) {
                    if (q._wordSet.has(t)) {
                        matchedWeight += 1.0;
                        exactOrPrefixCount++;
                    } else if (t.length >= 2 && q._words.some(w => (w.startsWith(t) || t.startsWith(w)) && Math.abs(w.length - t.length) <= 2)) {
                        matchedWeight += 0.8;
                        exactOrPrefixCount++;
                    } else if (t.length >= 4) {
                        const maxD = t.length >= 7 ? 2 : 1;
                        if (q._words.some(w => editDistMax2(t, w) <= maxD)) {
                            matchedWeight += 0.75;
                            exactOrPrefixCount++;
                        }
                    }
                }
                const ratio = matchedWeight / qTokens.length;
                if (qTokens.length <= 2) {
                    return ratio >= 0.85 ? ratio * 100 : 0;
                }
                if (qTokens.length === 3) {
                    return (exactOrPrefixCount >= 2 && ratio >= 0.65) ? ratio * 100 : 0;
                }
                return (ratio >= 0.65 && exactOrPrefixCount >= Math.max(2, qTokens.length - 4)) ? ratio * 100 : 0;
            }

            function hl(s) {
                const safe = esc(s);
                if (!searchTerm) return safe;
                const exactPat = esc(searchTerm).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                const exactRe = new RegExp(exactPat, 'gi');
                if (exactRe.test(safe)) {
                    exactRe.lastIndex = 0;
                    return safe.replace(exactRe, m => `<mark class="plain-search-hl">${m}</mark>`);
                }
                const toks = activeTokens.filter(t => t.length >= 3).sort((a, b) => b.length - a.length);
                if (!toks.length) return safe;
                const tokRe = new RegExp('(' + toks.map(t => t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|') + ')', 'gi');
                return safe.replace(tokRe, m => `<mark class="plain-search-hl">${m}</mark>`);
            }

            function updateSearchCount() {
                const countEl = document.getElementById('plainSearchCount');
                if (!countEl) return;
                if (!searchTerm) {
                    countEl.classList.add('d-none');
                    countEl.classList.remove('is-multi', 'is-empty');
                    countEl.textContent = '';
                    return;
                }
                const n = filtered.length;
                countEl.classList.remove('d-none', 'is-multi', 'is-empty');
                if (n === 0) {
                    countEl.classList.add('is-empty');
                    countEl.textContent = '0 results';
                } else if (n === 1) {
                    countEl.textContent = '1 result';
                } else {
                    countEl.classList.add('is-multi');
                    countEl.textContent = `${n} results`;
                }
            }

            function applyFilter() {
                activeTokens = tokenize(searchTerm);
                const scored = [];
                for (const q of DATA) {
                    if (filterType === 'mcq' && q.type === 'drag_drop') continue;
                    if (filterType === 'drag_drop' && q.type !== 'drag_drop') continue;
                    if (!searchTerm) {
                        scored.push({ q, score: 1 });
                    } else {
                        const sc = scoreQuestion(q, searchTerm);
                        if (sc > 0) scored.push({ q, score: sc });
                    }
                }
                if (searchTerm) {
                    scored.sort((a, b) => b.score - a.score);
                }
                filtered = scored.map(x => x.q);
                updateSearchCount();
                root.innerHTML = '';
                renderedCount = 0;
                renderNextChunk();
            }

            function buildCard(q) {
                const card = document.createElement('article');
                card.className = 'exam-question-card p-4 rounded-3';
                card.style.border = '1px solid hsl(var(--white) / 0.1)';
                card.style.background = 'hsl(var(--white) / 0.02)';
                card.dataset.qnum = q.num;

                const cleanTitle = String(q.title || '').replace(/^\d+\.\s+/, '');
                let html = `
                    <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                        <span class="badge badge--base" style="font-size: 0.92rem; padding: 6px 14px; font-weight: 700;">@lang('Question') #${q.num}</span>
                        <span class="badge badge--dark">${q.type === 'drag_drop' ? 'Drag & Drop' : (q.type === 'multiple_selection' ? 'Multiple Choice' : 'Single Choice')}</span>
                    </div>
                    <h4 class="mb-3" style="font-size: 1.06rem; font-weight: 600; white-space: pre-wrap; line-height: 1.5;">${hl(cleanTitle)}</h4>
                `;

                if (q.exhibit) {
                    html += `<div class="exam-exhibit mb-3"><img src="${esc(q.exhibit)}" alt="Exhibit" loading="lazy"></div>`;
                }
                if (q.cli) {
                    html += `<pre class="exam-cli-snippet mb-3"><code>${hl(q.cli)}</code></pre>`;
                }

                if (q.type !== 'drag_drop') {
                    const sel = mcqSel[q.num] || new Set();
                    const checked = !!mcqChecked[q.num];
                    html += `<div class="d-flex flex-column gap-2 mb-3">`;
                    (q.options || []).forEach((opt, idx) => {
                        const letter = String.fromCharCode(65 + idx);
                        let cls = 'plain-opt-item';
                        if (studyMode || checked) {
                            if (opt.correct) cls += ' is-correct';
                            else if (sel.has(idx)) cls += ' is-wrong';
                        } else if (sel.has(idx)) {
                            cls += ' is-selected';
                        }
                        html += `
                            <div class="${cls}" data-plain-opt="${q.num}:${idx}">
                                <span class="plain-opt-badge">${(studyMode || checked) && opt.correct ? '✓' : letter}</span>
                                <span style="white-space: pre-wrap;">${hl(opt.text)}</span>
                            </div>
                        `;
                    });
                    html += `</div>`;
                    if (!studyMode) {
                        html += `
                            <div class="d-flex gap-2 mb-3">
                                <button type="button" class="btn btn--base btn--sm" data-plain-check="${q.num}">@lang('Check Answer')</button>
                                <button type="button" class="btn btn--dark btn--sm" data-plain-reset="${q.num}">@lang('Reset')</button>
                            </div>
                        `;
                    }
                } else {
                    const st = ddState[q.num];
                    const targets = q.answer_data?.targets || [];
                    const correctMap = q.answer_data?.correctMatches || {};
                    const placedSet = new Set(Object.values(st.placements));

                    html += `<div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="small mb-2 fw-bold">@lang('Drag Items (or Click to Select)')</div>
                            <div class="d-flex flex-column gap-2">
                                ${st.pool.map(item => {
                                    const placed = placedSet.has(item);
                                    const sel = st.selected === item && !placed;
                                    return `<div class="plain-dd-chip ${placed ? 'is-placed' : ''} ${sel ? 'is-selected' : ''}" draggable="${!placed}" data-dd-item-q="${q.num}" data-dd-item="${esc(item)}">${hl(item)}</div>`;
                                }).join('')}
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="small mb-2 fw-bold">@lang('Targets (Click or Drop Here)')</div>
                            <div class="d-flex flex-column gap-2">
                                ${targets.map((t, tIdx) => {
                                    const pl = st.placements[tIdx];
                                    let cls = 'plain-dd-target';
                                    if (st.checked) cls += (pl === correctMap[t]) ? ' is-correct' : ' is-wrong';
                                    return `
                                        <div class="${cls}" data-dd-target="${q.num}:${tIdx}">
                                            <div class="small fw-bold mb-1">${hl(t)}</div>
                                            <div class="small">${pl ? hl(pl) : '<span class="opacity-50">Drop answer here...</span>'}</div>
                                        </div>
                                    `;
                                }).join('')}
                            </div>
                        </div>
                    </div>
                    <div class="d-flex gap-2 mb-3 flex-wrap">
                        <button type="button" class="btn btn--base btn--sm" data-dd-check="${q.num}">@lang('Check Match')</button>
                        <button type="button" class="btn btn--dark btn--sm" data-dd-autofill="${q.num}">@lang('Auto-Fill')</button>
                        <button type="button" class="btn btn--dark btn--sm" data-dd-reset="${q.num}">@lang('Reset')</button>
                    </div>`;

                    if (studyMode || st.checked) {
                        html += `<div class="p-3 rounded-2 mb-2" style="background: rgba(25, 135, 84, 0.12); border: 1px solid #198754;">
                            <div class="small fw-bold text-success mb-2">✓ @lang('Correct Arrangement')</div>
                            ${targets.map(t => `<div class="small py-1"><strong>${hl(t)}</strong> ← ${hl(correctMap[t] || '')}</div>`).join('')}
                        </div>`;
                    }
                }

                if (q.explanation && (studyMode || mcqChecked[q.num] || ddState[q.num]?.checked)) {
                    html += `<div class="mt-2">${q.explanation}</div>`;
                }

                card.innerHTML = html;
                bindCardEvents(card, q);
                return card;
            }

            function refreshCard(q) {
                const old = root.querySelector(`[data-qnum="${q.num}"]`);
                if (old) old.replaceWith(buildCard(q));
            }

            function bindCardEvents(card, q) {
                card.querySelectorAll('[data-plain-opt]').forEach(el => {
                    el.addEventListener('click', () => {
                        if (studyMode || mcqChecked[q.num]) return;
                        const idx = Number(el.dataset.plainOpt.split(':')[1]);
                        if (!mcqSel[q.num]) mcqSel[q.num] = new Set();
                        if (q.type === 'multiple_selection') {
                            mcqSel[q.num].has(idx) ? mcqSel[q.num].delete(idx) : mcqSel[q.num].add(idx);
                        } else {
                            mcqSel[q.num] = new Set([idx]);
                        }
                        refreshCard(q);
                    });
                });
                card.querySelector('[data-plain-check]')?.addEventListener('click', () => {
                    mcqChecked[q.num] = true;
                    refreshCard(q);
                });
                card.querySelector('[data-plain-reset]')?.addEventListener('click', () => {
                    delete mcqChecked[q.num];
                    delete mcqSel[q.num];
                    refreshCard(q);
                });

                card.querySelectorAll('[data-dd-item-q]').forEach(chip => {
                    chip.addEventListener('click', () => {
                        const item = chip.dataset.ddItem;
                        const st = ddState[q.num];
                        if (Object.values(st.placements).includes(item)) return;
                        st.selected = st.selected === item ? null : item;
                        refreshCard(q);
                    });
                    chip.addEventListener('dragstart', e => {
                        e.dataTransfer.setData('text/plain', chip.dataset.ddItem);
                        ddState[q.num].selected = chip.dataset.ddItem;
                    });
                });
                card.querySelectorAll('[data-dd-target]').forEach(tEl => {
                    tEl.addEventListener('dragover', e => e.preventDefault());
                    tEl.addEventListener('drop', e => {
                        e.preventDefault();
                        const item = e.dataTransfer.getData('text/plain') || ddState[q.num].selected;
                        const tIdx = Number(tEl.dataset.ddTarget.split(':')[1]);
                        if (item) {
                            Object.keys(ddState[q.num].placements).forEach(k => {
                                if (ddState[q.num].placements[k] === item) delete ddState[q.num].placements[k];
                            });
                            ddState[q.num].placements[tIdx] = item;
                            ddState[q.num].selected = null;
                            ddState[q.num].checked = false;
                            refreshCard(q);
                        }
                    });
                    tEl.addEventListener('click', () => {
                        const st = ddState[q.num];
                        const tIdx = Number(tEl.dataset.ddTarget.split(':')[1]);
                        if (st.selected) {
                            Object.keys(st.placements).forEach(k => {
                                if (st.placements[k] === st.selected) delete st.placements[k];
                            });
                            st.placements[tIdx] = st.selected;
                            st.selected = null;
                            st.checked = false;
                            refreshCard(q);
                        } else if (st.placements[tIdx]) {
                            delete st.placements[tIdx];
                            st.checked = false;
                            refreshCard(q);
                        }
                    });
                });
                card.querySelector('[data-dd-check]')?.addEventListener('click', () => {
                    ddState[q.num].checked = true;
                    refreshCard(q);
                });
                card.querySelector('[data-dd-autofill]')?.addEventListener('click', () => {
                    const targets = q.answer_data?.targets || [];
                    const correctMap = q.answer_data?.correctMatches || {};
                    ddState[q.num].placements = {};
                    targets.forEach((t, i) => { ddState[q.num].placements[i] = correctMap[t]; });
                    ddState[q.num].selected = null;
                    ddState[q.num].checked = true;
                    refreshCard(q);
                });
                card.querySelector('[data-dd-reset]')?.addEventListener('click', () => {
                    ddState[q.num].placements = {};
                    ddState[q.num].selected = null;
                    ddState[q.num].checked = false;
                    refreshCard(q);
                });
            }

            function renderNextChunk() {
                const limit = searchTerm ? filtered.length : Math.min(filtered.length, renderedCount + CHUNK);
                for (let i = renderedCount; i < limit; i++) {
                    root.appendChild(buildCard(filtered[i]));
                }
                renderedCount = limit;
                sentinel.textContent = renderedCount < filtered.length
                    ? `Loading more (${renderedCount} / ${filtered.length})...`
                    : (filtered.length === 0 ? 'No matching questions found.' : `Showing all ${filtered.length} questions.`);
            }

            if ('IntersectionObserver' in window) {
                const io = new IntersectionObserver(entries => {
                    if (entries.some(e => e.isIntersecting) && renderedCount < filtered.length) {
                        renderNextChunk();
                    }
                }, { rootMargin: '300px' });
                io.observe(sentinel);
            }

            const plainSearchInput = document.getElementById('plainSearchInput');
            plainSearchInput?.addEventListener('input', e => {
                searchTerm = e.target.value.trim().toLowerCase();
                applyFilter();
            });
            document.getElementById('plainSearchBtn')?.addEventListener('click', () => {
                if (!plainSearchInput) return;
                searchTerm = plainSearchInput.value.trim().toLowerCase();
                applyFilter();
            });
            document.getElementById('plainPasteBtn')?.addEventListener('click', async () => {
                try {
                    if (!navigator.clipboard || !navigator.clipboard.readText) {
                        if (typeof notify === 'function') notify('error', 'Clipboard access is not supported in this browser.');
                        return;
                    }
                    const text = (await navigator.clipboard.readText() || '').trim();
                    if (!text) {
                        if (typeof notify === 'function') notify('info', 'Clipboard is empty.');
                        return;
                    }
                    if (plainSearchInput) {
                        plainSearchInput.value = text;
                        plainSearchInput.focus();
                    }
                    searchTerm = text.toLowerCase();
                    applyFilter();
                } catch (err) {
                    if (typeof notify === 'function') notify('error', 'Please allow clipboard permission to paste.');
                }
            });
            document.querySelectorAll('[data-plain-filter]').forEach(btn => {
                btn.addEventListener('click', () => {
                    filterType = btn.dataset.plainFilter || 'all';
                    document.querySelectorAll('[data-plain-filter]').forEach(b => b.classList.toggle('active', b === btn));
                    const lbl = document.getElementById('plainFilterLabel');
                    if (lbl) lbl.textContent = btn.textContent.trim();
                    applyFilter();
                });
            });
            document.querySelectorAll('[data-plain-mode]').forEach(btn => {
                btn.addEventListener('click', () => {
                    studyMode = (btn.dataset.plainMode === 'study');
                    document.querySelectorAll('[data-plain-mode]').forEach(b => b.classList.toggle('active', b === btn));
                    const lbl = document.getElementById('plainModeLabel');
                    if (lbl) lbl.textContent = btn.textContent.trim();
                    const modeBtnIcon = document.querySelector('#plainModeBtn i');
                    if (modeBtnIcon) modeBtnIcon.className = studyMode ? 'las la-book-open me-1' : 'las la-pen me-1';
                    applyFilter();
                });
            });

            applyFilter();
        })();
    </script>
    @endpush
@endsection
