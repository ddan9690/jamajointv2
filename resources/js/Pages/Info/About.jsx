import InfoLayout from '@/Layouts/InfoLayout';
import SeoHead from '@/Components/SeoHead';
import { BarChart3, CheckCircle2, FileSpreadsheet, FileText, ShieldCheck, Users } from 'lucide-react';

const HIGHLIGHTS = [
    {
        icon: FileSpreadsheet,
        title: 'Beyond Traditional Excel',
        description:
            'Eliminates manual spreadsheet merging, broken VLOOKUP formulas, copy-paste mistakes, and hours of tedious post-exam compilation.',
    },
    {
        icon: Users,
        title: 'Multi-School Collaboration',
        description:
            'Teachers and exam administrators across participating high schools enter marks concurrently in one centralized online workspace.',
    },
    {
        icon: BarChart3,
        title: 'Automated Exam Analytics',
        description:
            'Generates real-time School Ranking, My School Results, Stream Analysis, Overall Student Ranking, and Top Students (Overall, Male & Female).',
    },
    {
        icon: FileText,
        title: 'Print-Ready Official PDFs',
        description:
            'Produces clean, institutional PDF marksheets per school and stream as well as downloadable examination analysis reports.',
    },
    {
        icon: ShieldCheck,
        title: 'Role-Based Access & Isolation',
        description:
            'Strict separation between Super Admins, Exam Admins, and Teachers ensures each school only accesses authorized data and results.',
    },
    {
        icon: CheckCircle2,
        title: 'Consistent Grading & Ties',
        description:
            'Applies each examination’s configured paper weighting, grading boundaries, eligibility rules, and standard competition ranking uniformly.',
    },
];

export default function About() {
    const origin = typeof window !== 'undefined' ? window.location.origin : '';
    const schema = [
        {
            '@context': 'https://schema.org',
            '@type': 'SoftwareApplication',
            name: 'JamaJoint',
            applicationCategory: 'EducationalApplication',
            operatingSystem: 'Web',
            description:
                'JamaJoint is an online automated examination management and analysis system for Kenyan high school joint examinations, replacing manual Microsoft Excel analysis.',
            url: `${origin}/about`,
            areaServed: {
                '@type': 'Country',
                name: 'Kenya',
            },
            featureList: [
                'Automated high school joint exam analysis',
                'Printable PDF marksheets by stream',
                'School Ranking, Stream Analysis, Overall Student Ranking, and Top Students',
                'Competition ranking with tie handling and custom grading systems',
            ],
        },
        {
            '@context': 'https://schema.org',
            '@type': 'Organization',
            name: 'JamaJoint',
            url: origin || undefined,
            logo: origin ? `${origin}/images/jamajoint-logo.png` : undefined,
        },
    ];

    return (
        <InfoLayout title="About JamaJoint">
            <SeoHead
                title="About JamaJoint"
                description="JamaJoint is an online automated examination analysis system for Kenyan high school joint exams, replacing tedious Microsoft Excel spreadsheets with instant rankings and PDF reports."
                path="/about"
                schema={schema}
            />
            <div className="space-y-8">
                <section className="rounded-lg border bg-card p-6 text-card-foreground sm:p-8">
                    <p className="text-xs font-semibold uppercase tracking-wider text-primary">
                        About JamaJoint
                    </p>
                    <h1 className="mt-2 text-2xl font-bold tracking-tight sm:text-3xl">
                        Automated Online Joint Examination Analysis for High Schools
                    </h1>
                    <p className="mt-4 text-sm leading-relaxed text-muted-foreground sm:text-base">
                        <strong>JamaJoint</strong> is an online automated examination management and analysis system
                        built specifically for high school joint examinations. It replaces the tedious, error-prone
                        traditional Microsoft Excel analysis workflow with a fast, accurate, and collaborative web
                        platform.
                    </p>
                    <p className="mt-3 text-sm leading-relaxed text-muted-foreground sm:text-base">
                        Instead of circulating spreadsheets via email or flash drives and manually computing subject
                        means, grades, stream summaries, and student merit lists, participating schools submit raw
                        marks directly online. JamaJoint automatically validates paper completeness, applies the
                        examination’s configured weighting and grading system, ranks schools and students fairly, and
                        produces official printable reports in seconds.
                    </p>
                </section>

                <section className="space-y-4">
                    <h2 className="text-lg font-semibold">Why Schools Choose JamaJoint</h2>
                    <div className="grid gap-4 sm:grid-cols-2">
                        {HIGHLIGHTS.map((item) => {
                            const Icon = item.icon;
                            return (
                                <div
                                    key={item.title}
                                    className="rounded-lg border bg-card p-5 text-card-foreground"
                                >
                                    <div className="flex items-center gap-2.5">
                                        <div className="flex size-8 items-center justify-center rounded-md bg-primary/10 text-primary">
                                            <Icon className="size-4" />
                                        </div>
                                        <h3 className="font-semibold text-sm sm:text-base">{item.title}</h3>
                                    </div>
                                    <p className="mt-2.5 text-sm leading-relaxed text-muted-foreground">
                                        {item.description}
                                    </p>
                                </div>
                            );
                        })}
                    </div>
                </section>

                <section className="rounded-lg border bg-card p-6 text-card-foreground">
                    <h2 className="text-base font-semibold">Built for Kenyan High School Joint Examinations</h2>
                    <p className="mt-2 text-sm leading-relaxed text-muted-foreground">
                        Whether managing a sub-county mock, a cluster joint examination, or an inter-school academic
                        benchmarking test with thousands of candidates, JamaJoint keeps examination administrators,
                        principals, and subject teachers aligned from student registration and printable marksheets all
                        the way to final merit lists.
                    </p>
                </section>
            </div>
        </InfoLayout>
    );
}
