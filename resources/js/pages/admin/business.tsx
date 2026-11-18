import { Field, FormSection } from '@/components/admin/form-section';
import { PageHeader } from '@/components/admin/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';

type BusinessForm = {
    name: string;
    email: string;
    phone: string;
    abn: string;
    locality: string;
    street_address: string;
    suburb: string;
    postcode: string;
    facebook: string;
    instagram: string;
    notification_email: string;
};

type BusinessProps = { business: { [K in keyof BusinessForm]: string | null } };

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Business details', href: '/admin/business' }];

export default function BusinessSettings({ business }: BusinessProps) {
    const { data, setData, put, processing, errors, isDirty } = useForm<BusinessForm>({
        name: business.name ?? '',
        email: business.email ?? '',
        phone: business.phone ?? '',
        abn: business.abn ?? '',
        locality: business.locality ?? '',
        street_address: business.street_address ?? '',
        suburb: business.suburb ?? '',
        postcode: business.postcode ?? '',
        facebook: business.facebook ?? '',
        instagram: business.instagram ?? '',
        notification_email: business.notification_email ?? '',
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        put(route('admin.business.update'), { preserveScroll: true });
    };

    const input = (key: keyof BusinessForm, props: Partial<React.ComponentProps<typeof Input>> = {}) => (
        <Input id={key} value={data[key]} onChange={(event) => setData(key, event.target.value)} {...props} />
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Business details" />

            <form onSubmit={submit} className="mx-auto w-full max-w-5xl px-4 py-8 sm:px-8">
                <PageHeader
                    eyebrow="Settings"
                    title="Business details"
                    description="Shown in the website footer, contact page and Google’s business information."
                    actions={
                        <Button type="submit" disabled={processing || !isDirty} className="h-11 rounded-full px-6">
                            {processing && <LoaderCircle className="size-4 animate-spin" />}
                            Save changes
                        </Button>
                    }
                />

                <div className="border-line bg-paper mt-8 rounded-[1.5rem] border px-6 sm:px-8">
                    <FormSection title="Identity" description="How the business is named and registered.">
                        <Field id="name" label="Business name" error={errors.name}>
                            {input('name', { required: true })}
                        </Field>
                        <Field id="abn" label="ABN" error={errors.abn} hint="Optional. 11 digits.">
                            {input('abn', { inputMode: 'numeric', placeholder: '12 345 678 901' })}
                        </Field>
                        <Field id="locality" label="Location" error={errors.locality} wide>
                            {input('locality', { required: true })}
                        </Field>
                    </FormSection>

                    <FormSection title="Contact" description="Public contact details. Leave empty to hide them on the website.">
                        <Field id="email" label="Email" error={errors.email}>
                            {input('email', { type: 'email', placeholder: 'hello@maidora.au' })}
                        </Field>
                        <Field id="phone" label="Phone" error={errors.phone}>
                            {input('phone', { type: 'tel', placeholder: '0400 000 000' })}
                        </Field>
                        <Field
                            id="street_address"
                            label="Office address"
                            error={errors.street_address}
                            hint="Street and unit. Leave empty to show only the location."
                            wide
                        >
                            {input('street_address', { placeholder: '8/197 Hanson Rd', autoComplete: 'street-address' })}
                        </Field>
                        <Field id="suburb" label="Suburb" error={errors.suburb}>
                            {input('suburb', { placeholder: 'Athol Park' })}
                        </Field>
                        <Field id="postcode" label="Postcode" error={errors.postcode} hint="South Australia.">
                            {input('postcode', { inputMode: 'numeric', placeholder: '5012', maxLength: 4 })}
                        </Field>
                    </FormSection>

                    <FormSection title="Social" description="Full profile links, shown in the footer.">
                        <Field id="instagram" label="Instagram" error={errors.instagram}>
                            {input('instagram', { type: 'url', placeholder: 'https://instagram.com/…' })}
                        </Field>
                        <Field id="facebook" label="Facebook" error={errors.facebook}>
                            {input('facebook', { type: 'url', placeholder: 'https://facebook.com/…' })}
                        </Field>
                    </FormSection>

                    <FormSection title="Notifications" description="Where new quote requests from the website are sent.">
                        <Field id="notification_email" label="Send quote requests to" error={errors.notification_email} wide>
                            {input('notification_email', { type: 'email' })}
                        </Field>
                    </FormSection>
                </div>
            </form>
        </AppLayout>
    );
}
