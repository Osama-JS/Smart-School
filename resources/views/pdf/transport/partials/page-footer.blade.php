@php
    $design = $design ?? \App\Services\ReportDesignService::getDesignConfig(null);
    $schoolName = $design['school_name'] ?? 'مدارس القيم الأهلية';
    $branchName = $design['branch_name'] ?? '';
    $footerOrg = ($branchName && str_contains($branchName, $schoolName))
        ? $branchName
        : ($branchName ? "{$schoolName} — {$branchName}" : $schoolName);
@endphp
<table style="width: 100%; border-collapse: collapse; border-top: 1px solid #c9dbb9; font-size: 8px; color: #6c757d; font-family: 'xbriyaz', 'Segoe UI', 'Tahoma', sans-serif; direction: rtl;">
    <tr>
        <td style="width: 40%; text-align: right; padding-top: 3px;">
            {{ $footerOrg }} — إدارة النقل والمواصلات
        </td>
        <td style="width: 20%; text-align: center; padding-top: 3px; font-weight: bold; color: #1e3a0e;">
            صفحة <span class="pageNumber"></span> من <span class="totalPages"></span>
        </td>
        <td style="width: 40%; text-align: left; padding-top: 3px; direction: ltr;">
            {{ now()->format('Y-m-d H:i') }}
        </td>
    </tr>
</table>
