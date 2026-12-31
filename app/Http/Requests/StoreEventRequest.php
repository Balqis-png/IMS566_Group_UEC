<?php

namespace App\Http\Requests;

use App\EventVisibility;
use App\Services\EventManagementService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && app(EventManagementService::class)->canCreateEvent($user);
    }

    public function rules(): array
    {
        $branch = app(EventManagementService::class)->organizerBranch($this->user());

        return [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string'],
            'category_id' => ['required', 'integer', 'exists:event_categories,id'],
            'campus_id' => [
                'nullable',
                'integer',
                Rule::exists('campuses', 'id')->where('state_id', $branch->state_id),
            ],
            'venue' => ['required', 'string', 'max:255'],
            'start_datetime' => ['required', 'date_format:Y-m-d\\TH:i'],
            'end_datetime' => ['required', 'date_format:Y-m-d\\TH:i', 'after:start_datetime'],
            'registration_deadline' => ['nullable', 'date_format:Y-m-d\\TH:i', 'before:start_datetime'],
            'capacity' => ['nullable', 'integer', 'min:1'],
            'visibility' => ['required', Rule::in(array_column(EventVisibility::cases(), 'value'))],
            'poster' => [
                'nullable',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'extensions:jpg,jpeg,png,webp',
                'max:5120',
            ],
            'poster_caption' => ['nullable', 'string', 'max:200'],
            'id' => ['prohibited'],
            'branch_id' => ['prohibited'],
            'created_by' => ['prohibited'],
            'slug' => ['prohibited'],
            'status' => ['prohibited'],
            'approval_status' => ['prohibited'],
            'approved_by' => ['prohibited'],
            'approved_at' => ['prohibited'],
            'created_at' => ['prohibited'],
            'updated_at' => ['prohibited'],
            'deleted_at' => ['prohibited'],
            'image_path' => ['prohibited'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('visibility') || $this->input('visibility') !== 'branch_only') {
                return;
            }

            foreach (['registration_deadline', 'capacity'] as $field) {
                if (filled($this->input($field))) {
                    $validator->errors()->add($field, 'Branch Only events do not accept participant registration settings.');
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'campus_id.exists' => 'Select a campus in the same state as your assigned branch.',
            'end_datetime.after' => 'The end date and time must be later than the start.',
            'registration_deadline.before' => 'The registration deadline must be before the event starts.',
            'poster.image' => 'Choose a valid JPG, PNG, or WebP image.',
            'poster.mimes' => 'Posters must use JPG, JPEG, PNG, or WebP content.',
            'poster.extensions' => 'Posters must have a JPG, JPEG, PNG, or WebP file extension.',
            'poster.max' => 'The poster must be no larger than 5 MB.',
        ];
    }
}
