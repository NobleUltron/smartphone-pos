import React, { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { Calendar, ChevronLeft, ChevronRight, X } from 'lucide-react';

const DAYS = ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'];
const MONTHS = [
    'January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December',
];

function parseIsoDate(str) {
    if (!str || !/^\d{4}-\d{2}-\d{2}$/.test(str)) return null;
    const [y, m, d] = str.split('-').map(Number);
    return new Date(y, m - 1, d);
}

function toIsoDate(date) {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

function formatDisplay(str) {
    const d = parseIsoDate(str);
    if (!d) return '';
    return d.toLocaleDateString(undefined, { day: '2-digit', month: 'short', year: 'numeric' });
}

export default function DatePicker({
    value = '',
    onChange,
    placeholder = 'Select date',
    title = '',
    align = 'left',
    variant = 'default',
    size = 'sm',
    className = '',
    disabled = false,
    min = '',
    max = '',
}) {
    const triggerRef = useRef(null);
    const menuRef = useRef(null);

    const selectedDate = useMemo(() => parseIsoDate(value), [value]);
    const today = useMemo(() => {
        const now = new Date();
        return new Date(now.getFullYear(), now.getMonth(), now.getDate());
    }, []);

    const [open, setOpen] = useState(false);
    const [viewYear, setViewYear] = useState(() => (selectedDate || today).getFullYear());
    const [viewMonth, setViewMonth] = useState(() => (selectedDate || today).getMonth());
    const [coords, setCoords] = useState({ top: 0, left: 0, openUp: false });

    useEffect(() => {
        if (selectedDate) {
            setViewYear(selectedDate.getFullYear());
            setViewMonth(selectedDate.getMonth());
        }
    }, [selectedDate]);

    const updatePosition = () => {
        const el = triggerRef.current;
        if (!el) return;
        const rect = el.getBoundingClientRect();
        const menuWidth = 264;
        const menuHeight = 310;
        const spaceBelow = window.innerHeight - rect.bottom;
        const spaceAbove = rect.top;
        const openUp = spaceBelow < menuHeight && spaceAbove > spaceBelow;

        let left = align === 'right' ? rect.right - menuWidth : rect.left;
        if (left + menuWidth > window.innerWidth - 8) {
            left = Math.max(8, window.innerWidth - menuWidth - 8);
        }
        if (left < 8) left = 8;

        setCoords({
            top: openUp ? rect.top - 6 : rect.bottom + 6,
            left,
            openUp,
        });
    };

    useLayoutEffect(() => {
        if (!open) return;
        updatePosition();
        const onScrollOrResize = (e) => {
            if (menuRef.current && menuRef.current.contains(e.target)) return;
            updatePosition();
        };
        window.addEventListener('resize', onScrollOrResize);
        window.addEventListener('scroll', onScrollOrResize, true);
        return () => {
            window.removeEventListener('resize', onScrollOrResize);
            window.removeEventListener('scroll', onScrollOrResize, true);
        };
    }, [open]);

    useEffect(() => {
        if (!open) return;
        const handleOutside = (e) => {
            if (triggerRef.current?.contains(e.target) || menuRef.current?.contains(e.target)) return;
            setOpen(false);
        };
        const handleKey = (e) => {
            if (e.key === 'Escape') {
                setOpen(false);
                triggerRef.current?.focus();
            }
        };
        document.addEventListener('mousedown', handleOutside);
        document.addEventListener('keydown', handleKey);
        return () => {
            document.removeEventListener('mousedown', handleOutside);
            document.removeEventListener('keydown', handleKey);
        };
    }, [open]);

    const calendarCells = useMemo(() => {
        const firstDayOfMonth = new Date(viewYear, viewMonth, 1);
        const startOffset = (firstDayOfMonth.getDay() + 6) % 7;
        const daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate();
        const prevMonthDays = new Date(viewYear, viewMonth, 0).getDate();

        const cells = [];
        for (let i = startOffset - 1; i >= 0; i--) {
            cells.push({
                date: new Date(viewYear, viewMonth - 1, prevMonthDays - i),
                inMonth: false,
            });
        }
        for (let d = 1; d <= daysInMonth; d++) {
            cells.push({
                date: new Date(viewYear, viewMonth, d),
                inMonth: true,
            });
        }
        while (cells.length < 42) {
            const nextDay = cells.length - (startOffset + daysInMonth) + 1;
            cells.push({
                date: new Date(viewYear, viewMonth + 1, nextDay),
                inMonth: false,
            });
        }
        return cells;
    }, [viewYear, viewMonth]);

    const prevMonth = () => {
        if (viewMonth === 0) {
            setViewMonth(11);
            setViewYear((y) => y - 1);
        } else {
            setViewMonth((m) => m - 1);
        }
    };

    const nextMonth = () => {
        if (viewMonth === 11) {
            setViewMonth(0);
            setViewYear((y) => y + 1);
        } else {
            setViewMonth((m) => m + 1);
        }
    };

    const handleSelect = (date) => {
        setViewYear(date.getFullYear());
        setViewMonth(date.getMonth());
        setOpen(false);
        onChange?.(toIsoDate(date));
    };

    const handleClear = () => {
        setOpen(false);
        onChange?.('');
    };

    const sizeClasses = size === 'md'
        ? 'py-2.5 px-3.5 text-sm rounded-xl'
        : 'py-1.5 px-3 text-xs rounded-xl';

    const triggerClasses = variant === 'hero'
        ? `inline-flex items-center gap-2 bg-white/10 hover:bg-white/20 text-white border border-white/20 font-semibold outline-none focus:ring-2 focus:ring-indigo-400/50 backdrop-blur-md transition-all cursor-pointer disabled:opacity-50 py-2 px-3 text-xs rounded-xl ${className}`
        : `inline-flex items-center gap-2 bg-white dark:bg-slate-900 hover:border-slate-300 dark:hover:border-slate-600 text-slate-800 dark:text-slate-100 border border-slate-200 dark:border-slate-700 font-medium shadow-sm outline-none focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-500 dark:focus:border-indigo-400 transition-all cursor-pointer disabled:opacity-50 ${sizeClasses} ${className}`;

    return (
        <>
            <button
                ref={triggerRef}
                type="button"
                disabled={disabled}
                title={title}
                onClick={() => !disabled && setOpen((v) => !v)}
                className={triggerClasses}
            >
                <Calendar
                    size={14}
                    className={variant === 'hero' ? 'text-indigo-300 shrink-0' : 'text-slate-400 dark:text-slate-500 shrink-0'}
                />
                <span className={`truncate ${value ? '' : (variant === 'hero' ? 'text-slate-300' : 'text-slate-400 dark:text-slate-500')}`}>
                    {value ? formatDisplay(value) : placeholder}
                </span>
            </button>

            {open && typeof document !== 'undefined' && createPortal(
                <div
                    ref={menuRef}
                    style={{
                        position: 'fixed',
                        top: coords.top,
                        left: coords.left,
                        width: 264,
                        transform: coords.openUp ? 'translateY(-100%)' : 'none',
                        zIndex: 9999,
                    }}
                    className="bg-white dark:bg-[#0f172a] rounded-2xl shadow-2xl border border-slate-200 dark:border-slate-800 p-3.5 text-left font-sans animate-fade-in"
                >
                    {/* Month & Year Header */}
                    <div className="flex items-center justify-between mb-3">
                        <span className="text-xs font-extrabold text-slate-900 dark:text-white tracking-tight">
                            {MONTHS[viewMonth]} {viewYear}
                        </span>
                        <div className="flex items-center gap-1">
                            <button
                                type="button"
                                onClick={prevMonth}
                                className="p-1 rounded-lg text-slate-500 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white transition-colors"
                                aria-label="Previous month"
                            >
                                <ChevronLeft size={15} />
                            </button>
                            <button
                                type="button"
                                onClick={nextMonth}
                                className="p-1 rounded-lg text-slate-500 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white transition-colors"
                                aria-label="Next month"
                            >
                                <ChevronRight size={15} />
                            </button>
                        </div>
                    </div>

                    {/* Weekday Headers */}
                    <div className="grid grid-cols-7 gap-1 mb-1.5 text-center">
                        {DAYS.map((day) => (
                            <span
                                key={day}
                                className="text-[10px] font-bold uppercase text-slate-400 dark:text-slate-500 py-0.5"
                            >
                                {day}
                            </span>
                        ))}
                    </div>

                    {/* Days Grid */}
                    <div className="grid grid-cols-7 gap-1 text-center">
                        {calendarCells.map(({ date, inMonth }, idx) => {
                            const iso = toIsoDate(date);
                            const isSelected = value === iso;
                            const isToday = toIsoDate(today) === iso;
                            const isOutOfRange = (min && iso < min) || (max && iso > max);

                            return (
                                <button
                                    key={idx}
                                    type="button"
                                    disabled={!!isOutOfRange}
                                    onClick={() => !isOutOfRange && handleSelect(date)}
                                    className={`h-7 w-7 mx-auto rounded-lg text-[11px] font-semibold flex items-center justify-center transition-colors disabled:opacity-30 disabled:cursor-not-allowed ${
                                        isSelected
                                            ? 'bg-indigo-600 text-white font-bold shadow-sm'
                                            : isToday
                                                ? 'bg-indigo-50 dark:bg-indigo-950/70 text-indigo-700 dark:text-indigo-300 ring-1 ring-indigo-300 dark:ring-indigo-700 font-bold'
                                                : inMonth
                                                    ? 'text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800'
                                                    : 'text-slate-300 dark:text-slate-600 hover:bg-slate-50 dark:hover:bg-slate-800/50'
                                    }`}
                                >
                                    {date.getDate()}
                                </button>
                            );
                        })}
                    </div>

                    {/* Footer Actions */}
                    <div className="mt-3 pt-2.5 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between text-[11px]">
                        <button
                            type="button"
                            onClick={handleClear}
                            disabled={!value}
                            className="inline-flex items-center gap-1 font-semibold text-slate-500 dark:text-slate-400 hover:text-rose-600 dark:hover:text-rose-400 disabled:opacity-40 disabled:pointer-events-none transition-colors"
                        >
                            <X size={12} /> Clear
                        </button>
                        <button
                            type="button"
                            disabled={(min && toIsoDate(today) < min) || (max && toIsoDate(today) > max)}
                            onClick={() => handleSelect(today)}
                            className="font-bold text-indigo-600 dark:text-indigo-400 hover:underline disabled:opacity-40 disabled:pointer-events-none"
                        >
                            Today
                        </button>
                    </div>
                </div>,
                document.body
            )}
        </>
    );
}
