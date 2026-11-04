<?php

namespace Database\Seeders;

use App\Content\PageSchemas;
use App\Models\Faq;
use App\Models\Page;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\TimeOff;
use App\Support\ContentCache;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

/**
 * Loads the launch content (formerly hard-coded in SiteContent). Each table is
 * only seeded while it is empty, so re-running it in production never brings
 * back content the owner deleted or renamed from the admin.
 */
class ContentSeeder extends Seeder
{
    public function run(): void
    {
        if (! Faq::query()->exists()) {
            foreach (require __DIR__.'/content/faqs.php' as $index => $faq) {
                Faq::create([...$faq, 'sort_order' => $index, 'show_on_home' => true]);
            }
        }

        if (! Service::query()->exists()) {
            foreach (require __DIR__.'/content/services.php' as $index => $data) {
                $questions = $data['faq_questions'];
                unset($data['faq_questions']);

                $service = Service::create([...$data, 'sort_order' => $index, 'is_published' => true]);

                // FAQs the owner already removed are simply skipped.
                $ids = Faq::whereIn('question', $questions)->pluck('id', 'question');
                $service->faqs()->sync(collect($questions)->filter(fn (string $question) => isset($ids[$question]))->values()
                    ->mapWithKeys(fn (string $question, int $i) => [$ids[$question] => ['sort_order' => $i]])->all());
            }
        }

        if (! ServiceArea::query()->exists()) {
            foreach (require __DIR__.'/content/service-areas.php' as [$suburb, $postcode, $region]) {
                ServiceArea::create(['suburb' => $suburb, 'postcode' => $postcode, 'region' => $region]);
            }
        }

        // South Australia's public holidays close the business. Next year's are added with the same command.
        if (! TimeOff::query()->whereNull('crew_id')->exists()) {
            Artisan::call('bookings:load-holidays');
        }

        foreach (PageSchemas::keys() as $key) {
            Page::forKey($key);
        }

        ContentCache::flush();
    }
}
