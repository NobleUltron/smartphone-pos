import { Head, usePage } from '@inertiajs/react';
import DeleteUserForm from './Partials/DeleteUserForm';
import UpdatePasswordForm from './Partials/UpdatePasswordForm';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm';
import TwoFactorForm from './Partials/TwoFactorForm';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageHeader from '@/Components/SaaS/PageHeader';
import Card from '@/Components/SaaS/Card';
import { ShieldCheck, ShieldAlert } from 'lucide-react';

export default function Edit({ mustVerifyEmail, status, currentSession }) {
    const { auth } = usePage().props;
    const is2faEnabled = !!auth.user.two_factor_enabled;

    return (
        <AuthenticatedLayout>
            <Head title="Account Profile" />

            <PageHeader
                title="Account Profile"
                subtitle="Manage your personal details, security settings, and active login session"
                breadcrumbs={[{ label: 'Home', href: '/' }, { label: 'Profile' }]}
            />

            <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 animate-slide-up">
                {/* Main Content */}
                <div className="lg:col-span-8 space-y-6 order-2 lg:order-1">
                    <Card>
                        <UpdateProfileInformationForm
                            mustVerifyEmail={mustVerifyEmail}
                            status={status}
                        />
                    </Card>

                    <Card>
                        <TwoFactorForm currentSession={currentSession} />
                    </Card>

                    <Card>
                        <UpdatePasswordForm />
                    </Card>

                    <Card className="border-rose-200/80 dark:border-rose-900/50 bg-rose-50/30 dark:bg-rose-950/20">
                        <DeleteUserForm />
                    </Card>
                </div>

                {/* Sidebar Info Panel */}
                <div className="lg:col-span-4 order-1 lg:order-2">
                    <Card className="lg:sticky lg:top-24">
                        <div className="text-center mb-6 pt-2">
                            <div className="relative inline-block mb-4">
                                <img
                                    src={auth.user.profile_photo_url}
                                    alt={auth.user.name}
                                    className="w-20 h-20 rounded-full object-cover mx-auto ring-4 ring-indigo-500/15 dark:ring-indigo-400/20 border-2 border-white dark:border-slate-800 shadow-md bg-slate-100 dark:bg-slate-800"
                                />
                                <span
                                    className="absolute bottom-0.5 right-0.5 w-4 h-4 rounded-full bg-emerald-500 ring-2 ring-white dark:ring-slate-900"
                                    title="Active Account"
                                />
                            </div>
                            <h3 className="text-xl font-extrabold text-slate-900 dark:text-white tracking-tight">
                                {auth.user.name}
                            </h3>
                            <p className="text-slate-500 dark:text-slate-400 text-sm mt-1 break-all">
                                {auth.user.email}
                            </p>
                            <span className="inline-block mt-3 px-3 py-1 bg-indigo-50 dark:bg-indigo-950/70 border border-indigo-200/70 dark:border-indigo-800/70 rounded-full text-[11px] font-extrabold uppercase tracking-wider text-indigo-700 dark:text-indigo-300">
                                {auth.user.role}
                            </span>
                        </div>

                        <div className="border-t border-slate-100 dark:border-slate-800 pt-4 mt-4 space-y-3 text-sm">
                            <div className="flex items-center justify-between text-slate-500 dark:text-slate-400">
                                <span>Account Status</span>
                                <span className="text-emerald-600 dark:text-emerald-400 font-bold flex items-center gap-1.5">
                                    <span className="w-2 h-2 rounded-full bg-emerald-500 inline-block" />
                                    Active
                                </span>
                            </div>

                            <div className="flex items-center justify-between text-slate-500 dark:text-slate-400">
                                <span>2FA Protection</span>
                                {is2faEnabled ? (
                                    <span className="text-emerald-600 dark:text-emerald-400 font-bold flex items-center gap-1 text-xs">
                                        <ShieldCheck size={14} /> Enabled
                                    </span>
                                ) : (
                                    <span className="text-amber-600 dark:text-amber-400 font-bold flex items-center gap-1 text-xs">
                                        <ShieldAlert size={14} /> Disabled
                                    </span>
                                )}
                            </div>

                            <div className="flex items-center justify-between text-slate-500 dark:text-slate-400">
                                <span>Member Since</span>
                                <span className="text-slate-900 dark:text-white font-semibold">
                                    {new Date(auth.user.created_at || Date.now()).toLocaleDateString(undefined, { month: 'short', year: 'numeric' })}
                                </span>
                            </div>
                        </div>
                    </Card>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
