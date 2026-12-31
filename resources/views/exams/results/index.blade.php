<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $exam->name }} · Results</title>
    <script>
        try {
            if (localStorage.theme === 'dark' ||
                (!localStorage.theme && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                document.documentElement.classList.add('dark');
            }
        } catch (e) {}
    </script>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-background text-foreground antialiased">
    <header class="border-b bg-card text-card-foreground">
        <div class="mx-auto flex h-14 max-w-6xl items-center justify-between px-4 sm:px-6">
            <a href="{{ route('dashboard') }}" class="font-bold text-primary">JamaJoint</a>

            <div class="flex items-center gap-3">
                <button
                    type="button"
                    id="theme-toggle-btn"
                    class="inline-flex h-8 items-center justify-center rounded-lg border border-border bg-background px-3 text-xs font-medium text-foreground transition-colors hover:bg-muted"
                >
                    Toggle theme
                </button>
                <a
                    href="{{ route('dashboard') }}"
                    class="inline-flex h-8 items-center justify-center rounded-lg border border-border bg-background px-4 py-2 text-sm font-medium whitespace-nowrap shrink-0 transition-colors hover:bg-muted"
                >
                    &larr; Back
                </a>
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-6xl space-y-6 p-4 sm:p-6">
        {{-- Exam Details --}}
        <div class="flex flex-wrap items-start justify-between gap-4 rounded-lg border bg-card p-5 text-card-foreground">
            <div class="space-y-1">
                <p class="text-xs font-medium uppercase tracking-wider text-muted-foreground">Exam Results</p>
                <h1 class="text-xl font-semibold sm:text-2xl">{{ $exam->name }}</h1>
                <p class="text-sm text-muted-foreground">
                    {{ $exam->subject?->name }} · {{ $exam->form?->name }} · {{ $exam->academicYear?->name }}
                    @if($exam->gradingSystem)
                        · Grading: <span class="font-medium text-foreground">{{ $exam->gradingSystem->name }}</span>
                    @endif
                </p>
            </div>

            <div class="flex flex-col items-start gap-2 sm:items-end">
                {{-- Prominent Download Results Dropdown --}}
                <div class="relative inline-block" id="download-results-wrapper">
                    <button
                        type="button"
                        id="download-results-btn"
                        aria-haspopup="menu"
                        aria-expanded="false"
                        class="inline-flex h-9 items-center gap-2 rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground shadow-sm transition-colors hover:bg-primary/90"
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                            <polyline points="7 10 12 15 17 10"/>
                            <line x1="12" x2="12" y1="15" y2="3"/>
                        </svg>
                        <span>Download Results</span>
                        <svg xmlns="http://www.w3.org/2000/svg" class="size-4 opacity-80" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="m6 9 6 6 6-6"/>
                        </svg>
                    </button>

                    <div
                        id="download-results-menu"
                        role="menu"
                        aria-label="Download Results options"
                        class="hidden fixed z-50 overflow-hidden rounded-lg border border-border bg-card p-1.5 text-card-foreground shadow-lg"
                    >
                        <button
                            type="button"
                            role="menuitem"
                            data-pdf-url="{{ route('exams.results.pdf.school-ranking', [$exam->id, $exam->slug]) }}"
                            data-pdf-label="School Ranking (PDF)"
                            class="flex w-full rounded-md px-3 py-2 text-left text-sm font-medium text-foreground transition-colors hover:bg-accent hover:text-accent-foreground"
                        >
                            School Ranking (PDF)
                        </button>

                        <button
                            type="button"
                            role="menuitem"
                            data-pdf-url="{{ route('exams.results.pdf.my-school', [$exam->id, $exam->slug]) }}"
                            data-pdf-label="My School Results (PDF)"
                            class="flex w-full rounded-md px-3 py-2 text-left text-sm font-medium text-foreground transition-colors hover:bg-accent hover:text-accent-foreground"
                        >
                            My School Results (PDF)
                        </button>

                        <button
                            type="button"
                            role="menuitem"
                            data-pdf-url="{{ route('exams.results.pdf.overall-students', [$exam->id, $exam->slug]) }}"
                            data-pdf-label="Overall Student Ranking (PDF)"
                            class="flex w-full rounded-md px-3 py-2 text-left text-sm font-medium text-foreground transition-colors hover:bg-accent hover:text-accent-foreground"
                        >
                            Overall Student Ranking (PDF)
                        </button>

                        <button
                            type="button"
                            role="menuitem"
                            data-pdf-url="{{ route('exams.results.pdf.top-students', [$exam->id, $exam->slug]) }}"
                            data-pdf-label="Top Students (PDF)"
                            class="flex w-full rounded-md px-3 py-2 text-left text-sm font-medium text-foreground transition-colors hover:bg-accent hover:text-accent-foreground"
                        >
                            Top Students (PDF)
                        </button>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <span class="shrink-0 rounded bg-green-100 px-2.5 py-0.5 text-xs font-medium text-green-700 dark:bg-green-950 dark:text-green-300">
                        {{ ucfirst($exam->status) }}
                    </span>
                    @if(!empty($results['version']))
                        <span class="text-xs text-muted-foreground">
                            Snapshot v{{ $results['version'] }}
                            @if(!empty($results['computed_at']))
                                · Updated {{ $results['computed_at']->diffForHumans() }}
                            @endif
                        </span>
                    @endif
                </div>
            </div>
        </div>

        {{-- Analytics Cards --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
            <div class="rounded-lg border bg-card p-4 text-card-foreground">
                <div class="text-xs font-medium uppercase tracking-wider text-muted-foreground">Participating Schools</div>
                <div class="mt-2 text-2xl font-semibold">{{ number_format($results['participating_schools_count']) }}</div>
            </div>

            <div class="rounded-lg border bg-card p-4 text-card-foreground">
                <div class="text-xs font-medium uppercase tracking-wider text-muted-foreground">Students</div>
                <div class="mt-2 text-2xl font-semibold">{{ number_format($results['total_students_count']) }}</div>
                <div class="mt-1 text-xs text-muted-foreground">
                    Male: <span class="font-medium text-foreground">{{ number_format($results['male_students_count']) }}</span>
                    · Female: <span class="font-medium text-foreground">{{ number_format($results['female_students_count']) }}</span>
                </div>
            </div>

            <div class="rounded-lg border bg-card p-4 text-card-foreground">
                <div class="text-xs font-medium uppercase tracking-wider text-muted-foreground">Overall Mean Score</div>
                <div class="mt-2 text-2xl font-semibold">{{ $results['mean_score'] }}</div>
            </div>

            <div class="rounded-lg border bg-card p-4 text-card-foreground">
                <div class="text-xs font-medium uppercase tracking-wider text-muted-foreground">Overall Mean Grade</div>
                <div class="mt-2 text-2xl font-semibold">{{ $results['mean_grade'] ?? '-' }}</div>
            </div>

            <div class="rounded-lg border bg-card p-4 text-card-foreground">
                <div class="text-xs font-medium uppercase tracking-wider text-muted-foreground">Percentage Pass</div>
                <div class="mt-2 text-2xl font-semibold">{{ $results['pass_percentage'] }}%</div>
            </div>
        </div>

        {{-- Analysis Report Links --}}
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <a
                href="{{ route('exams.results.schools', [$exam->id, $exam->slug]) }}"
                class="flex items-center justify-between rounded-lg border bg-card px-4 py-3 text-sm font-medium text-card-foreground transition-colors hover:bg-accent hover:text-accent-foreground"
            >
                <span>School Ranking</span>
                <span class="text-muted-foreground">&rarr;</span>
            </a>

            <a
                href="{{ route('exams.results.my-school', [$exam->id, $exam->slug]) }}"
                class="flex items-center justify-between rounded-lg border bg-card px-4 py-3 text-sm font-medium text-card-foreground transition-colors hover:bg-accent hover:text-accent-foreground"
            >
                <span>My School Results</span>
                <span class="text-muted-foreground">&rarr;</span>
            </a>

            <a
                href="{{ route('exams.results.students', [$exam->id, $exam->slug]) }}"
                class="flex items-center justify-between rounded-lg border bg-card px-4 py-3 text-sm font-medium text-card-foreground transition-colors hover:bg-accent hover:text-accent-foreground"
            >
                <span>Overall Student Ranking</span>
                <span class="text-muted-foreground">&rarr;</span>
            </a>

            <a
                href="{{ route('exams.results.top-students', [$exam->id, $exam->slug]) }}"
                class="flex items-center justify-between rounded-lg border bg-card px-4 py-3 text-sm font-medium text-card-foreground transition-colors hover:bg-accent hover:text-accent-foreground"
            >
                <span>Top Students</span>
                <span class="text-muted-foreground">&rarr;</span>
            </a>
        </div>

        {{-- Overall Paper Performance --}}
        <div class="rounded-lg border bg-card text-card-foreground">
            <div class="border-b px-4 py-3">
                <h2 class="font-semibold">Overall Paper Performance</h2>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b text-left text-muted-foreground">
                            <th class="px-4 py-2.5 font-medium">Paper</th>
                            <th class="px-4 py-2.5 font-medium">Entry</th>
                            <th class="px-4 py-2.5 font-medium">Mean</th>
                            <th class="px-4 py-2.5 font-medium">Grade</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($results['paper_performance'] as $index => $paper)
                            <tr class="border-b last:border-0 hover:bg-muted/30">
                                <td class="whitespace-nowrap px-4 py-2.5 font-medium">{{ $paper['name'] }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5">{{ number_format($paper['eligible_students_count'] ?? 0) }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 font-medium">{{ $paper['mean_score'] ?? '0.0000' }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5">
                                    <span class="inline-flex rounded bg-primary/10 px-2 py-0.5 text-xs font-semibold text-primary">
                                        {{ $paper['mean_grade'] ?? '-' }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-8 text-center text-muted-foreground">
                                    No paper performance data available yet.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    {{-- PDF Progress Modal --}}
    <div id="pdf-progress-modal" role="dialog" aria-modal="true" aria-labelledby="pdf-modal-title" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
        <div class="w-full max-w-md rounded-lg border border-border bg-card p-5 text-card-foreground shadow-xl">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <h3 id="pdf-modal-title" class="text-base font-semibold text-foreground">
                        Please wait, generating your results report...
                    </h3>
                    <p id="pdf-modal-report-label" class="mt-0.5 text-xs text-muted-foreground"></p>
                </div>
                <button type="button" id="pdf-modal-close-x" class="hidden rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground" aria-label="Close">&times;</button>
            </div>

            <div id="pdf-modal-progress-wrap" class="mt-4 space-y-2">
                <div class="h-2.5 w-full overflow-hidden rounded-full bg-muted">
                    <div id="pdf-modal-progress-bar" class="h-full rounded-full bg-primary transition-all duration-300" style="width: 2%;"></div>
                </div>
                <div class="flex items-center justify-between gap-2 text-xs text-muted-foreground">
                    <span id="pdf-modal-stage">Preparing examination data...</span>
                    <span id="pdf-modal-percent" class="font-semibold tabular-nums text-foreground">2%</span>
                </div>
            </div>

            <div id="pdf-modal-success" class="hidden mt-4 rounded-md border border-green-200 bg-green-50 p-3 text-xs text-green-800 dark:border-green-900 dark:bg-green-950/60 dark:text-green-200">
                <p id="pdf-modal-success-text" class="font-medium"></p>
                <a id="pdf-modal-download-link" href="#" class="mt-1 inline-block font-semibold underline">Click here if download did not start</a>
            </div>

            <div id="pdf-modal-error" class="hidden mt-4 rounded-md border border-destructive/30 bg-destructive/5 p-3 text-xs text-destructive"></div>

            <div id="pdf-modal-actions" class="hidden mt-4 flex justify-end gap-2">
                <button type="button" id="pdf-modal-retry-btn" class="hidden inline-flex h-8 items-center rounded-md bg-primary px-3 text-xs font-semibold text-primary-foreground hover:bg-primary/90">
                    Retry
                </button>
                <button type="button" id="pdf-modal-close-btn" class="inline-flex h-8 items-center rounded-md border border-border bg-background px-3 text-xs font-medium text-foreground hover:bg-muted">
                    Close
                </button>
            </div>
        </div>
    </div>

    <script>
        document.getElementById('theme-toggle-btn')?.addEventListener('click', function () {
            const isDark = document.documentElement.classList.toggle('dark');
            try {
                localStorage.theme = isDark ? 'dark' : 'light';
            } catch (e) {}
        });

        (function () {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const wrapper = document.getElementById('download-results-wrapper');
            const toggleBtn = document.getElementById('download-results-btn');
            const menu = document.getElementById('download-results-menu');
            const modal = document.getElementById('pdf-progress-modal');
            const titleEl = document.getElementById('pdf-modal-title');
            const labelEl = document.getElementById('pdf-modal-report-label');
            const progressWrap = document.getElementById('pdf-modal-progress-wrap');
            const progressBar = document.getElementById('pdf-modal-progress-bar');
            const stageEl = document.getElementById('pdf-modal-stage');
            const percentEl = document.getElementById('pdf-modal-percent');
            const successBox = document.getElementById('pdf-modal-success');
            const successText = document.getElementById('pdf-modal-success-text');
            const downloadLink = document.getElementById('pdf-modal-download-link');
            const errorBox = document.getElementById('pdf-modal-error');
            const actionsWrap = document.getElementById('pdf-modal-actions');
            const retryBtn = document.getElementById('pdf-modal-retry-btn');
            const closeBtn = document.getElementById('pdf-modal-close-btn');
            const closeX = document.getElementById('pdf-modal-close-x');

            let inFlight = false;
            let pollTimer = null;
            let lastRequest = null;

            function positionMenu() {
                if (!menu || !toggleBtn) return;
                const rect = toggleBtn.getBoundingClientRect();
                const vw = window.innerWidth;
                const margin = 12;
                const width = Math.min(264, vw - margin * 2);
                let left = rect.right - width;
                if (left < margin) {
                    left = Math.min(rect.left, vw - width - margin);
                }
                left = Math.max(margin, Math.min(left, vw - width - margin));
                menu.style.width = width + 'px';
                menu.style.left = left + 'px';
                menu.style.top = (rect.bottom + 6) + 'px';
            }

            function setMenuOpen(open) {
                if (!menu || !toggleBtn) return;
                if (open) {
                    positionMenu();
                }
                menu.classList.toggle('hidden', !open);
                toggleBtn.setAttribute('aria-expanded', String(open));
            }

            window.addEventListener('resize', function () {
                if (menu && !menu.classList.contains('hidden')) {
                    positionMenu();
                }
            });
            window.addEventListener('scroll', function () {
                if (menu && !menu.classList.contains('hidden')) {
                    positionMenu();
                }
            }, true);

            function triggerDownload(url, fileName) {
                const a = document.createElement('a');
                a.href = url;
                if (fileName) a.setAttribute('download', fileName);
                a.style.display = 'none';
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
            }

            function showProgress(label, pct, stage) {
                titleEl.textContent = 'Please wait, generating your results report...';
                labelEl.textContent = label;
                progressWrap.classList.remove('hidden');
                successBox.classList.add('hidden');
                errorBox.classList.add('hidden');
                actionsWrap.classList.add('hidden');
                closeX.classList.add('hidden');
                const clamped = Math.max(2, Math.min(100, Number(pct) || 2));
                progressBar.style.width = clamped + '%';
                percentEl.textContent = clamped + '%';
                stageEl.textContent = stage || 'Preparing examination data...';
                modal.classList.remove('hidden');
            }

            function showCompleted(label, data) {
                inFlight = false;
                toggleBtn.disabled = false;
                titleEl.textContent = 'Your report is ready';
                labelEl.textContent = label;
                progressWrap.classList.add('hidden');
                errorBox.classList.add('hidden');
                successBox.classList.remove('hidden');
                actionsWrap.classList.remove('hidden');
                retryBtn.classList.add('hidden');
                closeX.classList.remove('hidden');
                const pages = data.page_count ? ` (${data.page_count} page${data.page_count === 1 ? '' : 's'})` : '';
                successText.textContent = `PDF generated successfully${pages}. Your download has started automatically.`;
                downloadLink.href = data.download_url;
                triggerDownload(data.download_url, data.file_name);
            }

            function showError(label, message, retryUrl) {
                inFlight = false;
                toggleBtn.disabled = false;
                titleEl.textContent = 'Report generation failed';
                labelEl.textContent = label;
                progressWrap.classList.add('hidden');
                successBox.classList.add('hidden');
                errorBox.classList.remove('hidden');
                errorBox.textContent = message || 'Report generation failed. Please try again.';
                actionsWrap.classList.remove('hidden');
                closeX.classList.remove('hidden');
                if (retryUrl || lastRequest?.url) {
                    retryBtn.classList.remove('hidden');
                    retryBtn.dataset.retryUrl = retryUrl || lastRequest.url;
                } else {
                    retryBtn.classList.add('hidden');
                }
            }

            function poll(statusUrl, label) {
                if (pollTimer) clearTimeout(pollTimer);
                pollTimer = setTimeout(async () => {
                    try {
                        const res = await fetch(statusUrl, {
                            headers: { 'Accept': 'application/json' },
                            credentials: 'same-origin',
                        });
                        const data = await res.json();
                        if (!res.ok) {
                            showError(label, data.message || 'Could not check report status.');
                            return;
                        }
                        if (data.status === 'completed' && data.download_url) {
                            showCompleted(label, data);
                            return;
                        }
                        if (data.status === 'failed') {
                            showError(label, data.error_message, data.retry_url);
                            return;
                        }
                        showProgress(label, data.progress, data.stage);
                        poll(data.status_url || statusUrl, label);
                    } catch (e) {
                        showError(label, 'Network error while checking report progress.');
                    }
                }, 1200);
            }

            async function startRequest(url, label) {
                if (inFlight) return;
                inFlight = true;
                toggleBtn.disabled = true;
                lastRequest = { url, label };
                setMenuOpen(false);
                showProgress(label, 2, 'Preparing examination data...');

                try {
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        credentials: 'same-origin',
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) {
                        showError(label, data.message || 'Unable to start report generation.');
                        return;
                    }
                    if (data.status === 'completed' && data.download_url) {
                        showCompleted(label, data);
                        return;
                    }
                    if (data.status === 'failed') {
                        showError(label, data.error_message, data.retry_url);
                        return;
                    }
                    showProgress(label, data.progress, data.stage);
                    if (data.status_url) {
                        poll(data.status_url, label);
                    }
                } catch (e) {
                    showError(label, 'Network error while requesting report.');
                }
            }

            toggleBtn?.addEventListener('click', function () {
                if (inFlight) return;
                setMenuOpen(menu.classList.contains('hidden'));
            });

            menu?.querySelectorAll('[data-pdf-url]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    startRequest(btn.dataset.pdfUrl, btn.dataset.pdfLabel);
                });
            });

            retryBtn?.addEventListener('click', function () {
                if (!lastRequest) return;
                startRequest(retryBtn.dataset.retryUrl || lastRequest.url, lastRequest.label);
            });

            function closeModal() {
                if (inFlight) return;
                modal.classList.add('hidden');
            }

            closeBtn?.addEventListener('click', closeModal);
            closeX?.addEventListener('click', closeModal);

            document.addEventListener('click', function (e) {
                if (wrapper && !wrapper.contains(e.target)) {
                    setMenuOpen(false);
                }
            });

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') {
                    setMenuOpen(false);
                    if (!inFlight) closeModal();
                }
            });
        })();
    </script>
</body>
</html>
