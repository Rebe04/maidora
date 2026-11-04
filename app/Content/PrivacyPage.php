<?php

namespace App\Content;

use App\Rules\RichTextDocument;
use App\Support\RichText;

/**
 * The privacy policy: a short hero, the policy itself as formatted text and a
 * contact note. The default text is a structure based on the Australian
 * Privacy Principles for the client (or their adviser) to review; it is not
 * legal advice. Mirrored by `PrivacyContent` in `resources/js/types/content.ts`
 * and `resources/js/components/admin/page-fields/privacy.ts`.
 */
class PrivacyPage extends PageSchema
{
    public const KEY = 'privacy';

    public const TITLE = 'Privacy Policy';

    public const PATH = '/privacy-policy';

    public const SEO_DEFAULTS = [
        'title' => 'Privacy Policy | Maidora Cleaning Services',
        'description' => 'How Maidora Cleaning Services collects, uses and protects the personal information you share through quotes, job applications and enquiries.',
    ];

    public const PENDING = ['Legal review of the policy text by you or your adviser (Privacy Act 1988 / APPs)'];

    public static function defaults(): array
    {
        return [
            'hero' => [
                'eyebrow' => 'Privacy',
                'title' => 'Privacy Policy',
                'intro' => 'Your details are only used to look after your enquiry, your clean or your application. This policy explains what we collect, why, and the choices you have.',
            ],
            'body' => [
                'text' => RichText::fromBlocks([
                    ['h2' => 'About this policy'],
                    ['p' => 'Maidora Cleaning Services (“Maidora”, “we”, “us”) provides domestic cleaning across Adelaide, South Australia. We respect your privacy and handle personal information in line with the Australian Privacy Principles in the Privacy Act 1988 (Cth).'],
                    ['h2' => 'What we collect'],
                    ['p' => 'We only ask for what we need to respond to you:'],
                    ['ul' => [
                        'Quote requests: your name, email, phone number, suburb, details about your home and the service you would like, and any notes you add.',
                        'Job applications: your contact details, suburb, availability, experience, work rights, licence and vehicle details, police check status and the CV you upload.',
                        'Enquiries: your name, contact details and your message.',
                        'Website use: basic technical information (such as your browser and the pages you visit) needed to keep the website secure and working.',
                    ]],
                    ['h2' => 'How we use it'],
                    ['ul' => [
                        'To prepare quotes, arrange and deliver cleaning services, and keep in touch about them.',
                        'To assess job applications and contact applicants.',
                        'To answer enquiries and improve our services and website.',
                        'To meet our legal obligations.',
                    ]],
                    ['p' => 'We do not sell your personal information, and we only send marketing if you have asked us to.'],
                    ['h2' => 'Who we share it with'],
                    ['p' => 'Your details are seen only by the Maidora team members who need them. We use trusted providers to run our website and email, who handle the information on our behalf and only as needed to provide their service. Some of these providers may store data outside Australia; we choose providers that protect it to a comparable standard. We may also disclose information where the law requires it.'],
                    ['h2' => 'How we store and protect it'],
                    ['p' => 'Information is stored securely and access is limited to people who need it. CVs are kept in private storage and are never published. We keep personal information only as long as we need it for the purposes above or as required by law, then delete or de-identify it.'],
                    ['h2' => 'Accessing or correcting your information'],
                    ['p' => 'You can ask to see the personal information we hold about you, or ask us to correct it, at any time. Contact us using the details below and we will respond within a reasonable time.'],
                    ['h2' => 'Complaints'],
                    ['p' => 'If you are concerned about how we have handled your information, please contact us first so we can put it right. If you are not satisfied with our response, you can contact the Office of the Australian Information Commissioner (OAIC) at oaic.gov.au.'],
                    ['h2' => 'Changes to this policy'],
                    ['p' => 'We may update this policy from time to time. The date at the top of this page shows when it last changed.'],
                ]),
            ],
            'contact' => [
                'title' => 'Questions about your privacy?',
                'body' => 'Get in touch and we’ll explain how your information is handled, or help you access or correct it.',
            ],
        ];
    }

    public static function rules(bool $draft = false): array
    {
        $text = fn (int $max) => [$draft ? 'nullable' : 'required', 'string', "max:{$max}"];

        return [
            'content.hero.eyebrow' => $text(40),
            'content.hero.title' => $text(80),
            'content.hero.intro' => $text(400),
            'content.body.text' => [$draft ? 'nullable' : 'required', 'array', new RichTextDocument(30000, required: ! $draft)],
            'content.contact.title' => $text(80),
            'content.contact.body' => $text(300),
        ];
    }
}
