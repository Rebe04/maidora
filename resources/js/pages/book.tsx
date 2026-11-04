import { type BookingWizardData } from '@/components/site/booking/types';
import { BookingWizard } from '@/components/site/booking/wizard';
import { riseStep, RiseWords } from '@/components/site/motion';
import { usePagePreview } from '@/components/site/preview';
import { Eyebrow, Sparkle } from '@/components/site/ui';
import SiteLayout from '@/layouts/site-layout';
import { type BookContent, type ContentImages, type PageSeo } from '@/types/content';
import { type Contact, type Service, type ServiceAreaOption } from '@/types/site';
import { Head } from '@inertiajs/react';

interface BookPageProps {
    content: BookContent;
    images: ContentImages;
    seo: PageSeo;
    services: Service[];
    contact: Contact;
    areas: ServiceAreaOption[];
    wizard: BookingWizardData;
    preview?: boolean;
}

export default function Book({ content: published, images, seo, services, contact, areas, wizard, preview = false }: BookPageProps) {
    const { content } = usePagePreview(published, images, preview);

    return (
        <SiteLayout services={services} contact={contact}>
            <Head title={seo.title}>
                <meta head-key="description" name="description" content={seo.description} />
            </Head>

            <section className="relative overflow-clip">
                <Sparkle aria-hidden="true" className="text-teal/[0.08] absolute top-14 right-[5%] hidden size-64 lg:block" />
                <div className="relative mx-auto max-w-7xl px-5 pt-14 pb-10 sm:px-8 lg:pt-20 lg:pb-12">
                    <div className="rise-in">
                        <Eyebrow>{content.hero.eyebrow}</Eyebrow>
                    </div>
                    <h1 className="font-display text-ink mt-6 max-w-4xl text-[clamp(2.7rem,6.2vw,5.6rem)] leading-[0.97] tracking-[-0.03em] text-balance">
                        <RiseWords text={content.hero.title} />{' '}
                        <em className="text-teal-deep">
                            <RiseWords text={content.hero.title_emphasis} start={content.hero.title.split(' ').length} />
                        </em>
                    </h1>
                    <p className="rise-in text-ink-soft mt-7 max-w-2xl text-lg leading-relaxed" style={riseStep(2)}>
                        {content.hero.intro}
                    </p>
                </div>
            </section>

            <div className="mx-auto max-w-7xl px-5 pb-24 sm:px-8 lg:pb-32">
                <BookingWizard content={content} wizard={wizard} areas={areas} contact={contact} preview={preview} />
            </div>
        </SiteLayout>
    );
}
