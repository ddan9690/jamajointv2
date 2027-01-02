import { useState } from 'react';
import InfoLayout from '@/Layouts/InfoLayout';
import SeoHead from '@/Components/SeoHead';
import { ChevronDown } from 'lucide-react';

const FAQS = [
    {
        question: 'What is JamaJoint and how does it replace Microsoft Excel?',
        answer:
            'JamaJoint is an online automated joint examination analysis system for high schools. Instead of collecting and merging multiple Excel workbooks, fixing broken formulas, and manually sorting student merit lists, schools enter marks directly online and JamaJoint automatically computes paper means, overall averages, grades, stream rankings, school rankings, and printable PDF reports.',
    },
    {
        question: 'Who can access an examination on JamaJoint?',
        answer:
            'JamaJoint enforces role-based access control across three roles: Super Admins, Exam Admins, and Teachers. Super Admins oversee the entire platform. Exam Admins can only manage examinations they are assigned to or in which their school participates. Teachers can only view published results or enter marks (when enabled) for their own school.',
    },
    {
        question: 'How are printable marksheets generated for mark entry?',
        answer:
            'Authorized Exam Admins and Super Admins can open the Submit Marks area for an examination and click Marksheets to view all participating schools. From there, they can download a clean, stream-by-stream PDF marksheet for any school with blank cells ready for handwritten mark recording.',
    },
    {
        question: 'How are student averages, grades, and positions calculated?',
        answer:
            'All calculations follow the examination’s configured subject papers, maximum marks/weighting, and grading system. Only eligible students who satisfy complete-marks validation are included in overall rankings. Positions use standard competition ranking (for example: 1, 2, 2, 4) based on underlying full-precision averages so tied students share the same rank.',
    },
    {
        question: 'What happens if two or more students tie at the Top 50 or Top 20 cutoff?',
        answer:
            'In Top Students (Top 50 Overall, Top 20 Male, and Top 20 Female), every student who shares the cutoff rank is included rather than arbitrarily dropping tied candidates.',
    },
    {
        question: 'Can one school view another school’s internal student merit list or stream analysis?',
        answer:
            'No. My School Results and Stream Analysis are strictly scoped to the authenticated user’s own school. Users cannot manipulate URLs or parameters to access another school’s internal student breakdown. Shared joint rankings (School Ranking, Overall Student Ranking, and Top Students) are governed by the examination’s results visibility settings.',
    },
    {
        question: 'How do I reset my password if I forget it?',
        answer:
            'Click "Forgot password?" on the login page and enter your registered email address. JamaJoint will send a 4-digit verification code (OTP) to your email that remains valid for 10 minutes. Once verified, you can set a new password immediately.',
    },
    {
        question: 'Are the PDF reports identical to what is shown in the browser?',
        answer:
            'Yes. All downloadable PDF reports—School Ranking, My School Results, Overall Student Ranking, and Top Students—use the exact same underlying examination data, eligibility rules, mean score formatting, and ranking logic displayed in the browser.',
    },
];

export default function Faq() {
    const [openIndex, setOpenIndex] = useState(0);

    const toggle = (index) => {
        setOpenIndex((prev) => (prev === index ? null : index));
    };

    const faqSchema = {
        '@context': 'https://schema.org',
        '@type': 'FAQPage',
        mainEntity: FAQS.map((item) => ({
            '@type': 'Question',
            name: item.question,
            acceptedAnswer: {
                '@type': 'Answer',
                text: item.answer,
            },
        })),
    };

    return (
        <InfoLayout title="Frequently Asked Questions">
            <SeoHead
                title="Frequently Asked Questions"
                description="Answers to common questions about JamaJoint, automated high school joint exam analysis in Kenya, ranking rules, printable PDF marksheets, and data security."
                path="/faq"
                schema={faqSchema}
            />
            <div className="space-y-6">
                <section className="rounded-lg border bg-card p-6 text-card-foreground">
                    <p className="text-xs font-semibold uppercase tracking-wider text-primary">
                        Help Center
                    </p>
                    <h1 className="mt-2 text-2xl font-bold tracking-tight sm:text-3xl">
                        Frequently Asked Questions
                    </h1>
                    <p className="mt-2 text-sm text-muted-foreground">
                        Find answers to common questions about using JamaJoint for high school joint examinations.
                    </p>
                </section>

                <div className="divide-y rounded-lg border bg-card text-card-foreground">
                    {FAQS.map((item, index) => {
                        const isOpen = openIndex === index;
                        return (
                            <div key={item.question} className="px-5 py-4">
                                <button
                                    type="button"
                                    onClick={() => toggle(index)}
                                    aria-expanded={isOpen}
                                    className="flex w-full items-center justify-between gap-4 text-left font-medium text-sm sm:text-base focus:outline-none"
                                >
                                    <span>{item.question}</span>
                                    <ChevronDown
                                        className={`size-4 shrink-0 text-muted-foreground transition-transform duration-200 ${
                                            isOpen ? 'rotate-180 text-primary' : ''
                                        }`}
                                    />
                                </button>
                                {isOpen && (
                                    <p className="mt-3 text-sm leading-relaxed text-muted-foreground">
                                        {item.answer}
                                    </p>
                                )}
                            </div>
                        );
                    })}
                </div>
            </div>
        </InfoLayout>
    );
}
