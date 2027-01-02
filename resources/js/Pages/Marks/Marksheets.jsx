import DashboardLayout from '@/Layouts/DashboardLayout';
import MarksHeader from '@/Components/MarksHeader';
import { Button } from '@/Components/ui/button';
import { Download } from 'lucide-react';

export default function Marksheets({ exam, schools }) {
    return (
        <DashboardLayout title="Marksheets">
            <div className="mx-auto max-w-5xl space-y-6">
                <MarksHeader
                    exam={exam}
                    title="Marksheets"
                    back={`/exams/${exam.id}/${exam.slug}/marks`}
                />

                <div className="rounded-lg border bg-card text-card-foreground">
                    <div className="border-b px-4 py-3">
                        <h3 className="text-sm font-semibold">
                            Participating Schools ({schools.length})
                        </h3>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b bg-muted/40 text-left text-xs uppercase text-muted-foreground">
                                    <th className="w-12 px-4 py-2.5 font-medium">#</th>
                                    <th className="px-4 py-2.5 font-medium">School</th>
                                    <th className="px-4 py-2.5 font-medium">County</th>
                                    <th className="px-4 py-2.5 text-right font-medium">Students</th>
                                    <th className="px-4 py-2.5 text-right font-medium">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {schools.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={5}
                                            className="px-4 py-8 text-center text-muted-foreground"
                                        >
                                            No participating schools found for this examination.
                                        </td>
                                    </tr>
                                ) : (
                                    schools.map((school, index) => (
                                        <tr
                                            key={school.id}
                                            className="border-b last:border-0 hover:bg-muted/20"
                                        >
                                            <td className="px-4 py-2.5 text-muted-foreground">
                                                {index + 1}
                                            </td>
                                            <td className="px-4 py-2.5 font-medium">
                                                {school.name}
                                            </td>
                                            <td className="px-4 py-2.5 text-muted-foreground">
                                                {school.county || '—'}
                                            </td>
                                            <td className="px-4 py-2.5 text-right tabular-nums">
                                                {school.students_count}
                                            </td>
                                            <td className="px-4 py-2.5 text-right">
                                                <Button asChild size="sm" variant="outline">
                                                    <a
                                                        href={`/exams/${exam.id}/${exam.slug}/marks/marksheets/schools/${school.id}/${school.slug}/pdf`}
                                                    >
                                                        <Download className="mr-1.5 size-4" />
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
