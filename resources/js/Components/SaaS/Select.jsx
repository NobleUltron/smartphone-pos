import React, { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { Check, ChevronDown, Search } from 'lucide-react';

function extractOptionsFromChildren(children) {
    const list = [];
    React.Children.forEach(children, (child) => {
        if (!React.isValidElement(child)) return;
        if (child.type === React.Fragment) {
            list.push(...extractOptionsFromChildren(child.props.children));
            return;
        }
        if (child.type === 'option') {
            const rawLabel = child.props.children;
            const label = Array.isArray(rawLabel)
                ? rawLabel.map((c) => (c === null || c === undefined ? '' : String(c))).join('')
                : (rawLabel === null || rawLabel === undefined ? '' : String(rawLabel));
            list.push({
                value: child.props.value !== undefined ? String(child.props.value) : label,
                label: label.trim() || String(child.props.value ?? ''),
                disabled: !!child.props.disabled,
            });
        } else if (child.type === 'optgroup') {
            list.push(...extractOptionsFromChildren(child.props.children));
        }
    });
    return list;
}

export default function Select({
    value = '',
    onChange,
    onValueChange,
    options: optionsProp,
    children,
    placeholder = 'Select...',
    className = '',
    menuClassName = '',
    disabled = false,
    searchable,
    size = 'md',
    align = 'left',
    id,
    name,
    'aria-label': ariaLabel,
    title,
}) {
    const triggerRef = useRef(null);
    const menuRef = useRef(null);
    const searchInputRef = useRef(null);

    const [open, setOpen] = useState(false);
    const [search, setSearch] = useState('');
    const [highlightedIndex, setHighlightedIndex] = useState(-1);
    const [coords, setCoords] = useState({ top: 0, left: 0, width: 180, openUp: false });

    const options = useMemo(() => {
        if (Array.isArray(optionsProp)) {
            return optionsProp.map((o) =>
                typeof o === 'object' && o !== null
                    ? { value: String(o.value ?? ''), label: String(o.label ?? o.value ?? ''), disabled: !!o.disabled }
                    : { value: String(o), label: String(o), disabled: false }
            );
        }
        return extractOptionsFromChildren(children);
    }, [optionsProp, children]);

    const showSearch = searchable !== undefined ? searchable : options.length >= 10;

    const filteredOptions = useMemo(() => {
        if (!showSearch || !search.trim()) return options;
        const q = search.trim().toLowerCase();
        return options.filter((o) => o.label.toLowerCase().includes(q));
    }, [options, search, showSearch]);

    const stringValue = value === null || value === undefined ? '' : String(value);
    const selectedOption = useMemo(
        () => options.find((o) => o.value === stringValue),
        [options, stringValue]
    );

    const updatePosition = () => {
        const el = triggerRef.current;
        if (!el) return;
        const rect = el.getBoundingClientRect();
        const estimatedHeight = Math.min(280, Math.max(96, filteredOptions.length * 36 + (showSearch ? 52 : 16)));
        const spaceBelow = window.innerHeight - rect.bottom;
        const spaceAbove = rect.top;
        const openUp = spaceBelow < estimatedHeight && spaceAbove > spaceBelow;

        const minWidth = Math.max(rect.width, 160);
        const maxWidth = Math.min(window.innerWidth - 16, Math.max(minWidth, 240));
        let left = align === 'right' ? rect.right - minWidth : rect.left;
        if (left + minWidth > window.innerWidth - 8) {
            left = Math.max(8, window.innerWidth - minWidth - 8);
        }
        if (left < 8) left = 8;

        setCoords({
            top: openUp ? rect.top - 6 : rect.bottom + 6,
            left,
            width: minWidth,
            maxWidth,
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
    }, [open, filteredOptions.length]);

    useEffect(() => {
        if (!open) {
            setSearch('');
            setHighlightedIndex(-1);
            return;
        }
        const idx = filteredOptions.findIndex((o) => o.value === stringValue);
        setHighlightedIndex(idx >= 0 ? idx : 0);

        if (showSearch) {
            requestAnimationFrame(() => searchInputRef.current?.focus());
        }

        const handleOutside = (e) => {
            if (
                triggerRef.current?.contains(e.target) ||
                menuRef.current?.contains(e.target)
            ) {
                return;
            }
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

    const commitSelection = (opt) => {
        if (!opt || opt.disabled) return;
        setOpen(false);
        if (onValueChange) {
            onValueChange(opt.value);
        }
        if (onChange) {
            onChange({ target: { value: opt.value, name } });
        }
    };

    const handleTriggerKeyDown = (e) => {
        if (disabled) return;
        if (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            if (!open) {
                setOpen(true);
                return;
            }
            if (e.key === 'ArrowDown') {
                setHighlightedIndex((i) => Math.min(filteredOptions.length - 1, i + 1));
            } else if (e.key === 'ArrowUp') {
                setHighlightedIndex((i) => Math.max(0, i - 1));
            } else if (e.key === 'Enter' && highlightedIndex >= 0 && filteredOptions[highlightedIndex]) {
                commitSelection(filteredOptions[highlightedIndex]);
            }
        }
    };

    const sizeClasses = size === 'sm'
        ? 'py-1.5 pl-3 pr-8 text-xs rounded-xl'
        : 'py-2.5 pl-3.5 pr-9 text-sm rounded-xl';

    const normalizedClassName = useMemo(() => {
        if (!className) return '';
        let cleaned = className.replace(/\bsaas-input\b/g, 'w-full');
        // Avoid duplicate w-full if both saas-input and w-full were passed
        cleaned = cleaned.replace(/\bw-full\b(?:\s+\bw-full\b)+/g, 'w-full');
        return cleaned.trim();
    }, [className]);

    return (
        <>
            <button
                ref={triggerRef}
                id={id}
                type="button"
                disabled={disabled}
                aria-label={ariaLabel}
                aria-haspopup="listbox"
                aria-expanded={open}
                title={title}
                onClick={() => !disabled && setOpen((v) => !v)}
                onKeyDown={handleTriggerKeyDown}
                className={`relative inline-flex items-center justify-between text-left bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-100 font-medium shadow-sm hover:border-slate-300 dark:hover:border-slate-600 focus:outline-none focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-500 dark:focus:border-indigo-400 transition-all cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed ${sizeClasses} ${normalizedClassName}`}
            >
                <span className={`truncate block ${selectedOption ? '' : 'text-slate-400 dark:text-slate-500'}`}>
                    {selectedOption ? selectedOption.label : placeholder}
                </span>
                <ChevronDown
                    size={size === 'sm' ? 14 : 16}
                    className={`absolute right-2.5 text-slate-400 dark:text-slate-500 shrink-0 transition-transform duration-150 ${
                        open ? 'rotate-180 text-indigo-500 dark:text-indigo-400' : ''
                    }`}
                />
            </button>

            {open && typeof document !== 'undefined' && createPortal(
                <div
                    ref={menuRef}
                    role="listbox"
                    style={{
                        position: 'fixed',
                        top: coords.top,
                        left: coords.left,
                        minWidth: coords.width,
                        maxWidth: coords.maxWidth,
                        transform: coords.openUp ? 'translateY(-100%)' : 'none',
                        zIndex: 9999,
                    }}
                    className={`bg-white dark:bg-[#0f172a] rounded-2xl shadow-2xl border border-slate-200 dark:border-slate-800 overflow-hidden font-sans animate-fade-in ${menuClassName}`}
                >
                    {showSearch && (
                        <div className="p-2 border-b border-slate-100 dark:border-slate-800">
                            <div className="relative">
                                <Search size={13} className="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400" />
                                <input
                                    ref={searchInputRef}
                                    type="text"
                                    value={search}
                                    onChange={(e) => {
                                        setSearch(e.target.value);
                                        setHighlightedIndex(0);
                                    }}
                                    onKeyDown={(e) => {
                                        if (e.key === 'ArrowDown') {
                                            e.preventDefault();
                                            setHighlightedIndex((i) => Math.min(filteredOptions.length - 1, i + 1));
                                        } else if (e.key === 'ArrowUp') {
                                            e.preventDefault();
                                            setHighlightedIndex((i) => Math.max(0, i - 1));
                                        } else if (e.key === 'Enter' && filteredOptions[highlightedIndex]) {
                                            e.preventDefault();
                                            commitSelection(filteredOptions[highlightedIndex]);
                                        }
                                    }}
                                    placeholder="Search..."
                                    className="w-full pl-8 pr-2.5 py-1.5 text-xs bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-500"
                                />
                            </div>
                        </div>
                    )}

                    <div className="max-h-60 overflow-y-auto py-1.5">
                        {filteredOptions.length > 0 ? (
                            filteredOptions.map((opt, idx) => {
                                const isSelected = opt.value === stringValue;
                                const isHighlighted = idx === highlightedIndex;
                                return (
                                    <button
                                        key={`${opt.value}-${idx}`}
                                        type="button"
                                        role="option"
                                        aria-selected={isSelected}
                                        disabled={opt.disabled}
                                        onMouseEnter={() => setHighlightedIndex(idx)}
                                        onClick={() => commitSelection(opt)}
                                        className={`w-full flex items-center justify-between gap-2 px-3.5 py-2 text-left text-xs transition-colors disabled:opacity-40 disabled:cursor-not-allowed ${
                                            isSelected
                                                ? 'bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 font-bold'
                                                : isHighlighted
                                                    ? 'bg-slate-50 dark:bg-white/5 text-slate-900 dark:text-white font-semibold'
                                                    : 'text-slate-700 dark:text-slate-200 font-medium hover:bg-slate-50 dark:hover:bg-white/5'
                                        }`}
                                    >
                                        <span className="truncate">{opt.label}</span>
                                        {isSelected && (
                                            <Check size={14} className="text-indigo-600 dark:text-indigo-400 shrink-0" />
                                        )}
                                    </button>
                                );
                            })
                        ) : (
                            <div className="px-3.5 py-4 text-center text-xs text-slate-400 dark:text-slate-500">
                                No matching options
                            </div>
                        )}
                    </div>
                </div>,
                document.body
            )}
        </>
    );
}
