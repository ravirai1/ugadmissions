<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\FeeCalculator;
use App\Services\Payments\GatewayManager;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    public const FEE_LABELS = [
        'first_course' => 'First course',
        'additional_course' => 'Each additional course',
        'residence' => 'Residence',
        'course_after_payment' => 'Course added after payment (each)',
        'residence_after_payment' => 'Residence added after payment',
    ];

    public function fees()
    {
        $gw = app(GatewayManager::class);

        return view('admin.settings.fees', [
            'fees' => FeeCalculator::fees(),
            'labels' => self::FEE_LABELS,
            'available' => collect($gw->available())->mapWithKeys(fn ($g) => [$g => ['label' => GatewayManager::label($g), 'on' => $gw->isEnabled($g), 'fake' => $gw->isFake($g)]]),
            'notConfigured' => array_diff(array_keys(GatewayManager::LABELS), $gw->available()),
        ]);
    }

    /** Switch each configured gateway on or off for new payments. Payments already started still finish through theirs. */
    public function updateGateways(Request $request)
    {
        $gw = app(GatewayManager::class);
        $data = $request->validate(['gateways' => ['required', 'array', 'min:1'], 'gateways.*' => ['string', Rule::in($gw->available())]], [
            'gateways.required' => 'Keep at least one payment gateway switched on.',
            'gateways.min' => 'Keep at least one payment gateway switched on.',
        ]);
        $before = $gw->enabled();
        $off = array_values(array_diff($gw->available(), $data['gateways']));

        Setting::put('payment.disabled_gateways', $off, $request->user('admin')->id);
        AuditLog::record('settings.gateways', null, ['before' => $before, 'after' => $gw->enabled()]);

        return back()->with('status', 'Payment gateways saved. Applicants now see: '.collect($gw->enabled())->map(fn ($g) => GatewayManager::label($g))->join(', ').'.');
    }

    public function updateFees(Request $request)
    {
        $rules = collect(self::FEE_LABELS)->mapWithKeys(fn ($l, $k) => [$k => ['required', 'integer', 'min:0', 'max:100000']])->all();
        $data = array_map('intval', $request->validate($rules));
        $before = FeeCalculator::fees();

        Setting::put('fees', $data, $request->user('admin')->id);
        AuditLog::record('settings.fees', null, ['before' => $before, 'after' => $data]);

        return back()->with('status', 'Fees saved. They apply to payments started from now on.');
    }
}
