import { useEffect, useRef, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import Swal from 'sweetalert2';
import {
    BookOpen,
    Calendar,
    ClipboardList,
    Edit,
    Eye,
    GraduationCap,
    Loader2,
    Plus,
    Search,
    Trash2,
    X,
} from 'lucide-react';
import DashboardLayout from '@/Layouts/DashboardLayout';
import ExamModal from '@/Components/ExamModal';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';

function StatusBadge({ status }) {
    const normalized = String(status || '').toLowerCase();
    const label = normalized
        ? normalized.charAt(0).toUpperCase() + normalized.slice(1)
        : 'Unknown';

    const style =
        normalized === 'published'
            ? 'bg-green-100 text-green-700 dark:bg-green-950 dark:text-green-300'
            : normalized === 'draft'
              ? 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300'
              : 'bg-muted text-muted-foreground';

    return (
        <span
            className={`inline-flex shrink-0 items-center rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap ${style}`}
        >
            {label}
        </span>
    );
}

function ExamCard({ exam, canEdit, canDelete, onEdit, onDelete }) {
    const detailHref = `/exams/${exam.id}/${exam.slug}`;

    return (
        <article className="flex h-full min-w-0 flex-col justify-between gap-4 rounded-lg border bg-card p-4 text-card-foreground shadow-xs transition-shadow hover:shadow-sm">
            <div className="min-w-0 space-y-3">
                {/* Card Header */}
                <div className="flex items-start justify-between gap-2.5">
                    <h2 className="min-w-0 break-words text-sm font-semibold leading-snug text-foreground sm:text-base">
                        {exam.name}
                    </h2>
                    <StatusBadge status={exam.status} />
                </div>

                {/* Examination Details */}
                <dl className="space-y-1.5 text-xs text-muted-foreground sm:text-sm">
                    <div className="flex min-w-0 items-center gap-2">
                        <BookOpen className="size-3.5 shrink-0 text-primary/70" aria-hidden="true" />
                        <dt className="sr-only">Subject</dt>
                        <dd className="truncate text-foreground">
                            {exam.subject?.name || '—'}
                        </dd>
                    </div>

                    <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
                        <div className="flex min-w-0 items-center gap-2">
                            <Calendar className="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                            <dt className="sr-only">Academic year</dt>
                            <dd className="truncate">
                                {exam.academic_year?.name || '—'}
                            </dd>
                        </div>

                        <div className="flex min-w-0 items-center gap-2">
                            <GraduationCap className="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                            <dt className="sr-only">Form</dt>
                            <dd className="truncate">
                                {exam.form?.name || '—'}
                            </dd>
                        </div>
                    </div>
                </dl>
            </div>

            {/* Card Actions */}
            <div className="flex items-center justify-between gap-2 border-t pt-3">
                <Button asChild size="sm" variant="outline" className="h-8 px-3 text-xs sm:text-sm">
                    <Link
                        href={detailHref}
                        title={`View ${exam.name}`}
                        aria-label={`View ${exam.name}`}
                    >
                        <Eye className="size-3.5" />
                        View
                    </Link>
                </Button>

                {(canEdit || canDelete) && (
                    <div className="flex items-center gap-1">
                        {canEdit && (
                            <Button
                                type="button"
                                size="icon"
                                variant="ghost"
                                className="size-8"
                                onClick={(e) => {
                                    e.stopPropagation();
                                    onEdit(exam);
                                }}
                                title={`Edit ${exam.name}`}
                                aria-label={`Edit ${exam.name}`}
                            >
                                <Edit className="size-4" />
                            </Button>
                        )}

                        {canDelete && (
                            <Button
                                type="button"
                                size="icon"
                                variant="ghost"
                                className="size-8 text-destructive hover:bg-destructive/10 hover:text-destructive"
                                onClick={(e) => {
                                    e.stopPropagation();
                                    onDelete(exam);
                                }}
                                title={`Delete ${exam.name}`}
                                aria-label={`Delete ${exam.name}`}
                            >
                                <Trash2 className="size-4" />
                            </Button>
                        )}
                    </div>
                )}
            </div>
        </article>
    );
}

export default function ExamsIndex({
    exams = [],
    academicYears,
    forms,
    subjects,
    gradingSystems,
    filters = {},
    canCreate = false,
    canEdit = false,
    canDelete = false,
}) {
    const [search, setSearch] = useState(filters.search || '');
    const [isSearching, setIsSearching] = useState(false);
    const [modal, setModal] = useState(null);
    const isInitialMount = useRef(true);

    useEffect(() => {
        if (isInitialMount.current) {
            isInitialMount.current = false;
            return;
        }

        const trimmed = search.trim();
        const serverSearch = (filters.search || '').trim();
        if (trimmed === serverSearch) {
            return;
        }

        const timer = setTimeout(() => {
            router.get(
                '/exams',
                trimmed ? { search: trimmed } : {},
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                    onStart: () => setIsSearching(true),
                    onFinish: () => setIsSearching(false),
                }
            );
        }, 250);

        return () => clearTimeout(timer);
    }, [search, filters.search]);

    const clearSearch = () => {
        setSearch('');
        if ((filters.search || '').trim() !== '') {
            router.get(
                '/exams',
                {},
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                    onStart: () => setIsSearching(true),
                    onFinish: () => setIsSearching(false),
                }
            );
        }
    };

    async function removeExam(exam) {
        const result = await Swal.fire({
            icon: 'warning',
            title: `Delete ${exam.name}?`,
            text: 'This exam and associated paper marks will be permanently removed.',
            showCancelButton: true,
            confirmButtonText: 'Yes, delete',
            confirmButtonColor: '#dc2626',
        });
        if (!result.isConfirmed) return;

        router.delete(`/exams/${exam.id}/${exam.slug}`, {
            preserveScroll: true,
            onSuccess: () =>
                Swal.fire({
                    icon: 'success',
                    title: 'Exam deleted',
                    timer: 1500,
                    showConfirmButton: false,
                }),
            onError: () =>
                Swal.fire({
                    icon: 'error',
                    title: 'Could not delete exam',
                    text: 'Please try again or check your permissions.',
                }),
        });
    }

    const activeSearch = search.trim();

    return (
        <DashboardLayout title="Exams">
            <div className="mx-auto max-w-6xl space-y-5">
                {/* Page Heading & Create Button */}
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-xl font-semibold text-foreground sm:text-2xl">
                            Examinations
                        </h1>
                        <p className="text-xs text-muted-foreground sm:text-sm">
                            Manage examinations, view details, and access exam configurations.
                        </p>
                    </div>

                    {canCreate && (
                        <Button
                            type="button"
                            onClick={() => setModal({ exam: null })}
                            className="w-full shrink-0 sm:w-auto"
                        >
                            <Plus className="size-4" />
                            Create exam
                        </Button>
                    )}
                </div>

                {/* Search Input */}
                <div className="relative w-full sm:max-w-md">
                    <Search
                        className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        type="search"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Search by exam, subject, year, form, or status..."
                        aria-label="Search examinations"
                        className="pr-16 pl-9"
                    />
                    <div className="absolute top-1/2 right-2 flex -translate-y-1/2 items-center gap-1">
                        {isSearching && (
                            <Loader2
                                className="size-4 animate-spin text-muted-foreground"
                                aria-label="Searching"
                            />
                        )}
                        {search && (
                            <button
                                type="button"
                                onClick={clearSearch}
                                aria-label="Clear search"
                                title="Clear search"
                                className="rounded p-1 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                            >
                                <X className="size-3.5" />
                            </button>
                        )}
                    </div>
                </div>

                {/* Responsive Card Grid */}
                {exams.length === 0 ? (
                    <div className="flex flex-col items-center justify-center gap-2.5 rounded-lg border bg-card px-4 py-12 text-center text-card-foreground">
                        {activeSearch ? (
                            <>
                                <Search className="size-8 text-muted-foreground" aria-hidden="true" />
                                <p className="text-sm font-medium text-foreground">
                                    No examinations found matching your search.
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Try searching by examination name, subject, academic year, form, or status.
                                </p>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={clearSearch}
                                    className="mt-1"
                                >
                                    Clear search
                                </Button>
                            </>
                        ) : (
                            <>
                                <ClipboardList className="size-8 text-muted-foreground" aria-hidden="true" />
                                <p className="text-sm font-medium text-foreground">
                                    No examinations found.
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Create an examination to get started.
                                </p>
                            </>
                        )}
                    </div>
                ) : (
                    <div
                        className={`grid grid-cols-1 gap-4 transition-opacity sm:grid-cols-2 lg:grid-cols-3 ${
                            isSearching ? 'opacity-70' : 'opacity-100'
                        }`}
                        aria-busy={isSearching}
                    >
                        {exams.map((exam) => (
                            <ExamCard
                                key={exam.id}
                                exam={exam}
                                canEdit={canEdit}
                                canDelete={canDelete}
                                onEdit={(selected) => setModal({ exam: selected })}
                                onDelete={removeExam}
                            />
                        ))}
                    </div>
                )}
            </div>

            {modal && (
                <ExamModal
                    open
                    onClose={() => setModal(null)}
                    exam={modal.exam}
                    academicYears={academicYears}
                    forms={forms}
                    subjects={subjects}
                    gradingSystems={gradingSystems}
                />
            )}
        </DashboardLayout>
    );
}
