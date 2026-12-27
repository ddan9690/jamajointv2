import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import axios from 'axios';
import {
    ArrowDown,
    ArrowLeft,
    ArrowUp,
    ArrowUpDown,
    ChevronLeft,
    ChevronRight,
    ChevronsLeft,
    ChevronsRight,
    CircleAlert,
    Columns3,
    LayoutList,
    Loader2,
    RotateCcw,
    Search,
    Trophy,
    X,
} from 'lucide-react';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';

function formatNumber(value) {
    return Number(value ?? 0).toLocaleString();
}

function SortIcon({ active, direction }) {
    if (!active) {
        return <ArrowUpDown className="size-3 shrink-0 opacity-50" />;
    }
    return direction === 'asc' ? (
        <ArrowUp className="size-3 shrink-0 text-primary" />
    ) : (
        <ArrowDown className="size-3 shrink-0 text-primary" />
    );
}

function StreamAnalysisSection({ streamAnalysis }) {
    // Default to Compact View; toggling never reloads or calls the backend.
    const [showDetailed, setShowDetailed] = useState(false);
    const [canScrollLeft, setCanScrollLeft] = useState(false);
    const [canScrollRight, setCanScrollRight] = useState(false);
    const scrollRef = useRef(null);

    const gradeColumns = useMemo(
        () => streamAnalysis?.grades ?? [],
        [streamAnalysis?.grades]
    );
    const streams = useMemo(
        () => streamAnalysis?.streams ?? [],
        [streamAnalysis?.streams]
    );
    const overall = streamAnalysis?.overall ?? {
        entry: 0,
        grades: {},
        mean_score: '0.0000',
        mean_grade: null,
    };

    const hasGrades = gradeColumns.length > 0;
    const isDetailed = showDetailed && hasGrades;

    const updateScrollButtons = useCallback(() => {
        const el = scrollRef.current;
        if (!el) {
            setCanScrollLeft(false);
            setCanScrollRight(false);
            return;
        }
        setCanScrollLeft(el.scrollLeft > 2);
        setCanScrollRight(el.scrollLeft + el.clientWidth < el.scrollWidth - 2);
    }, []);

    useEffect(() => {
        const el = scrollRef.current;
        if (!el) return;

        updateScrollButtons();
        el.addEventListener('scroll', updateScrollButtons, { passive: true });
        window.addEventListener('resize', updateScrollButtons);

        let resizeObserver;
        if (typeof ResizeObserver !== 'undefined') {
            resizeObserver = new ResizeObserver(updateScrollButtons);
            resizeObserver.observe(el);
        }

        return () => {
            el.removeEventListener('scroll', updateScrollButtons);
            window.removeEventListener('resize', updateScrollButtons);
            resizeObserver?.disconnect();
        };
    }, [updateScrollButtons, isDetailed, streams.length, gradeColumns.length]);

    const scrollTable = (direction) => {
        scrollRef.current?.scrollBy({
            left: direction === 'left' ? -260 : 260,
            behavior: 'smooth',
        });
    };

    const colSpan = 4 + (isDetailed ? gradeColumns.length : 0);

    return (
        <section className="rounded-lg border bg-card text-card-foreground">
            <div className="flex flex-wrap items-center justify-between gap-2 border-b px-3 py-2 sm:px-4">
                <h2 className="text-xs font-bold tracking-wider text-foreground uppercase sm:text-sm">
                    Stream Analysis
                </h2>

                <div className="flex flex-wrap items-center gap-2">
                    {/* Compact / Detailed Toggle */}
                    <div
                        role="group"
                        aria-label="Stream analysis view mode"
                        className="inline-flex rounded-md border bg-muted p-0.5"
                    >
                        <button
                            type="button"
                            onClick={() => setShowDetailed(false)}
                            aria-pressed={!isDetailed}
                            className={`inline-flex items-center gap-1 rounded px-2.5 py-1 text-[11px] font-medium whitespace-nowrap transition-colors ${
                                !isDetailed
                                    ? 'bg-card text-foreground shadow-xs'
                                    : 'text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            <LayoutList className="size-3" />
                            Compact View
                        </button>
                        <button
                            type="button"
                            onClick={() => setShowDetailed(true)}
                            disabled={!hasGrades}
                            aria-pressed={isDetailed}
                            className={`inline-flex items-center gap-1 rounded px-2.5 py-1 text-[11px] font-medium whitespace-nowrap transition-colors disabled:cursor-not-allowed disabled:opacity-50 ${
                                isDetailed
                                    ? 'bg-card text-foreground shadow-xs'
                                    : 'text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            <Columns3 className="size-3" />
                            Detailed View
                        </button>
                    </div>

                    {(canScrollLeft || canScrollRight) && (
                        <div className="inline-flex items-center gap-1">
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                onClick={() => scrollTable('left')}
                                disabled={!canScrollLeft}
                                aria-label="Scroll stream analysis left"
                                className="size-7 shrink-0"
                            >
                                <ChevronLeft className="size-3.5" />
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                onClick={() => scrollTable('right')}
                                disabled={!canScrollRight}
                                aria-label="Scroll stream analysis right"
                                className="size-7 shrink-0"
                            >
                                <ChevronRight className="size-3.5" />
                            </Button>
                        </div>
                    )}
                </div>
            </div>

            <div
                ref={scrollRef}
                className="max-h-[60vh] overflow-auto scroll-smooth"
            >
                <table className="w-full border-collapse text-xs">
                    <thead className="sticky top-0 z-20">
                        <tr className="border-b-2 border-border bg-muted text-foreground">
                            <th
                                className={`bg-muted px-3 py-2 text-left text-[11px] font-bold tracking-wide uppercase whitespace-nowrap sm:px-4 ${
                                    isDetailed
                                        ? 'sticky left-0 z-30 min-w-32 max-w-44 border-r border-border'
                                        : 'min-w-36'
                                }`}
                            >
                                Stream
                            </th>

                            {isDetailed ? (
                                <>
                                    {gradeColumns.map((grade) => (
                                        <th
                                            key={grade}
                                            className="min-w-12 bg-muted px-2 py-2 text-right text-[11px] font-bold whitespace-nowrap"
                                        >
                                            {grade}
                                        </th>
                                    ))}
                                    <th className="min-w-16 border-l border-border bg-muted px-2.5 py-2 text-right text-[11px] font-bold tracking-wide uppercase whitespace-nowrap sm:px-3">
                                        Entry
                                    </th>
                                    <th className="min-w-22 bg-muted px-2.5 py-2 text-right text-[11px] font-bold tracking-wide uppercase whitespace-nowrap sm:px-3">
                                        Mean Score
                                    </th>
                                    <th className="min-w-20 bg-muted px-2.5 py-2 text-center text-[11px] font-bold tracking-wide uppercase whitespace-nowrap sm:px-3">
                                        Mean Grade
                                    </th>
                                </>
                            ) : (
                                <>
                                    <th className="min-w-16 bg-muted px-3 py-2 text-right text-[11px] font-bold tracking-wide uppercase whitespace-nowrap sm:px-4">
                                        Entry
                                    </th>
                                    <th className="min-w-20 bg-muted px-3 py-2 text-center text-[11px] font-bold tracking-wide uppercase whitespace-nowrap sm:px-4">
                                        Mean Grade
                                    </th>
                                    <th className="min-w-24 bg-muted px-3 py-2 text-right text-[11px] font-bold tracking-wide uppercase whitespace-nowrap sm:px-4">
                                        Mean Score
                                    </th>
                                </>
                            )}
                        </tr>
                    </thead>

                    <tbody>
                        {streams.length === 0 ? (
                            <tr>
                                <td
                                    colSpan={colSpan}
                                    className="px-4 py-8 text-center text-muted-foreground"
                                >
                                    No streams found for your school in this examination.
                                </td>
                            </tr>
                        ) : (
                            streams.map((stream) => {
                                const isTop = stream.has_entries && stream.position === 1;
                                const rowBg = isTop
                                    ? 'bg-green-50 dark:bg-green-950'
                                    : 'bg-card';
                                const hoverBg = isTop
                                    ? 'hover:bg-green-100/70 dark:hover:bg-green-900/50'
                                    : 'hover:bg-muted/50';
                                const stickyBg = isTop
                                    ? 'bg-green-50 group-hover:bg-green-100 dark:bg-green-950 dark:group-hover:bg-green-900'
                                    : 'bg-card group-hover:bg-muted';

                                return (
                                    <tr
                                        key={stream.stream_id || stream.name}
                                        className={`group border-b border-border/70 transition-colors last:border-0 ${rowBg} ${hoverBg}`}
                                    >
                                        <td
                                            className={`px-3 py-1.5 font-medium whitespace-nowrap transition-colors sm:px-4 ${
                                                isDetailed
                                                    ? `sticky left-0 z-10 min-w-32 max-w-44 truncate border-r border-border/70 ${stickyBg}`
                                                    : ''
                                            } ${
                                                isTop
                                                    ? 'text-green-800 dark:text-green-200'
                                                    : stream.has_entries
                                                      ? 'text-foreground'
                                                      : 'text-muted-foreground'
                                            }`}
                                            title={stream.position ? `${stream.name} (Rank #${stream.position})` : stream.name}
                                        >
                                            <span className="inline-flex items-center gap-1.5">
                                                {isTop && <Trophy className="size-3 shrink-0 text-green-700 dark:text-green-300" />}
                                                <span>{stream.name}</span>
                                            </span>
                                        </td>

                                        {isDetailed ? (
                                            <>
                                                {gradeColumns.map((grade) => {
                                                    const count = Number(stream.grades?.[grade] ?? 0);
                                                    return (
                                                        <td
                                                            key={grade}
                                                            className={`px-2 py-1.5 text-right tabular-nums whitespace-nowrap ${
                                                                count > 0
                                                                    ? 'text-foreground'
                                                                    : 'text-muted-foreground/60'
                                                            }`}
                                                        >
                                                            {formatNumber(count)}
                                                        </td>
                                                    );
                                                })}
                                                <td className="border-l border-border/70 px-2.5 py-1.5 text-right font-medium tabular-nums whitespace-nowrap text-foreground sm:px-3">
                                                    {formatNumber(stream.entry)}
                                                </td>
                                                <td
                                                    className={`px-2.5 py-1.5 text-right font-semibold tabular-nums whitespace-nowrap sm:px-3 ${
                                                        isTop
                                                            ? 'text-green-800 dark:text-green-200'
                                                            : stream.has_entries
                                                              ? 'text-foreground'
                                                              : 'text-muted-foreground'
                                                    }`}
                                                >
                                                    {stream.mean_score}
                                                </td>
                                                <td className="px-2.5 py-1.5 text-center whitespace-nowrap sm:px-3">
                                                    {stream.mean_grade ? (
                                                        <span className="inline-flex rounded bg-primary/10 px-1.5 py-0.5 text-[11px] font-semibold text-primary">
                                                            {stream.mean_grade}
                                                        </span>
                                                    ) : (
                                                        <span className="text-muted-foreground">—</span>
                                                    )}
                                                </td>
                                            </>
                                        ) : (
                                            <>
                                                <td className="px-3 py-1.5 text-right font-medium tabular-nums whitespace-nowrap text-foreground sm:px-4">
                                                    {formatNumber(stream.entry)}
                                                </td>
                                                <td className="px-3 py-1.5 text-center whitespace-nowrap sm:px-4">
                                                    {stream.mean_grade ? (
                                                        <span className="inline-flex rounded bg-primary/10 px-1.5 py-0.5 text-[11px] font-semibold text-primary">
                                                            {stream.mean_grade}
                                                        </span>
                                                    ) : (
                                                        <span className="text-muted-foreground">—</span>
                                                    )}
                                                </td>
                                                <td
                                                    className={`px-3 py-1.5 text-right font-semibold tabular-nums whitespace-nowrap sm:px-4 ${
                                                        isTop
                                                            ? 'text-green-800 dark:text-green-200'
                                                            : stream.has_entries
                                                              ? 'text-foreground'
                                                              : 'text-muted-foreground'
                                                    }`}
                                                >
                                                    {stream.mean_score}
                                                </td>
                                            </>
                                        )}
                                    </tr>
                                );
                            })
                        )}
                    </tbody>

                    {streams.length > 0 && (
                        <tfoot>
                            <tr className="border-t-2 border-border bg-muted font-semibold text-foreground">
                                <td
                                    className={`bg-muted px-3 py-2 text-left uppercase tracking-wide sm:px-4 ${
                                        isDetailed
                                            ? 'sticky left-0 z-10 min-w-32 max-w-44 border-r border-border'
                                            : ''
                                    }`}
                                >
                                    OVERALL
                                </td>

                                {isDetailed ? (
                                    <>
                                        {gradeColumns.map((grade) => (
                                            <td
                                                key={grade}
                                                className="px-2 py-2 text-right tabular-nums whitespace-nowrap"
                                            >
                                                {formatNumber(overall.grades?.[grade] ?? 0)}
                                            </td>
                                        ))}
                                        <td className="border-l border-border px-2.5 py-2 text-right tabular-nums whitespace-nowrap sm:px-3">
                                            {formatNumber(overall.entry)}
                                        </td>
                                        <td className="px-2.5 py-2 text-right tabular-nums whitespace-nowrap sm:px-3">
                                            {overall.mean_score}
                                        </td>
                                        <td className="px-2.5 py-2 text-center whitespace-nowrap sm:px-3">
                                            {overall.mean_grade ? (
                                                <span className="inline-flex rounded bg-primary px-1.5 py-0.5 text-[11px] font-semibold text-primary-foreground">
                                                    {overall.mean_grade}
                                                </span>
                                            ) : (
                                                '—'
                                            )}
                                        </td>
                                    </>
                                ) : (
                                    <>
                                        <td className="px-3 py-2 text-right tabular-nums whitespace-nowrap sm:px-4">
                                            {formatNumber(overall.entry)}
                                        </td>
                                        <td className="px-3 py-2 text-center whitespace-nowrap sm:px-4">
                                            {overall.mean_grade ? (
                                                <span className="inline-flex rounded bg-primary px-1.5 py-0.5 text-[11px] font-semibold text-primary-foreground">
                                                    {overall.mean_grade}
                                                </span>
                                            ) : (
                                                '—'
                                            )}
                                        </td>
                                        <td className="px-3 py-2 text-right tabular-nums whitespace-nowrap sm:px-4">
                                            {overall.mean_score}
                                        </td>
                                    </>
                                )}
                            </tr>
                        </tfoot>
                    )}
                </table>
            </div>
        </section>
    );
}

export default function MySchoolResults({
    exam,
    school,
    hasSchool,
    notice,
    results,
    resultsUrl,
    dataUrl,
}) {
    const initialMeta = results?.students?.meta ?? {
        current_page: 1,
        per_page: 50,
        last_page: 1,
        total: 0,
        total_eligible: 0,
        from: 0,
        to: 0,
        has_prev: false,
        has_next: false,
        search: '',
        stream: '',
        gender: '',
        grade: '',
        sort: 'position',
        direction: 'asc',
    };

    const [studentsState, setStudentsState] = useState(
        results?.students ?? { data: [], meta: initialMeta }
    );
    const [searchInput, setSearchInput] = useState(initialMeta.search ?? '');
    const [streamFilter, setStreamFilter] = useState(initialMeta.stream ?? '');
    const [genderFilter, setGenderFilter] = useState(initialMeta.gender ?? '');
    const [gradeFilter, setGradeFilter] = useState(initialMeta.grade ?? '');
    const [sortField, setSortField] = useState(initialMeta.sort ?? 'position');
    const [sortDirection, setSortDirection] = useState(initialMeta.direction ?? 'asc');
    const [perPage, setPerPage] = useState(initialMeta.per_page ?? 50);

    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);
    const [canScrollLeft, setCanScrollLeft] = useState(false);
    const [canScrollRight, setCanScrollRight] = useState(false);

    const scrollRef = useRef(null);
    const requestCounter = useRef(0);
    const abortControllerRef = useRef(null);
    const isInitialMount = useRef(true);

    const overview = results?.overview ?? {
        entry: 0,
        mean_score: '0.0000',
        mean_grade: null,
        position: null,
        participating_schools_count: 0,
    };
    const papers = useMemo(() => results?.papers ?? [], [results?.papers]);
    const filterOptions = results?.filters ?? {
        streams: [],
        grades: [],
        genders: [
            { value: 'M', label: 'Male' },
            { value: 'F', label: 'Female' },
        ],
    };

    const rows = studentsState.data ?? [];
    const meta = studentsState.meta ?? initialMeta;
    const currentPage = meta.current_page ?? 1;
    const lastPage = meta.last_page ?? 1;
    const isPublished = exam.status === 'published';

    const metaParts = [
        exam.year,
        exam.term ? `Term ${exam.term}` : null,
        exam.form,
        exam.subject,
    ].filter(Boolean);

    const hasActiveFilters =
        searchInput.trim() !== '' ||
        streamFilter !== '' ||
        genderFilter !== '' ||
        gradeFilter !== '' ||
        sortField !== 'position' ||
        sortDirection !== 'asc';

    const fetchMeritList = useCallback(
        async (params) => {
            if (!hasSchool) return;

            abortControllerRef.current?.abort();
            const controller = new AbortController();
            abortControllerRef.current = controller;
            const reqId = ++requestCounter.current;

            setLoading(true);
            setError(null);

            try {
                const { data } = await axios.get(dataUrl, {
                    params: {
                        page: params.page ?? 1,
                        per_page: params.perPage ?? perPage,
                        search: params.search?.trim() || undefined,
                        stream: params.stream || undefined,
                        gender: params.gender || undefined,
                        grade: params.grade || undefined,
                        sort: params.sort ?? sortField,
                        direction: params.direction ?? sortDirection,
                    },
                    signal: controller.signal,
                });

                if (reqId !== requestCounter.current) return;
                if (data?.results?.students) {
                    setStudentsState(data.results.students);
                }
            } catch (err) {
                if (
                    axios.isCancel?.(err) ||
                    err?.name === 'CanceledError' ||
                    err?.code === 'ERR_CANCELED'
                ) {
                    return;
                }
                if (reqId !== requestCounter.current) return;
                setError(
                    err?.response?.data?.message ||
                        'Could not load student merit list. Please try again.'
                );
            } finally {
                if (reqId === requestCounter.current) {
                    setLoading(false);
                }
            }
        },
        [dataUrl, hasSchool, perPage, sortDirection, sortField]
    );

    useEffect(() => {
        return () => {
            abortControllerRef.current?.abort();
        };
    }, []);

    // Debounced server-side search/filter/sort refetch (resets to page 1)
    useEffect(() => {
        if (!hasSchool) return;
        if (isInitialMount.current) {
            isInitialMount.current = false;
            return;
        }

        const timer = setTimeout(() => {
            fetchMeritList({
                page: 1,
                perPage,
                search: searchInput,
                stream: streamFilter,
                gender: genderFilter,
                grade: gradeFilter,
                sort: sortField,
                direction: sortDirection,
            });
        }, 300);

        return () => clearTimeout(timer);
    }, [
        hasSchool,
        searchInput,
        streamFilter,
        genderFilter,
        gradeFilter,
        sortField,
        sortDirection,
        perPage,
        fetchMeritList,
    ]);

    const handleSort = (field) => {
        if (sortField === field) {
            setSortDirection((prev) => (prev === 'asc' ? 'desc' : 'asc'));
            return;
        }
        setSortField(field);
        // Natural first-click direction: highest avg/grade first, lowest position/A-Z first
        setSortDirection(field === 'avg' || field === 'grade' ? 'desc' : 'asc');
    };

    const handleResetFilters = () => {
        setSearchInput('');
        setStreamFilter('');
        setGenderFilter('');
        setGradeFilter('');
        setSortField('position');
        setSortDirection('asc');
    };

    const goToPage = (targetPage) => {
        const bounded = Math.max(1, Math.min(lastPage, targetPage));
        if (bounded === currentPage && !error) return;

        fetchMeritList({
            page: bounded,
            perPage,
            search: searchInput,
            stream: streamFilter,
            gender: genderFilter,
            grade: gradeFilter,
            sort: sortField,
            direction: sortDirection,
        });
    };

    const updateScrollButtons = useCallback(() => {
        const el = scrollRef.current;
        if (!el) {
            setCanScrollLeft(false);
            setCanScrollRight(false);
            return;
        }
        setCanScrollLeft(el.scrollLeft > 2);
        setCanScrollRight(el.scrollLeft + el.clientWidth < el.scrollWidth - 2);
    }, []);

    useEffect(() => {
        const el = scrollRef.current;
        if (!el) return;

        updateScrollButtons();
        el.addEventListener('scroll', updateScrollButtons, { passive: true });
        window.addEventListener('resize', updateScrollButtons);

        let resizeObserver;
        if (typeof ResizeObserver !== 'undefined') {
            resizeObserver = new ResizeObserver(updateScrollButtons);
            resizeObserver.observe(el);
        }

        return () => {
            el.removeEventListener('scroll', updateScrollButtons);
            window.removeEventListener('resize', updateScrollButtons);
            resizeObserver?.disconnect();
        };
    }, [updateScrollButtons, papers.length, rows.length]);

    const scrollTable = (direction) => {
        scrollRef.current?.scrollBy({
            left: direction === 'left' ? -280 : 280,
            behavior: 'smooth',
        });
    };

    // 5 info cols (#, Adm, Name, Stream, Gender) + dynamic papers + Average + Grade + Overall Position
    const totalColumnCount = 8 + papers.length;

    return (
        <DashboardLayout
            title={`${exam.name} · My School Results${school?.name ? ` (${school.name})` : ''}`}
        >
            <div className="mx-auto max-w-full space-y-3">
                {/* Compact Examination & School Details Header */}
                <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border bg-card px-3 py-2 text-card-foreground sm:px-4 sm:py-2.5">
                    <div className="min-w-0 space-y-0.5">
                        <div className="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                            <h1 className="truncate text-sm font-semibold text-foreground sm:text-base">
                                {exam.name}
                            </h1>
                            <span
                                className={`shrink-0 rounded px-1.5 py-0.5 text-[10px] font-medium ${
                                    isPublished
                                        ? 'bg-green-100 text-green-700 dark:bg-green-950 dark:text-green-300'
                                        : 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300'
                                }`}
                            >
                                {isPublished ? 'Published' : 'Draft'}
                            </span>
                        </div>
                        <p className="text-[11px] text-muted-foreground sm:text-xs">
                            {school?.name && (
                                <>
                                    <span className="font-semibold text-foreground">
                                        {school.name}
                                    </span>
                                    {' · '}
                                </>
                            )}
                            {metaParts.join(' · ')}
                            {exam.grading_system && (
                                <>
                                    {' · '}Grading:{' '}
                                    <span className="font-medium text-foreground">
                                        {exam.grading_system}
                                    </span>
                                </>
                            )}
                            {results?.version && (
                                <>
                                    {' · '}Snapshot v{results.version}
                                    {results.computed_at_human
                                        ? ` (${results.computed_at_human})`
                                        : ''}
                                </>
                            )}
                        </p>
                    </div>

                    <Button
                        asChild
                        variant="outline"
                        size="sm"
                        className="h-7 shrink-0 px-2.5 text-xs whitespace-nowrap"
                    >
                        <a href={resultsUrl}>
                            <ArrowLeft className="size-3.5" />
                            Back to Results
                        </a>
                    </Button>
                </div>

                {!hasSchool ? (
                    <div
                        role="alert"
                        className="flex items-start gap-2.5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-4 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950/60 dark:text-amber-200"
                    >
                        <CircleAlert className="mt-0.5 size-4 shrink-0" />
                        <p>
                            {notice ||
                                'Your account is not associated with a participating school for this examination.'}
                        </p>
                    </div>
                ) : (
                    <>
                        {/* Three Compact School Performance Statistics */}
                        <div className="grid grid-cols-3 gap-2 sm:gap-3">
                            <div className="rounded-lg border bg-card px-2.5 py-2 text-card-foreground sm:px-3.5 sm:py-2.5">
                                <p className="truncate text-[10px] font-medium tracking-wide text-muted-foreground uppercase sm:text-xs">
                                    Students Who Sat
                                </p>
                                <p className="mt-0.5 text-base font-bold leading-tight text-foreground tabular-nums sm:text-xl">
                                    {formatNumber(overview.entry)}
                                </p>
                            </div>

                            <div className="rounded-lg border bg-card px-2.5 py-2 text-card-foreground sm:px-3.5 sm:py-2.5">
                                <p className="truncate text-[10px] font-medium tracking-wide text-muted-foreground uppercase sm:text-xs">
                                    Mean Score
                                </p>
                                <p className="mt-0.5 text-base font-bold leading-tight text-foreground tabular-nums sm:text-xl">
                                    {overview.mean_score}
                                </p>
                            </div>

                            <div className="rounded-lg border bg-card px-2.5 py-2 text-card-foreground sm:px-3.5 sm:py-2.5">
                                <p className="truncate text-[10px] font-medium tracking-wide text-muted-foreground uppercase sm:text-xs">
                                    Mean Grade
                                </p>
                                <div className="mt-0.5">
                                    {overview.mean_grade ? (
                                        <span className="inline-flex rounded bg-primary/10 px-2 py-0.5 text-sm font-bold leading-tight text-primary sm:text-lg">
                                            {overview.mean_grade}
                                        </span>
                                    ) : (
                                        <span className="text-base font-bold leading-tight text-muted-foreground sm:text-xl">
                                            —
                                        </span>
                                    )}
                                </div>
                            </div>
                        </div>

                        {/* Performance by Paper Table */}
                        <section className="rounded-lg border bg-card text-card-foreground">
                            <div className="border-b px-3 py-2 sm:px-4">
                                <h2 className="text-xs font-bold tracking-wider text-foreground uppercase sm:text-sm">
                                    PERFORMANCE BY PAPER
                                </h2>
                            </div>

                            <div className="overflow-x-auto">
                                <table className="w-full border-collapse text-xs">
                                    <thead>
                                        <tr className="border-b bg-muted text-foreground">
                                            <th className="px-3 py-2 text-left text-[11px] font-bold tracking-wide uppercase sm:px-4">
                                                Paper
                                            </th>
                                            <th className="px-3 py-2 text-right text-[11px] font-bold tracking-wide uppercase whitespace-nowrap sm:px-4">
                                                Entry
                                            </th>
                                            <th className="px-3 py-2 text-right text-[11px] font-bold tracking-wide uppercase whitespace-nowrap sm:px-4">
                                                Mean Score
                                            </th>
                                            <th className="px-3 py-2 text-center text-[11px] font-bold tracking-wide uppercase whitespace-nowrap sm:px-4">
                                                Mean Grade
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {papers.length === 0 ? (
                                            <tr>
                                                <td
                                                    colSpan={4}
                                                    className="px-4 py-6 text-center text-muted-foreground"
                                                >
                                                    No papers configured for this examination.
                                                </td>
                                            </tr>
                                        ) : (
                                            papers.map((paper) => (
                                                <tr
                                                    key={paper.id}
                                                    className="border-b border-border/70 last:border-0 hover:bg-muted/40"
                                                >
                                                    <td className="px-3 py-1.5 font-medium whitespace-nowrap text-foreground sm:px-4">
                                                        {paper.name}
                                                    </td>
                                                    <td className="px-3 py-1.5 text-right tabular-nums whitespace-nowrap text-foreground sm:px-4">
                                                        {formatNumber(paper.entry)}
                                                    </td>
                                                    <td className="px-3 py-1.5 text-right font-semibold tabular-nums whitespace-nowrap text-foreground sm:px-4">
                                                        {paper.mean_score}
                                                    </td>
                                                    <td className="px-3 py-1.5 text-center whitespace-nowrap sm:px-4">
                                                        {paper.mean_grade ? (
                                                            <span className="inline-flex rounded bg-primary/10 px-1.5 py-0.5 text-[11px] font-semibold text-primary">
                                                                {paper.mean_grade}
                                                            </span>
                                                        ) : (
                                                            <span className="text-muted-foreground">—</span>
                                                        )}
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </section>

                        {/* Student Merit List Section */}
                        <section className="rounded-lg border bg-card text-card-foreground">
                            <div className="flex flex-wrap items-center justify-between gap-2 border-b px-3 py-2 sm:px-4">
                                <div className="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                    <h2 className="text-xs font-bold tracking-wider text-foreground uppercase sm:text-sm">
                                        STUDENT MERIT LIST
                                    </h2>
                                    <span className="text-[11px] text-muted-foreground tabular-nums">
                                        {formatNumber(meta.total)} of{' '}
                                        {formatNumber(meta.total_eligible ?? overview.entry)}{' '}
                                        student(s)
                                    </span>
                                </div>

                                {(canScrollLeft || canScrollRight) && (
                                    <div className="inline-flex items-center gap-1">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="icon"
                                            onClick={() => scrollTable('left')}
                                            disabled={!canScrollLeft}
                                            aria-label="Scroll merit list left"
                                            className="size-7 shrink-0"
                                        >
                                            <ChevronLeft className="size-3.5" />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="icon"
                                            onClick={() => scrollTable('right')}
                                            disabled={!canScrollRight}
                                            aria-label="Scroll merit list right"
                                            className="size-7 shrink-0"
                                        >
                                            <ChevronRight className="size-3.5" />
                                        </Button>
                                    </div>
                                )}
                            </div>

                            {/* Search, Filter & Sort Controls */}
                            <div className="flex flex-wrap items-center gap-2 border-b bg-muted/30 px-3 py-2 sm:px-4">
                                <div className="relative min-w-44 flex-1 sm:max-w-64">
                                    <Search className="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" />
                                    <Input
                                        type="search"
                                        value={searchInput}
                                        onChange={(e) => setSearchInput(e.target.value)}
                                        placeholder="Search adm or name..."
                                        aria-label="Search students by admission number or name"
                                        className="h-7 pr-7 pl-8 text-xs"
                                    />
                                    {searchInput && (
                                        <button
                                            type="button"
                                            onClick={() => setSearchInput('')}
                                            aria-label="Clear search"
                                            className="absolute top-1/2 right-2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                                        >
                                            <X className="size-3" />
                                        </button>
                                    )}
                                </div>

                                <select
                                    value={streamFilter}
                                    onChange={(e) => setStreamFilter(e.target.value)}
                                    aria-label="Filter by stream"
                                    className="h-7 rounded-md border border-input bg-background px-2 text-xs text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                >
                                    <option value="">All Streams</option>
                                    {(filterOptions.streams ?? []).map((st) => (
                                        <option key={st} value={st}>
                                            {st}
                                        </option>
                                    ))}
                                </select>

                                <select
                                    value={genderFilter}
                                    onChange={(e) => setGenderFilter(e.target.value)}
                                    aria-label="Filter by gender"
                                    className="h-7 rounded-md border border-input bg-background px-2 text-xs text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                >
                                    <option value="">All Genders</option>
                                    {(filterOptions.genders ?? []).map((g) => (
                                        <option key={g.value} value={g.value}>
                                            {g.label}
                                        </option>
                                    ))}
                                </select>

                                <select
                                    value={gradeFilter}
                                    onChange={(e) => setGradeFilter(e.target.value)}
                                    aria-label="Filter by grade"
                                    className="h-7 rounded-md border border-input bg-background px-2 text-xs text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                >
                                    <option value="">All Grades</option>
                                    {(filterOptions.grades ?? []).map((gr) => (
                                        <option key={gr} value={gr}>
                                            {gr}
                                        </option>
                                    ))}
                                </select>

                                <select
                                    value={perPage}
                                    onChange={(e) => setPerPage(Number(e.target.value))}
                                    aria-label="Rows per page"
                                    className="h-7 rounded-md border border-input bg-background px-2 text-xs text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                >
                                    <option value={25}>25 / page</option>
                                    <option value={50}>50 / page</option>
                                    <option value={100}>100 / page</option>
                                </select>

                                {hasActiveFilters && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={handleResetFilters}
                                        className="h-7 px-2 text-xs text-muted-foreground hover:text-foreground"
                                    >
                                        <RotateCcw className="size-3" />
                                        Reset
                                    </Button>
                                )}
                            </div>

                            {error && (
                                <div
                                    role="alert"
                                    className="flex flex-wrap items-center justify-between gap-2 border-b border-destructive/30 bg-destructive/5 px-3 py-2 text-xs text-destructive sm:px-4"
                                >
                                    <span className="inline-flex items-center gap-1.5">
                                        <CircleAlert className="size-3.5 shrink-0" />
                                        {error}
                                    </span>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="h-6 px-2 text-xs"
                                        onClick={() => goToPage(currentPage)}
                                    >
                                        Retry
                                    </Button>
                                </div>
                            )}

                            {/* Responsive Horizontal-Scroll Merit List Table */}
                            <div
                                ref={scrollRef}
                                className="relative max-h-[68vh] overflow-auto scroll-smooth"
                                aria-busy={loading}
                            >
                                {loading && (
                                    <div className="sticky inset-x-0 top-0 z-40 flex h-0 justify-center">
                                        <div className="mt-14 inline-flex h-fit items-center gap-2 rounded-md border bg-card px-3 py-1.5 text-xs font-medium text-foreground shadow-sm">
                                            <Loader2 className="size-3.5 animate-spin text-primary" />
                                            Loading...
                                        </div>
                                    </div>
                                )}

                                <table
                                    className={`w-full border-collapse text-xs transition-opacity ${
                                        loading ? 'opacity-60' : 'opacity-100'
                                    }`}
                                >
                                    <thead className="sticky top-0 z-20">
                                        <tr className="border-b-2 border-border bg-muted text-foreground">
                                            {/* Frozen Left Columns: #, Adm, Name */}
                                            <th className="sticky left-0 z-30 w-10 min-w-10 max-w-10 border-r border-border bg-muted px-1.5 py-2 text-center text-[11px] font-bold tracking-wide uppercase">
                                                #
                                            </th>
                                            <th className="sticky left-10 z-30 w-20 min-w-20 max-w-20 border-r border-border bg-muted px-2 py-2 text-left text-[11px] font-bold tracking-wide uppercase whitespace-nowrap">
                                                <button
                                                    type="button"
                                                    onClick={() => handleSort('adm')}
                                                    className="inline-flex items-center gap-1 font-bold tracking-wide uppercase hover:text-primary"
                                                >
                                                    Adm
                                                    <SortIcon
                                                        active={sortField === 'adm'}
                                                        direction={sortDirection}
                                                    />
                                                </button>
                                            </th>
                                            <th className="sticky left-[120px] z-30 w-32 min-w-32 max-w-32 border-r-2 border-border bg-muted px-2 py-2 text-left text-[11px] font-bold tracking-wide uppercase sm:w-44 sm:min-w-44 sm:max-w-44 sm:px-2.5">
                                                <button
                                                    type="button"
                                                    onClick={() => handleSort('name')}
                                                    className="inline-flex items-center gap-1 font-bold tracking-wide uppercase hover:text-primary"
                                                >
                                                    Name
                                                    <SortIcon
                                                        active={sortField === 'name'}
                                                        direction={sortDirection}
                                                    />
                                                </button>
                                            </th>

                                            <th className="min-w-20 bg-muted px-2 py-2 text-left text-[11px] font-bold tracking-wide uppercase whitespace-nowrap">
                                                Stream
                                            </th>
                                            <th className="min-w-14 bg-muted px-2 py-2 text-center text-[11px] font-bold tracking-wide uppercase whitespace-nowrap">
                                                Gender
                                            </th>

                                            {papers.map((paper) => (
                                                <th
                                                    key={paper.id}
                                                    className="min-w-20 border-l border-border/50 bg-muted px-2 py-2 text-right text-[11px] font-bold whitespace-nowrap"
                                                    title={`${paper.name}${paper.out_of ? ` (out of ${paper.out_of})` : ''}`}
                                                >
                                                    {paper.name}
                                                </th>
                                            ))}

                                            <th className="min-w-20 border-l border-border bg-muted px-2 py-2 text-right text-[11px] font-bold tracking-wide uppercase whitespace-nowrap">
                                                <button
                                                    type="button"
                                                    onClick={() => handleSort('avg')}
                                                    className="ml-auto inline-flex items-center gap-1 font-bold tracking-wide uppercase hover:text-primary"
                                                >
                                                    Average
                                                    <SortIcon
                                                        active={sortField === 'avg'}
                                                        direction={sortDirection}
                                                    />
                                                </button>
                                            </th>

                                            <th className="min-w-16 bg-muted px-2 py-2 text-center text-[11px] font-bold tracking-wide uppercase whitespace-nowrap">
                                                <button
                                                    type="button"
                                                    onClick={() => handleSort('grade')}
                                                    className="mx-auto inline-flex items-center gap-1 font-bold tracking-wide uppercase hover:text-primary"
                                                >
                                                    Grade
                                                    <SortIcon
                                                        active={sortField === 'grade'}
                                                        direction={sortDirection}
                                                    />
                                                </button>
                                            </th>

                                            <th className="min-w-24 border-l border-border bg-primary/10 px-2.5 py-2 text-center text-[11px] font-bold tracking-wide text-primary uppercase whitespace-nowrap">
                                                <button
                                                    type="button"
                                                    onClick={() => handleSort('position')}
                                                    className="mx-auto inline-flex items-center gap-1 font-bold tracking-wide uppercase hover:opacity-80"
                                                >
                                                    Overall Pos
                                                    <SortIcon
                                                        active={sortField === 'position'}
                                                        direction={sortDirection}
                                                    />
                                                </button>
                                            </th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        {rows.length === 0 ? (
                                            <tr>
                                                <td
                                                    colSpan={totalColumnCount}
                                                    className="px-4 py-10 text-center text-xs text-muted-foreground"
                                                >
                                                    {hasActiveFilters
                                                        ? 'No students match your current search or filter criteria.'
                                                        : 'No eligible students with complete marks were found for your school.'}
                                                </td>
                                            </tr>
                                        ) : (
                                            rows.map((student, idx) => {
                                                const isGlobalTop = student.position === 1;
                                                const rowBg = isGlobalTop
                                                    ? 'bg-green-50 dark:bg-green-950'
                                                    : 'bg-card';
                                                const hoverBg = isGlobalTop
                                                    ? 'hover:bg-green-100/70 dark:hover:bg-green-900/50'
                                                    : 'hover:bg-muted/50';
                                                const stickyBg = isGlobalTop
                                                    ? 'bg-green-50 group-hover:bg-green-100 dark:bg-green-950 dark:group-hover:bg-green-900'
                                                    : 'bg-card group-hover:bg-muted';
                                                const posBg = isGlobalTop
                                                    ? 'bg-green-100/80 text-green-800 group-hover:bg-green-100 dark:bg-green-900/60 dark:text-green-200'
                                                    : 'bg-primary/5 text-primary group-hover:bg-primary/10';

                                                return (
                                                    <tr
                                                        key={student.student_id}
                                                        className={`group border-b border-border/70 transition-colors last:border-0 ${rowBg} ${hoverBg}`}
                                                    >
                                                        <td
                                                            className={`sticky left-0 z-10 w-10 min-w-10 max-w-10 border-r border-border/70 px-1.5 py-1.5 text-center text-muted-foreground tabular-nums transition-colors ${stickyBg}`}
                                                        >
                                                            {formatNumber(student.row_num ?? idx + 1)}
                                                        </td>

                                                        <td
                                                            className={`sticky left-10 z-10 w-20 min-w-20 max-w-20 truncate border-r border-border/70 px-2 py-1.5 font-mono text-[11px] whitespace-nowrap transition-colors ${stickyBg}`}
                                                            title={student.adm}
                                                        >
                                                            {student.adm}
                                                        </td>

                                                        <td
                                                            className={`sticky left-[120px] z-10 w-32 min-w-32 max-w-32 truncate border-r-2 border-border px-2 py-1.5 font-medium whitespace-nowrap text-foreground transition-colors sm:w-44 sm:min-w-44 sm:max-w-44 sm:px-2.5 ${stickyBg}`}
                                                            title={student.name}
                                                        >
                                                            {student.name}
                                                        </td>

                                                        <td className="min-w-20 px-2 py-1.5 whitespace-nowrap text-muted-foreground">
                                                            {student.stream || '—'}
                                                        </td>

                                                        <td className="min-w-14 px-2 py-1.5 text-center whitespace-nowrap text-muted-foreground">
                                                            {student.gender || '—'}
                                                        </td>

                                                        {papers.map((paper) => {
                                                            const rawScore =
                                                                student.paper_scores?.[paper.id] ??
                                                                student.paper_scores?.[String(paper.id)];
                                                            return (
                                                                <td
                                                                    key={paper.id}
                                                                    className="min-w-20 border-l border-border/40 px-2 py-1.5 text-right text-foreground tabular-nums whitespace-nowrap"
                                                                >
                                                                    {rawScore !== undefined && rawScore !== null
                                                                        ? rawScore
                                                                        : '—'}
                                                                </td>
                                                            );
                                                        })}

                                                        <td
                                                            className={`min-w-20 border-l border-border/70 px-2 py-1.5 text-right font-semibold tabular-nums whitespace-nowrap ${
                                                                isGlobalTop
                                                                    ? 'text-green-800 dark:text-green-200'
                                                                    : 'text-foreground'
                                                            }`}
                                                        >
                                                            {student.avg}
                                                        </td>

                                                        <td className="min-w-16 px-2 py-1.5 text-center whitespace-nowrap">
                                                            {student.grade ? (
                                                                <span className="inline-flex rounded bg-primary/10 px-1.5 py-0.5 text-[11px] font-semibold text-primary">
                                                                    {student.grade}
                                                                </span>
                                                            ) : (
                                                                <span className="text-muted-foreground">—</span>
                                                            )}
                                                        </td>

                                                        <td
                                                            className={`min-w-24 border-l border-border/70 px-2.5 py-1.5 text-center font-bold tabular-nums whitespace-nowrap transition-colors ${posBg}`}
                                                        >
                                                            <span className="inline-flex items-center justify-center gap-1">
                                                                {isGlobalTop && (
                                                                    <Trophy className="size-3 shrink-0" />
                                                                )}
                                                                {formatNumber(student.position)}
                                                            </span>
                                                        </td>
                                                    </tr>
                                                );
                                            })
                                        )}
                                    </tbody>
                                </table>
                            </div>

                            {/* Pagination Footer */}
                            {(meta.total ?? 0) > 0 && (
                                <div className="flex flex-wrap items-center justify-between gap-2 border-t px-3 py-2 text-[11px] text-muted-foreground sm:px-4 sm:text-xs">
                                    <span>
                                        Showing{' '}
                                        <span className="font-semibold text-foreground tabular-nums">
                                            {formatNumber(meta.from)}–{formatNumber(meta.to)}
                                        </span>{' '}
                                        of{' '}
                                        <span className="font-semibold text-foreground tabular-nums">
                                            {formatNumber(meta.total)}
                                        </span>
                                    </span>

                                    <div className="inline-flex flex-wrap items-center gap-1">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            className="h-7 px-2 text-xs"
                                            disabled={loading || currentPage <= 1}
                                            onClick={() => goToPage(1)}
                                            aria-label="First page"
                                        >
                                            <ChevronsLeft className="size-3.5" />
                                        </Button>

                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            className="h-7 px-2 text-xs"
                                            disabled={loading || !meta.has_prev}
                                            onClick={() => goToPage(currentPage - 1)}
                                            aria-label="Previous page"
                                        >
                                            <ChevronLeft className="size-3.5" />
                                            <span className="hidden sm:inline">Previous</span>
                                        </Button>

                                        <span className="px-2 font-medium text-foreground tabular-nums">
                                            {formatNumber(currentPage)} / {formatNumber(lastPage)}
                                        </span>

                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            className="h-7 px-2 text-xs"
                                            disabled={loading || !meta.has_next}
                                            onClick={() => goToPage(currentPage + 1)}
                                            aria-label="Next page"
                                        >
                                            <span className="hidden sm:inline">Next</span>
                                            <ChevronRight className="size-3.5" />
                                        </Button>

                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            className="h-7 px-2 text-xs"
                                            disabled={loading || currentPage >= lastPage}
                                            onClick={() => goToPage(lastPage)}
                                            aria-label="Last page"
                                        >
                                            <ChevronsRight className="size-3.5" />
                                        </Button>
                                    </div>
                                </div>
                            )}
                        </section>

                        {/* Stream Analysis Section (Final Section) */}
                        <StreamAnalysisSection streamAnalysis={results?.stream_analysis} />
                    </>
                )}
            </div>
        </DashboardLayout>
    );
}
