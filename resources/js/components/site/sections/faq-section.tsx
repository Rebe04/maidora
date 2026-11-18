import { useQuoteHref } from '@/components/site/use-site-navigation';
import { cn } from '@/lib/utils';
import { type HomeContent } from '@/types/content';
import { type Faq } from '@/types/site';
import { Plus } from 'lucide-react';
import { m } from 'motion/react';
import { useId, useState } from 'react';
import { EASE_OUT, fadeUp, inView, Reveal, SPRING, stagger } from '../motion';
import { Eyebrow, SectionTitle } from '../ui';

function FaqItem({ faq, open, onToggle }: { faq: Faq; open: boolean; onToggle: () => void }) {
    const id = useId();

    return (
        <m.div variants={fadeUp} className="border-line border-b">
            <h3>
                <button
                    type="button"
                    id={`${id}-q`}
                    aria-expanded={open}
                    aria-controls={`${id}-a`}
                    onClick={onToggle}
                    className="group focus-visible:outline-teal flex w-full cursor-pointer items-start justify-between gap-6 py-6 text-left focus-visible:outline-2 focus-visible:outline-offset-4"
                >
                    <span
                        className={cn(
                            'font-display text-xl leading-snug transition-colors sm:text-[1.45rem]',
                            open ? 'text-teal-deep' : 'text-ink group-hover:text-teal-deep',
                        )}
                    >
                        {faq.question}
                    </span>
                    <m.span
                        animate={{ rotate: open ? 45 : 0 }}
                        transition={SPRING}
                        className={cn(
                            'mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full border transition-colors duration-300',
                            open ? 'border-teal-deep bg-teal-deep text-white' : 'border-line text-teal-deep',
                        )}
                    >
                        <Plus className="size-4" />
                    </m.span>
                </button>
            </h3>
            {/* Answers stay in the DOM (and in the FAQPage schema); `inert` hides closed ones from keyboard and screen readers. */}
            <m.div
                id={`${id}-a`}
                role="region"
                aria-labelledby={`${id}-q`}
                inert={!open}
                initial={false}
                animate={{ height: open ? 'auto' : 0, opacity: open ? 1 : 0 }}
                transition={{ duration: 0.45, ease: EASE_OUT }}
                className="overflow-hidden"
            >
                <p className="text-ink-soft max-w-2xl pr-12 pb-7 leading-relaxed">{faq.answer}</p>
            </m.div>
        </m.div>
    );
}

export function FaqSection({ faqs, content }: { faqs: Faq[]; content: HomeContent['faqs'] }) {
    const quoteHref = useQuoteHref();
    const [openIndex, setOpenIndex] = useState<number | null>(0);

    if (!content.visible) return null;

    return (
        <section id="faqs" className="mx-auto max-w-7xl px-5 py-24 sm:px-8 lg:py-32">
            <div className="grid gap-12 lg:grid-cols-12">
                <div className="lg:col-span-4">
                    <Reveal className="lg:sticky lg:top-28">
                        <Eyebrow>{content.eyebrow}</Eyebrow>
                        <SectionTitle>{content.title}</SectionTitle>
                        <p className="text-ink-soft mt-6 leading-relaxed">{content.intro}</p>
                        <a
                            href={quoteHref}
                            className="text-teal-deep decoration-teal-deep/30 hover:decoration-teal-deep mt-6 inline-block font-semibold underline underline-offset-[6px]"
                        >
                            {content.link}
                        </a>
                    </Reveal>
                </div>

                <m.div {...inView} variants={stagger(0.06, 0.1)} className="border-line border-t lg:col-span-8">
                    {faqs.map((faq, index) => (
                        <FaqItem key={index} faq={faq} open={openIndex === index} onToggle={() => setOpenIndex(openIndex === index ? null : index)} />
                    ))}
                </m.div>
            </div>
        </section>
    );
}
