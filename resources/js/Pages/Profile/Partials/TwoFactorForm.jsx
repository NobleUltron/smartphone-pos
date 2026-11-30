import React, { useState } from 'react';
import { usePage, router } from '@inertiajs/react';
import Button from '@/Components/SaaS/Button';
import Badge from '@/Components/SaaS/Badge';
import { ShieldCheck, KeyRound, Monitor, Smartphone, Check } from 'lucide-react';
import toast from 'react-hot-toast';

export default function TwoFactorForm({ currentSession }) {
    const { auth } = usePage().props;
    const is2faEnabled = !!auth.user.two_factor_enabled;
    const [loading, setLoading] = useState(false);

    const sessionIp = currentSession?.ip || 'Current Network';
    const sessionDevice = currentSession?.device || 'Web Browser';
    const isMobile = !!currentSession?.is_mobile;

    const handleToggle = (enable) => {
        setLoading(true);
        router.post(route('two-factor.toggle'), { enable }, {
            preserveScroll: true,
            onFinish: () => setLoading(false),
            onSuccess: () => {
                toast.success(enable ? '2FA enabled successfully!' : '2FA disabled.');
            }
        });
    };

    return (
        <section className="space-y-6 font-sans">
            <header className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 dark:border-slate-800 pb-4">
                <div className="flex items-center gap-3 min-w-0">
                    <div className={`w-10 h-10 rounded-xl flex items-center justify-center shrink-0 border ${
                        is2faEnabled
                            ? 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 border-emerald-200/70 dark:border-emerald-800/70'
                            : 'bg-amber-50 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400 border-amber-200/70 dark:border-amber-800/70'
                    }`}>
                        <ShieldCheck size={20} />
                    </div>
                    <div className="min-w-0">
                        <h2 className="text-base font-extrabold text-slate-900 dark:text-white leading-tight">
                            Two-Factor Authentication (2FA)
                        </h2>
                        <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400 leading-tight">
                            Require a 6-digit verification code sent to your email when signing in.
                        </p>
                    </div>
                </div>
                <Badge variant={is2faEnabled ? 'success' : 'warning'}>
                    {is2faEnabled ? '2FA Enabled' : '2FA Disabled'}
                </Badge>
            </header>

            <div className="p-4 rounded-xl border border-slate-200 dark:border-slate-700/80 bg-slate-50/70 dark:bg-slate-800/50 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div className="flex items-start gap-3">
                    <KeyRound size={18} className="text-indigo-600 dark:text-indigo-400 shrink-0 mt-0.5" />
                    <div>
                        <p className="text-sm font-bold text-slate-900 dark:text-white">
                            Email Verification Security Code
                        </p>
                        <p className="text-xs text-slate-500 dark:text-slate-400 mt-0.5 leading-relaxed">
                            {is2faEnabled
                                ? `Active protection for ${auth.user.email}. Verification codes are sent automatically on new logins.`
                                : 'Enable 2FA to protect your staff account against unauthorized access.'}
                        </p>
                    </div>
                </div>

                <div className="shrink-0">
                    {is2faEnabled ? (
                        <Button
                            variant="secondary"
                            isLoading={loading}
                            onClick={() => handleToggle(false)}
                            className="!text-xs !py-2 !border-rose-200 dark:!border-rose-800/70 !text-rose-600 dark:!text-rose-400 hover:!bg-rose-50 dark:hover:!bg-rose-950/50"
                        >
                            Disable 2FA
                        </Button>
                    ) : (
                        <Button
                            variant="primary"
                            isLoading={loading}
                            onClick={() => handleToggle(true)}
                            icon={ShieldCheck}
                            className="!text-xs !py-2"
                        >
                            Enable 2FA
                        </Button>
                    )}
                </div>
            </div>

            {/* Active Browser Session */}
            <div className="pt-1">
                <h3 className="text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-3 flex items-center gap-2">
                    <Monitor size={14} className="text-slate-400 dark:text-slate-500" /> Active Session
                </h3>

                <div className="border border-slate-200 dark:border-slate-700/80 rounded-xl overflow-hidden bg-white dark:bg-slate-900/80 text-xs">
                    <div className="p-3.5 flex items-center justify-between gap-3">
                        <div className="flex items-center gap-3 min-w-0">
                            <div className="w-9 h-9 rounded-lg bg-slate-100 dark:bg-slate-800 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                                {isMobile ? <Smartphone size={18} /> : <Monitor size={18} />}
                            </div>
                            <div className="min-w-0">
                                <p className="font-bold text-slate-900 dark:text-white flex flex-wrap items-center gap-2">
                                    Current Session
                                    <span className="text-[10px] bg-emerald-100 text-emerald-700 dark:bg-emerald-950/80 dark:text-emerald-300 border border-emerald-200/70 dark:border-emerald-800/70 font-bold px-2 py-0.5 rounded-full">
                                        This Device
                                    </span>
                                </p>
                                <p className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">
                                    IP: {sessionIp} • {sessionDevice} • Active Now
                                </p>
                            </div>
                        </div>
                        <Check size={16} className="text-emerald-500 shrink-0" />
                    </div>
                </div>
            </div>
        </section>
    );
}
