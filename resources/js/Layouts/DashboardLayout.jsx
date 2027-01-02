import { useEffect, useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import axios from 'axios';
import Sidebar from '@/Components/Sidebar';
import Navbar from '@/Components/Navbar';
import Footer from '@/Components/Footer';

export default function DashboardLayout({ title, children }) {
    const [open, setOpen] = useState(false);
    const { auth } = usePage().props;

    useEffect(() => {
        if (!auth?.user) return;

        const sendHeartbeat = () => {
            if (document.visibilityState === 'visible') {
                axios.post('/dashboard/heartbeat').catch(() => {});
            }
        };

        const timer = setInterval(sendHeartbeat, 45000);
        const onVisibility = () => {
            if (document.visibilityState === 'visible') {
                sendHeartbeat();
            }
        };
        document.addEventListener('visibilitychange', onVisibility);

        return () => {
            clearInterval(timer);
            document.removeEventListener('visibilitychange', onVisibility);
        };
    }, [auth?.user?.id]);

    return (
        <>
            <Head title={title}>
                <meta name="robots" content="noindex, nofollow" />
            </Head>

            <div className="flex min-h-screen">
                {open && (
                    <div className="fixed inset-0 z-30 bg-black/40 md:hidden" onClick={() => setOpen(false)} />
                )}

                <Sidebar open={open} />

                <div className="flex min-w-0 flex-1 flex-col">
                    <Navbar onOpenMobileMenu={() => setOpen(true)} />

                    <main className="flex-1 p-4 sm:p-6">{children}</main>

                    <Footer />
                </div>
            </div>
        </>
    );
}
