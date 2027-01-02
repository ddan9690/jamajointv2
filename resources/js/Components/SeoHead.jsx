import { Head } from '@inertiajs/react';

export default function SeoHead({
    title,
    description = 'JamaJoint is an automated online examination management and analysis system for Kenyan high school joint examinations, replacing manual Microsoft Excel spreadsheets.',
    path = '',
    noindex = false,
    schema = null,
}) {
    const origin = typeof window !== 'undefined' ? window.location.origin : '';
    const canonicalUrl = origin ? `${origin}${path || window.location.pathname}` : undefined;
    const ogImage = origin ? `${origin}/images/jamajoint-logo.png` : '/images/jamajoint-logo.png';
    const fullTitle = title ? `${title} | JamaJoint` : 'JamaJoint — Automated High School Joint Exam Analysis';
    const robots = noindex ? 'noindex, nofollow' : 'index, follow, max-snippet:-1, max-image-preview:large';

    const schemas = Array.isArray(schema) ? schema : schema ? [schema] : [];

    return (
        <Head title={title}>
            <meta name="description" content={description} />
            <meta name="robots" content={robots} />
            {canonicalUrl && <link rel="canonical" href={canonicalUrl} />}

            <meta property="og:type" content="website" />
            <meta property="og:site_name" content="JamaJoint" />
            <meta property="og:title" content={fullTitle} />
            <meta property="og:description" content={description} />
            <meta property="og:image" content={ogImage} />
            {canonicalUrl && <meta property="og:url" content={canonicalUrl} />}

            <meta name="twitter:card" content="summary" />
            <meta name="twitter:title" content={fullTitle} />
            <meta name="twitter:description" content={description} />
            <meta name="twitter:image" content={ogImage} />

            {schemas.map((item, idx) => (
                <script
                    key={idx}
                    type="application/ld+json"
                    dangerouslySetInnerHTML={{ __html: JSON.stringify(item) }}
                />
            ))}
        </Head>
    );
}
