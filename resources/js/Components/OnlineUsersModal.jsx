import { useCallback, useEffect, useState } from 'react';
import axios from 'axios';
import {
    Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle,
} from '@/Components/ui/dialog';
import { Button } from '@/Components/ui/button';
import { Loader2, RefreshCw } from 'lucide-react';

const ROLE_LABELS = {
    super_admin: 'Super Admin',
    exam_admin: 'Exam Admin',
    teacher: 'Teacher',
};

function formatPhoneDisplay(phone) {
    if (!phone) return '—';
    const str = String(phone).trim();
    if (str.startsWith('+')) return str;
    if (str.startsWith('254')) return `+${str}`;
    return `+254${str}`;
}

export default function OnlineUsersModal({
    open,
    onClose,
    endpoint = '/dashboard/online-list',
    onCountChange,
}) {
    const [users, setUsers] = useState([]);
    const [loading, setLoading] = useState(false);

    const fetchOnline = useCallback((showSpinner = false) => {
        if (showSpinner) setLoading(true);
        axios.get(endpoint)
            .then((res) => {
                const list = Array.isArray(res.data) ? res.data : (res.data?.users ?? []);
                setUsers(list);
                onCountChange?.(res.data?.count ?? list.length);
            })
            .catch(() => setUsers([]))
            .finally(() => setLoading(false));
    }, [endpoint, onCountChange]);

    useEffect(() => {
        if (!open) return;
        fetchOnline(true);
        const timer = setInterval(() => fetchOnline(false), 15000);
        return () => clearInterval(timer);
    }, [open, fetchOnline]);

    return (
        <Dialog open={open} onOpenChange={(value) => !value && onClose()}>
            <DialogContent className="sm:max-w-2xl">
                <DialogHeader>
                    <div className="flex items-center justify-between pr-6">
                        <DialogTitle className="flex items-center gap-2">
                            <span className="relative flex size-2.5">
                                <span className="absolute inline-flex size-full animate-ping rounded-full bg-green-400 opacity-75" />
                                <span className="relative inline-flex size-2.5 rounded-full bg-green-500" />
                            </span>
                            Users Currently Online ({users.length})
                        </DialogTitle>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() => fetchOnline(true)}
                            disabled={loading}
                        >
                            <RefreshCw className={`size-3.5 mr-1.5 ${loading ? 'animate-spin' : ''}`} />
                            Refresh
                        </Button>
                    </div>
                    <DialogDescription>
                        Live users active within the last 2 minutes (auto-refreshes every 15s).
                    </DialogDescription>
                </DialogHeader>

                <div className="max-h-[60vh] overflow-y-auto rounded-md border mt-2">
                    {loading ? (
                        <div className="flex items-center justify-center py-8 text-muted-foreground">
                            <Loader2 className="size-5 animate-spin mr-2" /> Loading online users...
                        </div>
                    ) : users.length === 0 ? (
                        <div className="py-8 text-center text-sm text-muted-foreground">
                            No active users right now.
                        </div>
                    ) : (
                        <table className="w-full text-xs sm:text-sm">
                            <thead>
                                <tr className="border-b bg-muted/50 text-left text-muted-foreground">
                                    <th className="px-3 py-2 font-medium">Name</th>
                                    <th className="px-3 py-2 font-medium">School</th>
                                    <th className="px-3 py-2 font-medium">Phone</th>
                                    <th className="px-3 py-2 text-right font-medium">Last Active</th>
                                </tr>
                            </thead>
                            <tbody>
                                {users.map((u) => (
                                    <tr key={u.id} className="border-b last:border-0 hover:bg-muted/30">
                                        <td className="px-3 py-2 font-medium">
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                <span>{u.name}</span>
                                                {u.is_self && (
                                                    <span className="rounded bg-blue-100 px-1.5 py-0.5 text-[10px] font-medium text-blue-700 dark:bg-blue-950 dark:text-blue-300">
                                                        You
                                                    </span>
                                                )}
                                                {u.role && (
                                                    <span className="rounded bg-muted px-1.5 py-0.5 text-[10px] text-muted-foreground">
                                                        {ROLE_LABELS[u.role] || u.role}
                                                    </span>
                                                )}
                                            </div>
                                        </td>
                                        <td className="px-3 py-2 text-muted-foreground">{u.school || 'Unassigned'}</td>
                                        <td className="px-3 py-2 whitespace-nowrap">{formatPhoneDisplay(u.phone)}</td>
                                        <td className="px-3 py-2 text-right text-xs text-green-600 dark:text-green-400 whitespace-nowrap">
                                            {u.last_active_human || 'Just now'}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </div>
            </DialogContent>
        </Dialog>
    );
}
