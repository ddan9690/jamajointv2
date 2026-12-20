import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Link } from '@inertiajs/react';
import axios from 'axios';
import {
    ArrowLeft,
    ChevronLeft,
    ChevronRight,
    CircleAlert,
    Loader2,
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

export default function SchoolPerformance({
    exam,
    school,
    performance,
    schoolRankingUrl,
    dataUrl,
}) {
    const [studentsPage, setStudentsPage] = useState(
        performance?.students ?? {
            data: [],
            meta: {
                current_page: 1,
                per_page: 50,
                last_page: 1,
                total: 0,
                total_eligible: 0,
                from: 0,
                to: 0,
                search: '',
            },
        }
    );
    const [searchInput, setSearchInput] = useState(
        performance?.students?.meta?.search ?? ''
    );
    const [perPage, setPerPage] = useState(
        performance?.students?.meta?.per_page ?? 50
    );
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);

    const [canScrollLeft, setCanScrollLeft] = useState(false);
    const [canScrollRight, setCanScrollRight] = useState(false);
    const scrollRef = useRef(null);
    const requestCounter = useRef(0);
    const isInitialMount = useRef(true);

    const overview = performance?.overview ?? {
        position: null,
        participating_schools_count: 0,
        entry: 0,
        male_students: 0,
        female_students: 0,
        mean_score: '0.0000',
        mean_grade: null,
        pass_percentage: '0.00',
    };

    const papers = useMemo(() => performance?.papers ?? [], [performance?.papers]);
    const studentRows = studentsPage.data ?? [];
    const meta = studentsPage.meta ?? {};
    const isPublished = exam.status === 'published';

    const metaParts = [
        exam.subject,
        exam.form,
        exam.year,
        exam.term ? `Term ${exam.term}` : null,
    ].filter(Boolean);

    const fetchStudents = useCallback(
        async (targetPage, targetPerPage, targetSearch) => {
            const reqId = ++requestCounter.current;
            setLoading(true);
            setError(null);

            try {
                const { data } = await axios.get(dataUrl, {
                    params: {
                        page: targetPage,
                        per_page: targetPerPage,
                        search: targetSearch || undefined,
                    },
                });

                if (reqId !== requestCounter.current) return;
                if (data?.performance?.students) {
                    setStudentsPage(data.performance.students);
                }
            } catch (err) {
                if (reqId !== requestCounter.current) return;
                setError(
                    err?.response?.data?.message ||
                        'Could not load student performance data. Please try again.'
                );
            } finally {
                if (reqId === requestCounter.current) {
                    setLoading(false);
                }
            }
        },
        [dataUrl]
    );

    // Debounced server-side search backed by the cached school snapshot slice
    useEffect(() => {
        if (isInitialMount.current) {
            isInitialMount.current = false;
            return;
        }

        const timer = setTimeout(() => {
            fetchStudents(1, perPage, searchInput.trim());
        }, 300);

        return () => clearTimeout(timer);
    }, [searchInput, perPage, fetchStudents]);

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
    }, [updateScrollButtons, papers.length, studentRows.length]);

    const scrollTable = (direction) => {
        scrollRef.current?.scrollBy({
            left: direction === 'left' ? -280 : 280,
            behavior: 'smooth',
        });
    };

    const totalStudentColumns = 7 + papers.length;

    return (
        <DashboardLayout title={`School Performance Analysis – ${school.name}`}>
            <div className="mx-auto max-w-7xl space-y-5">
                {/* Examination & School Header */}
                <div className="flex flex-wrap items-start justify-between gap-4 rounded-lg border bg-card p-4 text-card-foreground sm:p-5">
                    <div className="min-w-0 space-y-1">
                        <p className="text-xs font-medium uppercase tracking-wider text-muted-foreground">
                            School Performance Analysis
                        </p>
                        <h1 className="text-xl font-semibold sm:text-2xl">
                            School Performance Analysis – {school.name}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {exam.name} · {metaParts.join(' · ')}
                            {exam.grading_system && (
                                <>
                                    {' · '}Grading:{' '}
                                    <span className="font-medium text-foreground">
                                        {exam.grading_system}
                                    </span>
                                </>
                            )}
                        </p>
                        {school.county && (
                            <p className="text-xs text-muted-foreground">
                                County: <span className="text-foreground">{school.county}</span>
                                {school.type ? ` · ${school.type.charAt(0).toUpperCase() + school.type.slice(1)}` : ''}
                            </p>
                        )}
                    </div>

                    <div className="flex flex-col items-start gap-2 sm:items-end">
                        <div className="flex flex-wrap items-center gap-2">
                            {overview.position !== null && (
                                <span className="inline-flex items-center gap-1 rounded bg-green-100 px-2.5 py-0.5 text-xs font-semibold text-green-700 dark:bg-green-950 dark:text-green-300">
                                    {overview.position === 1 && <Trophy className="size-3.5" />}
                                    Rank #{overview.position}
                                    {overview.participating_schools_count > 0
                                        ? ` of ${formatNumber(overview.participating_schools_count)}`
                                        : ''}
                                </span>
                            )}

                            <span
                                className={`shrink-0 rounded px-2.5 py-0.5 text-xs font-medium ${
                                    isPublished
                                        ? 'bg-green-100 text-green-700 dark:bg-green-950 dark:text-green-300'
                                        : 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300'
                                }`}
                            >
                                {isPublished ? 'Published' : 'Draft'}
                            </span>

                            <Button
                                asChild
                                variant="outline"
                                className="h-auto px-3 py-1.5 text-xs whitespace-nowrap shrink-0 sm:px-4 sm:py-2 sm:text-sm"
                            >
                                <Link href={schoolRankingUrl}>
                                    <ArrowLeft className="size-3.5 sm:size-4" />
                                    Back to School Ranking
                                </Link>
                            </Button>
                        </div>

                        {performance?.version && (
                            <span className="text-xs text-muted-foreground">
                                Snapshot v{performance.version}
                                {performance.computed_at_human
                                    ? ` · Updated ${performance.computed_at_human}`
                                    : ''}
                            </span>
                        )}
                    </div>
                </div>

                {/* School Performance Summary Cards */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div className="rounded-lg border bg-card p-4 text-card-foreground">
                        <div className="text-xs font-medium uppercase tracking-wider text-muted-foreground">
                            Total Eligible Students (Entry)
                        </div>
                        <div className="mt-2 text-2xl font-semibold tabular-nums">
                            {formatNumber(overview.entry)}
                        </div>
                        <div className="mt-1 text-xs text-muted-foreground">
                            Male:{' '}
                            <span className="font-medium text-foreground">
                                {formatNumber(overview.male_students)}
                            </span>
                            {' · '}Female:{' '}
                            <span className="font-medium text-foreground">
                                {formatNumber(overview.female_students)}
                            </span>
                        </div>
                    </div>

                    <div className="rounded-lg border bg-card p-4 text-card-foreground">
                        <div className="text-xs font-medium uppercase tracking-wider text-muted-foreground">
                            Overall Mean Points
                        </div>
                        <div className="mt-2 text-2xl font-semibold tabular-nums">
                            {overview.mean_score}
                        </div>
                        <div className="mt-1 text-xs text-muted-foreground">
                            Pass Rate:{' '}
                            <span className="font-medium text-foreground">
                                {overview.pass_percentage}%
                            </span>
                        </div>
                    </div>

                    <div className="rounded-lg border bg-card p-4 text-card-foreground">
                        <div className="text-xs font-medium uppercase tracking-wider text-muted-foreground">
                            Overall Mean Grade
                        </div>
                        <div className="mt-2 flex items-center gap-2">
                            {overview.mean_grade ? (
                                <span className="inline-flex rounded bg-primary/10 px-3 py-1 text-2xl font-semibold text-primary">
                                    {overview.mean_grade}
                                </span>
                            ) : (
                                <span className="text-2xl font-semibold text-muted-foreground">—</span>
                            )}
                        </div>
                    </div>
                </div>

                {/* Performance by Paper */}
                <section className="rounded-lg border bg-card text-card-foreground">
                    <div className="border-b px-4 py-3">
                        <h2 className="text-base font-semibold">Performance by Paper</h2>
                        <p className="text-xs text-muted-foreground">
                            Mean points (4 decimal places) and mean grade for each paper across eligible students from {school.name}.
                        </p>
                    </div>

                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b bg-muted text-left text-muted-foreground">
                                    <th className="px-4 py-2.5 text-xs font-semibold uppercase tracking-wide">
                                        Paper / Subject
                                    </th>
                                    <th className="px-4 py-2.5 text-right text-xs font-semibold uppercase tracking-wide whitespace-nowrap">
                                        Mean Points
                                    </th>
                                    <th className="px-4 py-2.5 text-center text-xs font-semibold uppercase tracking-wide whitespace-nowrap">
                                        Mean Grade
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {papers.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={3}
                                            className="px-4 py-8 text-center text-muted-foreground"
                                        >
                                            No papers configured for this examination.
                                        </td>
                                    </tr>
                                ) : (
                                    papers.map((paper) => (
                                        <tr
                                            key={paper.id}
                                            className="border-b last:border-0 hover:bg-muted/30"
                                        >
                                            <td className="whitespace-nowrap px-4 py-2.5">
                                                <span className="font-medium text-foreground">
                                                    {paper.name}
                                                </span>
                                                {paper.code && (
                                                    <span className="ml-2 text-xs text-muted-foreground">
                                                        ({paper.code})
                                                    </span>
                                                )}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-2.5 text-right font-medium tabular-nums">
                                                {paper.mean_score}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-2.5 text-center">
                                                {paper.mean_grade ? (
                                                    <span className="inline-flex rounded bg-primary/10 px-2 py-0.5 text-xs font-semibold text-primary">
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

                {/* Individual Student Performance */}
                <section className="rounded-lg border bg-card text-card-foreground">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b px-4 py-3">
                        <div className="space-y-0.5">
                            <h2 className="text-base font-semibold">Student Performance</h2>
                            <p className="text-xs text-muted-foreground">
                                Eligible students ranked within {school.name} by unrounded average (displayed as whole numbers).
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <div className="relative">
                                <Search className="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    type="search"
                                    value={searchInput}
                                    onChange={(e) => setSearchInput(e.target.value)}
                                    placeholder="Search adm, name, stream..."
                                    className="h-8 w-52 pr-7 pl-8 text-xs sm:w-64"
                                    aria-label="Search students"
                                />
                                {searchInput && (
                                    <button
                                        type="button"
                                        onClick={() => setSearchInput('')}
                                        className="absolute top-1/2 right-2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                                        aria-label="Clear search"
                                    >
                                        <X className="size-3.5" />
                                    </button>
                                )}
                            </div>

                            <select
                                value={perPage}
                                onChange={(e) => setPerPage(Number(e.target.value))}
                                aria-label="Rows per page"
                                className="h-8 rounded-md border border-input bg-background px-2 text-xs text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            >
                                <option value={25}>25 / page</option>
                                <option value={50}>50 / page</option>
                                <option value={100}>100 / page</option>
                            </select>

                            {(canScrollLeft || canScrollRight) && (
                                <div className="inline-flex items-center gap-1">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="icon"
                                        onClick={() => scrollTable('left')}
                                        disabled={!canScrollLeft}
                                        aria-label="Scroll table left"
                                        className="size-8 shrink-0"
                                    >
                                        <ChevronLeft className="size-4" />
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="icon"
                                        onClick={() => scrollTable('right')}
                                        disabled={!canScrollRight}
                                        aria-label="Scroll table right"
                                        className="size-8 shrink-0"
                                    >
                                        <ChevronRight className="size-4" />
                                    </Button>
                                </div>
                            )}
                        </div>
                    </div>

                    {error && (
                        <div
                            role="alert"
                            className="flex flex-wrap items-center justify-between gap-2 border-b border-destructive/30 bg-destructive/5 px-4 py-2.5 text-xs text-destructive"
                        >
                            <span className="inline-flex items-center gap-2">
                                <CircleAlert className="size-4 shrink-0" />
                                {error}
                            </span>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                className="h-7 px-2.5 text-xs"
                                onClick={() =>
                                    fetchStudents(meta.current_page ?? 1, perPage, searchInput.trim())
                                }
                            >
                                Retry
                            </Button>
                        </div>
                    )}

                    <div
                        ref={scrollRef}
                        className="relative overflow-x-auto scroll-smooth"
                        aria-busy={loading}
                    >
                        {loading && (
                            <div className="absolute inset-0 z-30 flex items-center justify-center bg-background/60 backdrop-blur-[1px]">
                                <span className="inline-flex items-center gap-2 rounded-md border bg-card px-3 py-1.5 text-xs font-medium text-foreground shadow-xs">
                                    <Loader2 className="size-3.5 animate-spin text-primary" />
                                    Loading students...
                                </span>
                            </div>
                        )}

                        <table className="w-full border-collapse text-sm">
                            <thead className="sticky top-0 z-20">
                                <tr className="border-b bg-muted text-muted-foreground">
                                    <th className="sticky left-0 z-30 w-14 min-w-14 border-r bg-muted px-2.5 py-2.5 text-center text-xs font-semibold uppercase tracking-wide">
                                        Pos
                                    </th>
                                    <th className="sticky left-14 z-30 min-w-24 border-r bg-muted px-3 py-2.5 text-left text-xs font-semibold uppercase tracking-wide whitespace-nowrap">
                                        Adm
                                    </th>
                                    <th className="min-w-44 border-r bg-muted px-3 py-2.5 text-left text-xs font-semibold uppercase tracking-wide whitespace-nowrap">
                                        Name
                                    </th>
                                    <th className="min-w-24 px-3 py-2.5 text-left text-xs font-semibold uppercase tracking-wide whitespace-nowrap">
                                        Stream
                                    </th>
                                    <th className="min-w-16 px-2.5 py-2.5 text-center text-xs font-semibold uppercase tracking-wide whitespace-nowrap">
                                        Gender
                                    </th>
                                    {papers.map((paper) => (
                                        <th
                                            key={paper.id}
                                            className="min-w-24 px-2.5 py-2.5 text-center text-xs font-semibold whitespace-nowrap"
                                            title={`${paper.name} (out of ${paper.out_of})`}
                                        >
                                            <div>{paper.code || paper.name}</div>
                                            <div className="text-[10px] font-normal text-muted-foreground">
                                                /{paper.out_of}
                                            </div>
                                        </th>
                                    ))}
                                    <th className="min-w-20 border-l px-3 py-2.5 text-right text-xs font-semibold uppercase tracking-wide whitespace-nowrap">
                                        Average
                                    </th>
                                    <th className="min-w-16 px-3 py-2.5 text-center text-xs font-semibold uppercase tracking-wide whitespace-nowrap">
                                        Grade
                                    </th>
                                </tr>
                            </thead>

                            <tbody>
                                {studentRows.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={totalStudentColumns}
                                            className="px-4 py-10 text-center text-muted-foreground"
                                        >
                                            {searchInput.trim()
                                                ? `No eligible students match "${searchInput.trim()}".`
                                                : 'No eligible students with complete marks were found for this school.'}
                                        </td>
                                    </tr>
                                ) : (
                                    studentRows.map((student) => {
                                        const isTop = student.position === 1;
                                        const rowBg = isTop
                                            ? 'bg-green-50 dark:bg-green-950'
                                            : 'bg-card';
                                        const hoverBg = isTop
                                            ? 'hover:bg-green-100/70 dark:hover:bg-green-900/50'
                                            : 'hover:bg-muted/40';
                                        const stickyBg = isTop
                                            ? 'bg-green-50 group-hover:bg-green-100 dark:bg-green-950 dark:group-hover:bg-green-900'
                                            : 'bg-card group-hover:bg-muted';

                                        return (
                                            <tr
                                                key={student.id}
                                                className={`group border-b transition-colors last:border-0 ${rowBg} ${hoverBg}`}
                                            >
                                                <td
                                                    className={`sticky left-0 z-10 w-14 min-w-14 border-r px-2.5 py-2.5 text-center tabular-nums transition-colors ${stickyBg} ${
                                                        isTop
                                                            ? 'font-bold text-green-700 dark:text-green-300'
                                                            : 'font-medium text-foreground'
                                                    }`}
                                                >
                                                    <span className="inline-flex items-center justify-center gap-1">
                                                        {isTop && <Trophy className="size-3.5 shrink-0" />}
                                                        {student.position}
                                                    </span>
                                                </td>

                                                <td
                                                    className={`sticky left-14 z-10 min-w-24 border-r px-3 py-2.5 font-mono text-xs whitespace-nowrap transition-colors ${stickyBg}`}
                                                >
                                                    {student.adm}
                                                </td>

                                                <td className="border-r px-3 py-2.5 font-medium whitespace-nowrap text-foreground">
                                                    {student.name}
                                                </td>

                                                <td className="px-3 py-2.5 whitespace-nowrap text-muted-foreground">
                                                    {student.stream || '—'}
                                                </td>

                                                <td className="px-2.5 py-2.5 text-center whitespace-nowrap text-muted-foreground">
                                                    {student.gender || '—'}
                                                </td>

                                                {papers.map((paper) => {
                                                    const paperResult =
                                                        student.papers?.[paper.id] ??
                                                        student.papers?.[String(paper.id)];
                                                    return (
                                                        <td
                                                            key={paper.id}
                                                            className="px-2.5 py-2.5 text-center tabular-nums whitespace-nowrap"
                                                        >
                                                            {paperResult ? (
                                                                <span className="inline-flex items-center gap-1.5">
                                                                    <span className="font-medium text-foreground">
                                                                        {paperResult.score}
                                                                    </span>
                                                                    {paperResult.grade && (
                                                                        <span className="rounded bg-muted px-1 py-0.5 text-[10px] font-semibold text-muted-foreground">
                                                                            {paperResult.grade}
                                                                        </span>
                                                                    )}
                                                                </span>
                                                            ) : (
                                                                <span className="text-muted-foreground">—</span>
                                                            )}
                                                        </td>
                                                    );
                                                })}

                                                <td
                                                    className={`border-l px-3 py-2.5 text-right font-semibold tabular-nums whitespace-nowrap ${
                                                        isTop
                                                            ? 'text-green-800 dark:text-green-200'
                                                            : 'text-foreground'
                                                    }`}
                                                >
                                                    {student.avg}
                                                </td>

                                                <td className="px-3 py-2.5 text-center whitespace-nowrap">
                                                    {student.grade ? (
                                                        <span className="inline-flex rounded bg-primary/10 px-2 py-0.5 text-xs font-semibold text-primary">
                                                            {student.grade}
                                                        </span>
                                                    ) : (
                                                        <span className="text-muted-foreground">—</span>
                                                    )}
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
                        <div className="flex flex-wrap items-center justify-between gap-2 border-t px-4 py-3 text-xs text-muted-foreground">
                            <span>
                                Showing{' '}
                                <span className="font-medium text-foreground">
                                    {formatNumber(meta.from)}–{formatNumber(meta.to)}
                                </span>{' '}
                                of{' '}
                                <span className="font-medium text-foreground">
                                    {formatNumber(meta.total)}
                                </span>{' '}
                                eligible student(s)
                            </span>

                            <div className="inline-flex items-center gap-1.5">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="h-8 px-2.5 text-xs"
                                    disabled={loading || (meta.current_page ?? 1) <= 1}
                                    onClick={() =>
                                        fetchStudents(
                                            (meta.current_page ?? 1) - 1,
                                            perPage,
                                            searchInput.trim()
                                        )
                                    }
                                >
                                    <ChevronLeft className="size-3.5" />
                                    Previous
                                </Button>

                                <span className="px-2 tabular-nums text-foreground">
                                    Page {meta.current_page ?? 1} of {meta.last_page ?? 1}
                                </span>

                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="h-8 px-2.5 text-xs"
                                    disabled={
                                        loading ||
                                        (meta.current_page ?? 1) >= (meta.last_page ?? 1)
                                    }
                                    onClick={() =>
                                        fetchStudents(
                                            (meta.current_page ?? 1) + 1,
                                            perPage,
                                            searchInput.trim()
                                        )
                                    }
                                >
                                    Next
                                    <ChevronRight className="size-3.5" />
                                </Button>
                            </div>
                        </div>
                    )}
                </section>
            </div>
        </DashboardLayout>
    );
}
