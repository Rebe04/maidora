import { Field, FormSection } from '@/components/admin/form-section';
import { PageHeader } from '@/components/admin/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle, TriangleAlert } from 'lucide-react';
import { type FormEventHandler } from 'react';

type FormKey = 'quote' | 'message' | 'application';

interface CommonSettings {
    recipients: string[];
    confirmation: boolean;
}

interface FormsProps {
    forms: {
        quote: CommonSettings & { ask_date: boolean; ask_priorities: boolean; phone_required: boolean; lead_days: number };
        message: CommonSettings;
        application: CommonSettings & { retention_months: number };
    };
    fallbackRecipient: string | null;
    retentionOptions: number[];
    /** How many applications each retention option would delete at the next daily clean-up. */
    retentionImpact: Record<string, number>;
    maxRecipients: number;
}

type FormData = {
    quote: {
        recipients: string;
        confirmation: boolean;
        ask_date: boolean;
        ask_priorities: boolean;
        phone_required: boolean;
        lead_days: number;
    };
    message: { recipients: string; confirmation: boolean };
    application: { recipients: string; confirmation: boolean; retention_months: number };
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Forms', href: '/admin/forms' }];

const FORM_NAMES: Record<FormKey, { title: string; who: string }> = {
    quote: { title: 'Quote requests', who: 'quote request' },
    message: { title: 'Contact messages', who: 'message' },
    application: { title: 'Job applications', who: 'job application' },
};

function Toggle({ checked, onChange, label, hint }: { checked: boolean; onChange: (checked: boolean) => void; label: string; hint?: string }) {
    return (
        <label className="flex items-start gap-3 sm:col-span-2">
            <Switch checked={checked} onCheckedChange={onChange} className="mt-0.5" />
            <span>
                <span className="text-ink block text-sm font-medium">{label}</span>
                {hint && <span className="text-ink-soft block text-xs">{hint}</span>}
            </span>
        </label>
    );
}

export default function FormSettings({ forms, fallbackRecipient, retentionOptions, retentionImpact, maxRecipients }: FormsProps) {
    const { data, setData, put, processing, errors, isDirty } = useForm<FormData>({
        quote: { ...forms.quote, recipients: forms.quote.recipients.join(', ') },
        message: { ...forms.message, recipients: forms.message.recipients.join(', ') },
        application: { ...forms.application, recipients: forms.application.recipients.join(', ') },
    });
    const errorFor = (key: string): string | undefined =>
        Object.entries(errors as Record<string, string>).find(([name]) => name === key || name.startsWith(`${key}.`))?.[1];

    const update = <F extends FormKey>(form: F, values: Partial<FormData[F]>) => setData(form, { ...data[form], ...values });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        put(route('admin.forms.update'), { preserveScroll: true });
    };

    const common = (form: FormKey) => (
        <>
            <Field
                id={`${form}-recipients`}
                label="Send notifications to"
                error={errorFor(`${form}.recipients`)}
                hint={
                    fallbackRecipient
                        ? `Up to ${maxRecipients} addresses, separated by commas. Leave empty to use ${fallbackRecipient} (Business details).`
                        : `Up to ${maxRecipients} addresses, separated by commas. Leave empty to use the address in Business details.`
                }
                wide
            >
                <Input
                    id={`${form}-recipients`}
                    value={data[form].recipients}
                    onChange={(event) => update(form, { recipients: event.target.value })}
                    placeholder={fallbackRecipient ?? 'hello@maidora.au'}
                    inputMode="email"
                    autoComplete="off"
                />
            </Field>
            <Toggle
                checked={data[form].confirmation}
                onChange={(confirmation) => update(form, { confirmation })}
                label={`Email a confirmation to the person who sent the ${FORM_NAMES[form].who}`}
                hint="A short “we’ve received it” email with a copy of what they sent."
            />
        </>
    );

    const retentionChanged = data.application.retention_months !== forms.application.retention_months;
    const toDelete = retentionImpact[String(data.application.retention_months)] ?? 0;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Forms" />

            <form onSubmit={submit} className="mx-auto w-full max-w-5xl px-4 py-8 sm:px-8">
                <PageHeader
                    eyebrow="Settings"
                    title="Forms"
                    description={
                        <>
                            Who hears about each form on the website, whether the sender gets a confirmation, and what the quote form asks. The
                            thank-you text shown after sending is edited in{' '}
                            <Link href={route('admin.pages.index')} className="text-teal-deep underline underline-offset-2">
                                Pages
                            </Link>
                            .
                        </>
                    }
                    actions={
                        <Button type="submit" disabled={processing || !isDirty} className="h-11 rounded-full px-6">
                            {processing && <LoaderCircle className="size-4 animate-spin" />}
                            Save changes
                        </Button>
                    }
                />

                <div className="border-line bg-paper mt-8 rounded-[1.5rem] border px-6 sm:px-8">
                    <FormSection title={FORM_NAMES.quote.title} description="The quote form on the home, services and prices pages.">
                        {common('quote')}
                        <Toggle
                            checked={data.quote.ask_date}
                            onChange={(ask_date) => update('quote', { ask_date })}
                            label="Ask for a preferred date"
                        />
                        <Toggle
                            checked={data.quote.ask_priorities}
                            onChange={(ask_priorities) => update('quote', { ask_priorities })}
                            label="Ask what matters most"
                            hint="The free-text “priorities” box."
                        />
                        <Toggle
                            checked={data.quote.phone_required}
                            onChange={(phone_required) => update('quote', { phone_required })}
                            label="Make the phone number required"
                        />
                        {data.quote.ask_date && (
                            <Field id="quote-lead_days" label="Earliest date people can pick" error={errorFor('quote.lead_days')}>
                                <select
                                    id="quote-lead_days"
                                    value={data.quote.lead_days}
                                    onChange={(event) => update('quote', { lead_days: Number(event.target.value) })}
                                    className="border-input bg-paper text-ink h-10 w-full rounded-md border px-3 text-sm"
                                >
                                    {Array.from({ length: 15 }, (_, days) => (
                                        <option key={days} value={days}>
                                            {days === 0 ? 'Today' : days === 1 ? 'Tomorrow' : `${days} days ahead`}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                        )}
                    </FormSection>

                    <FormSection title={FORM_NAMES.message.title} description="The form on the Contact page.">
                        {common('message')}
                    </FormSection>

                    <FormSection title={FORM_NAMES.application.title} description="The application form on the Join Our Team page.">
                        {common('application')}
                        <Field
                            id="application-retention"
                            label="Delete applications and CVs after"
                            error={errorFor('application.retention_months')}
                            hint="Older applications are deleted automatically every day, with their CVs and notes."
                        >
                            <select
                                id="application-retention"
                                value={data.application.retention_months}
                                onChange={(event) => update('application', { retention_months: Number(event.target.value) })}
                                className="border-input bg-paper text-ink h-10 w-full rounded-md border px-3 text-sm"
                            >
                                {retentionOptions.map((months) => (
                                    <option key={months} value={months}>
                                        {months} months
                                    </option>
                                ))}
                            </select>
                        </Field>
                        {retentionChanged && (
                            <p role="status" className="flex items-start gap-2 rounded-xl bg-amber-50 p-3 text-sm text-amber-900 sm:col-span-2">
                                <TriangleAlert aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
                                <span>
                                    {toDelete > 0 && (
                                        <>
                                            <strong>
                                                {toDelete} {toDelete === 1 ? 'application is' : 'applications are'} older than{' '}
                                                {data.application.retention_months} months and will be deleted, with their CVs, at the next daily
                                                clean-up.
                                            </strong>{' '}
                                        </>
                                    )}
                                    The Join Our Team page says how long applications are kept: update its text in Pages to match.
                                </span>
                            </p>
                        )}
                    </FormSection>
                </div>
            </form>
        </AppLayout>
    );
}
