import { Head, Link, useForm } from '@inertiajs/react';
import AuthLayout from '@/Layouts/AuthLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { ArrowLeft } from 'lucide-react';

export default function ForgotPassword({ status }) {
    const { data, setData, post, processing, errors } = useForm({
        email: '',
    });

    function submit(e) {
        e.preventDefault();
        post('/forgot-password');
    }

    return (
        <AuthLayout
            title="Forgot password"
            subtitle="Enter your registered email address and we will send you a 4-digit verification code."
        >
            <Head title="Forgot Password" />

            {status && (
                <div
                    role="status"
                    className="mb-4 rounded-md border border-green-200 bg-green-50 px-3 py-2.5 text-sm text-green-800 dark:border-green-900 dark:bg-green-950/60 dark:text-green-200"
                >
                    {status}
                </div>
            )}

            <form onSubmit={submit} className="space-y-4">
                <div className="space-y-2">
                    <Label htmlFor="email">Email address</Label>
                    <Input
                        id="email"
                        type="email"
                        autoComplete="email"
                        autoFocus
                        placeholder="you@example.com"
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                    />
                    {errors.email && <p className="text-sm text-destructive">{errors.email}</p>}
                </div>

                <Button type="submit" className="w-full" disabled={processing}>
                    {processing ? 'Sending OTP...' : 'Send OTP'}
                </Button>
            </form>

            <div className="mt-4 text-center">
                <Link
                    href="/login"
                    className="inline-flex items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-3.5" />
                    Return to login
                </Link>
            </div>
        </AuthLayout>
    );
}
