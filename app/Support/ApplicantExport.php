<?php

namespace App\Support;

use App\Models\Application;
use App\Models\Category;
use App\Models\Payment;
use Illuminate\Support\Collection;

/**
 * Shared applicant columns and breakdown sheets for the staff Excel exports, so every list (applications,
 * payments, scrutiny, call letters, appeals) carries the same gender, category, state and residence details.
 */
final class ApplicantExport
{
    /** Relations a caller should eager-load (relative to Application) before calling row(). */
    public const WITH = ['user', 'curState', 'permState', 'domicileState', 'payments'];

    public const HEADERS = ['Application no', 'Name', 'CUET no', 'Email', 'Mobile', 'Gender', 'Category', 'Christian sub-category',
        'Residence', 'Current state', 'Permanent state', 'State belongs to', 'Fee', 'Amount paid (Rs)', 'Receipt nos', 'Fee paid (IST)'];

    public static function categoryNames(): Collection
    {
        return once(fn () => Category::pluck('name', 'code'));
    }

    public static function row(?Application $a): array
    {
        if (! $a) {
            return array_fill(0, count(self::HEADERS), '');
        }
        $names = self::categoryNames();
        $paid = $a->payments->where('status', Payment::SUCCESS)->where('is_duplicate', false)->sortBy('id');

        return [
            $a->application_no, $a->user?->name, $a->user?->cuet_no, $a->user?->email, $a->user?->mobile, (string) $a->gender,
            $names[$a->category_code] ?? (string) $a->category_code, $names[$a->christian_subcategory] ?? '',
            $a->residence ? 'Yes' : 'No', (string) $a->curState?->name,
            (string) ($a->permState?->name ?? ($a->perm_same ? $a->curState?->name : '')), (string) $a->domicileState?->name,
            $a->isPaid() ? 'Paid' : 'Unpaid', (float) $paid->sum('amount'), $paid->pluck('receipt_no')->filter()->implode(', '),
            (string) $a->fee_paid_at?->timezone('Asia/Kolkata')->format('d-m-Y H:i'),
        ];
    }

    /**
     * Count sheets for a set of applications: category, gender, residence and the three state lists.
     *
     * @param  iterable<Application>  $apps
     */
    public static function breakdowns(iterable $apps): array
    {
        $apps = collect($apps)->filter()->unique('id');
        $names = self::categoryNames();
        $count = fn (callable $key, string $title) => ['headers' => [$title, 'Applications'],
            'rows' => $apps->groupBy(fn ($a) => (string) $key($a) ?: 'Not given')->map->count()->sortKeys()->map(fn ($n, $k) => [$k, $n])->values()->all()];

        return [
            'Category-wise' => $count(fn ($a) => ($names[$a->category_code] ?? $a->category_code)
                .($a->christian_subcategory ? ' - '.($names[$a->christian_subcategory] ?? $a->christian_subcategory) : ''), 'Category'),
            'Gender' => $count(fn ($a) => $a->gender, 'Gender'),
            'Residence' => $count(fn ($a) => $a->residence ? 'Residence' : 'No residence', 'Residence'),
            'Current state' => $count(fn ($a) => $a->curState?->name, 'State / UT'),
            'Permanent state' => $count(fn ($a) => $a->permState?->name ?? ($a->perm_same ? $a->curState?->name : null), 'State / UT'),
            'State belongs to' => $count(fn ($a) => $a->domicileState?->name, 'State / UT'),
        ];
    }

    public static function istTime($dt): string
    {
        return (string) $dt?->timezone('Asia/Kolkata')->format('d-m-Y H:i');
    }
}
