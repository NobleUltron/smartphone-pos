import { useEffect, useMemo } from 'react';
import { Transition } from '@headlessui/react';
import { Link, useForm, usePage } from '@inertiajs/react';
import Button from '@/Components/SaaS/Button';
import { User, CheckCircle2, Save, X } from 'lucide-react';

export default function UpdateProfileInformation({
    mustVerifyEmail,
    status,
}) {
    const user = usePage().props.auth.user;

    const { data, setData, post, errors, processing, recentlySuccessful, reset } =
        useForm({
            name: user.name,
            email: user.email,
            photo: null,
            _method: 'patch',
        });

    const photoPreviewUrl = useMemo(() => {
        if (!data.photo) return null;
        return URL.createObjectURL(data.photo);
    }, [data.photo]);

    useEffect(() => {
        return () => {
            if (photoPreviewUrl) {
                URL.revokeObjectURL(photoPreviewUrl);
            }
        };
    }, [photoPreviewUrl]);

    const clearSelectedPhoto = () => {
        setData('photo', null);
        const photoInput = document.getElementById('photo');
        if (photoInput) {
            photoInput.value = '';
        }
    };

    const submit = (e) => {
        e.preventDefault();
        post(route('profile.update'), {
            preserveScroll: true,
            onSuccess: () => {
                reset('photo');
                const photoInput = document.getElementById('photo');
                if (photoInput) {
                    photoInput.value = '';
                }
            },
        });
    };

    return (
        <section>
            <header className="mb-6 flex items-center gap-3 border-b border-slate-100 dark:border-slate-800 pb-4">
                <div className="w-10 h-10 bg-indigo-50 dark:bg-indigo-950/70 text-indigo-600 dark:text-indigo-400 border border-indigo-200/60 dark:border-indigo-800/60 rounded-xl flex items-center justify-center shrink-0">
                    <User size={20} />
                </div>
                <div>
                    <h2 className="text-base font-extrabold text-slate-900 dark:text-white leading-tight">
                        Profile Information
                    </h2>
                    <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400 leading-tight">
                        Update your account's profile photo, display name, and email address.
                    </p>
                </div>
            </header>

            <form onSubmit={submit} className="space-y-6">
                <div>
                    <label htmlFor="photo" className="saas-label">Profile Photo</label>

                    <div className="mt-2 flex flex-col sm:flex-row sm:items-center gap-4">
                        <img
                            src={photoPreviewUrl || user.profile_photo_url}
                            alt="Profile"
                            className="w-16 h-16 sm:w-20 sm:h-20 rounded-full shadow-md border-2 border-white dark:border-slate-800 ring-2 ring-indigo-500/15 dark:ring-indigo-400/20 object-cover bg-slate-100 dark:bg-slate-800 shrink-0"
                        />
                        <div className="flex-1 min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <input
                                    id="photo"
                                    type="file"
                                    className="block w-full text-xs sm:text-sm text-slate-500 dark:text-slate-400 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border file:border-indigo-200/70 dark:file:border-indigo-800/70 file:text-xs file:font-bold file:bg-indigo-50 dark:file:bg-indigo-950/70 file:text-indigo-700 dark:file:text-indigo-300 hover:file:bg-indigo-100 dark:hover:file:bg-indigo-900/70 transition-colors cursor-pointer"
                                    onChange={(e) => setData('photo', e.target.files?.[0] || null)}
                                    accept="image/*"
                                />
                                {data.photo && (
                                    <button
                                        type="button"
                                        onClick={clearSelectedPhoto}
                                        className="inline-flex items-center gap-1 text-xs font-semibold text-slate-500 dark:text-slate-400 hover:text-rose-600 dark:hover:text-rose-400 transition-colors"
                                    >
                                        <X size={13} /> Clear selected photo
                                    </button>
                                )}
                            </div>
                            <p className="mt-1.5 text-[11px] text-slate-400 dark:text-slate-500">
                                JPG, PNG, or WebP. Automatically cropped to a crisp square avatar.
                            </p>
                            {errors.photo && <p className="mt-1.5 text-xs text-rose-500 dark:text-rose-400 font-medium">{errors.photo}</p>}
                        </div>
                    </div>
                </div>

                <div className="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label htmlFor="name" className="saas-label">Full Name</label>
                        <input
                            id="name"
                            className="saas-input"
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            required
                            autoComplete="name"
                        />
                        {errors.name && <p className="mt-1.5 text-xs text-rose-500 dark:text-rose-400 font-medium">{errors.name}</p>}
                    </div>

                    <div>
                        <label htmlFor="email" className="saas-label">Email Address</label>
                        <input
                            id="email"
                            type="email"
                            className="saas-input"
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            required
                            autoComplete="username"
                        />
                        {errors.email && <p className="mt-1.5 text-xs text-rose-500 dark:text-rose-400 font-medium">{errors.email}</p>}
                    </div>
                </div>

                {mustVerifyEmail && user.email_verified_at === null && (
                    <div className="bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/70 p-4 rounded-xl">
                        <p className="text-sm text-amber-800 dark:text-amber-200">
                            Your email address is unverified.
                            <Link
                                href={route('verification.send')}
                                method="post"
                                as="button"
                                className="ml-2 underline font-bold hover:text-amber-900 dark:hover:text-amber-100 transition-colors"
                            >
                                Click here to re-send the verification email.
                            </Link>
                        </p>

                        {status === 'verification-link-sent' && (
                            <div className="mt-2 text-sm font-bold text-emerald-600 dark:text-emerald-400 flex items-center gap-1.5">
                                <CheckCircle2 size={16} /> A new verification link has been sent to your email address.
                            </div>
                        )}
                    </div>
                )}

                <div className="flex flex-wrap items-center gap-4 pt-4 border-t border-slate-100 dark:border-slate-800">
                    <Button variant="primary" isLoading={processing} icon={Save}>
                        Save Profile
                    </Button>

                    <Transition
                        show={recentlySuccessful}
                        enter="transition ease-in-out duration-300"
                        enterFrom="opacity-0 translate-y-2"
                        enterTo="opacity-100 translate-y-0"
                        leave="transition ease-in-out duration-300"
                        leaveFrom="opacity-100"
                        leaveTo="opacity-0"
                    >
                        <p className="text-sm font-bold text-emerald-600 dark:text-emerald-400 flex items-center gap-1.5">
                            <CheckCircle2 size={16} /> Saved Successfully
                        </p>
                    </Transition>
                </div>
            </form>
        </section>
    );
}
