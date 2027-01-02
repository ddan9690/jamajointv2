import { Link } from '@inertiajs/react';

export default function Footer() {
    return (
        <footer className="border-t px-6 py-4 text-sm text-muted-foreground">
            <div className="flex flex-col items-center justify-between gap-2 sm:flex-row">
                <div>© {new Date().getFullYear()} JamaJoint. All rights reserved.</div>
                <nav aria-label="Footer navigation" className="flex flex-wrap items-center justify-center gap-x-5 gap-y-1">
                    <Link href="/about" className="transition-colors hover:text-foreground hover:underline">
                        About
                    </Link>
                    <Link href="/faq" className="transition-colors hover:text-foreground hover:underline">
                        FAQ
                    </Link>
                    <Link href="/privacy-policy" className="transition-colors hover:text-foreground hover:underline">
                        Privacy Policy
                    </Link>
                    <Link href="/terms" className="transition-colors hover:text-foreground hover:underline">
                        Terms &amp; Conditions
                    </Link>
                </nav>
            </div>
        </footer>
    );
}
