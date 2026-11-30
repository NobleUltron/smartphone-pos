import { useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import Button from '@/Components/SaaS/Button';
import { Trash2, AlertTriangle, X } from 'lucide-react';

export default function DeleteUserForm() {
    const [confirmingUserDeletion, setConfirmingUserDeletion] = useState(false);
    const passwordInput = useRef();

    const {
        data,
        setData,
        delete: destroy,
        processing,
        reset,
        errors,
        clearErrors,
    } = useForm({
        password: '',
    });

    const confirmUserDeletion = () => {
        setConfirmingUserDeletion(true);
    };

    const deleteUser = (e) => {
        e.preventDefault();

        destroy(route('profile.destroy'), {
            preserveScroll: true,
            onSuccess: () => closeModal(),
            onError: () => passwordInput.current.focus(),
            onFinish: () => reset(),
        });
    };

    const closeModal = () => {
        setConfirmingUserDeletion(false);
        clearErrors();
        reset();
    };

    return (
        <section>
            <header className="mb-5 flex items-center gap-3">
                <div className="w-10 h-10 bg-rose-100 dark:bg-rose-950/70 text-rose-600 dark:text-rose-400 border border-rose-200/70 dark:border-rose-800/70 rounded-xl flex items-center justify-center shrink-0">
                    <Trash2 size={20} />
                </div>
                <div>
                    <h2 className="text-base font-extrabold text-rose-700 dark:text-rose-400 leading-tight">
                        Delete Account
                    </h2>
                    <p className="mt-0.5 text-xs text-rose-600/80 dark:text-rose-300/80 leading-tight">
                        Once your account is deleted, all of its resources and data will be permanently removed.
                    </p>
                </div>
            </header>

            <Button variant="danger" onClick={confirmUserDeletion} icon={Trash2}>
                Delete Account
            </Button>

            {confirmingUserDeletion && (
                <div className="fixed inset-0 z-[100] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm animate-fade-in">
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-2xl w-full max-w-md overflow-hidden flex flex-col">
                        <div className="px-6 py-4 border-b border-rose-100 dark:border-rose-900/50 flex items-center justify-between bg-rose-50/50 dark:bg-rose-950/30">
                            <h3 className="font-bold text-slate-900 dark:text-white flex items-center gap-2">
                                <AlertTriangle size={18} className="text-rose-500" />
                                Are you absolutely sure?
                            </h3>
                            <button
                                type="button"
                                onClick={closeModal}
                                className="p-1 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 hover:bg-rose-100/60 dark:hover:bg-rose-900/40 transition-colors"
                                aria-label="Close modal"
                            >
                                <X size={18} />
                            </button>
                        </div>

                        <form onSubmit={deleteUser} className="p-6">
                            <p className="text-sm text-slate-600 dark:text-slate-300 mb-5 leading-relaxed">
                                Once your account is deleted, all of its resources and data will be permanently deleted. Enter your password to confirm.
                            </p>

                            <div>
                                <label htmlFor="delete_account_password" className="saas-label">Password</label>
                                <input
                                    id="delete_account_password"
                                    type="password"
                                    ref={passwordInput}
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    className="saas-input"
                                    placeholder="Enter your password"
                                    autoFocus
                                />
                                {errors.password && <p className="mt-1.5 text-xs text-rose-500 dark:text-rose-400 font-medium">{errors.password}</p>}
                            </div>

                            <div className="mt-6 flex justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800">
                                <Button variant="secondary" type="button" onClick={closeModal}>
                                    Cancel
                                </Button>
                                <Button variant="danger" type="submit" isLoading={processing} icon={Trash2}>
                                    Delete Account
                                </Button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </section>
    );
}
