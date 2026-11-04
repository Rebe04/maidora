import { Field } from '@/components/admin/form-section';
import { PageHeader } from '@/components/admin/page-header';
import { DragHandle, SortableList } from '@/components/admin/sortable';
import { SPRING } from '@/components/site/motion';
import { Sparkle } from '@/components/site/ui';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { LoaderCircle, Pencil, Plus, Trash2 } from 'lucide-react';
import { m } from 'motion/react';
import { type FormEventHandler, useEffect, useState } from 'react';
import { toast } from 'sonner';

interface FaqRow {
    id: number;
    question: string;
    answer: string;
    is_published: boolean;
    show_on_home: boolean;
    show_on_prices: boolean;
    services: string[];
}

type Filter = 'all' | 'home' | 'hidden';

const FILTERS: { value: Filter; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'home', label: 'On the home page' },
    { value: 'hidden', label: 'Hidden' },
];

const breadcrumbs: BreadcrumbItem[] = [{ title: 'FAQs', href: '/admin/faqs' }];

function FaqDialog({ faq, open, onOpenChange }: { faq: FaqRow | null; open: boolean; onOpenChange: (open: boolean) => void }) {
    const { auth } = usePage<SharedData>().props;
    const { data, setData, post, put, processing, errors, clearErrors } = useForm({
        question: faq?.question ?? '',
        answer: faq?.answer ?? '',
        is_published: faq?.is_published ?? true,
        show_on_home: faq?.show_on_home ?? true,
        show_on_prices: faq?.show_on_prices ?? false,
    });

    useEffect(() => {
        if (!open) return;
        clearErrors();
        setData({
            question: faq?.question ?? '',
            answer: faq?.answer ?? '',
            is_published: faq?.is_published ?? true,
            show_on_home: faq?.show_on_home ?? true,
            show_on_prices: faq?.show_on_prices ?? false,
        });
        // Only when the dialog opens for a (possibly different) question.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, faq?.id]);

    const close = () => {
        onOpenChange(false);
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: close };
        if (faq) put(route('admin.faqs.update', faq.id), options);
        else post(route('admin.faqs.store'), options);
    };

    const destroy = () => {
        if (!faq || !window.confirm('Delete this question? It is also removed from every service page.')) return;
        router.delete(route('admin.faqs.destroy', faq.id), { preserveScroll: true, onSuccess: close });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle className="font-display text-2xl">{faq ? 'Edit question' : 'Add question'}</DialogTitle>
                    <DialogDescription>Link questions to a service from the service editor.</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-5">
                    <Field id="question" label="Question" error={errors.question} counter={{ value: data.question, max: 200 }}>
                        <Input id="question" value={data.question} onChange={(event) => setData('question', event.target.value)} required />
                    </Field>
                    <Field id="answer" label="Answer" error={errors.answer} counter={{ value: data.answer, max: 1500 }}>
                        <Textarea id="answer" rows={5} value={data.answer} onChange={(event) => setData('answer', event.target.value)} required />
                    </Field>
                    <div className="space-y-3">
                        <label className="flex items-center gap-3">
                            <Switch checked={data.is_published} onCheckedChange={(checked) => setData('is_published', checked)} />
                            <span className="text-ink text-sm font-medium">Published</span>
                        </label>
                        <label className="flex items-center gap-3">
                            <Switch checked={data.show_on_home} onCheckedChange={(checked) => setData('show_on_home', checked)} />
                            <span className="text-ink text-sm font-medium">Show on the home page</span>
                        </label>
                        <label className="flex items-center gap-3">
                            <Switch checked={data.show_on_prices} onCheckedChange={(checked) => setData('show_on_prices', checked)} />
                            <span className="text-ink text-sm font-medium">Show on the Prices page</span>
                        </label>
                    </div>
                    <div className="flex flex-wrap items-center justify-between gap-2 pt-2">
                        {faq && auth.can.deleteContent ? (
                            <Button type="button" variant="ghost" onClick={destroy} className="rounded-full text-red-700 hover:text-red-800">
                                <Trash2 />
                                Delete
                            </Button>
                        ) : (
                            <span />
                        )}
                        <Button type="submit" disabled={processing} className="rounded-full px-6">
                            {processing && <LoaderCircle className="animate-spin" />}
                            {faq ? 'Save question' : 'Add question'}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function FaqsIndex({ faqs }: { faqs: FaqRow[] }) {
    const [rows, setRows] = useState(faqs);
    const [filter, setFilter] = useState<Filter>('all');
    const [editing, setEditing] = useState<FaqRow | null>(null);
    const [dialogOpen, setDialogOpen] = useState(false);

    useEffect(() => setRows(faqs), [faqs]);

    const visible = rows.filter((faq) => (filter === 'home' ? faq.show_on_home && faq.is_published : filter === 'hidden' ? !faq.is_published : true));

    const reorder = (ids: number[]) => {
        setRows(ids.map((id) => rows.find((row) => row.id === id)!));
        router.put(
            route('admin.faqs.reorder'),
            { ids },
            {
                preserveScroll: true,
                preserveState: true,
                onError: () => {
                    setRows(faqs);
                    toast.error('The new order could not be saved. Please try again.');
                },
            },
        );
    };

    const open = (faq: FaqRow | null) => {
        setEditing(faq);
        setDialogOpen(true);
    };

    const row = (faq: FaqRow, handle?: Parameters<typeof DragHandle>[0]) => (
        <div className="flex items-start gap-3 px-2 py-4">
            {handle ? <DragHandle {...handle} /> : <span className="w-6 shrink-0" />}
            <div className="min-w-0 flex-1">
                <button type="button" onClick={() => open(faq)} className="font-display text-ink hover:text-teal-deep text-left text-lg leading-snug">
                    {faq.question}
                </button>
                <div className="mt-2 flex flex-wrap gap-1.5">
                    {faq.show_on_home && faq.is_published && (
                        <span className="bg-teal-deep rounded-full px-2 py-0.5 text-[0.7rem] font-semibold text-white">Home</span>
                    )}
                    {faq.show_on_prices && faq.is_published && (
                        <span className="bg-teal rounded-full px-2 py-0.5 text-[0.7rem] font-semibold text-white">Prices</span>
                    )}
                    {!faq.is_published && <span className="bg-sand text-ink rounded-full px-2 py-0.5 text-[0.7rem] font-semibold">Hidden</span>}
                    {faq.services.map((service) => (
                        <span key={service} className="bg-mint text-teal-deep rounded-full px-2 py-0.5 text-[0.7rem] font-semibold">
                            {service}
                        </span>
                    ))}
                </div>
            </div>
            <Button type="button" variant="ghost" size="sm" onClick={() => open(faq)} aria-label={`Edit “${faq.question}”`}>
                <Pencil />
            </Button>
        </div>
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="FAQs" />

            <div className="mx-auto w-full max-w-5xl px-4 py-8 sm:px-8">
                <PageHeader
                    eyebrow="Content"
                    title="FAQs"
                    description="Questions for the home, Prices and service pages. Drag to reorder."
                    actions={
                        <Button type="button" className="h-11 rounded-full px-6" onClick={() => open(null)}>
                            <Plus />
                            Add question
                        </Button>
                    }
                />

                <div role="group" aria-label="Filter questions" className="border-line bg-paper mt-8 inline-flex rounded-full border p-1">
                    {FILTERS.map((item) => (
                        <button
                            key={item.value}
                            type="button"
                            aria-pressed={filter === item.value}
                            onClick={() => setFilter(item.value)}
                            className={cn(
                                'relative rounded-full px-4 py-1.5 text-sm font-medium transition-colors',
                                filter === item.value ? 'text-white' : 'text-ink-soft hover:text-ink',
                            )}
                        >
                            {filter === item.value && (
                                <m.span layoutId="faq-filter" transition={SPRING} className="bg-teal-deep absolute inset-0 rounded-full" />
                            )}
                            <span className="relative">{item.label}</span>
                        </button>
                    ))}
                </div>

                <div className="border-line bg-paper mt-4 rounded-[1.5rem] border p-2 sm:p-3">
                    {visible.length === 0 ? (
                        <div className="flex flex-col items-center px-6 py-14 text-center">
                            <Sparkle className="text-teal size-7" />
                            <p className="text-ink-soft mt-3">{rows.length === 0 ? 'No questions yet.' : 'No questions match this filter.'}</p>
                        </div>
                    ) : filter === 'all' ? (
                        <SortableList
                            items={visible}
                            onReorder={reorder}
                            className="divide-line divide-y"
                            renderItem={(faq, handle) => row(faq, handle)}
                        />
                    ) : (
                        <ul className="divide-line divide-y">
                            {visible.map((faq) => (
                                <li key={faq.id}>{row(faq)}</li>
                            ))}
                        </ul>
                    )}
                </div>
                {filter !== 'all' && <p className="text-ink-soft mt-2 text-xs">Switch to “All” to reorder.</p>}
            </div>

            <FaqDialog faq={editing} open={dialogOpen} onOpenChange={setDialogOpen} />
        </AppLayout>
    );
}
