import InfoLayout from '@/Layouts/InfoLayout';
import SeoHead from '@/Components/SeoHead';

const SECTIONS = [
    {
        title: '1. Introduction and Legal Framework',
        body: [
            'JamaJoint ("we", "our", or "the Platform") is committed to protecting the privacy, confidentiality, and security of all personal data processed on our online high school joint examination analysis system.',
            'This Privacy Policy is prepared in accordance with Article 31 of the Constitution of Kenya, 2010 (Right to Privacy), the Kenya Data Protection Act, 2019 (No. 24 of 2019), and the Data Protection (General) Regulations, 2021, as regulated by the Office of the Data Protection Commissioner (ODPC).',
        ],
    },
    {
        title: '2. Data Controller and Data Processor Roles',
        body: [
            'Participating secondary schools and joint examination committees act as Data Controllers for their teachers’ and students’ academic records, determining why and how examination data is collected and shared.',
            'JamaJoint acts as a Data Processor on behalf of participating schools and examination committees, processing examination records solely to deliver automated mark entry, statistical analysis, ranking, and official PDF reporting.',
        ],
    },
    {
        title: '3. Personal Data We Collect',
        items: [
            'Account & Educator Information: Full name, email address, Kenyan phone number, county, affiliated school, assigned role (Teacher, Exam Admin, or Super Admin), and account status.',
            'Student & Examination Records: Student admission number, full name, school, form/class, stream, gender, and raw examination paper marks.',
            'Security & Activity Logs: Last login timestamp, last active engagement timestamp, IP address, and hashed authentication credentials (including short-lived, hashed 4-digit password-reset OTPs).',
        ],
    },
    {
        title: '4. Lawful Basis and Purpose of Processing',
        body: [
            'Under Section 30 of the Data Protection Act, 2019, personal data on JamaJoint is processed strictly on lawful bases: (a) performance of educational assessment tasks requested by participating schools, (b) legitimate educational interests in accurate joint examination benchmarking, and (c) compliance with applicable Kenyan education and statutory obligations.',
            'We never sell, rent, or use student or teacher data for commercial advertising, profiling, or unrelated third-party marketing.',
        ],
    },
    {
        title: '5. Protection of Children’s Data',
        body: [
            'In compliance with Section 33 of the Data Protection Act, 2019 and the Children Act, 2022, student records relating to minors are treated with heightened care. Student data is limited strictly to academic identifiers necessary for examination administration and is only accessible to authorized school staff and examination administrators.',
        ],
    },
    {
        title: '6. Data Sharing and Access Controls',
        body: [
            'School-level data isolation ensures that teachers and school users can only view their own school’s detailed My School Results and Stream Analysis. Cross-school summaries (School Ranking, Overall Student Ranking, and Top Students) are disclosed only to authorized users according to the examination’s configured visibility settings.',
            'We do not disclose personal data to external parties except where required by Kenyan law, a valid court order, or with the explicit authorization of the relevant school or examination committee.',
        ],
    },
    {
        title: '7. Data Security and Retention',
        body: [
            'JamaJoint implements appropriate technical and organizational safeguards under Section 41 of the Data Protection Act, 2019, including encrypted HTTPS transport, bcrypt password hashing, hashed 10-minute OTP codes, role-based authorization policies, and soft-deletion safeguards that preserve audit integrity without exposing deactivated user accounts.',
            'Examination and account records are retained only for as long as necessary to support academic record-keeping, institutional reporting, and legitimate administrative needs of participating schools.',
        ],
    },
    {
        title: '8. Your Rights Under the Kenya Data Protection Act, 2019',
        items: [
            'Right to be informed of the use to which personal data is put (Section 26(a)).',
            'Right to access personal data held in the system (Section 26(b)).',
            'Right to request correction or updating of inaccurate or incomplete data (Section 26(d)).',
            'Right to object to processing or request deletion/erasure where data is no longer lawfully required (Section 26(c) & (e)).',
        ],
    },
    {
        title: '9. Requests, Inquiries, and Complaints',
        body: [
            'Teachers and students should direct data correction or access requests to their school principal or the relevant Examination Administrator, who can coordinate with JamaJoint Super Administrators. Unresolved data protection concerns may also be escalated to the Office of the Data Protection Commissioner (ODPC) in Kenya.',
        ],
    },
];

export default function PrivacyPolicy() {
    return (
        <InfoLayout title="Privacy Policy">
            <SeoHead
                title="Privacy Policy"
                description="JamaJoint Privacy Policy governed by the Constitution of Kenya, 2010 and the Kenya Data Protection Act, 2019."
                path="/privacy-policy"
            />
            <div className="space-y-6">
                <section className="rounded-lg border bg-card p-6 text-card-foreground">
                    <p className="text-xs font-semibold uppercase tracking-wider text-primary">
                        Legal &amp; Compliance
                    </p>
                    <h1 className="mt-2 text-2xl font-bold tracking-tight sm:text-3xl">
                        Privacy Policy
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
