<?php

namespace Vendor\Individuals\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        // Étiquettes saisies « voyage, québec, randonnée » → tableau propre.
        $tags = $this->input('tags');
        if (is_string($tags)) {
            $tags = array_values(array_unique(array_filter(array_map(
                fn ($t) => mb_substr(trim(mb_strtolower($t)), 0, 40),
                explode(',', $tags)
            ))));
            $this->merge(['tags' => array_slice($tags, 0, 10)]);
        }
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'content' => ['required', 'string', 'max:200000'],
            'category' => ['nullable', Rule::in(array_keys(config('individuals.categories')))],
            'tags' => ['nullable', 'array', 'max:10'],
            'tags.*' => ['string', 'max:40'],
            'status' => ['required', Rule::in(['draft', 'published'])],
            'published_at' => ['nullable', 'date'],
            'seo_title' => ['nullable', 'string', 'max:70'],
            'seo_description' => ['nullable', 'string', 'max:170'],
            'featured_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:' . config('individuals.limits.image_kb'), 'dimensions:max_width=10000,max_height=10000'],
            'remove_featured_image' => ['nullable', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => 'titre', 'content' => 'contenu', 'excerpt' => 'description',
            'featured_image' => 'image à la une', 'published_at' => 'date de publication',
        ];
    }
}
