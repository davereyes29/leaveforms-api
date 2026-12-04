<?php

namespace App\Http\Requests\Leave;

use App\Enums\Leave\LeaveStatus;
use App\Models\Kdtph\Group;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates query parameters for GET /api/admin/leaves (org-wide All Leave Requests).
 *
 * Default statuses when omitted: pending_approval, pending_conversion, confirmed, converted_to_sl, converted_to_el.
 * Optional month (YYYY-MM) keeps leaves whose period overlaps that calendar month.
 */
class IndexAdminLeavesRequest extends FormRequest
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
                    LeaveStatus::PendingApproval->value,
                    LeaveStatus::PendingConversion->value,
                    LeaveStatus::Confirmed->value,
                    LeaveStatus::ConvertedToSl->value,
                    LeaveStatus::ConvertedToEl->value,
                ]),
            ],
            'group_id' => [
                'sometimes',
                'nullable',
                'integer',
                'min:1',
                Rule::exists(Group::class, 'id'),
            ],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'month' => ['sometimes', 'nullable', 'date_format:Y-m'],
            'sort' => ['sometimes', 'nullable', Rule::in(['asc', 'desc'])],
            'sort_by' => ['sometimes', 'nullable', Rule::in(['filed', 'period'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }
}
