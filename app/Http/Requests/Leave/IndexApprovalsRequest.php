<?php

namespace App\Http\Requests\Leave;

use App\Enums\Leave\LeaveStatus;
use App\Models\Kdtph\Group;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates query parameters for GET /api/approvals (All Leave Requests).
 *
 * Default statuses when omitted: confirmed, rejected, pending_conversion, converted_to_sl, converted_to_el.
 */
class IndexApprovalsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code') && is_string($this->code)) {
            $this->merge([
                'code' => strtoupper($this->code),
            ]);
        }

        if ($this->has('status') && is_string($this->status)) {
            $this->merge([
                'status' => strtolower($this->status),
            ]);
        }

        if ($this->has('sort') && is_string($this->sort)) {
            $this->merge([
                'sort' => strtolower($this->sort),
            ]);
        }

        if ($this->has('sort_by') && is_string($this->sort_by)) {
            $this->merge([
                'sort_by' => strtolower($this->sort_by),
            ]);
        }

        if ($this->has('q') && is_string($this->q)) {
            $this->merge([
                'q' => trim($this->q),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => [
                'sometimes',
                'nullable',
                'string',
                Rule::exists('leave_type', 'code'),
            ],
            'status' => [
                'sometimes',
                'nullable',
                Rule::in([
                    LeaveStatus::Confirmed->value,
                    LeaveStatus::Rejected->value,
                    LeaveStatus::PendingConversion->value,
                    LeaveStatus::ConvertedToSl->value,
                    LeaveStatus::ConvertedToEl->value,
                ]),
            ],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'group_id' => [
                'sometimes',
                'nullable',
                'integer',
                'min:1',
                Rule::exists(Group::class, 'id'),
            ],
            'sort' => ['sometimes', 'nullable', Rule::in(['asc', 'desc'])],
            'sort_by' => ['sometimes', 'nullable', Rule::in(['filed', 'period'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }
}
