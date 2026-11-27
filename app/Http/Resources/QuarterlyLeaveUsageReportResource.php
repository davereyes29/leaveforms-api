<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * GET /api/admin/reports/quarterly-leave-usage — wrapped as { data: { ... } }.
 *
 * Expects the array built by QuarterlyLeaveUsageReportService.
 *
 * @property array<string, mixed> $resource
 */
class QuarterlyLeaveUsageReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
