import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import axios from 'axios';
import {
    ArrowLeft,
    ChevronLeft,
    ChevronRight,
    ChevronsLeft,
    ChevronsRight,
    CircleAlert,
    Loader2,
    Trophy,
} from 'lucide-react';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { Button } from '@/Components/ui/button';

function formatNumber(value) {
    return Number(value ?? 0).toLocaleString();
}

export default function StudentRanking({
    exam,
    ranking,
    resultsUrl,
    dataUrl,
}) {
    const [currentRanking, setCurrentRanking] = useState(
        ranking ?? {
            version: null,
            computed_at: null,
            computed_at_human: null,
            papers: [],
            data: [],
            meta: {
                current_page: 1,
                per_page: 100,
                last_page: 1,
                total: 0,
                from: 0,
                to: 0,
                has_prev: false,
                has_next: false,
            },
        }
    );
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);
    const [canScrollLeft, setCanScrollLeft] = useState(false);
    const [canScrollRight, setCanScrollRight] = useState(false);

    const scrollRef = useRef(null);
    const requestCounter = useRef(0);
    const abortControllerRef = useRef(null);
    const pageCacheRef = useRef(new Map());

    const papers = useMemo(() => currentRanking.papers ?? [], [currentRanking.papers]);
    const rows = currentRanking.data ?? [];
    const meta = currentRanking.meta ?? {
        current_page: 1,
        per_page: 100,
        last_page: 1,
        total: 0,
        from: 0,
        to: 0,
        has_prev: false,
        has_next: false,
    };

    const currentPage = meta.current_page ?? 1;
    const lastPage = meta.last_page ?? 1;
    const isPublished = exam.status === 'published';

    // Seed client-side page cache with initial SSR page payload
    useEffect(() => {
        if (ranking?.version && ranking?.meta?.current_page) {
            pageCacheRef.current.set(
                `${ranking.version}:${ranking.meta.current_page}`,
                ranking
            );
        }
    }, [ranking]);

    useEffect(() => {
        return () => {
            abortControllerRef.current?.abort();
        };
    }, []);

    const syncUrlPage = (pageNum) => {
        if (typeof window === 'undefined') return;
        try {
            const url = new URL(window.location.href);
            if (pageNum <= 1) {
                url.searchParams.delete('page');
            } else {
                url.searchParams.set('page', String(pageNum));
            }
            window.history.replaceState({}, '', url.toString());
        } catch {
            // Ignore history API issues in restricted browsers
        }
    };

    const scrollToTopOfTable = () => {
        if (scrollRef.current) {
            scrollRef.current.scrollTop = 0;
        }
    };

    const goToPage = useCallback(
        async (targetPage) => {
            const boundedPage = Math.max(1, Math.min(lastPage, targetPage));
            if (boundedPage === currentPage && !error) {
                return;
            }

            // Cancel any in-flight request from rapid pagination clicks
            abortControllerRef.current?.abort();

            const activeVersion = currentRanking.version;
            const cacheKey = activeVersion ? `${activeVersion}:${boundedPage}` : null;
            if (cacheKey && pageCacheRef.current.has(cacheKey)) {
                setError(null);
                setCurrentRanking(pageCacheRef.current.get(cacheKey));
                syncUrlPage(boundedPage);
                scrollToTopOfTable();
                return;
            }

            const controller = new AbortController();
            abortControllerRef.current = controller;
            const reqId = ++requestCounter.current;

            setLoading(true);
            setError(null);

            try {
                const { data } = await axios.get(dataUrl, {
                    params: { page: boundedPage },
                    signal: controller.signal,
                });

                if (reqId !== requestCounter.current) return;

                if (data?.ranking) {
                    const incoming = data.ranking;

                    // Clear client cache if a newer snapshot version was published
                    if (
                        activeVersion !== null &&
                        incoming.version !== null &&
                        incoming.version !== activeVersion
                    ) {
                        pageCacheRef.current.clear();
                    }

                    if (incoming.version && incoming.meta?.current_page) {
                        pageCacheRef.current.set(
                            `${incoming.version}:${incoming.meta.current_page}`,
                            incoming
                        );
                    }

                    setCurrentRanking(incoming);
                    syncUrlPage(incoming.meta?.current_page ?? boundedPage);
                    scrollToTopOfTable();
                }
            } catch (err) {
                if (axios.isCancel?.(err) || err?.name === 'CanceledError' || err?.code === 'ERR_CANCELED') {
                    return;
                }
                if (reqId !== requestCounter.current) return;
                setError(
                    err?.response?.data?.message ||
                        'Could not load student ranking data. Please try again.'
                );
            } finally {
                if (reqId === requestCounter.current) {
                    setLoading(false);
                }
            }
        },
        [currentPage, currentRanking.version, dataUrl, error, lastPage]
    );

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
            left: direction === 'left' ? -300 : 300,
            behavior: 'smooth',
        });
    };

    const metaParts = [
        exam.year,
        exam.term ? `Term ${exam.term}` : null,
        exam.form,
        exam.subject,
    ].filter(Boolean);

    // 6 info cols (#, Adm, Name, School, Stream, Gender) + dynamic papers + Average + Grade + Pos
    const totalColumnCount = 9 + papers.length;

    return (
        <DashboardLayout title={`${exam.name} · Overall Student Ranking`}>
            <div className="mx-auto max-w-full space-y-2.5 sm:space-y-3">
                {/* Compact Exam Details Header */}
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
                            {metaParts.join(' · ')}
                            {exam.grading_system && (
                                <>
                                    {' · '}Grading:{' '}
                                    <span className="font-medium text-foreground">
                                        {exam.grading_system}
                                    </span>
                                </>
                            )}
                            {currentRanking.version && (
                                <>
                                    {' · '}Snapshot v{currentRanking.version}
                                    {currentRanking.computed_at_human
                                        ? ` (${currentRanking.computed_at_human})`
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

                {/* Page Heading */}
                <div className="flex flex-wrap items-center justify-between gap-2 px-0.5">
                    <h2 className="text-xs font-bold tracking-wider text-foreground uppercase sm:text-sm">
                        OVERALL STUDENT RANKING
                    </h2>

                    <div className="flex items-center gap-2">
                        <span className="text-[11px] text-muted-foreground tabular-nums sm:text-xs">
                            {(meta.total ?? 0) > 0 ? (
                                <>
                                    Showing{' '}
                                    <span className="font-medium text-foreground">
                                        {formatNumber(meta.from)}–{formatNumber(meta.to)}
                                    </span>{' '}
                                    of{' '}
                                    <span className="font-medium text-foreground">
                                        {formatNumber(meta.total)}
                                    </span>
                                </>
                            ) : (
                                '0 eligible students'
                            )}
                        </span>

                        {(canScrollLeft || canScrollRight) && (
                            <div className="inline-flex items-center gap-1">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    onClick={() => scrollTable('left')}
                                    disabled={!canScrollLeft}
                                    aria-label="Scroll table left"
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
                                    aria-label="Scroll table right"
                                    className="size-7 shrink-0"
                                >
                                    <ChevronRight className="size-3.5" />
                                </Button>
                            </div>
                        )}
                    </div>
                </div>

                {/* Ranking Table */}
                <div className="rounded-lg border bg-card text-card-foreground">
                    {error && (
                        <div
                            role="alert"
                            className="flex flex-wrap items-center justify-between gap-2 border-b border-destructive/30 bg-destructive/5 px-3 py-2 text-xs text-destructive"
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

                    <div
                        ref={scrollRef}
                        className="relative max-h-[72vh] overflow-auto scroll-smooth"
                        aria-busy={loading}
                    >
                        {loading && (
                            <div className="sticky inset-x-0 top-0 z-40 flex h-0 justify-center">
                                <div className="mt-14 inline-flex h-fit items-center gap-2 rounded-md border bg-card px-3 py-1.5 text-xs font-medium text-foreground shadow-sm">
                                    <Loader2 className="size-3.5 animate-spin text-primary" />
                                    Loading page...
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
                                    <th className="sticky left-0 z-30 w-12 min-w-12 border-r border-border bg-muted px-2 py-2 text-center text-[11px] font-bold tracking-wide uppercase">
                                        #
                                    </th>
                                    <th className="sticky left-12 z-30 w-20 min-w-20 border-r border-border bg-muted px-2 py-2 text-left text-[11px] font-bold tracking-wide uppercase whitespace-nowrap">
                                        Adm
                                    </th>
                                    <th className="min-w-44 border-r border-border bg-muted px-2.5 py-2 text-left text-[11px] font-bold tracking-wide uppercase whitespace-nowrap md:sticky md:left-32 md:z-30">
                                        Name
                                    </th>
                                    <th className="min-w-40 bg-muted px-2.5 py-2 text-left text-[11px] font-bold tracking-wide uppercase whitespace-nowrap">
                                        School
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
                                    <th className="min-w-18 border-l border-border bg-muted px-2.5 py-2 text-right text-[11px] font-bold tracking-wide uppercase whitespace-nowrap">
                                        Average
                                    </th>
                                    <th className="min-w-14 bg-muted px-2 py-2 text-center text-[11px] font-bold tracking-wide uppercase whitespace-nowrap">
                                        Grade
                                    </th>
                                    <th className="min-w-16 border-l border-border bg-primary/10 px-2.5 py-2 text-center text-[11px] font-bold tracking-wide text-primary uppercase whitespace-nowrap">
                                        Pos
                                    </th>
                                </tr>
                            </thead>

                            <tbody>
                                {rows.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={totalColumnCount}
                                            className="px-4 py-10 text-center text-xs text-muted-foreground sm:text-sm"
                                        >
                                            No eligible students with complete marks were found for this examination.
                                        </td>
                                    </tr>
                                ) : (
                                    rows.map((student) => {
                                        const isTop = student.position === 1;
                                        const rowBg = isTop
                                            ? 'bg-green-50 dark:bg-green-950'
                                            : 'bg-card';
                                        const hoverBg = isTop
                                            ? 'hover:bg-green-100/70 dark:hover:bg-green-900/50'
                                            : 'hover:bg-muted/50';
                                        const stickyBg = isTop
                                            ? 'bg-green-50 group-hover:bg-green-100 dark:bg-green-950 dark:group-hover:bg-green-900'
                                            : 'bg-card group-hover:bg-muted';
                                        const posBg = isTop
                                            ? 'bg-green-100/80 text-green-800 group-hover:bg-green-100 dark:bg-green-900/60 dark:text-green-200'
                                            : 'bg-primary/5 text-primary group-hover:bg-primary/10';

                                        return (
                                            <tr
                                                key={student.student_id}
                                                className={`group border-b border-border/70 transition-colors last:border-0 ${rowBg} ${hoverBg}`}
                                            >
                                                <td
                                                    className={`sticky left-0 z-10 w-12 min-w-12 border-r border-border/70 px-2 py-1.5 text-center text-muted-foreground tabular-nums transition-colors ${stickyBg}`}
                                                >
                                                    {formatNumber(student.row_num)}
                                                </td>

                                                <td
                                                    className={`sticky left-12 z-10 w-20 min-w-20 border-r border-border/70 px-2 py-1.5 font-mono text-[11px] whitespace-nowrap transition-colors ${stickyBg}`}
                                                >
                                                    {student.adm}
                                                </td>

                                                <td
                                                    className={`min-w-44 border-r border-border/70 px-2.5 py-1.5 font-medium whitespace-nowrap text-foreground transition-colors md:sticky md:left-32 md:z-10 ${stickyBg}`}
                                                >
                                                    {student.name}
                                                </td>

                                                <td className="min-w-40 px-2.5 py-1.5 whitespace-nowrap text-foreground">
                                                    {student.school}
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
                                                    className={`min-w-18 border-l border-border/70 px-2.5 py-1.5 text-right font-semibold tabular-nums whitespace-nowrap ${
                                                        isTop
                                                            ? 'text-green-800 dark:text-green-200'
                                                            : 'text-foreground'
                                                    }`}
                                                >
                                                    {student.avg}
                                                </td>

                                                <td className="min-w-14 px-2 py-1.5 text-center whitespace-nowrap">
                                                    {student.grade ? (
                                                        <span className="inline-flex rounded bg-primary/10 px-1.5 py-0.5 text-[11px] font-semibold text-primary">
                                                            {student.grade}
                                                        </span>
                                                    ) : (
                                                        <span className="text-muted-foreground">—</span>
                                                    )}
                                                </td>

                                                <td
                                                    className={`min-w-16 border-l border-border/70 px-2.5 py-1.5 text-center font-bold tabular-nums whitespace-nowrap transition-colors ${posBg}`}
                                                >
                                                    <span className="inline-flex items-center justify-center gap-1">
                                                        {isTop && (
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

                    {/* Server-Side Pagination Footer */}
                    {(meta.total ?? 0) > 0 && (
                        <div className="flex flex-wrap items-center justify-between gap-2 border-t px-3 py-2 text-[11px] text-muted-foreground sm:px-4 sm:text-xs">
                            <span>
                                Page{' '}
                                <span className="font-semibold text-foreground tabular-nums">
                                    {formatNumber(currentPage)}
                                </span>{' '}
                                of{' '}
                                <span className="font-semibold text-foreground tabular-nums">
                                    {formatNumber(lastPage)}
                                </span>
                                {' · '}
                                <span className="tabular-nums">
                                    {formatNumber(meta.total)}
                                </span>{' '}
                                eligible student(s)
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
                                    <span className="hidden sm:inline">First</span>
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
                                    <span>Previous</span>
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
                                    <span>Next</span>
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
                                    <span className="hidden sm:inline">Last</span>
                                    <ChevronsRight className="size-3.5" />
                                </Button>
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </DashboardLayout>
    );
}
