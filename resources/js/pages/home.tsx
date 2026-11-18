import { usePagePreview } from '@/components/site/preview';
import { ApproachSection } from '@/components/site/sections/approach-section';
import { ClientsSection } from '@/components/site/sections/clients-section';
import { FaqSection } from '@/components/site/sections/faq-section';
import { FinalCta } from '@/components/site/sections/final-cta';
import { HeroSection } from '@/components/site/sections/hero-section';
import { LatestPosts } from '@/components/site/sections/latest-posts';
import { QuoteSection } from '@/components/site/sections/quote-section';
import { ReviewsSection } from '@/components/site/sections/reviews-section';
import { ScopeSection } from '@/components/site/sections/scope-section';
import { ServiceAreas } from '@/components/site/sections/service-areas';
import { ServiceTicker } from '@/components/site/sections/service-ticker';
import { ServicesGallery } from '@/components/site/sections/services-gallery';
import { StepsSection } from '@/components/site/sections/steps-section';
import { WhySection } from '@/components/site/sections/why-section';
import SiteLayout from '@/layouts/site-layout';
import { type ContentImages, type HomeContent, type PageSeo } from '@/types/content';
import { type Contact, type Faq, type PostCard, type Service, type ServiceAreaOption } from '@/types/site';
import { Head } from '@inertiajs/react';

interface HomeProps {
    content: HomeContent;
    images: ContentImages;
    areas: ServiceAreaOption[];
    seo: PageSeo;
    services: Service[];
    faqs: Faq[];
    /** The three newest articles (`BlogRepository::latest()`). */
    latestPosts: PostCard[];
    contact: Contact;
    /** Where "Read more reviews" leads (Online booking settings → review link), if set. */
    reviewUrl?: string | null;
    /** Set when rendered inside the admin editor's live-preview iframe. */
    preview?: boolean;
}

export default function Home({
    content: publishedContent,
    images: publishedImages,
    areas,
    seo,
    services,
    faqs,
    latestPosts,
    contact,
    reviewUrl = null,
    preview = false,
}: HomeProps) {
    const { content, images } = usePagePreview(publishedContent, publishedImages, preview);

    return (
        <SiteLayout services={services} contact={contact} quoteOnPage>
            <Head title={seo.title}>
                <meta head-key="description" name="description" content={seo.description} />
            </Head>

            <HeroSection content={content.hero} images={images} />
            <ReviewsSection content={content.reviews} reviewUrl={reviewUrl} />
            <ClientsSection content={content.clients} images={images} />
            <ServiceTicker content={content.ticker} />
            <ApproachSection content={content.approach} images={images} />
            <ServicesGallery services={services} content={content.services} />
            <ScopeSection content={content.scope} />
            <WhySection content={content.why} images={images} />
            <StepsSection content={content.steps} images={images} />
            <ServiceAreas content={content.areas} areas={areas} />
            <QuoteSection services={services} content={content.quote} />
            <FaqSection faqs={faqs} content={content.faqs} />
            <LatestPosts content={content.blog} posts={latestPosts} />
            <FinalCta content={content.final_cta} images={images} />
        </SiteLayout>
    );
}
