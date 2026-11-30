import React, { useEffect, useMemo, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import Dropdown from '@/Components/Dropdown';
import {
    Bell,
    AlertTriangle,
    AlertCircle,
    Info,
    Package,
    Wrench,
    Wallet,
    FileText,
    ShieldAlert,
    Handshake,
    Receipt,
    Check,
    CheckCheck,
    RefreshCw,
    Eye,
    EyeOff,
} from 'lucide-react';

const SEVERITY_STYLES = {
    danger: {
        iconBg: 'bg-rose-50 dark:bg-rose-950/60 text-rose-600 dark:text-rose-400 border-rose-200/70 dark:border-rose-800/70',
        badge: 'bg-rose-100 dark:bg-rose-950/80 text-rose-700 dark:text-rose-300 border-rose-200/70 dark:border-rose-800/70',
        dot: 'bg-rose-500',
    },
    warning: {
        iconBg: 'bg-amber-50 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400 border-amber-200/70 dark:border-amber-800/70',
        badge: 'bg-amber-100 dark:bg-amber-950/80 text-amber-700 dark:text-amber-300 border-amber-200/70 dark:border-amber-800/70',
        dot: 'bg-amber-500',
    },
    info: {
        iconBg: 'bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 border-indigo-200/70 dark:border-indigo-800/70',
        badge: 'bg-indigo-100 dark:bg-indigo-950/80 text-indigo-700 dark:text-indigo-300 border-indigo-200/70 dark:border-indigo-800/70',
        dot: 'bg-indigo-500',
    },
};

function getCategoryIcon(category, type) {
    switch (category) {
        case 'cash':
            return Wallet;
        case 'inventory':
            return Package;
        case 'invoices':
            return FileText;
        case 'repairs':
            return Wrench;
        case 'warranties':
            return ShieldAlert;
        case 'dealers':
            return Handshake;
        case 'layaways':
            return Receipt;
        default:
            if (type === 'danger') return AlertTriangle;
            if (type === 'warning') return AlertCircle;
            return Info;
    }
}

export default function NotificationCenter({ isDark }) {
    const { auth, notifications = [] } = usePage().props;
    const storageKey = `pos_notif_dismissed_${auth?.user?.id || 'guest'}`;

    const [dismissed, setDismissed] = useState(() => {
        try {
            const raw = localStorage.getItem(storageKey);
            const parsed = raw ? JSON.parse(raw) : [];
            return Array.isArray(parsed) ? parsed : [];
        } catch {
            return [];
        }
    });
    const [showDismissed, setShowDismissed] = useState(false);
    const [refreshing, setRefreshing] = useState(false);

    // Sync storage key if user changes
    useEffect(() => {
        try {
            const raw = localStorage.getItem(storageKey);
            const parsed = raw ? JSON.parse(raw) : [];
            setDismissed(Array.isArray(parsed) ? parsed : []);
        } catch {
            setDismissed([]);
        }
    }, [storageKey]);

    const persistDismissed = (next) => {
        setDismissed(next);
        try {
            localStorage.setItem(storageKey, JSON.stringify(next));
        } catch {
            // ignore quota errors
        }
    };

    const getSig = (n) => n.signature || `${n.id || n.title}:${n.count ?? 1}`;

    const unreadNotifications = useMemo(
        () => notifications.filter((n) => !dismissed.includes(getSig(n))),
        [notifications, dismissed]
    );

    const dismissedNotifications = useMemo(
        () => notifications.filter((n) => dismissed.includes(getSig(n))),
        [notifications, dismissed]
    );

    const visibleNotifications = showDismissed ? notifications : unreadNotifications;
    const unreadCount = unreadNotifications.length;
    const hasUrgentUnread = unreadNotifications.some((n) => n.type === 'danger');

    const handleMarkRead = (e, notification) => {
        e.preventDefault();
        e.stopPropagation();
        const sig = getSig(notification);
        if (!dismissed.includes(sig)) {
            persistDismissed([...dismissed, sig]);
        }
    };

    const handleMarkAllRead = (e) => {
        e.preventDefault();
        e.stopPropagation();
        const allSigs = notifications.map(getSig);
        persistDismissed(Array.from(new Set([...dismissed, ...allSigs])));
    };

    const handleRestoreAll = (e) => {
        e.preventDefault();
        e.stopPropagation();
        persistDismissed([]);
        setShowDismissed(false);
    };

    const handleRefresh = (e) => {
        e.preventDefault();
        e.stopPropagation();
        setRefreshing(true);
        router.reload({
            only: ['notifications'],
            onFinish: () => setRefreshing(false),
        });
    };

    return (
        <Dropdown>
            <Dropdown.Trigger>
                <button
                    type="button"
                    aria-label="Notifications"
                    className={`p-2 rounded-full transition-colors relative ${
                        isDark
                            ? 'text-slate-400 hover:text-slate-200 hover:bg-slate-800'
                            : 'text-slate-500 hover:text-slate-700 hover:bg-slate-100'
                    }`}
                >
                    <Bell size={20} />
                    {unreadCount > 0 && (
                        <span
                            className={`absolute -top-0.5 -right-0.5 min-w-[18px] h-[18px] px-1 rounded-full text-[10px] font-extrabold text-white flex items-center justify-center ring-2 ring-white dark:ring-slate-900 ${
                                hasUrgentUnread
                                    ? 'bg-rose-500 animate-pulse'
                                    : 'bg-amber-500'
                            }`}
                        >
                            {unreadCount > 9 ? '9+' : unreadCount}
                        </span>
                    )}
                </button>
            </Dropdown.Trigger>

            <Dropdown.Content
                align="right"
                width="80"
                contentClasses="bg-white dark:bg-[#0f172a] rounded-2xl shadow-2xl border border-slate-200 dark:border-slate-800 overflow-hidden text-left font-sans"
            >
                {/* Header */}
                <div className="px-4 py-3.5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between gap-2 bg-slate-50/70 dark:bg-slate-900/70">
                    <div className="flex items-center gap-2 min-w-0">
                        <span className="text-sm font-extrabold text-slate-900 dark:text-white tracking-tight">
                            Notifications
                        </span>
                        {unreadCount > 0 && (
                            <span
                                className={`px-2 py-0.5 rounded-full text-[10px] font-extrabold border ${
                                    hasUrgentUnread
                                        ? 'bg-rose-50 dark:bg-rose-950/70 text-rose-600 dark:text-rose-300 border-rose-200/70 dark:border-rose-800/70'
                                        : 'bg-amber-50 dark:bg-amber-950/70 text-amber-700 dark:text-amber-300 border-amber-200/70 dark:border-amber-800/70'
                                }`}
                            >
                                {unreadCount} Unread
                            </span>
                        )}
                    </div>

                    <div className="flex items-center gap-1 shrink-0">
                        <button
                            type="button"
                            onClick={handleRefresh}
                            title="Refresh alerts"
                            className="p-1.5 rounded-lg text-slate-400 hover:text-indigo-600 dark:hover:text-indigo-400 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                        >
                            <RefreshCw size={14} className={refreshing ? 'animate-spin' : ''} />
                        </button>
                        {unreadCount > 0 && (
                            <button
                                type="button"
                                onClick={handleMarkAllRead}
                                title="Mark all as read"
                                className="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-[11px] font-bold text-indigo-600 dark:text-indigo-400 hover:bg-indigo-50 dark:hover:bg-indigo-950/60 transition-colors"
                            >
                                <CheckCheck size={13} />
                                Read all
                            </button>
                        )}
                    </div>
                </div>

                {/* Notification List */}
                <div className="max-h-80 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800/70">
                    {visibleNotifications.length > 0 ? (
                        visibleNotifications.map((n) => {
                            const sig = getSig(n);
                            const isRead = dismissed.includes(sig);
                            const style = SEVERITY_STYLES[n.type] || SEVERITY_STYLES.info;
                            const IconComponent = getCategoryIcon(n.category, n.type);

                            return (
                                <div
                                    key={sig}
                                    className={`group relative transition-colors ${
                                        isRead
                                            ? 'opacity-60 bg-slate-50/40 dark:bg-slate-900/30'
                                            : 'hover:bg-slate-50 dark:hover:bg-white/[0.03]'
                                    }`}
                                >
                                    <Link
                                        href={n.url || '#'}
                                        className="flex items-start gap-3 p-3.5 pr-9 text-xs"
                                    >
                                        <div
                                            className={`w-8 h-8 rounded-xl border flex items-center justify-center shrink-0 mt-0.5 ${style.iconBg}`}
                                        >
                                            <IconComponent size={15} />
                                        </div>

                                        <div className="min-w-0 flex-1">
                                            <div className="flex items-center gap-1.5 flex-wrap">
                                                {!isRead && (
                                                    <span className={`w-1.5 h-1.5 rounded-full shrink-0 ${style.dot}`} />
                                                )}
                                                <p className="font-bold text-slate-900 dark:text-white leading-snug">
                                                    {n.title}
                                                </p>
                                            </div>
                                            <p className="text-slate-600 dark:text-slate-400 mt-0.5 leading-relaxed">
                                                {n.description || n.message}
                                            </p>
                                            <div className="mt-1.5 flex items-center gap-2">
                                                <span
                                                    className={`inline-flex items-center px-1.5 py-0.5 rounded-md border text-[10px] font-bold ${style.badge}`}
                                                >
                                                    {n.time || 'Alert'}
                                                </span>
                                                {isRead && (
                                                    <span className="text-[10px] font-semibold text-slate-400 dark:text-slate-500">
                                                        Dismissed
                                                    </span>
                                                )}
                                            </div>
                                        </div>
                                    </Link>

                                    {!isRead && (
                                        <button
                                            type="button"
                                            onClick={(e) => handleMarkRead(e, n)}
                                            title="Mark as read"
                                            className="absolute top-3 right-2.5 p-1 rounded-lg text-slate-400 hover:text-emerald-600 dark:hover:text-emerald-400 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                                        >
                                            <Check size={14} />
                                        </button>
                                    )}
                                </div>
                            );
                        })
                    ) : (
                        <div className="py-9 px-4 text-center text-xs text-slate-500 dark:text-slate-400">
                            <div className="w-10 h-10 rounded-full bg-slate-100 dark:bg-slate-800/80 flex items-center justify-center mx-auto mb-2.5">
                                <Bell size={18} className="text-slate-400 dark:text-slate-500" />
                            </div>
                            <p className="font-bold text-slate-700 dark:text-slate-200">
                                You're all caught up
                            </p>
                            <p className="mt-0.5 text-[11px] text-slate-400 dark:text-slate-500">
                                {dismissedNotifications.length > 0
                                    ? `${dismissedNotifications.length} alert(s) marked as read.`
                                    : 'No active operational alerts right now.'}
                            </p>
                        </div>
                    )}
                </div>

                {/* Footer */}
                {dismissedNotifications.length > 0 && (
                    <div className="px-4 py-2.5 border-t border-slate-100 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-900/70 flex items-center justify-between text-[11px]">
                        <button
                            type="button"
                            onClick={(e) => {
                                e.preventDefault();
                                e.stopPropagation();
                                setShowDismissed((v) => !v);
                            }}
                            className="inline-flex items-center gap-1.5 font-semibold text-slate-600 dark:text-slate-400 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors"
                        >
                            {showDismissed ? <EyeOff size={12} /> : <Eye size={12} />}
                            {showDismissed
                                ? 'Hide dismissed'
                                : `Show dismissed (${dismissedNotifications.length})`}
                        </button>
                        <button
                            type="button"
                            onClick={handleRestoreAll}
                            className="font-bold text-indigo-600 dark:text-indigo-400 hover:underline"
                        >
                            Restore all
                        </button>
                    </div>
                )}
            </Dropdown.Content>
        </Dropdown>
    );
}
