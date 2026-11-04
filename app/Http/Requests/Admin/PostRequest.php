<?php

namespace App\Http\Requests\Admin;

use App\Models\Post;
use App\Rules\AssetHasAltText;
use App\Rules\RichTextDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class PostRequest extends FormRequest
{
    /** Addresses under /blog that belong to other pages. */
    public const RESERVED_SLUGS = ['category', 'feed'];

    /** Characters of text in a post. */
    public const BODY_MAX = 30000;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Drafts can be half-finished; publishing (or scheduling) needs an excerpt,
     * a cover and some text, and every image must have alt text.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $publishing = $this->input('status') === Post::PUBLISHED;

        return [
            'title' => ['required', 'string', 'max:150'],
            'slug' => [
                'required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('posts', 'slug')->ignore($this->route('post')),
                Rule::notIn(self::RESERVED_SLUGS),
            ],
            'excerpt' => [$publishing ? 'required' : 'nullable', 'string', 'max:300'],
            'body' => ['required', 'array', new RichTextDocument(self::BODY_MAX, $publishing)],
            'cover_image_id' => [$publishing ? 'required' : 'nullable', 'integer', 'exists:assets,id', new AssetHasAltText],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'status' => ['required', Rule::in([Post::DRAFT, Post::PUBLISHED])],
            'published_at' => ['nullable', 'date'],
            'is_featured' => ['required', 'boolean'],
            'seo_title' => ['nullable', 'string', 'max:70'],
            'meta_description' => ['nullable', 'string', 'max:160'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.not_in' => 'This address is used by another part of the blog.',
            'slug.regex' => 'Use lowercase letters, numbers and dashes only.',
            'slug.unique' => 'Another article already uses this address.',
            'excerpt.required' => 'Add a short summary before publishing: it shows in lists and when the article is shared.',
            'cover_image_id.required' => 'Choose a cover photo before publishing.',
        ];
    }

    /**
     * The validated post. The date is read in the business's time zone, and
     * publishing without one means "now".
     *
     * @return array<string, mixed>
     */
    public function postData(): array
    {
        $data = $this->safe()->all();
        $data['published_at'] = $data['published_at'] ?? null ? Carbon::parse($data['published_at'], config('app.timezone')) : null;

        if ($data['status'] === Post::PUBLISHED && $data['published_at'] === null) {
            $data['published_at'] = now();
        }

        return $data;
    }
}
