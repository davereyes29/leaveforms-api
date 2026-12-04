<x-mail::message>
@include('mail.leave._heading', [
    'status' => $isWarning ? 'Quarterly Leave Limit Warning' : 'Quarterly Leave Limit – Memo Review',
    'message' => $isWarning
        ? 'Approved Vacation Leave has exceeded the quarterly limit – For Management Monitoring'
        : 'Approved Vacation Leave has exceeded the quarterly limit – For Memo Review',
    'tone' => $isWarning ? 'pending' : 'rejected',
    'iconPadding' => '10px',
])

Hello {{ $adminName }},

**{{ $employeeName }}**'s approved Vacation Leave for **{{ $quarterLabel }}** has reached **{{ $approvedVlLabel }}**, exceeding the 9-day quarterly limit.

@if ($isWarning)
This notification is issued for management awareness and monitoring purposes only. No memo review is required at this time.
@else
This notification is issued for management review and assessment for possible memo issuance.
@endif

@include('mail.leave._kv_table', [
    'heading' => 'Leave Summary',
    'labelWidth' => '30%',
    'rows' => [
        ['label' => 'Quarter', 'value' => $quarterLabel],
        ['label' => 'Before this leave', 'value' => $beforeLabel],
        ['label' => 'Approved VL', 'value' => $approvedVlLabel],
        ['label' => 'Notice', 'value' => $isWarning ? 'Warning' : 'Memo'],
        ['label' => 'Latest Approved Leave', 'value' => $latestLeaveDates],
        ['label' => 'Duration', 'value' => $durationLabel],
    ],
])

@if ($frontendUrl)
<x-mail::button :url="$frontendUrl">
View leave record
</x-mail::button>
@endif

@include('mail.leave._automated')
</x-mail::message>
