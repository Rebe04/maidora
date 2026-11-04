import InputError from '@/components/input-error';
import { Plus, X } from 'lucide-react';
import { type ReactNode } from 'react';
import { DragHandle, SortableList, useStableIds } from './sortable';

/** A reorderable list of small objects (e.g. steps with a title and text), each edited as a card. */
export function RepeaterField<T>({
    value,
    onChange,
    max,
    addLabel,
    newItem,
    renderItem,
    itemLabel = 'Item',
    error,
}: {
    value: T[];
    onChange: (next: T[]) => void;
    max: number;
    addLabel: string;
    newItem: () => T;
    renderItem: (item: T, update: (next: T) => void, index: number) => ReactNode;
    itemLabel?: string;
    error?: string;
}) {
    const keys = useStableIds(value.length);
    const rows = value.map((item, index) => ({ id: keys.ids[index], item }));

    const reorder = (order: number[]) => {
        const byId = new Map(rows.map((row) => [row.id, row.item]));
        keys.reorder(order);
        onChange(order.map((rowId) => byId.get(rowId) as T));
    };

    const remove = (index: number) => {
        keys.remove(index);
        onChange(value.filter((_, i) => i !== index));
    };

    return (
        <div>
            <SortableList
                items={rows}
                onReorder={reorder}
                className="space-y-3"
                renderItem={(row, handle, index) => (
                    <div className="border-line bg-linen rounded-xl border p-3">
                        <div className="mb-2 flex items-center gap-2">
                            <DragHandle {...handle} />
                            <span className="text-ink-soft text-xs font-semibold tracking-[0.14em] uppercase">
                                {itemLabel} {index + 1}
                            </span>
                            <button
                                type="button"
                                aria-label={`Remove ${itemLabel.toLowerCase()} ${index + 1}`}
                                onClick={() => remove(index)}
                                className="text-ink-soft ml-auto rounded p-1.5 hover:text-red-700 focus-visible:ring-2 focus-visible:ring-red-300 focus-visible:outline-none"
                            >
                                <X className="size-4" />
                            </button>
                        </div>
                        <div className="space-y-3 pl-8">
                            {renderItem(row.item, (next) => onChange(value.map((item, i) => (i === index ? next : item))), index)}
                        </div>
                    </div>
                )}
            />
            <button
                type="button"
                onClick={() => onChange([...value, newItem()])}
                disabled={value.length >= max}
                className="text-teal-deep mt-3 inline-flex items-center gap-1.5 text-sm font-semibold disabled:cursor-not-allowed disabled:opacity-40"
            >
                <Plus className="size-4" />
                {addLabel}
            </button>
            <InputError message={error} className="mt-1" />
        </div>
    );
}
