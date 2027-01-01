<?php

namespace App\Http\Requests\Matching;

use App\Enums\MaritalStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveMatchingSetupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // About Me ("what they are")
            'about_me' => ['required', 'array'],
            'about_me.city' => ['required', 'string', 'max:128'],
            'about_me.country' => ['nullable', 'string', 'max:128'],
            'about_me.birth_year' => ['nullable', 'integer', 'min:1940', 'max:'.(date('Y') - 18)],
            'about_me.education_level' => ['required', 'string', 'in:high_school,vocational,bachelors,masters,doctorate,islamic_studies'],
            'about_me.education' => ['nullable', 'string', 'max:128'],
            'about_me.occupation' => ['nullable', 'string', 'max:128'],
            'about_me.prayer_level' => ['required', 'string', 'in:five_daily,mostly,improving'],
            'about_me.wants_children' => ['required', 'string', 'in:yes,no,open'],
            'about_me.willing_to_relocate' => ['required', 'string', 'in:yes,no,open'],
            'about_me.marriage_timeline' => ['required', 'string', 'in:within_6_months,within_1_year,within_2_years'],
            'about_me.languages' => ['nullable', 'array'],
            'about_me.languages.*' => ['string', 'max:32'],
            'about_me.bio' => ['nullable', 'string', 'max:2000'],

            // Looking For ("what they want")
            'looking_for' => ['required', 'array'],
            'looking_for.min_age' => ['required', 'integer', 'min:18', 'max:99'],
            'looking_for.max_age' => ['required', 'integer', 'gte:looking_for.min_age', 'max:99'],
            'looking_for.preferred_cities' => ['nullable', 'array'],
            'looking_for.preferred_cities.*' => ['string', 'max:128'],
            'looking_for.preferred_marital_statuses' => ['nullable', 'array'],
            'looking_for.preferred_marital_statuses.*' => ['string', Rule::in(MaritalStatus::values())],
            'looking_for.accepts_existing_marriages' => ['required', 'boolean'],
            'looking_for.min_prayer_level' => ['nullable', 'string', 'in:five_daily,mostly,improving'],
            'looking_for.preferred_education_levels' => ['nullable', 'array'],
            'looking_for.preferred_education_levels.*' => ['string', 'in:high_school,vocational,bachelors,masters,doctorate,islamic_studies'],
            'looking_for.wants_children' => ['required', 'string', 'in:yes,no,open'],
            'looking_for.preferred_timelines' => ['nullable', 'array'],
            'looking_for.preferred_timelines.*' => ['string', 'in:within_6_months,within_1_year,within_2_years'],
            'looking_for.preferred_languages' => ['nullable', 'array'],
            'looking_for.preferred_languages.*' => ['string', 'max:32'],
            'looking_for.min_compatibility_score' => ['nullable', 'integer', 'min:0', 'max:100'],
        ];
    }
}
