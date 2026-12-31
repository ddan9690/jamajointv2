import { useEffect, useRef, useState } from 'react';
import axios from 'axios';
import {
    AlertCircle,
    Award,
    CheckCircle2,
    ChevronDown,
    Download,
    FileStack,
    Loader2,
    RefreshCw,
    School,
    Trophy,
    Users,
    X,
} from 'lucide-react';
import { Button } from '@/Components/ui/button';

const buildOptions = (exam) => {
    const base = `/exams/${exam.id}/${exam.slug}/results/pdf`;

    return [
        {
            key: 'all_reports',
            label: 'Download All Reports (PDF)',
            description: 'One combined PDF with all four reports',
            url: `${base}/all`,
            icon: FileStack,
            prominent: true,
        },
        {
            key: 'school_ranking',
            label: 'School Ranking (PDF)',
            url: `${base}/school-ranking`,
            icon: Trophy,
            prominent: false,
        },
        {
            key: 'my_school',
            label: 'My School Results (PDF)',
            url: `${base}/my-school`,
            icon: School,
            prominent: false,
        },
        {
            key: 'overall_students',
            label: 'Overall Student Ranking (PDF)',
            url: `${base}/overall-students`,
            icon: Users,
            prominent: false,
        },
        {
            key: 'top_students',
            label: 'Top Students (PDF)',
            url: `${base}/top-students`,
            icon: Award,
            prominent: false,
        },
    ];
};

function triggerBrowserDownload(downloadUrl, fileName) {
    const link = document.createElement('a');
    link.href = downloadUrl;
    if (fileName) {
        link.setAttribute('download', fileName);
    }
    link.style.display = 'none';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

export default function DownloadResultsMenu({ exam }) {
    const [menuOpen, setMenuOpen] = useState(false);
    const [modalOpen, setModalOpen] = useState(false);
    const [activeOption, setActiveOption] = useState(null);
    const [state, setState] = useState({
        status: 'idle', // idle | requesting | pending | processing | completed | failed
        progress: 0,
        stage: '',
        error: null,
        downloadUrl: null,
        fileName: null,
        retryUrl: null,
        pageCount: null,
    });

    const menuRef = useRef(null);
    const pollTimerRef = useRef(null);
    const inFlightRef = useRef(false);

    const options = buildOptions(exam);

    useEffect(() => {
        function handleClickOutside(event) {
            if (menuRef.current && !menuRef.current.contains(event.target)) {
                setMenuOpen(false);
            }
        }
        function handleEscape(event) {
            if (event.key === 'Escape') {
                setMenuOpen(false);
            }
        }

        document.addEventListener('mousedown', handleClickOutside);
        document.addEventListener('keydown', handleEscape);

        return () => {
            document.removeEventListener('mousedown', handleClickOutside);
            document.removeEventListener('keydown', handleEscape);
        };
    }, []);

    useEffect(() => {
        return () => {
            if (pollTimerRef.current) {
                clearTimeout(pollTimerRef.current);
            }
        };
    }, []);

    const clearPoll = () => {
        if (pollTimerRef.current) {
            clearTimeout(pollTimerRef.current);
            pollTimerRef.current = null;
        }
    };

    const pollStatus = (statusUrl) => {
        clearPoll();
        pollTimerRef.current = setTimeout(async () => {
            try {
                const { data } = await axios.get(statusUrl);

                if (data.status === 'completed' && data.download_url) {
                    inFlightRef.current = false;
                    setState({
                        status: 'completed',
                        progress: 100,
                        stage: data.stage || 'Ready for download',
                        error: null,
                        downloadUrl: data.download_url,
                        fileName: data.file_name,
                        retryUrl: null,
                        pageCount: data.page_count,
                    });
                    triggerBrowserDownload(data.download_url, data.file_name);
                    return;
                }

                if (data.status === 'failed') {
                    inFlightRef.current = false;
                    setState({
                        status: 'failed',
                        progress: data.progress ?? 0,
                        stage: 'Generation failed',
                        error: data.error_message || 'Report generation failed. Please try again.',
                        downloadUrl: null,
                        fileName: null,
                        retryUrl: data.retry_url,
                        pageCount: null,
                    });
                    return;
                }

                setState((prev) => ({
                    ...prev,
                    status: data.status,
                    progress: Number(data.progress ?? prev.progress),
                    stage: data.stage || prev.stage,
                }));

                pollStatus(data.status_url || statusUrl);
            } catch (err) {
                inFlightRef.current = false;
                setState((prev) => ({
                    ...prev,
                    status: 'failed',
                    stage: 'Status check failed',
                    error:
                        err?.response?.data?.message ||
                        'Could not check report generation status. Please try again.',
                }));
            }
        }, 1200);
    };

    const startGeneration = async (option, targetUrl = option.url) => {
        if (inFlightRef.current) return;

        clearPoll();
        inFlightRef.current = true;
        setMenuOpen(false);
        setActiveOption(option);
        setModalOpen(true);
        setState({
            status: 'requesting',
            progress: 2,
            stage: 'Preparing examination data...',
            error: null,
            downloadUrl: null,
            fileName: null,
            retryUrl: null,
            pageCount: null,
        });

        try {
            const { data } = await axios.post(targetUrl);

            if (data.status === 'completed' && data.download_url) {
                inFlightRef.current = false;
                setState({
                    status: 'completed',
                    progress: 100,
                    stage: data.stage || 'Ready for download',
                    error: null,
                    downloadUrl: data.download_url,
                    fileName: data.file_name,
                    retryUrl: null,
                    pageCount: data.page_count,
                });
                triggerBrowserDownload(data.download_url, data.file_name);
                return;
            }

            if (data.status === 'failed') {
                inFlightRef.current = false;
                setState({
                    status: 'failed',
                    progress: data.progress ?? 0,
                    stage: 'Generation failed',
                    error: data.error_message || 'Report generation failed.',
                    downloadUrl: null,
                    fileName: null,
                    retryUrl: data.retry_url,
                    pageCount: null,
                });
                return;
            }

            setState({
                status: data.status,
                progress: Number(data.progress ?? 5),
                stage: data.stage || 'Queued for background generation...',
                error: null,
                downloadUrl: null,
                fileName: data.file_name,
                retryUrl: null,
                pageCount: null,
            });

            if (data.status_url) {
                pollStatus(data.status_url);
            }
        } catch (err) {
            inFlightRef.current = false;
            setState({
                status: 'failed',
                progress: 0,
                stage: 'Request failed',
                error:
                    err?.response?.data?.message ||
                    'Unable to start report generation. Please try again.',
                downloadUrl: null,
                fileName: null,
                retryUrl: null,
                pageCount: null,
            });
        }
    };

    const isBusy =
        state.status === 'requesting' ||
        state.status === 'pending' ||
        state.status === 'processing';

    return (
        <>
            <div ref={menuRef} className="relative inline-block">
                <Button
                    type="button"
                    onClick={() => setMenuOpen((prev) => !prev)}
                    disabled={isBusy}
                    aria-haspopup="menu"
                    aria-expanded={menuOpen}
                    className="h-8 gap-1.5 bg-primary px-3 text-xs font-semibold text-primary-foreground shadow-sm hover:bg-primary/90 sm:h-9 sm:px-3.5 sm:text-sm"
                >
                    {isBusy ? (
                        <Loader2 className="size-3.5 animate-spin sm:size-4" />
                    ) : (
                        <Download className="size-3.5 sm:size-4" />
                    )}
                    <span className="whitespace-nowrap">Download Results</span>
                    <ChevronDown className="size-3.5 opacity-80" />
                </Button>

                {menuOpen && (
                    <div
                        role="menu"
                        aria-label="Download Results options"
                        className="absolute right-0 z-50 mt-1.5 w-72 max-w-[calc(100vw-2rem)] overflow-hidden rounded-lg border bg-card p-1.5 text-card-foreground shadow-lg"
                    >
                        {options.map((option, index) => {
                            const Icon = option.icon;
                            return (
                                <div key={option.key}>
                                    <button
                                        type="button"
                                        role="menuitem"
                                        onClick={() => startGeneration(option)}
                                        className={`flex w-full items-start gap-2.5 rounded-md px-2.5 py-2 text-left transition-colors ${
                                            option.prominent
                                                ? 'bg-primary text-primary-foreground hover:bg-primary/90'
                                                : 'text-foreground hover:bg-accent hover:text-accent-foreground'
                                        }`}
                                    >
                                        <Icon className="mt-0.5 size-4 shrink-0" />
                                        <span className="min-w-0">
                                            <span className="block text-xs font-semibold sm:text-sm">
                                                {option.label}
                                            </span>
                                            {option.description && (
                                                <span className="block text-[11px] opacity-85">
                                                    {option.description}
                                                </span>
                                            )}
                                        </span>
                                    </button>
                                    {index === 0 && (
                                        <div className="my-1.5 border-t border-border" />
                                    )}
                                </div>
                            );
                        })}
                    </div>
                )}
            </div>

            {modalOpen && (
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="pdf-progress-title"
                    className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
                >
                    <div className="w-full max-w-md rounded-lg border bg-card p-5 text-card-foreground shadow-xl">
                        <div className="flex items-start justify-between gap-3">
                            <div className="min-w-0">
                                <h3
                                    id="pdf-progress-title"
                                    className="text-sm font-semibold text-foreground sm:text-base"
                                >
                                    {state.status === 'completed'
                                        ? 'Your report is ready'
                                        : state.status === 'failed'
                                          ? 'Report generation failed'
                                          : 'Please wait, generating your results report...'}
                                </h3>
                                {activeOption && (
                                    <p className="mt-0.5 text-xs text-muted-foreground">
                                        {activeOption.label}
                                    </p>
                                )}
                            </div>
                            {!isBusy && (
                                <button
                                    type="button"
                                    onClick={() => setModalOpen(false)}
                                    aria-label="Close dialog"
                                    className="rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                                >
                                    <X className="size-4" />
                                </button>
                            )}
                        </div>

                        <div className="mt-4 space-y-3">
                            {isBusy && (
                                <>
                                    <div className="h-2.5 w-full overflow-hidden rounded-full bg-muted">
                                        <div
                                            className="h-full rounded-full bg-primary transition-all duration-300"
                                            style={{ width: `${Math.max(2, Math.min(100, state.progress))}%` }}
                                        />
                                    </div>
                                    <div className="flex items-center justify-between gap-2 text-xs text-muted-foreground">
                                        <span className="inline-flex items-center gap-1.5">
                                            <Loader2 className="size-3.5 animate-spin text-primary" />
                                            {state.stage || 'Working...'}
                                        </span>
                                        <span className="font-semibold tabular-nums text-foreground">
                                            {state.progress}%
                                        </span>
                                    </div>
                                </>
                            )}

                            {state.status === 'completed' && (
                                <div className="flex items-start gap-2.5 rounded-md border border-green-200 bg-green-50 p-3 text-xs text-green-800 dark:border-green-900 dark:bg-green-950/60 dark:text-green-200">
                                    <CheckCircle2 className="mt-0.5 size-4 shrink-0" />
                                    <div className="space-y-1">
                                        <p className="font-medium">
                                            PDF generated successfully
                                            {state.pageCount ? ` (${state.pageCount} page${state.pageCount === 1 ? '' : 's'})` : ''}.
                                            Your download has started automatically.
                                        </p>
                                        {state.downloadUrl && (
                                            <a
                                                href={state.downloadUrl}
                                                className="inline-flex items-center gap-1 font-semibold underline"
                                            >
                                                <Download className="size-3" />
                                                Click here if download did not start
                                            </a>
                                        )}
                                    </div>
                                </div>
                            )}

                            {state.status === 'failed' && (
                                <div className="flex items-start gap-2.5 rounded-md border border-destructive/30 bg-destructive/5 p-3 text-xs text-destructive">
                                    <AlertCircle className="mt-0.5 size-4 shrink-0" />
                                    <p>{state.error}</p>
                                </div>
                            )}
                        </div>

                        {!isBusy && (
                            <div className="mt-4 flex justify-end gap-2">
                                {state.status === 'failed' && activeOption && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        onClick={() =>
                                            startGeneration(
                                                activeOption,
                                                state.retryUrl || activeOption.url
                                            )
                                        }
                                    >
                                        <RefreshCw className="size-3.5" />
                                        Retry
                                    </Button>
                                )}
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setModalOpen(false)}
                                >
                                    Close
                                </Button>
                            </div>
                        )}
                    </div>
                </div>
            )}
        </>
    );
}
