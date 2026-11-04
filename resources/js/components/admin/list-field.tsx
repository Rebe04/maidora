import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Plus, X } from 'lucide-react';
import { DragHandle, SortableList, useStableIds } from './sortable';

/** An editable, reorderable list of short texts. */
export function ListField({
    id,
    value,
    onChange,
    max,
    itemMax,
    addLabel,
    errors = {},
    errorKey,
}: {
    id: string;
    value: string[];
    onChange: (next: string[]) => void;
    max: number;
    itemMax: number;
    addLabel: string;
    errors?: Record<string, string | undefined>;
    errorKey: string;
}) {
    const keys = useStableIds(value.length);
    const rows = value.map((text, index) => ({ id: keys.ids[index], text }));

    const reorder = (order: number[]) => {
        const byId = new Map(rows.map((row) => [row.id, row.text]));
        keys.reorder(order);
        onChange(order.map((rowId) => byId.get(rowId) ?? ''));
    };

    const remove = (index: number) => {
        keys.remove(index);
        onChange(value.filter((_, i) => i !== index));
    };

    const update = (index: number, text: string) => onChange(value.map((item, i) => (i === index ? text : item)));

    return (
        <div>
            <SortableList
                items={rows}
                onReorder={reorder}
                className="space-y-2"
                renderItem={(row, handle, index) => (
                    <div>
                        <div className="flex items-center gap-2">
                            <DragHandle {...handle} />
                            <Input
                                id={index === 0 ? id : undefined}
                                aria-label={`Item ${index + 1}`}
                                value={row.text}
                                maxLength={itemMax}
                                onChange={(event) => update(index, event.target.value)}
                            />
                            <button
                                type="button"
                                aria-label="Remove item"
                                onClick={() => remove(index)}
                                className="text-ink-soft shrink-0 rounded p-1.5 hover:text-red-700 focus-visible:ring-2 focus-visible:ring-red-300 focus-visible:outline-none"
                            >
                                <X className="size-4" />
                            </button>
                        </div>
                        <InputError message={errors[`${errorKey}.${index}`]} className="mt-1 pl-8" />
                    </div>
                )}
            />
            <button
                type="button"
                onClick={() => onChange([...value, ''])}
                disabled={value.length >= max}
                className="text-teal-deep mt-2 inline-flex items-center gap-1.5 text-sm font-semibold disabled:cursor-not-allowed disabled:opacity-40"
            >
                <Plus className="size-4" />
                {addLabel}
            </button>
            <InputError message={errors[errorKey]} className="mt-1" />
        </div>
    );
}
