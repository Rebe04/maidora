import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { X } from 'lucide-react';
import { DragHandle, SortableList } from './sortable';

export interface FaqOption {
    id: number;
    question: string;
    is_published: boolean;
}

const MAX = 8;

/** Ordered selection of FAQs shown on a service page. */
export function FaqPicker({ all, value, onChange }: { all: FaqOption[]; value: number[]; onChange: (ids: number[]) => void }) {
    const byId = new Map(all.map((faq) => [faq.id, faq]));
    const chosen = value.map((id) => byId.get(id)).filter((faq): faq is FaqOption => faq !== undefined);
    const available = all.filter((faq) => !value.includes(faq.id));

    return (
        <div>
            {chosen.length === 0 ? (
                <p className="text-ink-soft border-line rounded-xl border border-dashed px-4 py-3 text-sm">
                    No questions yet. Add the ones customers ask about this service.
                </p>
            ) : (
                <SortableList
                    items={chosen}
                    onReorder={onChange}
                    className="space-y-2"
                    renderItem={(faq, handle) => (
                        <div className="border-line bg-paper flex items-center gap-2 rounded-xl border px-2 py-2">
                            <DragHandle {...handle} />
                            <span className="text-ink flex-1 text-sm">{faq.question}</span>
                            {!faq.is_published && (
                                <span className="bg-sand text-ink rounded-full px-2 py-0.5 text-[0.7rem] font-semibold">Hidden</span>
                            )}
                            <button
                                type="button"
                                aria-label={`Remove “${faq.question}”`}
                                onClick={() => onChange(value.filter((id) => id !== faq.id))}
                                className="text-ink-soft rounded p-1.5 hover:text-red-700 focus-visible:ring-2 focus-visible:ring-red-300 focus-visible:outline-none"
                            >
                                <X className="size-4" />
                            </button>
                        </div>
                    )}
                />
            )}
            {available.length > 0 && value.length < MAX && (
                <div className="mt-3">
                    <Select value="" onValueChange={(id) => onChange([...value, Number(id)])}>
                        <SelectTrigger className="w-full" aria-label="Add a question">
                            <SelectValue placeholder="Add a question…" />
                        </SelectTrigger>
                        <SelectContent>
                            {available.map((faq) => (
                                <SelectItem key={faq.id} value={String(faq.id)}>
                                    {faq.question}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
            )}
            {value.length >= MAX && <p className="text-ink-soft mt-2 text-xs">Up to {MAX} questions per service.</p>}
        </div>
    );
}
