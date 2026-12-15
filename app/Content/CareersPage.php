<?php

namespace App\Content;

use App\Rules\AssetHasAltText;

/**
 * Join Our Team (/careers): why work with Maidora, what the role needs and a
 * stepped application form with an availability grid and an optional CV.
 * Mirrored by `CareersContent` in `resources/js/types/content.ts` and
 * `page-fields/careers.ts`.
 */
class CareersPage extends PageSchema
{
    public const KEY = 'careers';

    public const TITLE = 'Join Our Team';

    public const CAN_HIDE = true;

    public const PATH = '/careers';

    public const SEO_DEFAULTS = [
        'title' => 'Cleaning Jobs in Adelaide | Join Our Team at Maidora',
        'description' => 'Join Maidora Cleaning Services: flexible house-cleaning work across Adelaide with a team that values care, reliability and respect.',
    ];

    public const PENDING = ['Your real requirements for cleaners', 'How long you keep applications and CVs'];

    public static function defaults(): array
    {
        return [
            'hero' => [
                'eyebrow' => 'Join Our Team',
                'title' => 'Join a Team That',
                'title_emphasis' => 'Cleans With Care',
                'intro' => 'We’re looking for reliable, detail-minded people to help Adelaide households feel at home. Flexible hours, steady local work and a team that has your back.',
                'cta' => 'Apply Now',
                'image' => null,
            ],
            'why' => [
                'eyebrow' => 'Why Maidora',
                'title' => 'Why Work With Us',
                'items' => [
                    ['title' => 'Hours that fit your life', 'body' => 'Tell us when you can work. We plan cleans around your availability, not the other way round.'],
                    ['title' => 'Steady, local work', 'body' => 'Regular clients across Adelaide’s suburbs, so you spend more time cleaning and less time driving.'],
                    ['title' => 'Respect and support', 'body' => 'Clear scopes for every home, and a team you can call when something comes up.'],
                    ['title' => 'Pride in the details', 'body' => 'Work with people who care about doing the job properly, every visit.'],
                ],
            ],
            'requirements' => [
                'eyebrow' => 'What we look for',
                'title' => 'Is This Role for You?',
                'items' => [
                    'The right to work in Australia',
                    'A current driver’s licence and your own car',
                    'A National Police Check, or happy to get one',
                    'Cleaning experience, at home or professionally',
                    'Reliable, friendly and careful in people’s homes',
                ],
                'note' => 'Don’t tick every box? Apply anyway and tell us about yourself.',
            ],
            'form' => [
                'title' => 'Apply to Join Maidora',
                'intro' => 'It takes about three minutes. We read every application and reply to shortlisted applicants.',
                'submit' => 'Send Application',
                'collection_notice' => 'We use your details and CV only to assess your application. We keep them for up to 12 months and then delete them, and you can ask us to delete them sooner at any time.',
                'success_title' => 'Thanks for applying!',
                'success_body' => 'We’ve received your application. If your availability suits the homes we care for, we’ll be in touch.',
            ],
        ];
    }

    public static function rules(bool $draft = false): array
    {
        $text = fn (int $max) => [$draft ? 'nullable' : 'required', 'string', "max:{$max}"];
        $list = fn (int $max) => $draft ? ['nullable', 'array', "max:{$max}"] : ['required', 'array', 'min:1', "max:{$max}"];

        return [
            'content.hero.eyebrow' => $text(40),
            'content.hero.title' => $text(80),
            'content.hero.title_emphasis' => $text(60),
            'content.hero.intro' => $text(400),
            'content.hero.cta' => $text(40),
            'content.hero.image' => ['nullable', 'integer', 'exists:assets,id', ...($draft ? [] : [new AssetHasAltText])],

            'content.why.eyebrow' => $text(40),
            'content.why.title' => $text(100),
            'content.why.items' => $list(6),
            'content.why.items.*' => ['array'],
            'content.why.items.*.title' => $text(60),
            'content.why.items.*.body' => $text(250),

            'content.requirements.eyebrow' => $text(40),
            'content.requirements.title' => $text(100),
            'content.requirements.items' => $list(10),
            'content.requirements.items.*' => $text(150),
            'content.requirements.note' => ['nullable', 'string', 'max:200'],

            'content.form.title' => $text(80),
            'content.form.intro' => $text(250),
            'content.form.submit' => $text(40),
            'content.form.collection_notice' => $text(500),
            'content.form.success_title' => $text(100),
            'content.form.success_body' => $text(300),
        ];
    }
}
