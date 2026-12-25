<?php

namespace App\Http\Requests;

use App\Support\WhatsApp;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What somebody may change about themselves, and how the page tells them what is wrong. */
class UpdateProfileRequest extends FormRequest
{
    /** Fields people paste from their browser: "github.com/name" is a whole answer. */
    public const LINKS = ['linkedin_url', 'github_url', 'portfolio_url', 'company_website'];

    public function authorize(): bool
    {
        return (bool) $this->user(); // everybody may change their own page, and only their own
    }

    public function rules(): array
    {
        $user = $this->user();
        $rules = [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'username' => ['sometimes', 'nullable', 'string', 'min:3', 'max:50', 'alpha_dash:ascii', Rule::unique('users', 'username')->ignore($user->id)],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'], // the column holds 20
            'whatsapp' => ['sometimes', 'boolean'],
            'whatsapp_evening' => ['sometimes', 'boolean'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'avatar' => ['sometimes', 'nullable', 'image', 'max:5120', 'mimes:jpg,jpeg,png,webp'],
            'no_photo' => ['sometimes', 'boolean'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'linkedin_url' => ['sometimes', 'nullable', 'url:http,https', 'max:255', 'regex:#^https?://([a-z]{2,3}\.)?linkedin\.com/.+#i'],
            'github_url' => ['sometimes', 'nullable', 'url:http,https', 'max:255', 'regex:#^https?://(www\.)?github\.com/.+#i'],
            'portfolio_url' => ['sometimes', 'nullable', 'url:http,https', 'max:255'],
        ];

        if ($user->hasRole('fellow')) {
            $rules += [
                'headline' => ['sometimes', 'nullable', 'string', 'max:150'],
                'skills' => ['sometimes', 'nullable', 'array', 'max:20'],
                'skills.*' => ['string', 'max:60'],
                'availability' => ['sometimes', 'nullable', 'in:immediate,2_weeks,1_month,3_months'],
                'open_to_opportunities' => ['sometimes', 'boolean'],
                'is_public' => ['sometimes', 'boolean'],
            ];
        }

        if ($user->hasRole('recruiter')) {
            $rules += [
                'company_name' => ['sometimes', 'required', 'string', 'max:255'],
                'company_website' => ['sometimes', 'nullable', 'url:http,https', 'max:255'],
            ];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'name.*' => 'Write your name as it should stand on a certificate.',
            'username.unique' => 'Somebody has this address already. Try your name with your town or a number.',
            'username.*' => 'Use letters, numbers and dashes, without spaces: at least 3.',
            'linkedin_url.*' => 'This is not a LinkedIn address. Example: linkedin.com/in/your-name',
            'github_url.*' => 'This is not a GitHub address. Example: github.com/your-name',
            'portfolio_url.*' => 'This is not a web address. Example: your-name.com',
            'company_website.*' => 'This is not a web address. Example: your-company.com',
            'avatar.max' => 'This photo is too big. Choose one below 5 MB.',
            'avatar.*' => 'Choose a photo: a JPG, PNG or WebP file.',
            'phone.*' => 'Write one number only, for example 6 77 12 34 56 or +237 677 123 456.',
            'skills.max' => '20 things at most: keep the strongest.',
            'skills.*' => 'Each thing has 60 letters at most.',
            'availability.*' => 'Choose when you can start.',
        ];
    }

    public function withValidator(\Illuminate\Contracts\Validation\Validator $validator): void
    {
        // Somebody who wants messages on WhatsApp needs a number that WhatsApp can reach.
        $validator->after(function ($v) {
            if ($this->boolean('whatsapp') && !$v->errors()->has('phone') && !WhatsApp::digits($this->input('phone', $this->user()->phone))) {
                $v->errors()->add('phone', 'For WhatsApp we need a mobile number, for example 6 77 12 34 56.');
            }
        });
    }

    protected function prepareForValidation(): void
    {
        foreach (self::LINKS as $field) {
            if ($this->has($field)) {
                $url = trim((string) $this->input($field));
                $this->merge([$field => $url !== '' && !preg_match('#^[a-z][a-z0-9+.-]*:#i', $url) ? 'https://' . $url : ($url ?: null)]);
            }
        }
        if ($this->has('skills')) {
            $list = is_string($this->skills) ? explode(',', $this->skills) : (array) $this->skills;
            $this->merge(['skills' => array_values(array_unique(array_filter(array_map(fn ($s) => is_string($s) ? trim($s) : '', $list))))]);
        }
    }
}
