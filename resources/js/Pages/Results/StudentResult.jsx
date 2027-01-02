import { Link } from '@inertiajs/react';
import { ArrowLeft, Award, GraduationCap, Medal, School, User } from 'lucide-react';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { Button } from '@/Components/ui/button';

export default function StudentResult({ exam, student, isAdmin, resultsUrl }) {
    return (
        <DashboardLayout title={`${student.name} · ${exam.name}`}>
            <div className="mx-auto max-w-4xl space-y-6">
                {/* Exam Details Header */}
                <div className="flex flex-wrap items-start justify-between gap-3 rounded-lg border bg-card p-5 text-card-foreground">
                    <div>
                        <p className="text-xs font-medium uppercase tracking-wider text-muted-foreground">
                            Student Examination Result
                        </p>
                        <h1 className="mt-1 text-xl font-semibold">{exam.name}</h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {exam.subject} · {exam.form}
                            {exam.term ? ` · ${exam.term}` : ''} · {exam.year}
                        </p>
                    </div>
                    <Button asChild variant="outline" size="sm">
                        <Link href={resultsUrl}>
                            <ArrowLeft className="mr-1.5 size-4" />
                            Back to Results
                        </Link>
                    </Button>
                </div>

                {/* Student Details */}
                <div className="rounded-lg border bg-card p-5 text-card-foreground">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b pb-3">
                        <div className="flex items-center gap-2.5">
                            <div className="flex size-9 items-center justify-center rounded-full bg-primary/10 text-primary">
                                <User className="size-4" />
                            </div>
                            <div>
                                <h2 className="text-base font-semibold">{student.name}</h2>
                                <p className="text-xs text-muted-foreground">
                                    Adm No: <span className="font-medium text-foreground">{student.adm}</span>
                                </p>
                            </div>
                        </div>
                        <div className="flex flex-wrap items-center gap-2 text-xs">
                            <span className="rounded-md bg-muted px-2.5 py-1 font-medium">
                                Stream: {student.stream}
                            </span>
                            {isAdmin && (
                                <span className="rounded-md bg-muted px-2.5 py-1 font-medium">
                                    Gender: {student.gender}
                                </span>
                            )}
                        </div>
                    </div>

                    <div className="mt-3 flex items-center gap-2 text-sm text-muted-foreground">
                        <School className="size-4 shrink-0" />
                        <span className="font-medium text-foreground">{student.school}</span>
                    </div>
                </div>

                {/* Summary Performance Cards */}
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div className="rounded-lg border bg-card p-4 text-card-foreground">
                        <div className="flex items-center gap-1.5 text-xs font-medium uppercase tracking-wider text-muted-foreground">
                            <GraduationCap className="size-3.5" />
                            Average Score
                        </div>
                        <div className="mt-2 text-2xl font-bold tabular-nums">{student.avg}%</div>
                    </div>

                    <div className="rounded-lg border bg-card p-4 text-card-foreground">
                        <div className="flex items-center gap-1.5 text-xs font-medium uppercase tracking-wider text-muted-foreground">
                            <Award className="size-3.5" />
                            Overall Grade
                        </div>
                        <div className="mt-2 text-2xl font-bold text-primary">{student.grade}</div>
                    </div>

                    <div className="rounded-lg border bg-card p-4 text-card-foreground">
                        <div className="flex items-center gap-1.5 text-xs font-medium uppercase tracking-wider text-muted-foreground">
                            <Medal className="size-3.5" />
                            School Position
                        </div>
                        <div className="mt-2 text-2xl font-bold tabular-nums">
                            {student.school_position}
                            <span className="ml-1 text-sm font-normal text-muted-foreground">
                                / {student.school_total}
                            </span>
                        </div>
                    </div>

                    <div className="rounded-lg border bg-card p-4 text-card-foreground">
                        <div className="flex items-center gap-1.5 text-xs font-medium uppercase tracking-wider text-muted-foreground">
                            <Medal className="size-3.5" />
                            Overall Position
                        </div>
                        <div className="mt-2 text-2xl font-bold tabular-nums">
                            {student.overall_position}
                            <span className="ml-1 text-sm font-normal text-muted-foreground">
                                / {student.overall_total}
                            </span>
                        </div>
                    </div>
                </div>

                {/* Paper Breakdown Table */}
                <div className="rounded-lg border bg-card text-card-foreground">
                    <div className="border-b px-4 py-3">
                        <h3 className="font-semibold">Paper Breakdown</h3>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b bg-muted/40 text-left text-xs uppercase text-muted-foreground">
                                    <th className="w-12 px-4 py-2.5 font-medium">#</th>
                                    <th className="px-4 py-2.5 font-medium">Paper</th>
                                    <th className="px-4 py-2.5 text-right font-medium">Marks</th>
                                    <th className="px-4 py-2.5 text-right font-medium">Out Of</th>
                                    <th className="px-4 py-2.5 text-center font-medium">Grade</th>
                                </tr>
                            </thead>
                            <tbody>
                                {student.papers.map((paper, index) => (
                                    <tr key={paper.id} className="border-b last:border-0 hover:bg-muted/20">
                                        <td className="px-4 py-2.5 text-muted-foreground">{index + 1}</td>
                                        <td className="px-4 py-2.5 font-medium">{paper.name}</td>
                                        <td className="px-4 py-2.5 text-right font-semibold tabular-nums">
                                            {paper.score ?? '—'}
                                        </td>
                                        <td className="px-4 py-2.5 text-right text-muted-foreground tabular-nums">
                                            {paper.out_of}
                                        </td>
                                        <td className="px-4 py-2.5 text-center">
                                            <span className="inline-flex rounded bg-primary/10 px-2 py-0.5 text-xs font-semibold text-primary">
                                                {paper.grade}
                                            </span>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </DashboardLayout>
    );
}
