import { useEffect, useRef, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AuthLayout from '@/Layouts/AuthLayout';
import { Button } from '@/Components/ui/button';
import { ArrowLeft, RefreshCw } from 'lucide-react';

function computeRemainingSeconds(expiresAt) {
    if (!expiresAt) return 0;
    const diff = Math.floor((new Date(expiresAt).getTime() - Date.now()) / 1000);
    return Math.max(0, diff);
}

function formatMmSs(totalSeconds) {
    const mins = Math.floor(totalSeconds / 60);
    const secs = totalSeconds % 60;
    return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
}

export default function VerifyOtp({ email, expiresAt, cooldownSeconds = 0, status }) {
    const [digits, setDigits] = useState(['', '', '', '']);
    const [remaining, setRemaining] = useState(() => computeRemainingSeconds(expiresAt));
    const [resendCooldown, setResendCooldown] = useState(() => Math.max(0, Number(cooldownSeconds) || 0));
    const [resending, setResending] = useState(false);

    const inputRefs = useRef([]);

    const { setData, post, processing, errors } = useForm({
        otp: '',
    });

    // Sync server-authoritative expiry timestamp across page refreshes & resends
    useEffect(() => {
        setRemaining(computeRemainingSeconds(expiresAt));
        const timer = setInterval(() => {
            setRemaining(computeRemainingSeconds(expiresAt));
        }, 1000);
        return () => clearInterval(timer);
    }, [expiresAt]);

    useEffect(() => {
        setResendCooldown(Math.max(0, Number(cooldownSeconds) || 0));
    }, [cooldownSeconds]);

    useEffect(() => {
        if (resendCooldown <= 0) return undefined;
        const timer = setInterval(() => {
            setResendCooldown((prev) => Math.max(0, prev - 1));
        }, 1000);
        return () => clearInterval(timer);
    }, [resendCooldown > 0]);

    const updateDigits = (next) => {
        setDigits(next);
        setData('otp', next.join(''));
    };

    const handleDigitChange = (index, rawValue) => {
        const cleaned = rawValue.replace(/\D/g, '');
        if (!cleaned) {
            const next = [...digits];
            next[index] = '';
            updateDigits(next);
            return;
        }

        // Support multi-digit paste/autofill into any box
        if (cleaned.length > 1) {
            const sliced = cleaned.slice(0, 4).split('');
            const next = ['', '', '', ''];
            sliced.forEach((d, idx) => {
                next[idx] = d;
            });
            updateDigits(next);
            const focusIdx = Math.min(3, sliced.length - 1);
            inputRefs.current[focusIdx]?.focus();
            return;
        }

        const next = [...digits];
        next[index] = cleaned;
        updateDigits(next);

        if (index < 3) {
            inputRefs.current[index + 1]?.focus();
        }
    };

    const handleKeyDown = (index, e) => {
        if (e.key === 'Backspace' && !digits[index] && index > 0) {
            const next = [...digits];
            next[index - 1] = '';
            updateDigits(next);
            inputRefs.current[index - 1]?.focus();
        } else if (e.key === 'ArrowLeft' && index > 0) {
            inputRefs.current[index - 1]?.focus();
        } else if (e.key === 'ArrowRight' && index < 3) {
            inputRefs.current[index + 1]?.focus();
        }
    };

    const handlePaste = (e) => {
        e.preventDefault();
        const pasted = (e.clipboardData.getData('text') || '').replace(/\D/g, '').slice(0, 4);
        if (!pasted) return;
        const next = ['', '', '', ''];
        pasted.split('').forEach((d, idx) => {
            next[idx] = d;
        });
        updateDigits(next);
        inputRefs.current[Math.min(3, pasted.length - 1)]?.focus();
    };

    function submit(e) {
        e.preventDefault();
        if (remaining <= 0) return;
        post('/verify-otp');
    }

    function handleResend() {
        if (resending || resendCooldown > 0) return;
        setResending(true);
        router.post(
            '/resend-otp',
            {},
            {
                preserveScroll: true,
                onFinish: () => setResending(false),
                onSuccess: () => {
                    updateDigits(['', '', '', '']);
                    inputRefs.current[0]?.focus();
                },
            }
        );
    }

    const isExpired = remaining <= 0;
    const isComplete = digits.every((d) => /^\d$/.test(d));

    return (
        <AuthLayout
            title="Verify code"
            subtitle={`Enter the 4-digit verification code sent to ${email}.`}
        >
            <Head title="Verify OTP" />

            {status && (
                <div
                    role="status"
                    className="mb-4 rounded-md border border-green-200 bg-green-50 px-3 py-2.5 text-sm text-green-800 dark:border-green-900 dark:bg-green-950/60 dark:text-green-200"
                >
                    {status}
                </div>
            )}

            <form onSubmit={submit} className="space-y-5">
                <div className="space-y-2">
                    <div
                        className="flex items-center justify-center gap-3"
                        onPaste={handlePaste}
                    >
                        {digits.map((digit, index) => (
                            <input
                                key={index}
                                ref={(el) => {
                                    inputRefs.current[index] = el;
                                }}
                                type="text"
                                inputMode="numeric"
                                pattern="[0-9]*"
                                maxLength={4}
                                autoFocus={index === 0}
                                aria-label={`OTP digit ${index + 1}`}
                                value={digit}
                                disabled={processing || isExpired}
                                onChange={(e) => handleDigitChange(index, e.target.value)}
                                onKeyDown={(e) => handleKeyDown(index, e)}
                                className="h-14 w-13 rounded-md border border-input bg-background text-center font-mono text-2xl font-bold text-foreground shadow-xs transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50"
                            />
                        ))}
                    </div>

                    {errors.otp && (
                        <p className="text-center text-sm text-destructive">{errors.otp}</p>
                    )}

                    <p
                        className={`text-center text-xs font-medium tabular-nums ${
                            isExpired ? 'text-destructive' : 'text-muted-foreground'
                        }`}
                    >
                        {isExpired
                            ? 'Your verification code has expired. Please request a new one.'
                            : `Code expires in ${formatMmSs(remaining)}`}
                    </p>
                </div>

                <Button
                    type="submit"
                    className="w-full"
                    disabled={processing || isExpired || !isComplete}
                >
                    {processing ? 'Verifying...' : 'Verify OTP'}
                </Button>
            </form>

            <div className="mt-4 flex flex-col items-center gap-3 text-sm">
                <button
                    type="button"
                    onClick={handleResend}
                    disabled={resending || resendCooldown > 0}
                    className="inline-flex items-center gap-1.5 font-medium text-primary hover:underline disabled:cursor-not-allowed disabled:text-muted-foreground disabled:no-underline"
                >
                    <RefreshCw className={`size-3.5 ${resending ? 'animate-spin' : ''}`} />
                    {resendCooldown > 0
                        ? `Resend OTP in ${resendCooldown}s`
                        : resending
                          ? 'Sending new code...'
                          : 'Resend OTP'}
                </button>

                <Link
                    href="/login"
                    className="inline-flex items-center gap-1.5 text-muted-foreground hover:text-foreground hover:underline"
                >
                    <ArrowLeft className="size-3.5" />
                    Return to login
                </Link>
            </div>
        </AuthLayout>
    );
}
