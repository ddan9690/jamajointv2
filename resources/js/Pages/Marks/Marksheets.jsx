import { useMemo, useState } from 'react';
import DashboardLayout from '@/Layouts/DashboardLayout';
import MarksHeader from '@/Components/MarksHeader';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Download, Search, X } from 'lucide-react';

export default function Marksheets({ exam, schools }) {
    const [search, setSearch] = useState('');

    const filteredSchools = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) return schools;
        return schools.filter(
            (school) =>
                school.name?.toLowerCase().includes(q) ||
                school.county?.toLowerCase().includes(q)
        );
    }, [schools, search]);

    return (
        <DashboardLayout title="Marksheets">
            <div className="mx-auto max-w-5xl space-y-4">
                <MarksHeader
                    exam={exam}
                    title="Marksheets"
                    back={`/exams/${exam.id}/${exam.slug}/marks`}
                />

                <div className="relative max-w-sm">
                    <Search
                        className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        type="search"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Search school or county..."
                        aria-label="Search schools"
                        className="h-9 pr-8 pl-9 text-sm"
                    />
                    {search && (
                        <button
                            type="button"
                            onClick={() => setSearch('')}
                            aria-label="Clear search"
                            className="absolute top-1/2 right-2.5 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                        >
                            <X className="size-4" />
                        </button>
                    )}
                </div>

                <div className="rounded-lg border bg-card text-card-foreground">
                    <div className="border-b px-3 py-2">
                        <h3 className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                            Participating Schools ({filteredSchools.length}
                            {search.trim() ? ` of ${schools.length}` : ''})
                        </h3>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full whitespace-nowrap text-xs sm:text-sm">
                            <thead>
                                <tr className="border-b bg-muted/40 text-left text-[11px] uppercase text-muted-foreground">
                                    <th className="w-10 px-3 py-2 font-medium">#</th>
                                    <th className="px-3 py-2 font-medium">School</th>
                                    <th className="px-3 py-2 font-medium">County</th>
                                    <th className="px-3 py-2 text-right font-medium">Students</th>
                                    <th className="px-3 py-2 text-right font-medium">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {filteredSchools.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={5}
                                            className="px-3 py-6 text-center text-sm text-muted-foreground"
                                        >
                                            {search.trim()
                                                ? 'No schools found matching your search.'
                                                : 'No participating schools found for this examination.'}
                                        </td>
                                    </tr>
                                ) : (
                                    filteredSchools.map((school, index) => (
                                        <tr
                                            key={school.id}
                                            className="border-b last:border-0 hover:bg-muted/20"
                                        >
                                            <td className="px-3 py-1.5 text-muted-foreground">
                                                {index + 1}
                                            </td>
                                            <td className="px-3 py-1.5 font-medium">
                                                {school.name}
                                            </td>
                                            <td className="px-3 py-1.5 text-muted-foreground">
                                                {school.county || '—'}
                                            </td>
                                            <td className="px-3 py-1.5 text-right tabular-nums">
                                                {school.students_count}
                                            </td>
                                            <td className="px-3 py-1.5 text-right">
                                                <Button asChild size="sm" variant="outline" className="h-7 px-2.5 text-xs">
                                                    <a
                                                        href={`/exams/${exam.id}/${exam.slug}/marks/marksheets/schools/${school.id}/${school.slug}/pdf`}
                                                    >
                                                        <Download className="mr-1 size-3.5" />
                                                        Download Marksheet
                                                    </a>
                                                </Button>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </DashboardLayout>
    );
}
