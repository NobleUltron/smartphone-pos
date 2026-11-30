import Select from '@/Components/SaaS/Select';
import DatePicker from '@/Components/SaaS/DatePicker';
import React, { useState, useRef } from 'react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm, Link } from '@inertiajs/react';
import PageHeader from '@/Components/SaaS/PageHeader';
import Card from '@/Components/SaaS/Card';
import Button from '@/Components/SaaS/Button';
import SearchableSelect from '@/Components/SaaS/SearchableSelect';
import { Package, Plus, Trash2, Save, X, Search, AlertTriangle, CreditCard } from 'lucide-react';
import toast from 'react-hot-toast';

export default function PurchasesCreate({ auth, suppliers, products, paymentAccounts = [], selected_supplier_id = '' }) {
    const { data, setData, post, processing, errors } = useForm({
        supplier_id: selected_supplier_id ? String(selected_supplier_id) : '',
        reference_no: '',
        total_amount: '',
        paid_amount: '',
        credit_applied: '',
        payment_account_id: paymentAccounts?.[0]?.id || '',
        status: 'Received',
        purchase_date: new Date().toISOString().split('T')[0],
        items: [] // { product_id, quantity, unit_cost, imeis: [] }
    });

    const selectedSupplier = suppliers.find(s => String(s.id) === String(data.supplier_id));
    const availableSupplierCredit = Math.max(0, Number(selectedSupplier?.credit_balance || 0));

    const [imeiInputs, setImeiInputs] = useState({});

    const calculateTotal = () => {
        return data.items.reduce((sum, item) => sum + (Number(item.quantity) * Number(item.unit_cost)), 0);
    };

    const handleItemChange = (index, field, value) => {
        const newItems = [...data.items];
        newItems[index][field] = value;
        
        setData(prevData => ({
            ...prevData,
            items: newItems,
            total_amount: newItems.reduce((sum, item) => sum + (Number(item.quantity) * Number(item.unit_cost)), 0)
        }));
    };

    const handleProductChange = (index, productId) => {
        const product = products.find(p => p.id === Number(productId));
        const newItems = [...data.items];
        newItems[index].product_id = productId;
        newItems[index].product_type = product ? product.type : '';
        newItems[index].quantity = product?.type === 'serialized' ? newItems[index].imeis.length : (newItems[index].quantity || 1);
        
        setData(prevData => ({
            ...prevData,
            items: newItems,
            total_amount: newItems.reduce((sum, item) => sum + (Number(item.quantity) * Number(item.unit_cost)), 0)
        }));
    };

    const handleImeiKeyDown = (e, index) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            const val = imeiInputs[index]?.trim();
            if (val) {
                const allScannedImeis = data.items.flatMap(item => item.imeis || []);
                if (allScannedImeis.includes(val)) {
                    toast.error(`IMEI '${val}' has already been scanned.`);
                    return;
                }

                const newItems = [...data.items];
                newItems[index].imeis.push(val);
                newItems[index].quantity = newItems[index].imeis.length;
                setData(prevData => ({
                    ...prevData,
                    items: newItems,
                    total_amount: newItems.reduce((sum, item) => sum + (Number(item.quantity) * Number(item.unit_cost)), 0)
                }));
                setImeiInputs({ ...imeiInputs, [index]: '' });
            }
        }
    };

    const removeImei = (itemIndex, imeiIndex) => {
        const newItems = [...data.items];
        newItems[itemIndex].imeis.splice(imeiIndex, 1);
        newItems[itemIndex].quantity = newItems[itemIndex].imeis.length;
        setData(prevData => ({
            ...prevData,
            items: newItems,
            total_amount: newItems.reduce((sum, item) => sum + (Number(item.quantity) * Number(item.unit_cost)), 0)
        }));
    };

    const addItem = () => {
        setData('items', [...data.items, { product_id: '', product_type: '', quantity: 1, unit_cost: '', imeis: [], condition: 'Brand New', color: '', storage_capacity: '', selling_price: '' }]);
    };

    const removeItem = (index) => {
        const newItems = data.items.filter((_, i) => i !== index);
        setData(prevData => ({
            ...prevData,
            items: newItems,
            total_amount: newItems.reduce((sum, item) => sum + (Number(item.quantity) * Number(item.unit_cost)), 0)
        }));
    };

    const submit = (e) => {
        e.preventDefault();
        
        if (data.items.length === 0) {
            toast.error("Add at least one item to the purchase");
            return;
        }

        // Validation for serialized items having IMEIs
        for (const item of data.items) {
            if (item.product_type === 'serialized' && item.imeis.length === 0) {
                toast.error("Please scan at least one IMEI for serialized products.");
                return;
            }
        }

        const walletPaid = Number(data.paid_amount || 0);
        const creditUsed = Number(data.credit_applied || 0);
        const totalCost = Number(data.total_amount || 0);

        if (creditUsed > availableSupplierCredit) {
            toast.error(`Supplier credit applied (${creditUsed.toLocaleString()} UGX) exceeds available credit (${availableSupplierCredit.toLocaleString()} UGX).`);
            return;
        }

        if (walletPaid + creditUsed > totalCost) {
            toast.error(`Combined credit + wallet payment (${(walletPaid + creditUsed).toLocaleString()} UGX) cannot exceed total purchase cost (${totalCost.toLocaleString()} UGX).`);
            return;
        }

        post('/api/purchases', {
            onSuccess: () => {
                toast.success('Purchase logged successfully');
            },
            onError: (errs) => {
                if (errs?.items) {
                    toast.error(errs.items, { duration: 5000 });
                } else {
                    toast.error('Failed to log purchase. Please check the fields.');
                }
            }
        });
    };

    return (
        <AuthenticatedLayout user={auth.user}>
            <Head title="Log Purchase" />
            <PageHeader 
                title="Log Wholesale Purchase" 
                breadcrumbs={[
                    { label: 'Suppliers', href: route('suppliers.index') }, 
                    { label: 'Log Purchase' }
                ]}
            />

            <div className="max-w-6xl mx-auto py-8 px-4 sm:px-6 lg:px-8">
                <form onSubmit={submit} className="space-y-6">
                    {/* General Information */}
                    <Card>
                        <h3 className="font-bold text-lg mb-6 flex items-center gap-2">
                            <Package className="text-indigo-500" /> Purchase Details
                        </h3>
                        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                            <div>
                                <label className="block text-sm font-semibold text-slate-700 mb-1">Supplier *</label>
                                <Select 
                                    className="saas-input w-full" 
                                    required
                                    value={data.supplier_id}
                                    onChange={e => setData(prev => ({ ...prev, supplier_id: e.target.value, credit_applied: '' }))}
                                >
                                    <option value="" disabled>Select a supplier...</option>
                                    {suppliers.map(s => (
                                        <option key={s.id} value={s.id}>
                                            {s.name}{Number(s.credit_balance || 0) > 0 ? ` (Credit: UGX ${Number(s.credit_balance).toLocaleString()})` : ''}
                                        </option>
                                    ))}
                                </Select>
                                {errors.supplier_id && <div className="text-rose-500 text-xs mt-1">{errors.supplier_id}</div>}
                            </div>
                            <div>
                                <label className="block text-sm font-semibold text-slate-700 mb-1">Reference / Invoice No</label>
                                <input 
                                    type="text" 
                                    className="saas-input w-full" 
                                    placeholder="e.g. INV-2023-001"
                                    value={data.reference_no}
                                    onChange={e => setData('reference_no', e.target.value)}
                                />
                            </div>
                            <div>
                                <label className="block text-sm font-semibold text-slate-700 mb-1">Purchase Date *</label>
                                <DatePicker
                                    size="md"
                                    className="w-full"
                                    placeholder="Select purchase date"
                                    value={data.purchase_date}
                                    onChange={val => setData('purchase_date', val)}
                                />
                            </div>
                            <div>
                                <label className="block text-sm font-semibold text-slate-700 mb-1">Status *</label>
                                <Select 
                                    className="saas-input w-full" 
                                    required
                                    value={data.status}
                                    onChange={e => setData('status', e.target.value)}
                                >
                                    <option value="Received">Received (Arrived at shop)</option>
                                    <option value="Pending">Pending (In transit)</option>
                                </Select>
                            </div>
                        </div>
                    </Card>

                    {/* Items */}
                    <Card noPadding>
                        <div className="px-6 py-4 border-b border-slate-100 flex justify-between items-center bg-slate-50/50">
                            <div>
                                <h3 className="font-bold text-lg">Purchase Items</h3>
                                <p className="text-sm text-slate-500">Scan IMEIs for phones, or set quantities for bulk accessories.</p>
                            </div>
                            <Button type="button" variant="primary" onClick={addItem} size="sm">
                                <Plus size={14} className="mr-1"/> Add Product
                            </Button>
                        </div>
                        <div className="p-6">
                            {errors.items && (
                                <div className="mb-6 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm font-semibold flex items-center gap-2">
                                    <AlertTriangle size={18} className="shrink-0 text-rose-500" />
                                    <span>{errors.items}</span>
                                </div>
                            )}
                            {data.items.length === 0 ? (
                                <div className="text-center py-8 text-slate-400">
                                    Click "Add Product" to start logging items.
                                </div>
                            ) : (
                                <div className="space-y-6">
                                    {data.items.map((item, index) => (
                                        <div key={index} className="p-5 border border-slate-200 rounded-xl bg-white group space-y-4">
                                            {/* Top Row: Product, IMEIs / Qty, Unit Cost, Total, Delete */}
                                            <div className="flex flex-wrap lg:flex-nowrap items-start gap-4">
                                                <div className="flex-1 min-w-[240px]">
                                                    <label className="block text-xs font-semibold text-slate-500 mb-1">Select Product</label>
                                                    <SearchableSelect 
                                                        options={products.map(p => ({
                                                            value: p.id,
                                                            label: `${p.brand?.name || ''} ${p.model_name}${p.sku ? ` (${p.sku})` : ''}`.trim(),
                                                            badge: p.type === 'serialized' ? 'Phone' : 'Bulk'
                                                        }))}
                                                        value={item.product_id}
                                                        onChange={value => handleProductChange(index, value)}
                                                        placeholder="Choose product..."
                                                        error={!!errors[`items.${index}.product_id`]}
                                                    />
                                                    {errors[`items.${index}.product_id`] && <div className="text-rose-500 text-xs mt-1">{errors[`items.${index}.product_id`]}</div>}
                                                </div>

                                                <div className="flex-1 min-w-[260px]">
                                                    {item.product_type === 'serialized' ? (
                                                        <div>
                                                            <label className="block text-xs font-semibold text-slate-500 mb-1">Scan IMEIs ({item.quantity} scanned)</label>
                                                            <div className="relative">
                                                                <div className="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                                                    <Search size={14} className="text-slate-400" />
                                                                </div>
                                                                <input 
                                                                    type="text" 
                                                                    className="saas-input w-full !pl-9" 
                                                                    placeholder="Scan/Type IMEI + Enter"
                                                                    value={imeiInputs[index] || ''}
                                                                    onChange={e => setImeiInputs({...imeiInputs, [index]: e.target.value})}
                                                                    onKeyDown={e => handleImeiKeyDown(e, index)}
                                                                />
                                                            </div>
                                                            <div className="mt-2 flex flex-wrap gap-1.5">
                                                                {item.imeis.map((imei, imeiIndex) => (
                                                                    <span key={imeiIndex} className="inline-flex items-center gap-1 px-2.5 py-1 rounded-md bg-indigo-50 text-indigo-700 text-xs font-medium border border-indigo-100">
                                                                        {imei}
                                                                        <button type="button" onClick={() => removeImei(index, imeiIndex)} className="hover:text-indigo-900 focus:outline-none">
                                                                            <X size={12} />
                                                                        </button>
                                                                    </span>
                                                                ))}
                                                            </div>
                                                        </div>
                                                    ) : (
                                                        <div>
                                                            <label className="block text-xs font-semibold text-slate-500 mb-1">Quantity</label>
                                                            <input 
                                                                type="number" 
                                                                required min="1"
                                                                className="saas-input w-full"
                                                                value={item.quantity}
                                                                onChange={e => handleItemChange(index, 'quantity', e.target.value)}
                                                                disabled={!item.product_type}
                                                            />
                                                        </div>
                                                    )}
                                                </div>

                                                <div className="w-36">
                                                    <label className="block text-xs font-semibold text-slate-500 mb-1">Unit Cost (UGX)</label>
                                                    <input 
                                                        type="number" 
                                                        required min="0" step="any"
                                                        className="saas-input w-full"
                                                        value={item.unit_cost}
                                                        onChange={e => handleItemChange(index, 'unit_cost', e.target.value)}
                                                    />
                                                </div>

                                                <div className="w-44">
                                                    <label className="block text-xs font-semibold text-slate-500 mb-1 text-right">Total Line Cost</label>
                                                    <div className="saas-input bg-slate-50/80 border-slate-200 text-right font-bold text-slate-900 flex items-center justify-end truncate">
                                                        {((Number(item.quantity) || 0) * (Number(item.unit_cost) || 0)).toLocaleString()} UGX
                                                    </div>
                                                </div>
                                                
                                                <div className="pt-6">
                                                    <button 
                                                        type="button" 
                                                        onClick={() => removeItem(index)}
                                                        className="p-2 text-slate-400 hover:text-rose-500 hover:bg-rose-50 rounded-lg transition-colors"
                                                        title="Remove Item"
                                                    >
                                                        <Trash2 size={20} />
                                                    </button>
                                                </div>
                                            </div>

                                            {/* Bottom Row (Serialized Device Details): Full Width & Matching Style */}
                                            {item.product_type === 'serialized' && (
                                                <div className="pt-3 border-t border-slate-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                                                    <div>
                                                        <label className="block text-xs font-semibold text-slate-500 mb-1">Condition</label>
                                                        <Select 
                                                            className="saas-input w-full"
                                                            value={item.condition || 'Brand New'}
                                                            onChange={e => handleItemChange(index, 'condition', e.target.value)}
                                                        >
                                                            <option value="Brand New">Brand New</option>
                                                            <option value="Refurbished">Refurbished</option>
                                                            <option value="Used Grade A">Used Grade A</option>
                                                            <option value="Used Grade B">Used Grade B</option>
                                                        </Select>
                                                    </div>
                                                    <div>
                                                        <label className="block text-xs font-semibold text-slate-500 mb-1">Storage Capacity</label>
                                                        <input 
                                                            type="text" 
                                                            className="saas-input w-full"
                                                            placeholder="e.g. 256GB"
                                                            value={item.storage_capacity || ''}
                                                            onChange={e => handleItemChange(index, 'storage_capacity', e.target.value)}
                                                        />
                                                    </div>
                                                    <div>
                                                        <label className="block text-xs font-semibold text-slate-500 mb-1">Color</label>
                                                        <input 
                                                            type="text" 
                                                            className="saas-input w-full"
                                                            placeholder="e.g. Black"
                                                            value={item.color || ''}
                                                            onChange={e => handleItemChange(index, 'color', e.target.value)}
                                                        />
                                                    </div>
                                                    <div>
                                                        <label className="block text-xs font-semibold text-slate-500 mb-1">Selling Price (UGX)</label>
                                                        <input 
                                                            type="number"
                                                            min="0" step="any"
                                                            className="saas-input w-full"
                                                            placeholder="Default Price"
                                                            value={item.selling_price || ''}
                                                            onChange={e => handleItemChange(index, 'selling_price', e.target.value)}
                                                        />
                                                    </div>
                                                </div>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                        <div className="px-6 py-4 border-t border-slate-100 bg-slate-50/50 flex justify-end">
                            <div className="flex items-center gap-4">
                                <span className="font-bold text-slate-500">Grand Total:</span>
                                <span className="font-black text-2xl text-rose-600">
                                    {calculateTotal().toLocaleString()} <span className="text-sm text-rose-400 font-bold">UGX</span>
                                </span>
                            </div>
                        </div>
                    </Card>

                    {/* Payment */}
                    <Card className="bg-emerald-50/50 border-emerald-100 space-y-4">
                        {availableSupplierCredit > 0 && (
                            <div className="flex flex-col md:flex-row md:justify-between md:items-center gap-4 pb-4 border-b border-emerald-200/70">
                                <div>
                                    <h3 className="font-bold text-teal-900 mb-1 flex items-center gap-2">
                                        <CreditCard size={18} className="text-teal-600" />
                                        Apply Supplier Credit
                                    </h3>
                                    <p className="text-sm text-teal-700">
                                        <strong>{selectedSupplier?.name}</strong> has <strong>UGX {availableSupplierCredit.toLocaleString()}</strong> available credit. Apply all or part of it to this shipment.
                                    </p>
                                </div>
                                <div className="w-full md:w-80 space-y-1.5">
                                    <div className="flex items-center justify-end gap-3 text-[11px] font-bold">
                                        <button
                                            type="button"
                                            onClick={() => {
                                                const maxC = Math.min(availableSupplierCredit, calculateTotal());
                                                setData('credit_applied', maxC);
                                            }}
                                            className="text-teal-700 hover:underline"
                                        >
                                            Use Max ({Math.min(availableSupplierCredit, calculateTotal() || availableSupplierCredit).toLocaleString()})
                                        </button>
                                        {Number(data.credit_applied || 0) > 0 && (
                                            <button type="button" onClick={() => setData('credit_applied', '')} className="text-slate-500 hover:underline">
                                                Clear
                                            </button>
                                        )}
                                    </div>
                                    <div className="relative">
                                        <span className="absolute left-3.5 top-1/2 -translate-y-1/2 text-xs font-bold text-teal-600">UGX</span>
                                        <input
                                            type="number"
                                            className="saas-input w-full text-right font-bold text-lg py-2 pl-12 text-teal-900 border-teal-200 focus:border-teal-500 focus:ring-teal-500 rounded-xl"
                                            placeholder="0"
                                            min="0"
                                            max={Math.min(availableSupplierCredit, calculateTotal() || availableSupplierCredit)}
                                            value={data.credit_applied}
                                            onChange={e => setData('credit_applied', e.target.value)}
                                        />
                                    </div>
                                    {errors.credit_applied && <div className="text-rose-500 text-xs text-right font-bold">{errors.credit_applied}</div>}
                                </div>
                            </div>
                        )}

                        <div className="flex flex-col md:flex-row md:justify-between md:items-center gap-4">
                            <div>
                                <h3 className="font-bold text-emerald-900 mb-1">
                                    {availableSupplierCredit > 0 ? 'Cash / Wallet Payment Made' : 'Payment Made'}
                                </h3>
                                <p className="text-sm text-emerald-700">How much are you paying the supplier upfront from a business wallet?</p>
                            </div>
                            <div className="w-full md:w-80 space-y-2">
                                <div className="relative">
                                    <span className="absolute left-3.5 top-1/2 -translate-y-1/2 text-xs font-bold text-emerald-600">UGX</span>
                                    <input 
                                        type="number" 
                                        className="saas-input w-full text-right font-bold text-xl py-2.5 pl-12 text-emerald-900 border-emerald-200 focus:border-emerald-500 focus:ring-emerald-500 rounded-xl"
                                        placeholder="0"
                                        min="0"
                                        max={Math.max(0, (Number(data.total_amount) || 9999999999) - Number(data.credit_applied || 0))}
                                        value={data.paid_amount}
                                        onChange={e => setData('paid_amount', e.target.value)}
                                    />
                                </div>
                                {errors.paid_amount && <div className="text-rose-500 text-xs text-right font-bold">{errors.paid_amount}</div>}

                                {Number(data.paid_amount || 0) > 0 && paymentAccounts.length > 0 && (
                                    <div className="pt-2 border-t border-emerald-200/60 animate-fade-in space-y-1">
                                        <label className="block text-[11px] font-bold text-emerald-800 uppercase tracking-wider">
                                            Pay From Account / Float:
                                        </label>
                                        <Select
                                            className="w-full bg-white border border-emerald-300 rounded-xl px-3 py-2 text-xs font-bold text-slate-800 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                                            value={data.payment_account_id}
                                            onChange={e => setData('payment_account_id', e.target.value)}
                                        >
                                            {paymentAccounts.map(acc => (
                                                <option key={acc.id} value={acc.id}>
                                                    {acc.name} ({acc.provider || acc.type}) — Bal: UGX {Number(acc.current_balance || 0).toLocaleString()}
                                                </option>
                                            ))}
                                        </Select>
                                    </div>
                                )}

                                {data.total_amount > 0 && (
                                    <div className="text-[11px] text-slate-600 text-right font-medium space-y-0.5 pt-1">
                                        <div>
                                            Total Paid Upfront: <strong className="text-emerald-700">{(Number(data.paid_amount || 0) + Number(data.credit_applied || 0)).toLocaleString()} UGX</strong>
                                        </div>
                                        <div>
                                            Remaining Balance: <strong className="text-rose-600">{Math.max(0, Number(data.total_amount) - Number(data.paid_amount || 0) - Number(data.credit_applied || 0)).toLocaleString()} UGX</strong>
                                        </div>
                                    </div>
                                )}
                            </div>
                        </div>
                    </Card>

                    <div className="flex justify-end gap-4">
                        <Link href={route('suppliers.index')} className="px-6 py-3 bg-white border border-slate-200 rounded-xl font-semibold text-slate-700 hover:bg-slate-50 transition-colors">
                            Cancel
                        </Link>
                        <Button variant="primary" type="submit" disabled={processing} className="px-8 py-3 text-lg">
                            <Save size={18} className="mr-2" /> Save & Update Inventory
                        </Button>
                    </div>
                </form>
            </div>
        </AuthenticatedLayout>
    );
}
