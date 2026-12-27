import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Link } from '@inertiajs/react';
import {
    ArrowLeft,
    ChevronLeft,
    ChevronRight,
    Columns3,
    LayoutList,
    Trophy,
} from 'lucide-react';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { Button } from '@/Components/ui/button';

function formatNumber(value) {
    return Number(value ?? 0).toLocaleString();
}

export default function SchoolRanking({
    exam,
    ranking,
    resultsUrl,
    userSchoolId = null,
    canViewSchoolDetails = false,
}) {
    // Default to Compact View; toggling never reloads or calls the backend.
    const [showGrades, setShowGrades] = useState(false);
    const [canScrollLeft, setCanScrollLeft] = useState(false);
    const [canScrollRight, setCanScrollRight] = useState(false);
    const scrollRef = useRef(null);

    const gradeColumns = useMemo(() => ranking?.grades ?? [], [ranking?.grades]);
    const schools = useMemo(() => ranking?.schools ?? [], [ranking?.schools]);
    const overall = ranking?.overall ?? {
        entry: 0,
        grades: {},
        mean_score: '0.0000',
        mean_grade: null,
        pass_percentage: '0.00',
    };

    const hasGradeColumns = gradeColumns.length > 0;
    const isDetailed = showGrades && hasGradeColumns;
    const isPublished = exam.status === 'published';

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
    }, [updateScrollButtons, isDetailed, schools.length]);

    const scrollTable = (direction) => {
        const el = scrollRef.current;
        if (!el) return;
        el.scrollBy({
            left: direction === 'left' ? -280 : 280,
            behavior: 'smooth',
        });
    };

    const metaParts = [
        exam.subject,
        exam.form,
        exam.year,
        exam.term ? `Term ${exam.term}` : null,
    ].filter(Boolean);

    const totalColumnCount = 7 + (isDetailed ? gradeColumns.length : 0);

    return (
        <DashboardLayout title={`${exam.name} · School Ranking`}>
            <div className="mx-auto max-w-7xl space-y-4">
                {/* Exam Header */}
                <div className="flex flex-wrap items-start justify-between gap-4 rounded-lg border bg-card p-4 text-card-foreground sm:p-5">
                    <div className="min-w-0 space-y-1">
                        <p className="text-xs font-medium uppercase tracking-wider text-muted-foreground">
                            School Ranking
                        </p>
                        <h1 className="text-xl font-semibold sm:text-2xl">
                            {exam.name}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {metaParts.join(' · ')}
                            {exam.grading_system && (
                                <>
                                    {' · '}Grading:{' '}
                                    <span className="font-medium text-foreground">
                                        {exam.grading_system}
                                    </span>
                                </>
                            )}
                        </p>
                    </div>

                    <div className="flex flex-col items-start gap-2 sm:items-end">
                        <div className="flex items-center gap-2">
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
                                <a href={resultsUrl}>
                                    <ArrowLeft className="size-3.5 sm:size-4" />
                                    Back to Results
                                </a>
                            </Button>
                        </div>

                        {ranking?.version && (
                            <span className="text-xs text-muted-foreground">
                                Snapshot v{ranking.version}
                                {ranking.computed_at_human
                                    ? ` · Updated ${ranking.computed_at_human}`
                                    : ''}
                                {' · '}
                                {formatNumber(ranking.participating_schools_count ?? schools.length)} participating school(s)
                            </span>
                        )}
                    </div>
                </div>

                {/* Ranking Table Card */}
                <div className="rounded-lg border bg-card text-card-foreground">
                    {/* Controls Bar */}
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b px-4 py-3">
                        <div className="space-y-0.5">
                            <h2 className="text-sm font-semibold sm:text-base">
                                Performance by School
                            </h2>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            {/* Compact / Detailed Toggle */}
                            <div
                                role="group"
                                aria-label="Table view mode"
                                className="inline-flex rounded-lg border bg-muted p-0.5"
                            >
                                <button
                                    type="button"
                                    onClick={() => setShowGrades(false)}
                                    aria-pressed={!isDetailed}
                                    className={`inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-medium transition-colors whitespace-nowrap ${
                                        !isDetailed
                                            ? 'bg-card text-foreground shadow-xs'
                                            : 'text-muted-foreground hover:text-foreground'
                                    }`}
                                >
                                    <LayoutList className="size-3.5" />
                                    Compact View
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setShowGrades(true)}
                                    disabled={!hasGradeColumns}
                                    aria-pressed={isDetailed}
                                    className={`inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-medium transition-colors whitespace-nowrap disabled:cursor-not-allowed disabled:opacity-50 ${
                                        isDetailed
                                            ? 'bg-card text-foreground shadow-xs'
                                            : 'text-muted-foreground hover:text-foreground'
                                    }`}
                                >
                                    <Columns3 className="size-3.5" />
                                    Detailed View
                                </button>
                            </div>

                            {/* Smooth Horizontal Scroll Controls */}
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

                    {/* Responsive Table */}
                    <div
                        ref={scrollRef}
                        className="overflow-x-auto scroll-smooth"
                    >
                        <table className="w-full border-collapse text-sm whitespace-nowrap">
                            <thead>
                                <tr className="border-b bg-muted text-muted-foreground">
                                    <th className="w-14 min-w-14 px-2.5 py-2.5 text-center text-xs font-semibold uppercase tracking-wide whitespace-nowrap">
                                        Pos
                                    </th>
                                    <th className="sticky left-0 z-20 min-w-44 border-r bg-muted px-3 py-2.5 text-left text-xs font-semibold uppercase tracking-wide whitespace-nowrap sm:min-w-60">
                                        School
                                    </th>
                                    <th className="min-w-32 px-3 py-2.5 text-left text-xs font-semibold uppercase tracking-wide whitespace-nowrap">
                                        County
                                    </th>
                                    {isDetailed &&
                                        gradeColumns.map((grade) => (
                                            <th
                                                key={grade}
                                                className="min-w-12 px-2.5 py-2.5 text-right text-xs font-semibold whitespace-nowrap"
                                            >
                                                {grade}
                                            </th>
                                        ))}
                                    <th className="min-w-16 px-3 py-2.5 text-right text-xs font-semibold uppercase tracking-wide whitespace-nowrap">
                                        Entry
                                    </th>
                                    <th className="min-w-24 px-3 py-2.5 text-right text-xs font-semibold uppercase tracking-wide whitespace-nowrap">
                                        Mean
                                    </th>
                                    <th className="min-w-20 px-3 py-2.5 text-center text-xs font-semibold uppercase tracking-wide whitespace-nowrap">
                                        Grade
                                    </th>
                                    <th className="min-w-20 px-3 py-2.5 text-right text-xs font-semibold uppercase tracking-wide whitespace-nowrap">
                                        % Pass
                                    </th>
                                </tr>
                            </thead>

                            <tbody>
                                {schools.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={totalColumnCount}
                                            className="px-4 py-10 text-center text-muted-foreground whitespace-nowrap"
                                        >
                                            No participating schools found for this examination.
                                        </td>
                                    </tr>
                                ) : (
                                    schools.map((school) => {
                                        const isTop = school.has_entries && school.position === 1;
                                        const isMine =
                                            userSchoolId !== null &&
                                            Number(userSchoolId) === Number(school.school_id);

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
                                                key={school.school_id}
                                                className={`group border-b transition-colors last:border-0 ${rowBg} ${hoverBg}`}
                                            >
                                                <td
                                                    className={`w-14 min-w-14 px-2.5 py-2.5 text-center tabular-nums whitespace-nowrap ${
                                                        isTop
                                                            ? 'font-bold text-green-700 dark:text-green-300'
                                                            : school.has_entries
                                                              ? 'font-medium text-foreground'
                                                              : 'text-muted-foreground'
                                                    }`}
                                                >
                                                    {school.has_entries ? (
                                                        <span className="inline-flex items-center justify-center gap-1 whitespace-nowrap">
                                                            {isTop && (
                                                                <Trophy className="size-3.5 shrink-0" />
                                                            )}
                                                            {school.position}
                                                        </span>
                                                    ) : (
                                                        '—'
                                                    )}
                                                </td>

                                                <td
                                                    className={`sticky left-0 z-10 min-w-44 border-r px-3 py-2.5 whitespace-nowrap transition-colors sm:min-w-60 ${stickyBg}`}
                                                >
                                                    <div className="inline-flex items-center gap-1.5 whitespace-nowrap">
                                                        {canViewSchoolDetails && school.slug ? (
                                                            <Link
                                                                href={`/exams/${exam.id}/${exam.slug}/results/schools/${school.school_id}/${school.slug}`}
                                                                className={`font-medium underline-offset-2 hover:underline ${
                                                                    isTop
                                                                        ? 'text-green-800 dark:text-green-200'
                                                                        : school.has_entries
                                                                          ? 'text-primary hover:text-primary/80'
                                                                          : 'text-muted-foreground hover:text-foreground'
                                                                }`}
                                                            >
                                                                {school.name}
                                                            </Link>
                                                        ) : (
                                                            <span
                                                                className={`font-medium ${
                                                                    isTop
                                                                        ? 'text-green-800 dark:text-green-200'
                                                                        : school.has_entries
                                                                          ? 'text-foreground'
                                                                          : 'text-muted-foreground'
                                                                }`}
                                                            >
                                                                {school.name}
                                                            </span>
                                                        )}
                                                        {isMine && (
                                                            <span className="rounded bg-primary/10 px-1.5 py-0.5 text-[10px] font-semibold text-primary">
                                                                My School
                                                            </span>
                                                        )}
                                                    </div>
                                                </td>

                                                <td className="px-3 py-2.5 text-left text-muted-foreground whitespace-nowrap">
                                                    {school.county || '—'}
                                                </td>

                                                {isDetailed &&
                                                    gradeColumns.map((grade) => {
                                                        const count = Number(
                                                            school.grades?.[grade] ?? 0
                                                        );
                                                        return (
                                                            <td
                                                                key={grade}
                                                                className={`px-2.5 py-2.5 text-right tabular-nums whitespace-nowrap ${
                                                                    count > 0
                                                                        ? 'text-foreground'
                                                                        : 'text-muted-foreground/60'
                                                                }`}
                                                            >
                                                                {formatNumber(count)}
                                                            </td>
                                                        );
                                                    })}

                                                <td className="px-3 py-2.5 text-right font-medium tabular-nums whitespace-nowrap">
                                                    {formatNumber(school.entry)}
                                                </td>

                                                <td
                                                    className={`px-3 py-2.5 text-right font-semibold tabular-nums whitespace-nowrap ${
                                                        isTop
                                                            ? 'text-green-800 dark:text-green-200'
                                                            : school.has_entries
                                                              ? 'text-foreground'
                                                              : 'text-muted-foreground'
                                                    }`}
                                                >
                                                    {school.mean_score}
                                                </td>

                                                <td className="px-3 py-2.5 text-center whitespace-nowrap">
                                                    {school.mean_grade ? (
                                                        <span className="inline-flex rounded bg-primary/10 px-2 py-0.5 text-xs font-semibold text-primary">
                                                            {school.mean_grade}
                                                        </span>
                                                    ) : (
                                                        <span className="text-muted-foreground">—</span>
                                                    )}
                                                </td>

                                                <td className="px-3 py-2.5 text-right tabular-nums whitespace-nowrap">
                                                    {school.has_entries
                                                        ? `${school.pass_percentage}%`
                                                        : '0.00%'}
                                                </td>
                                            </tr>
                                        );
                                    })
                                )}
                            </tbody>

                            {schools.length > 0 && (
                                <tfoot>
                                    <tr className="border-t-2 border-border bg-muted font-semibold text-foreground">
                                        <td className="w-14 min-w-14 px-2.5 py-3 text-center whitespace-nowrap">
                                            —
                                        </td>
                                        <td className="sticky left-0 z-10 min-w-44 border-r bg-muted px-3 py-3 text-left uppercase tracking-wide whitespace-nowrap sm:min-w-60">
                                            OVERALL
                                        </td>
                                        <td className="px-3 py-3 text-left text-muted-foreground whitespace-nowrap">
                                            —
                                        </td>
                                        {isDetailed &&
                                            gradeColumns.map((grade) => (
                                                <td
                                                    key={grade}
                                                    className="px-2.5 py-3 text-right tabular-nums whitespace-nowrap"
                                                >
                                                    {formatNumber(overall.grades?.[grade] ?? 0)}
                                                </td>
                                            ))}
                                        <td className="px-3 py-3 text-right tabular-nums whitespace-nowrap">
                                            {formatNumber(overall.entry)}
                                        </td>
                                        <td className="px-3 py-3 text-right tabular-nums whitespace-nowrap">
                                            {overall.mean_score}
                                        </td>
                                        <td className="px-3 py-3 text-center whitespace-nowrap">
                                            {overall.mean_grade ? (
                                                <span className="inline-flex rounded bg-primary px-2 py-0.5 text-xs font-semibold text-primary-foreground">
                                                    {overall.mean_grade}
                                                </span>
                                            ) : (
                                                '—'
                                            )}
                                        </td>
                                        <td className="px-3 py-3 text-right tabular-nums whitespace-nowrap">
                                            {overall.pass_percentage}%
                                        </td>
                                    </tr>
                                </tfoot>
                            )}
                        </table>
                    </div>
                </div>
            </div>
        </DashboardLayout>
    );
}