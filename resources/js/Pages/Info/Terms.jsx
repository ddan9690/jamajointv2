import InfoLayout from '@/Layouts/InfoLayout';
import SeoHead from '@/Components/SeoHead';

const SECTIONS = [
    {
        title: '1. Acceptance of Terms',
        body: [
            'By registering for, accessing, or using JamaJoint, you agree to be bound by these Terms and Conditions. If you use the Platform on behalf of a school or joint examination committee, you confirm that you have authority to bind that institution to these terms.',
        ],
    },
    {
        title: '2. Purpose of the Platform',
        body: [
            'JamaJoint is an online automated examination management and analysis platform designed for Kenyan high school joint examinations. It replaces manual Microsoft Excel workflows by providing structured student registration, printable marksheets, online mark entry, automated grading and ranking, and downloadable PDF reports.',
        ],
    },
    {
        title: '3. User Accounts, Roles, and Security',
        items: [
            'Accurate Registration: Users must provide truthful, accurate information including their valid email address, phone number, and affiliated school.',
            'Credential Confidentiality: You are responsible for keeping your password and 4-digit OTP reset codes confidential. Account sharing is strictly prohibited.',
            'Role Boundaries: Users may only perform actions authorized for their assigned role (Teacher, Exam Admin, or Super Admin). Attempting to bypass role restrictions or access another school’s restricted data is a breach of these terms and may violate the Computer Misuse and Cybercrimes Act, 2018.',
        ],
    },
    {
        title: '4. Examination Data Integrity and Verification',
        body: [
            'Participating schools and Examination Administrators are solely responsible for the accuracy of student admission numbers, names, streams, subject paper configurations, grading boundaries, and raw marks entered into JamaJoint.',
            'While JamaJoint automates averages, grades, competition rankings, and PDF reports using consistent institutional logic, Examination Administrators should review published results before official release.',
        ],
    },
    {
        title: '5. Acceptable Use',
        items: [
            'Do not upload malicious files, automated scraping scripts, or unauthorized bulk requests.',
            'Do not alter, fabricate, or tamper with examination marks or student records without proper institutional authorization.',
            'Do not attempt to probe, bypass, or disrupt platform security, authentication, or availability.',
        ],
    },
    {
        title: '6. Intellectual Property and Data Ownership',
        body: [
            'All software, source code, user interface designs, PDF report templates, and branding on JamaJoint remain the intellectual property of JamaJoint.',
            'Participating schools and examination committees retain full ownership of their student lists, raw marks, and examination records uploaded to the Platform.',
        ],
    },
    {
        title: '7. Service Availability and Limitation of Liability',
        body: [
            'We strive to maintain reliable availability and automated backups, particularly during peak examination marking windows. However, JamaJoint is provided on an "as-is" and "as-available" basis.',
            'To the fullest extent permitted by Kenyan law, JamaJoint shall not be liable for indirect or consequential losses resulting from inaccurate source marks submitted by users, local internet outages, or unauthorized sharing of account credentials.',
        ],
    },
    {
        title: '8. Account Suspension and Termination',
        body: [
            'Super Administrators or authorized Examination Administrators may suspend or deactivate user accounts that violate these Terms, cease to belong to a participating school, or compromise examination integrity.',
        ],
    },
    {
        title: '9. Governing Law and Dispute Resolution',
        body: [
            'These Terms and Conditions are governed by and construed in accordance with the laws of the Republic of Kenya, including the Data Protection Act, 2019, the Basic Education Act, 2013, the Kenya Information and Communications Act (Cap 411A), and the Computer Misuse and Cybercrimes Act, 2018. Any dispute arising out of these terms shall be subject to the jurisdiction of the courts of Kenya.',
        ],
    },
    {
        title: '10. Amendments',
        body: [
            'We may update these Terms and Conditions from time to time to reflect system improvements or changes in Kenyan law. Continued use of JamaJoint after updates are published constitutes acceptance of the revised terms.',
        ],
    },
];

export default function Terms() {
    return (
        <InfoLayout title="Terms & Conditions">
            <SeoHead
                title="Terms & Conditions"
                description="Terms and Conditions governing the use of JamaJoint for Kenyan high school joint examinations."
                path="/terms"
            />
            <div className="space-y-6">
                <section className="rounded-lg border bg-card p-6 text-card-foreground">
                    <p className="text-xs font-semibold uppercase tracking-wider text-primary">
                        Legal &amp; Governance
                    </p>
                    <h1 className="mt-2 text-2xl font-bold tracking-tight sm:text-3xl">
                        Terms and Conditions
                    </h1>
                    <p className="mt-2 text-xs text-muted-foreground">
                        Effective Date: January 2027 · Governed by the Laws of the Republic of Kenya
                    </p>
                </section>

                <div className="space-y-5 rounded-lg border bg-card p-6 text-card-foreground sm:p-8">
                    {SECTIONS.map((section) => (
                        <section key={section.title} className="space-y-2">
                            <h2 className="text-base font-semibold text-foreground">{section.title}</h2>
                            {section.body?.map((paragraph) => (
                                <p key={paragraph} className="text-sm leading-relaxed text-muted-foreground">
                                    {paragraph}
                                </p>
                            ))}
                            {section.items && (
                                <ul className="list-disc space-y-1.5 pl-5 text-sm leading-relaxed text-muted-foreground">
                                    {section.items.map((item) => (
                                        <li key={item}>{item}</li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    ))}
                </div>
            </div>
        </InfoLayout>
    );
}
