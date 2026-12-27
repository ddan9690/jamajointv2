import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
    ArrowLeft,
    ChevronLeft,
    ChevronRight,
    Trophy,
} from 'lucide-react';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { Button } from '@/Components/ui/button';

function formatNumber(value) {
    return Number(value ?? 0).toLocaleString();
}

function TopStudentsTable({ title, rows, papers, limit, emptyMessage }) {
    const [canScrollLeft, setCanScrollLeft] = useState(false);
    const [canScrollRight, setCanScrollRight] = useState(false);
    const scrollRef = useRef(null);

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

    const totalColumnCount = 7 + papers.length;
    const hasCutoffTie = rows.length > limit;

    return (
        <section className="rounded-lg border bg-card text-card-foreground">
            <div className="flex flex-wrap items-center justify-between gap-2 border-b px-3 py-2 sm:px-4">
                <div className="flex flex-wrap items-center gap-x-2.5 gap-y-0.5">
                    <h3 className="text-xs font-bold tracking-wider text-foreground uppercase sm:text-sm">
                        {title}
                    </h3>
                    {rows.length > 0 && (
                        <span className="text-[11px] text-muted-foreground tabular-nums">
                            {formatNumber(rows.length)}{' '}
                            {rows.length === 1 ? 'student' : 'students'}
                            {hasCutoffTie ? ` (incl. ties at #${limit})` : ''}
                        </span>
                    )}
                </div>

                {(canScrollLeft || canScrollRight) && (
                    <div className="inline-flex items-center gap-1">
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            onClick={() => scrollTable('left')}
                            disabled={!canScrollLeft}
                            aria-label={`Scroll ${title} left`}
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
                            aria-label={`Scroll ${title} right`}
                            className="size-7 shrink-0"
                        >
                            <ChevronRight className="size-3.5" />
                        </Button>
                    </div>
                )}
            </div>

            <div
                ref={scrollRef}
                className="overflow-x-auto scroll-smooth"
            >
                <table className="w-full border-collapse text-xs">
                    <thead>
                        <tr className="border-b-2 border-border bg-muted text-foreground">
                            <th className="sticky left-0 z-20 w-12 min-w-12 border-r border-border bg-muted px-2 py-2 text-center text-[11px] font-bold tracking-wide uppercase">
                                #
                            </th>
                            <th className="sticky left-12 z-20 w-20 min-w-20 border-r border-border bg-muted px-2 py-2 text-left text-[11px] font-bold tracking-wide uppercase whitespace-nowrap">
                                Adm
                            </th>
                            <th className="min-w-44 border-r border-border bg-muted px-2.5 py-2 text-left text-[11px] font-bold tracking-wide uppercase whitespace-nowrap md:sticky md:left-32 md:z-20">
                                Name
                            </th>
                            <th className="min-w-40 bg-muted px-2.5 py-2 text-left text-[11px] font-bold tracking-wide uppercase whitespace-nowrap">
                                School
                            </th>
                            <th className="min-w-20 bg-muted px-2 py-2 text-left text-[11px] font-bold tracking-wide uppercase whitespace-nowrap">
                                Stream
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
                        </tr>
                    </thead>

                    <tbody>
                        {rows.length === 0 ? (
                            <tr>
                                <td
                                    colSpan={totalColumnCount}
                                    className="px-4 py-8 text-center text-xs text-muted-foreground"
                                >
                                    {emptyMessage}
                                </td>
                            </tr>
                        ) : (
                            rows.map((student, idx) => {
                                const rowNumber = student.row_num ?? idx + 1;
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

                                return (
                                    <tr
                                        key={student.student_id}
                                        className={`group border-b border-border/70 transition-colors last:border-0 ${rowBg} ${hoverBg}`}
                                    >
                                        <td
                                            title={student.position ? `Position ${student.position}` : undefined}
                                            className={`sticky left-0 z-10 w-12 min-w-12 border-r border-border/70 px-2 py-1.5 text-center tabular-nums transition-colors ${stickyBg} ${
                                                isTop
                                                    ? 'font-bold text-green-700 dark:text-green-300'
                                                    : 'text-muted-foreground'
                                            }`}
                                        >
                                            <span className="inline-flex items-center justify-center gap-0.5">
                                                {isTop && <Trophy className="size-3 shrink-0" />}
                                                {formatNumber(rowNumber)}
                                            </span>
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
                                    </tr>
                                );
                            })
                        )}
                    </tbody>
                </table>
            </div>
        </section>
    );
}

export default function TopStudents({ exam, topStudents, resultsUrl }) {
    const papers = useMemo(() => topStudents?.papers ?? [], [topStudents?.papers]);
    const overall = topStudents?.overall ?? [];
    const male = topStudents?.male ?? [];
    const female = topStudents?.female ?? [];
    const limits = topStudents?.limits ?? { overall: 50, male: 20, female: 20 };

    const isPublished = exam.status === 'published';

    const metaParts = [
        exam.year,
        exam.term ? `Term ${exam.term}` : null,
        exam.form,
        exam.subject,
    ].filter(Boolean);

    return (
        <DashboardLayout title={`${exam.name} · Top Students`}>
            <div className="mx-auto max-w-full space-y-3 sm:space-y-4">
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
                            {topStudents?.version && (
                                <>
                                    {' · '}Snapshot v{topStudents.version}
                                    {topStudents.computed_at_human
                                        ? ` (${topStudents.computed_at_human})`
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
                <h2 className="px-0.5 text-xs font-bold tracking-wider text-foreground uppercase sm:text-sm">
                    TOP STUDENTS
                </h2>

                {/* Three Vertically Stacked Ranking Tables */}
                <TopStudentsTable
                    title="TOP 50 OVERALL STUDENTS"
                    rows={overall}
                    papers={papers}
                    limit={limits.overall ?? 50}
                    emptyMessage="No eligible students with complete marks were found for this examination."
                />

                <TopStudentsTable
                    title="TOP 20 MALE STUDENTS"
                    rows={male}
                    papers={papers}
                    limit={limits.male ?? 20}
                    emptyMessage="No eligible male students with complete marks were found for this examination."
                />

                <TopStudentsTable
                    title="TOP 20 FEMALE STUDENTS"
                    rows={female}
                    papers={papers}
                    limit={limits.female ?? 20}
                    emptyMessage="No eligible female students with complete marks were found for this examination."
                />
            </div>
        </DashboardLayout>
    );
}
