import { imageFor, type ContentImages, type HomeContent } from '@/types/content';
import { type SiteImageData } from '@/types/media';
import { m } from 'motion/react';
import { fadeUp, inView, Reveal, stagger } from '../motion';
import { Eyebrow } from '../ui';

type Logo = { name: string; url: string; image: SiteImageData };

function LogoTile({ logo }: { logo: Logo }) {
    const picture = (
        // Logos come on white or tinted squares: multiply drops the white into the tile,
        // greyscale keeps the wall calm until a logo is hovered.
        <img
            src={logo.image.url}
            alt={logo.image.alt || logo.name}
            width={logo.image.width}
            height={logo.image.height}
            loading="lazy"
            decoding="async"
            className="max-h-14 w-auto max-w-full object-contain opacity-75 mix-blend-multiply grayscale transition duration-300 group-hover:opacity-100 group-hover:grayscale-0 sm:max-h-16"
        />
    );
    const tile = 'group flex h-28 items-center justify-center rounded-[1.5rem] bg-white px-6 py-5 sm:h-32';

    return logo.url ? (
        <a
            href={logo.url}
            target="_blank"
            rel="noopener noreferrer"
            title={logo.name}
            className={`${tile} focus-visible:outline-teal focus-visible:outline-2`}
        >
            {picture}
        </a>
    ) : (
        <div className={tile} title={logo.name}>
            {picture}
        </div>
    );
}

/**
 * Home: organisations the team already cleans for. Renders nothing while hidden
 * or until a logo has an image (Pages → Home → Client logos).
 */
export function ClientsSection({ content, images }: { content: HomeContent['clients']; images: ContentImages }) {
    const logos = content.logos.map((logo) => ({ ...logo, image: imageFor(images, logo.image) })).filter((logo): logo is Logo => logo.image !== null);

    if (!content.visible || logos.length === 0) return null;

    return (
        <section id="clients" aria-labelledby="clients-title" className="px-3 sm:px-4">
            <div className="bg-sand/60 mx-auto rounded-[2.5rem] px-5 py-20 sm:px-8 lg:py-24">
                <Reveal className="mx-auto max-w-2xl text-center">
                    <Eyebrow className="justify-center">{content.eyebrow}</Eyebrow>
                    <h2
                        id="clients-title"
                        className="font-display text-ink mt-5 text-[clamp(1.9rem,3.4vw,2.8rem)] leading-[1.08] tracking-[-0.015em] text-balance"
                    >
                        {content.title}
                    </h2>
                    {content.intro && <p className="text-ink-soft mt-5 text-lg leading-relaxed">{content.intro}</p>}
                </Reveal>
                <m.ul
                    {...inView}
                    variants={stagger(0.04)}
                    role="list"
                    className="mx-auto mt-12 flex max-w-6xl flex-wrap justify-center gap-3 sm:gap-4"
                >
                    {logos.map((logo, index) => (
                        <m.li
                            key={`${logo.name}-${index}`}
                            variants={fadeUp}
                            className="w-[calc(50%-0.375rem)] sm:w-[calc((100%-2rem)/3)] md:w-[calc((100%-3rem)/4)] lg:w-[calc((100%-4rem)/5)]"
                        >
                            <LogoTile logo={logo} />
                        </m.li>
                    ))}
                </m.ul>
            </div>
        </section>
    );
}
