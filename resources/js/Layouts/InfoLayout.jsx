import { Head, Link, usePage } from '@inertiajs/react';
import DashboardLayout from '@/Layouts/DashboardLayout';
import Footer from '@/Components/Footer';
import ThemeToggle from '@/Components/ThemeToggle';
import { Button } from '@/Components/ui/button';
import { ArrowLeft } from 'lucide-react';

export default function InfoLayout({ title, children }) {
    const { auth } = usePage().props;

    if (auth?.user) {
        return (
            <DashboardLayout title={title}>
                <div className="mx-auto max-w-4xl space-y-6">{children}</div>
            </DashboardLayout>
        );
    }

    return (
        <>
            <Head title={title} />
            <div className="flex min-h-screen flex-col bg-background text-foreground">
                <header className="border-b bg-card">
                    <div className="mx-auto flex h-14 max-w-4xl items-center justify-between px-4 sm:px-6">
                        <Link href="/login" className="text-lg font-bold text-primary">
                            JamaJoint
                        </Link>
                        <div className="flex items-center gap-2">
                            <ThemeToggle />
                            <Button asChild variant="outline" size="sm">
                                <Link href="/login">
                                    <ArrowLeft className="mr-1.5 size-4" />
                                    Back to Login
                                </Link>
                            </Button>
                        </div>
                    </div>
                </header>

                <main className="mx-auto w-full max-w-4xl flex-1 px-4 py-8 sm:px-6">
                    {children}
                </main>

                <Footer />
            </div>
        </>
    );
}
